<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private array $hiddenNames = [
        'lab diet', 'lab mikro', 'lab itp', 'lab anfis', 'lab komp',
        'lab nifas', 'lab neonatus', 'lab inc', 'b4 03', 'b4 05', 'b4 06',
        'd1 01', 'b3 04', 'b4 02', 'b4 01', 'f2 01',
    ];

    public function up(): void
    {
        $rooms = DB::table('ruangan')->get(['id_ruangan', 'kode_ruangan', 'nama_ruangan', 'kapasitas', 'status'])
            ->filter(fn($room) => $room->status === 'Aktif'
                && (int) $room->kapasitas > 0
                && strtoupper((string) $room->kode_ruangan) !== 'DARING'
                && ! $this->isHiddenRoom($room))
            ->sortBy(fn($room) => [(int) $room->kapasitas, (int) $room->id_ruangan])
            ->values();

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->select(
                'jadwal.id_jadwal', 'jadwal.id_ruangan', 'jadwal.id_dosen', 'jadwal.id_rombel',
                'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai',
                'rombel.jumlah_mahasiswa', 'ruangan.kapasitas'
            )
            ->orderByDesc('rombel.jumlah_mahasiswa')
            ->orderBy('jadwal.tanggal')
            ->orderBy('jadwal.jam_mulai')
            ->orderBy('jadwal.id_jadwal')
            ->get();

        $occupiedRooms     = [];
        $occupiedResources = [];
        $invalid           = [];
        $minDate           = null;
        $maxDate           = null;

        foreach ($schedules as $schedule) {
            $start   = substr((string) $schedule->jam_mulai, 0, 5);
            $end     = substr((string) $schedule->jam_selesai, 0, 5);
            $date    = Carbon::parse($schedule->tanggal);
            $minDate = $minDate ? min($minDate, $date) : $date;
            $maxDate = $maxDate ? max($maxDate, $date) : $date;

            if ((int) $schedule->kapasitas < (int) $schedule->jumlah_mahasiswa
                || (int) $schedule->kapasitas <= 0
                || $this->isHiddenRoomId((int) $schedule->id_ruangan)) {
                $invalid[] = [$schedule, $start, $end];
                continue;
            }

            $this->occupy($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, $start, $end);
            $this->occupy($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $start, $end);
            $this->occupy($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $start, $end);
        }

        if (! $minDate || ! $maxDate || $rooms->isEmpty()) {
            return;
        }

        $minDate    = $minDate->copy()->startOfWeek(Carbon::MONDAY);
        $maxDate    = $maxDate->copy()->endOfWeek(Carbon::FRIDAY);
        $moved      = [];
        $unresolved = [];

        foreach ($invalid as [$schedule, $originalStart, $originalEnd]) {
            $duration = Carbon::createFromFormat('H:i', $originalStart)
                ->diffInMinutes(Carbon::createFromFormat('H:i', $originalEnd));
            $target = $this->findTarget($schedule, $originalStart, $duration, $rooms, $occupiedRooms, $occupiedResources, $minDate, $maxDate);

            if (! $target) {
                $unresolved[] = (int) $schedule->id_jadwal;
                continue;
            }

            [$date, $start, $end, $roomId] = $target;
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
            $moved[] = ['id_jadwal' => (int) $schedule->id_jadwal, 'to_date' => $date, 'to_room' => $roomId, 'to_time' => $start];
        }

        file_put_contents(storage_path('app/final-capacity-repair-report.json'), json_encode([
            'total_awal' => count($invalid), 'dipindahkan' => $moved, 'belum_terselesaikan' => $unresolved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function findTarget(object $schedule, string $originalStart, int $duration, object $rooms, array $occupiedRooms, array $occupiedResources, Carbon $minDate, Carbon $maxDate): ?array
    {
        $dates = [];
        for ($date = $minDate->copy(); $date->lte($maxDate); $date->addDay()) {
            if ($date->isWeekday()) {
                $dates[] = $date->copy();
            }

        }
        $sourceDate = Carbon::parse($schedule->tanggal);
        usort($dates, fn($left, $right) => [abs($left->diffInDays($sourceDate, false)), $left->dayOfWeekIso]
            <=> [abs($right->diffInDays($sourceDate, false)), $right->dayOfWeekIso]);

        $slots = [];
        for ($minutes = 8 * 60; $minutes <= 15 * 60 + 20; $minutes += 5) {
            $slots[] = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
        }
        usort($slots, fn($left, $right) => [abs($this->minutes($left) - $this->minutes($originalStart)), $left]
            <=> [abs($this->minutes($right) - $this->minutes($originalStart)), $right]);

        foreach ($dates as $date) {
            foreach ($slots as $start) {
                $end = Carbon::createFromFormat('H:i', $start)->addMinutes($duration)->format('H:i');
                if ($end > '17:00' || ($date->dayOfWeekIso === 5 && $this->minutes($start) < 695 && $this->minutes($end) > 695)) {
                    continue;
                }

                $dateKey = $date->toDateString();
                foreach ($rooms as $room) {
                    if ((int) $room->kapasitas < (int) $schedule->jumlah_mahasiswa
                        || $this->isOccupied($occupiedRooms, $dateKey, (int) $room->id_ruangan, $start, $end)
                        || $this->isOccupied($occupiedResources, $dateKey, 'dosen:' . $schedule->id_dosen, $start, $end)
                        || $this->isOccupied($occupiedResources, $dateKey, 'rombel:' . $schedule->id_rombel, $start, $end)) {
                        continue;
                    }

                    return [$dateKey, $start, $end, (int) $room->id_ruangan];
                }
            }
        }
        return null;
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function isHiddenRoom(object $room): bool
    {
        return in_array($this->normalize((string) $room->kode_ruangan), $this->hiddenNames, true)
        || in_array($this->normalize((string) $room->nama_ruangan), $this->hiddenNames, true);
    }

    private function isHiddenRoomId(int $roomId): bool
    {
        $room = DB::table('ruangan')->where('id_ruangan', $roomId)->first(['kode_ruangan', 'nama_ruangan']);
        return $room && $this->isHiddenRoom($room);
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $hours * 60 + $minutes;
    }

    private function occupy(array &$occupied, string $date, string | int $resource, string $start, string $end): void
    {
        $occupied[$date][$resource][] = [$start, $end];
    }

    private function isOccupied(array $occupied, string $date, string | int $resource, string $start, string $end): bool
    {
        foreach ($occupied[$date][$resource] ?? [] as [$existingStart, $existingEnd]) {
            if ($start < $existingEnd && $end > $existingStart) {
                return true;
            }

        }
        return false;
    }

    public function down(): void
    {
        // Capacity repairs are not reversed automatically.
    }
};
