<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $reportPath = storage_path('app/hide-unavailable-rooms-report.json');
        $moves      = is_file($reportPath)
            ? collect(json_decode(file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR)['dipindahkan'] ?? [])->keyBy('id_jadwal')
            : collect();
        $rows = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->where('jadwal.tanggal', '>', '2026-11-06')
            ->get([
                'jadwal.id_jadwal', 'jadwal.id_dosen', 'jadwal.id_rombel', 'jadwal.id_ruangan',
                'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai', 'rombel.jumlah_mahasiswa',
            ]);
        if ($rows->isEmpty()) {
            return;
        }

        $hidden    = ['lab diet', 'lab mikro', 'lab itp', 'lab anfis', 'lab komp', 'lab nifas', 'lab neonatus', 'lab inc', 'b4 03', 'b4 05', 'b4 06', 'd1 01', 'b3 04', 'b4 02', 'b4 01', 'f2 01'];
        $hiddenIds = DB::table('ruangan')->get(['id_ruangan', 'kode_ruangan', 'nama_ruangan'])
            ->filter(fn($room) => in_array($this->normalize($room->kode_ruangan), $hidden, true) || in_array($this->normalize($room->nama_ruangan), $hidden, true))
            ->pluck('id_ruangan')->map(fn($id) => (int) $id)->all();
        $rooms = DB::table('ruangan')->where('status', 'Aktif')->whereNotNull('kapasitas')->where('kapasitas', '>', 0)
            ->whereNotIn('id_ruangan', $hiddenIds)->orderBy('kapasitas')->get(['id_ruangan', 'kapasitas', 'catatan']);
        $occupied = [];
        foreach (DB::table('jadwal')->whereNotIn('id_jadwal', $rows->pluck('id_jadwal')->all())->get(['id_dosen', 'id_rombel', 'id_ruangan', 'tanggal', 'jam_mulai', 'jam_selesai']) as $schedule) {
            $this->occupy($occupied, $schedule->tanggal, 'room:' . $schedule->id_ruangan, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($occupied, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($occupied, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai);
        }

        $unresolved = [];
        foreach ($rows as $row) {
            $source    = Carbon::parse($moves[$row->id_jadwal]['from_date'] ?? $row->tanggal);
            $weekStart = $source->copy()->startOfWeek(Carbon::MONDAY);
            $duration  = $this->minutes($row->jam_selesai) - $this->minutes($row->jam_mulai);
            $days      = array_values(array_unique(array_merge([$source->dayOfWeekIso - 1], [0, 1, 2, 3, 4])));
            $starts    = array_values(array_unique(array_merge([$this->minutes($row->jam_mulai)], range(8 * 60, 15 * 60 + 20, 5))));
            $chosen    = null;
            foreach ($days as $day) {
                foreach ($starts as $start) {
                    $end = $start + $duration;
                    if ($end > 17 * 60 || ($day === 4 && $start < 13 * 60 && $end > 11 * 60 + 35)) {
                        continue;
                    }
                    $date = $weekStart->copy()->addDays($day)->toDateString();
                    foreach ($rooms as $room) {
                        if ((int) $room->kapasitas < (int) $row->jumlah_mahasiswa || $this->blocked($room, Carbon::parse($date))
                            || $this->occupied($occupied, $date, 'room:' . $room->id_ruangan, $this->time($start), $this->time($end))
                            || $this->occupied($occupied, $date, 'dosen:' . $row->id_dosen, $this->time($start), $this->time($end))
                            || $this->occupied($occupied, $date, 'rombel:' . $row->id_rombel, $this->time($start), $this->time($end))) {
                            continue;
                        }
                        $chosen = [$date, $room->id_ruangan, $this->time($start), $this->time($end)];
                        break 3;
                    }
                }
            }
            if (! $chosen) {
                $unresolved[] = (int) $row->id_jadwal;
                continue;
            }
            [$date, $roomId, $start, $end] = $chosen;
            DB::table('jadwal')->where('id_jadwal', $row->id_jadwal)->update([
                'tanggal'   => $date, 'hari'         => Carbon::parse($date)->locale('id')->dayName,
                'jam_mulai' => $start, 'jam_selesai' => $end, 'id_ruangan' => $roomId, 'updated_at' => now(),
            ]);
            $this->occupy($occupied, $date, 'room:' . $roomId, $start, $end);
            $this->occupy($occupied, $date, 'dosen:' . $row->id_dosen, $start, $end);
            $this->occupy($occupied, $date, 'rombel:' . $row->id_rombel, $start, $end);
        }
        file_put_contents(storage_path('app/keep-remaining-schedules-report.json'), json_encode(['unresolved' => $unresolved], JSON_PRETTY_PRINT));
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        return trim(preg_replace('/[^a-z0-9]+/i', ' ', $value) ?? $value);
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

    private function blocked(object $room, Carbon $date): bool
    {
        $note = mb_strtolower(trim((string) $room->catatan), 'UTF-8');
        preg_match_all('/\d+/', $note, $matches);
        $weeks = array_map('intval', $matches[0] ?? []);
        $week  = 9 + Carbon::parse('2026-09-14')->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY), false);
        return str_contains($note, 'dipakai blok') && $weeks && $week >= min($weeks) && $week <= max($weeks);
    }

    private function occupy(array &$map, string $date, string $key, string $start, string $end): void
    {
        $map[$date][$key][] = [$start, $end];
    }

    private function occupied(array $map, string $date, string $key, string $start, string $end): bool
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
