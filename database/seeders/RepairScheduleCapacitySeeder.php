<?php
namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RepairScheduleCapacitySeeder extends Seeder
{
    private array $hidden = ['lab diet', 'lab mikro', 'lab itp', 'lab anfis', 'lab komp', 'lab nifas', 'lab neonatus', 'lab inc', 'b4 03', 'b4 05', 'b4 06', 'd1 01', 'b3 04', 'b4 02', 'b4 01', 'f2 01'];

    public function run(): void
    {
        $allRooms  = DB::table('ruangan')->get(['id_ruangan', 'nama_ruangan', 'kapasitas', 'status', 'catatan']);
        $hiddenIds = $allRooms->filter(fn($room) => $this->hiddenRoom($room))->pluck('id_ruangan')->map(fn($id) => (int) $id)->all();
        $rooms     = $allRooms->filter(fn($room) => $room->status === 'Aktif'
            && (int) $room->kapasitas > 0
            && strtoupper((string) $room->nama_ruangan) !== 'DARING'
            && ! in_array((int) $room->id_ruangan, $hiddenIds, true))
            ->sortBy(fn($room) => [(int) $room->kapasitas, (int) $room->id_ruangan])->values();

        $fourSksBlocks = $this->loadSourceFourSksBlocks();

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->select('jadwal.id_jadwal', 'jadwal.id_ruangan', 'jadwal.id_dosen', 'jadwal.id_rombel', 'jadwal.id_mk', 'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai', 'rombel.nama_kelas', 'rombel.jumlah_mahasiswa', 'mata_kuliah.nama_mk', 'mata_kuliah.sks', 'ruangan.kapasitas')
            ->orderByDesc('rombel.jumlah_mahasiswa')->orderBy('jadwal.tanggal')->orderBy('jadwal.jam_mulai')->get();

        $occupiedRooms     = [];
        $occupiedResources = [];
        $invalid           = [];
        $minDate           = null;
        $maxDate           = null;
        foreach ($schedules as $schedule) {
            $start     = substr((string) $schedule->jam_mulai, 0, 5);
            $end       = substr((string) $schedule->jam_selesai, 0, 5);
            $date      = Carbon::parse($schedule->tanggal);
            $minDate   = $minDate ? min($minDate, $date) : $date;
            $maxDate   = $maxDate ? max($maxDate, $date) : $date;
            $room      = $allRooms->firstWhere('id_ruangan', (int) $schedule->id_ruangan);
            $isInvalid = (int) $schedule->kapasitas <= 0
            || (int) $schedule->kapasitas < (int) $schedule->jumlah_mahasiswa
            || in_array((int) $schedule->id_ruangan, $hiddenIds, true)
                || ($room && $this->blockedForDate($room, $date));

            if ($isInvalid) {
                $invalid[] = [$schedule, $start, $end];
                continue;
            }
            $this->occupy($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, $start, $end);
            $this->occupy($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $start, $end);
            $this->occupy($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $start, $end);
        }

        $moved      = [];
        $unresolved = [];
        if ($minDate && $maxDate && $rooms->isNotEmpty()) {
            $minDate = $minDate->copy()->startOfWeek(Carbon::MONDAY);
            $maxDate = $maxDate->copy()->endOfWeek(Carbon::FRIDAY);

            $groups = collect($invalid)->groupBy(function (array $item) use ($fourSksBlocks) {
                [$schedule] = $item;
                $week       = Carbon::parse($schedule->tanggal)->startOfWeek(Carbon::MONDAY)->toDateString();
                $sourceKey  = $this->scheduleSourceKey($schedule->tanggal, $schedule->nama_kelas, $schedule->nama_mk);
                $block      = isset($fourSksBlocks[$sourceKey]) ? 'block' : 'single:' . $schedule->id_jadwal;
                return $week . '|' . $schedule->id_rombel . '|' . $schedule->id_mk . '|' . $block;
            });

            foreach ($groups as $group) {
                $first          = $group->first()[0];
                $groupItems     = $group->map(fn(array $item) => $item[0]);
                $isFourSksBlock = $groupItems->count() > 1 && (int) ($first->sks ?? 0) >= 4;

                if ($isFourSksBlock) {
                    $this->releaseGroup($groupItems, $occupiedRooms, $occupiedResources);
                    $target = $this->target4SksBlock($groupItems, $rooms, $occupiedRooms, $occupiedResources, $minDate, $maxDate);
                    if (! $target) {
                        $this->restoreGroup($groupItems, $occupiedRooms, $occupiedResources);
                        $unresolved = array_merge($unresolved, $groupItems->pluck('id_jadwal')->map(fn($id) => (int) $id)->all());
                        continue;
                    }

                    [$date, $roomId, $slotPlan] = $target;
                    foreach ($groupItems->sortBy('jam_mulai')->values() as $index => $schedule) {
                        $slot = $slotPlan[$index] ?? $slotPlan[count($slotPlan) - 1];
                        $end  = Carbon::createFromFormat('H:i', $slot)->addMinutes(100)->format('H:i');

                        DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                            'tanggal'     => $date,
                            'hari'        => Carbon::parse($date)->locale('id')->dayName,
                            'jam_mulai'   => $slot,
                            'jam_selesai' => $end,
                            'id_ruangan'  => $roomId,
                            'updated_at'  => now(),
                        ]);

                        $this->occupy($occupiedRooms, $date, $roomId, $slot, $end);
                        $this->occupy($occupiedResources, $date, 'dosen:' . $schedule->id_dosen, $slot, $end);
                        $this->occupy($occupiedResources, $date, 'rombel:' . $schedule->id_rombel, $slot, $end);
                        $moved[] = ['id_jadwal' => (int) $schedule->id_jadwal, 'to_date' => $date, 'to_room' => $roomId, 'to_time' => $slot];
                    }
                    continue;
                }

                [$schedule, $originalStart, $originalEnd] = $group->first();
                $duration                                 = Carbon::createFromFormat('H:i', $originalStart)->diffInMinutes(Carbon::createFromFormat('H:i', $originalEnd));
                $target                                   = $this->target($schedule, $originalStart, $duration, $rooms, $occupiedRooms, $occupiedResources, $minDate, $maxDate);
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
        }

        file_put_contents(storage_path('app/seed-capacity-repair-report.json'), json_encode([
            'total_awal' => count($invalid), 'dipindahkan' => $moved, 'belum_terselesaikan' => $unresolved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function rombelKey(string $value): string
    {
        $key = $this->normalize($value);
        return match ($key) {
            'd3 tlm sem 1 a', 'd3 tlm sem 1 b' => 'd3 tlm sem 1',
            default => $key,
        };
    }

    private function loadSourceFourSksBlocks(): array
    {
        $path = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($path)) {
            return [];
        }

        $groups = [];
        foreach (json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) as $row) {
            if ((int) ($row['sks'] ?? 0) < 4
                || empty($row['tanggal'])
                || empty($row['rombel'])
                || empty($row['mata_kuliah'])) {
                continue;
            }
            $week           = Carbon::parse($row['tanggal'])->startOfWeek(Carbon::MONDAY)->toDateString();
            $key            = $week . '|' . $this->rombelKey((string) $row['rombel']) . '|' . $this->course((string) $row['mata_kuliah']);
            $groups[$key][] = $row;
        }
        return array_fill_keys(array_keys(array_filter($groups, fn(array $rows) => count($rows) >= 2)), true);
    }

    private function scheduleSourceKey(string $date, string $rombel, string $course): string
    {
        $week = Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString();
        return $week . '|' . $this->rombelKey($rombel) . '|' . $this->course($course);
    }

    private function course(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        return $this->normalize(str_replace('*', '', $value));
    }

    private function target(object $schedule, string $originalStart, int $duration, object $rooms, array $occupiedRooms, array $occupiedResources, Carbon $minDate, Carbon $maxDate): ?array
    {
        $dates = [];
        for ($date = $minDate->copy(); $date->lte($maxDate); $date->addDay()) {
            if ($date->isWeekday()) {
                $dates[] = $date->copy();
            }
        }

        $sourceDate = Carbon::parse($schedule->tanggal);
        usort($dates, fn($left, $right) => [abs($left->diffInDays($sourceDate, false)), $left->dayOfWeekIso] <=> [abs($right->diffInDays($sourceDate, false)), $right->dayOfWeekIso]);
        $slots = [$originalStart];
        for ($minutes = 8 * 60; $minutes <= 15 * 60 + 20; $minutes += 5) {
            $slot = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            if ($slot !== $originalStart) {
                $slots[] = $slot;
            }

        }
        foreach ($dates as $date) {
            foreach ($slots as $start) {
                $end = Carbon::createFromFormat('H:i', $start)->addMinutes($duration)->format('H:i');
                if ($end > '17:00' || ($date->dayOfWeekIso === 5 && $this->minutes($start) < 695 && $this->minutes($end) > 695)) {
                    continue;
                }

                $dateKey = $date->toDateString();
                foreach ($rooms as $room) {
                    if ((int) $room->kapasitas < (int) $schedule->jumlah_mahasiswa
                        || $this->blockedForDate($room, $date)
                        || $this->occupied($occupiedRooms, $dateKey, (int) $room->id_ruangan, $start, $end)
                        || $this->occupied($occupiedResources, $dateKey, 'dosen:' . $schedule->id_dosen, $start, $end)
                        || $this->occupied($occupiedResources, $dateKey, 'rombel:' . $schedule->id_rombel, $start, $end)) {
                        continue;
                    }

                    return [$dateKey, $start, $end, (int) $room->id_ruangan];
                }
            }
        }
        return null;
    }

    private function target4SksBlock(object $group, object $rooms, array $occupiedRooms, array $occupiedResources, Carbon $minDate, Carbon $maxDate): ?array
    {
        $sourceDate = Carbon::parse($group->first()->tanggal)->startOfDay();
        $dates      = [];
        for ($date = $minDate->copy(); $date->lte($maxDate); $date->addDay()) {
            if ($date->isWeekday()) {
                $dates[] = $date->copy();
            }
        }

        $sourceDate = Carbon::parse($group->first()->tanggal);
        usort($dates, fn($left, $right) => [abs($left->diffInDays($sourceDate, false)), $left->dayOfWeekIso] <=> [abs($right->diffInDays($sourceDate, false)), $right->dayOfWeekIso]);

        $candidateSlots = [
            ['08:00', '09:55'],
            ['09:55', '13:00'],
            ['13:00', '14:55'],
        ];

        foreach ($dates as $date) {
            foreach ($candidateSlots as $slotPair) {
                $groupItems = $group->sortBy('jam_mulai')->values();
                $fits       = true;
                foreach ($rooms as $room) {
                    $fits = true;
                    foreach ($groupItems as $index => $schedule) {
                        $slot = $slotPair[$index] ?? $slotPair[count($slotPair) - 1];
                        $end  = Carbon::createFromFormat('H:i', $slot)->addMinutes(100)->format('H:i');
                        if ((int) $room->kapasitas < (int) $schedule->jumlah_mahasiswa
                            || $this->blockedForDate($room, $date)
                            || $this->occupied($occupiedRooms, $date->toDateString(), (int) $room->id_ruangan, $slot, $end)
                            || $this->occupied($occupiedResources, $date->toDateString(), 'dosen:' . $schedule->id_dosen, $slot, $end)
                            || $this->occupied($occupiedResources, $date->toDateString(), 'rombel:' . $schedule->id_rombel, $slot, $end)) {
                            $fits = false;
                            break;
                        }
                    }

                    if ($fits) {
                        return [$date->toDateString(), (int) $room->id_ruangan, $slotPair];
                    }
                }
            }
        }

        return null;
    }

    private function releaseGroup(object $group, array &$occupiedRooms, array &$occupiedResources): void
    {
        foreach ($group as $schedule) {
            $this->remove($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, substr((string) $schedule->jam_mulai, 0, 5), substr((string) $schedule->jam_selesai, 0, 5));
            $this->remove($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, substr((string) $schedule->jam_mulai, 0, 5), substr((string) $schedule->jam_selesai, 0, 5));
            $this->remove($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, substr((string) $schedule->jam_mulai, 0, 5), substr((string) $schedule->jam_selesai, 0, 5));
        }
    }

    private function restoreGroup(object $group, array &$occupiedRooms, array &$occupiedResources): void
    {
        foreach ($group as $schedule) {
            $this->occupy($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, substr((string) $schedule->jam_mulai, 0, 5), substr((string) $schedule->jam_selesai, 0, 5));
            $this->occupy($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, substr((string) $schedule->jam_mulai, 0, 5), substr((string) $schedule->jam_selesai, 0, 5));
            $this->occupy($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, substr((string) $schedule->jam_mulai, 0, 5), substr((string) $schedule->jam_selesai, 0, 5));
        }
    }

    private function remove(array &$occupied, string $date, string | int $resource, string $start, string $end): void
    {
        $occupied[$date][$resource] = array_values(array_filter($occupied[$date][$resource] ?? [], fn($item) => $item !== [$start, $end]));
    }

    private function hiddenRoom(object $room): bool
    {
        return in_array($this->normalize((string) $room->nama_ruangan), $this->hidden, true);
    }

    private function blockedForDate(object $room, Carbon $date): bool
    {
        $note = mb_strtolower(trim((string) ($room->catatan ?? '')), 'UTF-8');
        if ($note === '' || ! str_contains($note, 'dipakai blok')) {
            return false;
        }

        preg_match_all('/\d+/', $note, $matches);
        $weeks = array_map('intval', $matches[0] ?? []);
        if (! $weeks) {
            return false;
        }

        $week = 9 + Carbon::parse('2026-09-14')->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY), false);
        return $week >= min($weeks) && $week <= max($weeks);
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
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

    private function occupied(array $occupied, string $date, string | int $resource, string $start, string $end): bool
    {
        foreach ($occupied[$date][$resource] ?? [] as [$existingStart, $existingEnd]) {
            if ($start < $existingEnd && $end > $existingStart) {
                return true;
            }
        }

        return false;
    }
}
