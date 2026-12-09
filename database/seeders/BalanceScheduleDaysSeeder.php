<?php
namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class BalanceScheduleDaysSeeder extends Seeder
{
    private array $days   = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat'];
    private array $hidden = ['lab diet', 'lab mikro', 'lab itp', 'lab anfis', 'lab komp', 'lab nifas', 'lab neonatus', 'lab inc', 'b4 03', 'b4 05', 'b4 06', 'd1 01', 'b3 04', 'b4 02', 'b4 01', 'f2 01'];

    public function run(): void
    {
        $allRooms = DB::table('ruangan')->get(['id_ruangan', 'nama_ruangan', 'kapasitas', 'status', 'catatan']);
        $rooms    = $allRooms->filter(fn($room) => $room->status === 'Aktif' && (int) $room->kapasitas > 0
            && strtoupper((string) $room->nama_ruangan) !== 'DARING' && ! $this->hiddenRoom($room))->values();
        if ($rooms->isEmpty()) {
            return;
        }

        $schedules = DB::table('jadwal')
            ->join('rombel', 'jadwal.id_rombel', '=', 'rombel.id_rombel')
            ->join('mata_kuliah', 'jadwal.id_mk', '=', 'mata_kuliah.id_mk')
            ->join('ruangan', 'jadwal.id_ruangan', '=', 'ruangan.id_ruangan')
            ->select('jadwal.id_jadwal', 'jadwal.id_mk', 'jadwal.id_rombel', 'jadwal.id_dosen', 'jadwal.id_ruangan', 'jadwal.tanggal', 'jadwal.jam_mulai', 'jadwal.jam_selesai', 'rombel.nama_kelas', 'rombel.jumlah_mahasiswa', 'mata_kuliah.nama_mk', 'mata_kuliah.sks', 'ruangan.kapasitas')
            ->orderBy('jadwal.tanggal')->orderBy('jadwal.jam_mulai')->orderBy('jadwal.id_jadwal')->get();

        if ($schedules->isEmpty()) {
            return;
        }

        // Use source data to keep 4-SKS blocks atomic when the master stores 2 SKS.
        $source4Sks = $this->sourceFourSksKeys();
        $groups     = $schedules->groupBy(function ($schedule) use ($source4Sks) {
            $week      = Carbon::parse($schedule->tanggal)->startOfWeek(Carbon::MONDAY)->toDateString();
            $sourceKey = $week . '|' . $this->normalize((string) $schedule->nama_kelas) . '|' . $this->course((string) $schedule->nama_mk);
            $isBlock   = (int) $schedule->sks >= 4 || isset($source4Sks[$sourceKey]);
            $block     = $isBlock ? 'block' : 'single:' . $schedule->id_jadwal;
            return $week . '|' . $schedule->id_rombel . '|' . $schedule->id_mk . '|' . $block;
        });

        $occupiedRooms     = [];
        $occupiedResources = [];
        $loads             = [];
        foreach ($schedules as $schedule) {
            $this->occupy($occupiedRooms, $schedule->tanggal, (int) $schedule->id_ruangan, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($occupiedResources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($occupiedResources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai);
            $loads[$this->weekKey($schedule->tanggal)][$this->dayIndex($schedule->tanggal)] = ($loads[$this->weekKey($schedule->tanggal)][$this->dayIndex($schedule->tanggal)] ?? 0) + 1;
        }

        $moved = [];
        foreach ($groups as $group) {
            $source    = $group->first();
            $week      = $this->weekKey($source->tanggal);
            $sourceDay = $this->dayIndex($source->tanggal);
            if ($sourceDay >= 3 || ! isset($loads[$week])) {
                continue;
            }

            $targetDay = $this->targetDay($loads[$week]);
            $groupSize = $group->count();
            if ($targetDay === null || $loads[$week][$sourceDay] <= $loads[$week][$targetDay] + $groupSize) {
                continue;
            }

            $this->releaseGroup($group, $occupiedRooms, $occupiedResources);
            $targetDate = Carbon::parse($week)->addDays($targetDay)->toDateString();
            $roomId     = $this->findRoom($group, $targetDate, $rooms, $occupiedRooms, $occupiedResources);
            if ($roomId === null) {
                $this->restoreGroup($group, $occupiedRooms, $occupiedResources);
                continue;
            }

            foreach ($group as $schedule) {
                DB::table('jadwal')->where('id_jadwal', $schedule->id_jadwal)->update([
                    'tanggal'    => $targetDate,
                    'hari'       => $this->days[$targetDay],
                    'id_ruangan' => $roomId,
                    'updated_at' => now(),
                ]);
                $this->occupy($occupiedRooms, $targetDate, $roomId, $schedule->jam_mulai, $schedule->jam_selesai);
                $this->occupy($occupiedResources, $targetDate, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai);
                $this->occupy($occupiedResources, $targetDate, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai);
                $moved[] = ['id_jadwal' => (int) $schedule->id_jadwal, 'from' => $schedule->tanggal, 'to' => $targetDate, 'room' => $roomId];
            }
            $loads[$week][$sourceDay] -= $groupSize;
            $loads[$week][$targetDay]  = ($loads[$week][$targetDay] ?? 0) + $groupSize;
        }

        file_put_contents(storage_path('app/balance-schedule-days-report.json'), json_encode([
            'mulai_minggu' => 1, 'dipindahkan' => $moved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function targetDay(array $loads): ?int
    {
        foreach ([4, 3, 2, 1, 0] as $day) {
            if (($loads[$day] ?? 0) === min($loads)) {
                return $day;
            }

        }
        return null;
    }

    private function findRoom(object $group, string $date, object $rooms, array $occupiedRooms, array $occupiedResources): ?int
    {
        foreach ($rooms->sortBy('kapasitas') as $room) {
            $fits = true;
            foreach ($group as $schedule) {
                if ((int) $room->kapasitas < (int) $schedule->jumlah_mahasiswa
                    || $this->blockedForDate($room, Carbon::parse($date))
                    || $this->occupied($occupiedRooms, $date, (int) $room->id_ruangan, $schedule->jam_mulai, $schedule->jam_selesai)
                    || $this->occupied($occupiedResources, $date, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai)
                    || $this->occupied($occupiedResources, $date, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai)) {
                    $fits = false;
                    break;
                }
                if (Carbon::parse($date)->dayOfWeekIso === 5 && $this->minutes($schedule->jam_mulai) < 695 && $this->minutes($schedule->jam_selesai) > 695) {
                    $fits = false;
                }

            }
            if ($fits) {
                return (int) $room->id_ruangan;
            }

        }
        return null;
    }

    private function releaseGroup(object $group, array &$rooms, array &$resources): void
    {
        foreach ($group as $schedule) {
            $this->remove($rooms, $schedule->tanggal, (int) $schedule->id_ruangan, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->remove($resources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->remove($resources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai);
        }
    }

    private function restoreGroup(object $group, array &$rooms, array &$resources): void
    {
        foreach ($group as $schedule) {
            $this->occupy($rooms, $schedule->tanggal, (int) $schedule->id_ruangan, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($resources, $schedule->tanggal, 'dosen:' . $schedule->id_dosen, $schedule->jam_mulai, $schedule->jam_selesai);
            $this->occupy($resources, $schedule->tanggal, 'rombel:' . $schedule->id_rombel, $schedule->jam_mulai, $schedule->jam_selesai);
        }
    }

    private function remove(array &$occupied, string $date, string | int $resource, string $start, string $end): void
    {
        $occupied[$date][$resource] = array_values(array_filter($occupied[$date][$resource] ?? [], fn($item) => $item !== [$start, $end]));
    }

    private function sourceFourSksKeys(): array
    {
        $path = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($path)) {
            return [];
        }

        $groups = [];
        foreach (json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) as $row) {
            $sks = (int) ($row['sks'] ?? 0);
            if ($sks < 4 || empty($row['tanggal']) || empty($row['rombel']) || empty($row['mata_kuliah'])) {
                continue;
            }
            $date           = Carbon::parse($row['tanggal']);
            $week           = $date->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $key            = $week . '|' . $this->normalize((string) $row['rombel']) . '|' . $this->course((string) $row['mata_kuliah']);
            $groups[$key][] = Carbon::parse($row['tanggal'])->toDateString();
        }

        $keys = [];
        foreach ($groups as $key => $dates) {
            if (count($dates) >= 2 && count(array_unique($dates)) === 1) {
                $keys[$key] = true;
            }
        }
        return $keys;
    }

    private function course(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        $value = str_replace('*', '', $value);
        return $this->normalize($value);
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

    private function weekKey(string $date): string
    {
        return Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    private function dayIndex(string $date): int
    {
        return Carbon::parse($date)->dayOfWeekIso - 1;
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
