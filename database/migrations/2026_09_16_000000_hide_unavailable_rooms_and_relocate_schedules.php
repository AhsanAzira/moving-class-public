<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ruangan') || ! Schema::hasTable('jadwal') || ! Schema::hasTable('rombel')) {
            return;
        }

        $hiddenNames = collect([
            'Lab. Diet', 'Lab. Mikro', 'Lab. ITP', 'Lab. Anfis',
            'Lab. Komp', 'Lab. Nifas', 'Lab. Neonatus', 'Lab. INC',
            'B4.03', 'B4.05', 'B4.06', 'D1.01', 'B3.04', 'B4.02', 'B4.01', 'F2.01',
        ])->map(fn($value) => $this->normalize((string) $value))->all();

        $hiddenRooms = DB::table('ruangan')
            ->get(['id_ruangan', 'kode_ruangan', 'nama_ruangan'])
            ->filter(fn($room) => in_array($this->normalize((string) $room->kode_ruangan), $hiddenNames, true)
                || in_array($this->normalize((string) $room->nama_ruangan), $hiddenNames, true));
        $hiddenRoomIds = $hiddenRooms->pluck('id_ruangan')->map(fn($id) => (int) $id)->all();

        if (! $hiddenRoomIds) {
            return;
        }

        DB::table('ruangan')->whereIn('id_ruangan', $hiddenRoomIds)->update([
            'status'     => 'Nonaktif',
            'updated_at' => now(),
        ]);

        $rooms = DB::table('ruangan')
            ->where('status', 'Aktif')
            ->whereNotNull('kapasitas')
            ->where('kapasitas', '>', 0)
            ->whereNotIn('id_ruangan', $hiddenRoomIds)
            ->orderBy('kapasitas')
            ->orderBy('id_ruangan')
            ->get(['id_ruangan', 'kapasitas']);

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->select(
                'jadwal.id_jadwal', 'jadwal.id_ruangan', 'jadwal.id_dosen', 'jadwal.id_rombel',
                'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai', 'rombel.jumlah_mahasiswa'
            )
            ->orderBy('jadwal.tanggal')
            ->orderBy('jadwal.jam_mulai')
            ->orderBy('jadwal.id_jadwal')
            ->get();

        $occupiedRooms     = [];
        $occupiedResources = [];
        foreach ($schedules as $schedule) {
            if (in_array((int) $schedule->id_ruangan, $hiddenRoomIds, true)) {
                continue;
            }

            $start = substr((string) $schedule->jam_mulai, 0, 5);
            $end   = substr((string) $schedule->jam_selesai, 0, 5);
            $this->occupy($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, $start, $end);
            $this->occupy($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $start, $end);
            $this->occupy($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $start, $end);
        }

        $moved      = [];
        $unresolved = [];
        foreach ($schedules as $schedule) {
            if (! in_array((int) $schedule->id_ruangan, $hiddenRoomIds, true)) {
                continue;
            }

            $start           = substr((string) $schedule->jam_mulai, 0, 5);
            $end             = substr((string) $schedule->jam_selesai, 0, 5);
            $replacement     = null;
            $replacementDate = null;
            $sourceDate      = Carbon::parse($schedule->tanggal)->startOfDay();

            $weekStart  = $sourceDate->copy()->startOfWeek(Carbon::MONDAY);
            $sourceDay  = $sourceDate->dayOfWeekIso - 1;
            $dayOrder   = array_values(array_unique(array_merge([$sourceDay], [0, 1, 2, 3, 4])));
            $startTimes = array_values(array_unique(array_merge(
                [$this->minutes($start)],
                range(8 * 60, 15 * 60 + 20, 5)
            )));

            foreach ($dayOrder as $dayOffset) {
                $candidateDate       = $weekStart->copy()->addDays($dayOffset);
                $candidateDateString = $candidateDate->toDateString();
                foreach ($startTimes as $candidateStart) {
                    $candidateEnd = $candidateStart + ($this->minutes($end) - $this->minutes($start));
                    if ($candidateEnd > 17 * 60 || ($dayOffset === 4 && $candidateStart < 13 * 60 && $candidateEnd > 11 * 60 + 35)) {
                        continue;
                    }
                    $candidateStartText = $this->time($candidateStart);
                    $candidateEndText   = $this->time($candidateEnd);
                    foreach ($rooms as $room) {
                        if ((int) $room->kapasitas < (int) $schedule->jumlah_mahasiswa
                            || $this->isOccupied($occupiedRooms, $candidateDateString, (int) $room->id_ruangan, $candidateStartText, $candidateEndText)
                            || $this->isOccupied($occupiedResources, $candidateDateString, 'dosen:' . $schedule->id_dosen, $candidateStartText, $candidateEndText)
                            || $this->isOccupied($occupiedResources, $candidateDateString, 'rombel:' . $schedule->id_rombel, $candidateStartText, $candidateEndText)) {
                            continue;
                        }

                        $replacement     = $room;
                        $replacementDate = $candidateDateString;
                        $start           = $candidateStartText;
                        $end             = $candidateEndText;
                        break 3;
                    }
                }
            }

            if (! $replacement) {
                $unresolved[] = [
                    'id_jadwal'  => (int) $schedule->id_jadwal,
                    'tanggal'    => $schedule->tanggal,
                    'id_ruangan' => (int) $schedule->id_ruangan,
                ];
                continue;
            }

            DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                'tanggal'    => $replacementDate,
                'hari'       => Carbon::parse($replacementDate)->locale('id')->translatedFormat('l'),
                'id_ruangan' => $replacement->id_ruangan,
                'updated_at' => now(),
            ]);

            $this->occupy($occupiedRooms, $replacementDate, (int) $replacement->id_ruangan, $start, $end);
            $this->occupy($occupiedResources, $replacementDate, 'dosen:' . $schedule->id_dosen, $start, $end);
            $this->occupy($occupiedResources, $replacementDate, 'rombel:' . $schedule->id_rombel, $start, $end);
            $moved[] = [
                'id_jadwal' => (int) $schedule->id_jadwal,
                'from_date' => $schedule->tanggal,
                'to_date'   => $replacementDate,
                'from_room' => (int) $schedule->id_ruangan,
                'to_room'   => (int) $replacement->id_ruangan,
            ];
        }

        file_put_contents(storage_path('app/hide-unavailable-rooms-report.json'), json_encode([
            'ruangan_disembunyikan' => $hiddenRoomIds,
            'dipindahkan'           => $moved,
            'belum_tertampung'      => $unresolved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    protected function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    protected function occupy(array &$occupied, string $date, string | int $key, string $start, string $end): void
    {
        $occupied[$date][$key][] = [$start, $end];
    }

    protected function isOccupied(array $occupied, string $date, string | int $key, string $start, string $end): bool
    {
        foreach ($occupied[$date][$key] ?? [] as [$occupiedStart, $occupiedEnd]) {
            if ($occupiedStart < $end && $occupiedEnd > $start) {
                return true;
            }
        }

        return false;
    }

    protected function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $hours * 60 + $minutes;
    }

    protected function time(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    public function down(): void
    {
        // Room status and schedule moves are intentionally not reversed.
    }
};
