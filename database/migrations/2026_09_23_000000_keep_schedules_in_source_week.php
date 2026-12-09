<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $reportPath = storage_path('app/hide-unavailable-rooms-report.json');
        if (! is_file($reportPath)) {
            return;
        }

        $report   = json_decode(file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);
        $movedIds = collect($report['dipindahkan'] ?? [])
            ->filter(fn($move) => ($move['to_date'] ?? '') > '2026-11-06')
            ->keyBy('id_jadwal');
        if ($movedIds->isEmpty()) {
            return;
        }

        $hiddenRoomIds = $this->hiddenRoomIds();
        $rooms         = DB::table('ruangan')
            ->where('status', 'Aktif')
            ->whereNotNull('kapasitas')
            ->where('kapasitas', '>', 0)
            ->whereNotIn('id_ruangan', $hiddenRoomIds)
            ->orderBy('kapasitas')
            ->get(['id_ruangan', 'kapasitas', 'catatan']);

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->whereIn('jadwal.id_jadwal', $movedIds->keys()->all())
            ->get([
                'jadwal.id_jadwal', 'jadwal.id_mk', 'jadwal.id_dosen', 'jadwal.id_rombel',
                'jadwal.id_ruangan', 'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai',
                'rombel.jumlah_mahasiswa', 'mata_kuliah.sks',
            ]);

        $occupiedRooms     = [];
        $occupiedResources = [];
        $allSchedules      = DB::table('jadwal')->get([
            'id_jadwal', 'id_dosen', 'id_rombel', 'id_ruangan', 'tanggal', 'jam_mulai', 'jam_selesai',
        ]);
        foreach ($allSchedules as $schedule) {
            if ($movedIds->has($schedule->id_jadwal)) {
                continue;
            }
            $this->occupy($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai);
        }

        $groups = $schedules->groupBy(function ($schedule) use ($movedIds) {
            $sourceDate = $movedIds[$schedule->id_jadwal]['from_date'];
            $week       = Carbon::parse($sourceDate)->startOfWeek(Carbon::MONDAY)->toDateString();
            $package    = (int) $schedule->sks >= 4
                ? $schedule->id_rombel . '|' . $schedule->id_mk
                : 'single|' . $schedule->id_jadwal;
            return $week . '|' . $package;
        });

        $unresolved = [];
        foreach ($groups as $group) {
            $first      = $group->sortBy('jam_mulai')->first();
            $sourceDate = Carbon::parse($movedIds[$first->id_jadwal]['from_date']);
            $weekStart  = $sourceDate->copy()->startOfWeek(Carbon::MONDAY);
            $sourceDay  = Carbon::parse($movedIds[$first->id_jadwal]['from_date'])->dayOfWeekIso - 1;
            $baseStart  = $this->minutes($first->jam_mulai);
            $package    = $group->sortBy('jam_mulai')->values()->map(fn($schedule) => [
                'schedule' => $schedule,
                'offset'   => $this->minutes($schedule->jam_mulai) - $baseStart,
                'duration' => $this->minutes($schedule->jam_selesai) - $this->minutes($schedule->jam_mulai),
            ]);

            $chosen     = null;
            $dayOrder   = array_values(array_unique(array_merge([$sourceDay], [0, 1, 2, 3, 4])));
            $startOrder = array_values(array_unique(array_merge([$baseStart], range(8 * 60, 15 * 60 + 20, 5))));
            foreach ($dayOrder as $day) {
                foreach ($startOrder as $candidateStart) {
                    $candidateDate = $weekStart->copy()->addDays($day)->toDateString();
                    $placements    = [];
                    $fits          = true;
                    foreach ($package as $item) {
                        $start = $candidateStart + $item['offset'];
                        $end   = $start + $item['duration'];
                        if ($end > 17 * 60 || ($day === 4 && $start < 13 * 60 && $end > 11 * 60 + 35)) {
                            $fits = false;
                            break;
                        }
                        $placements[] = [$item, $this->time($start), $this->time($end)];
                    }
                    if (! $fits) {
                        continue;
                    }
                    foreach ($rooms as $room) {
                        $roomFits = true;
                        foreach ($placements as [$item, $start, $end]) {
                            $schedule = $item['schedule'];
                            if ((int) $room->kapasitas < (int) $schedule->jumlah_mahasiswa
                                || $this->blocked($room, $weekStart->copy()->addDays($day))
                                || $this->occupied($occupiedRooms, $candidateDate, (int) $room->id_ruangan, $start, $end)
                                || $this->occupied($occupiedResources, $candidateDate, 'dosen:' . $schedule->id_dosen, $start, $end)
                                || $this->occupied($occupiedResources, $candidateDate, 'rombel:' . $schedule->id_rombel, $start, $end)) {
                                $roomFits = false;
                                break;
                            }
                        }
                        if ($roomFits) {
                            $chosen = [$candidateDate, $room->id_ruangan, $placements];
                            break 2;
                        }
                    }
                }
            }

            if (! $chosen) {
                $unresolved = array_merge($unresolved, $group->pluck('id_jadwal')->all());
                continue;
            }

            [$date, $roomId, $placements] = $chosen;
            foreach ($placements as [$item, $start, $end]) {
                $schedule = $item['schedule'];
                DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                    'tanggal'     => $date,
                    'hari'        => Carbon::parse($date)->locale('id')->dayName,
                    'jam_mulai'   => $start,
                    'jam_selesai' => $end,
                    'id_ruangan'  => $roomId,
                    'updated_at'  => now(),
                ]);
                $this->occupy($occupiedRooms, $date, $roomId, $start, $end);
                $this->occupy($occupiedResources, $date, 'dosen:' . $schedule->id_dosen, $start, $end);
                $this->occupy($occupiedResources, $date, 'rombel:' . $schedule->id_rombel, $start, $end);
            }
        }

        file_put_contents(storage_path('app/keep-schedules-in-source-week-report.json'), json_encode([
            'diproses'            => $movedIds->count(),
            'belum_terselesaikan' => $unresolved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function hiddenRoomIds(): array
    {
        $hidden = ['lab diet', 'lab mikro', 'lab itp', 'lab anfis', 'lab komp', 'lab nifas', 'lab neonatus', 'lab inc', 'b4 03', 'b4 05', 'b4 06', 'd1 01', 'b3 04', 'b4 02', 'b4 01', 'f2 01'];
        return DB::table('ruangan')->get(['id_ruangan', 'kode_ruangan', 'nama_ruangan'])
            ->filter(fn($room) => in_array($this->normalize($room->kode_ruangan), $hidden, true) || in_array($this->normalize($room->nama_ruangan), $hidden, true))
            ->pluck('id_ruangan')->map(fn($id) => (int) $id)->all();
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        return trim(preg_replace('/[^a-z0-9]+/i', ' ', $value) ?? $value);
    }

    private function blocked(object $room, Carbon $date): bool
    {
        $note = mb_strtolower(trim((string) $room->catatan), 'UTF-8');
        if (! str_contains($note, 'dipakai blok')) {
            return false;
        }
        preg_match_all('/\d+/', $note, $matches);
        $weeks = array_map('intval', $matches[0] ?? []);
        $week  = 9 + Carbon::parse('2026-09-14')->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY), false);
        return $weeks && $week >= min($weeks) && $week <= max($weeks);
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $hours * 60 + $minutes;
    }

    private function time(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    private function occupy(array &$map, string $date, string | int $key, string $start, string $end): void
    {
        $map[$date][$key][] = [$start, $end];
    }

    private function occupied(array $map, string $date, string | int $key, string $start, string $end): bool
    {
        foreach ($map[$date][$key] ?? [] as [$existingStart, $existingEnd]) {
            if ($existingStart < $end && $existingEnd > $start) {
                return true;
            }
        }
        return false;
    }

    public function down(): void
    {
        // Repair is intentionally not reversed automatically.
    }
};
