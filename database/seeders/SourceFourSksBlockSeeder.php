<?php
namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Rebuilds source 4-SKS blocks before daily balancing. */
class SourceFourSksBlockSeeder extends Seeder
{
    private string $sourcePath;

    public function run(): void
    {
        $this->sourcePath = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($this->sourcePath)) {
            return;
        }

        $sourceRows = json_decode(file_get_contents($this->sourcePath), true, 512, JSON_THROW_ON_ERROR);
        $blocks     = $this->buildSourceBlocks($sourceRows);
        if ($blocks === []) {
            return;
        }

        $rooms = DB::table('ruangan')
            ->where('status', 'Aktif')
            ->whereNotNull('kapasitas')
            ->where('kapasitas', '>', 0)
            ->whereRaw('UPPER(nama_ruangan) <> ?', ['DARING'])
            ->get(['id_ruangan', 'nama_ruangan', 'kapasitas', 'catatan'])
            ->filter(fn($room) => ! $this->hiddenRoom($room))
            ->sortBy(fn($room) => [(int) $room->kapasitas, (int) $room->id_ruangan])
            ->values();

        if ($rooms->isEmpty()) {
            return;
        }

        $report = [
            'source_blocks'       => count($blocks),
            'repaired_blocks'     => 0,
            'rows_inserted'       => 0,
            'rows_repositioned'   => 0,
            'unresolved_blocks'   => [],
            'split_blocks_before' => 0,
            'missing_rows_before' => 0,
        ];

        foreach ($blocks as $block) {
            $rombel = $this->resolveRombel($block['rombel']);
            if (! $rombel) {
                $report['unresolved_blocks'][] = [
                    'reason' => 'rombel',
                    'rombel' => $block['rombel'],
                    'course' => $block['course'],
                    'week'   => $block['week'],
                ];
                continue;
            }

            $mkId = $this->resolveMk($block['course'], (int) $rombel->id_prodi);
            if (! $mkId) {
                $report['unresolved_blocks'][] = [
                    'reason' => 'mata_kuliah',
                    'rombel' => $block['rombel'],
                    'course' => $block['course'],
                    'week'   => $block['week'],
                ];
                continue;
            }

            $weekStart = Carbon::parse($block['week'])->startOfWeek(Carbon::MONDAY);
            $weekEnd   = $weekStart->copy()->addDays(4);

            $current = DB::table('jadwal as j')
                ->join('mata_kuliah as mk', 'mk.id_mk', '=', 'j.id_mk')
                ->select('j.id_jadwal', 'j.id_mk', 'j.id_dosen', 'j.id_rombel', 'j.id_ruangan',
                    'j.tanggal', 'j.jam_mulai', 'j.jam_selesai')
                ->where('j.id_rombel', $rombel->id_rombel)
                ->whereBetween('j.tanggal', [$weekStart->toDateString(), $weekEnd->toDateString()])
                ->where('mk.id_mk', $mkId)
                ->orderBy('j.tanggal')
                ->orderBy('j.jam_mulai')
                ->orderBy('j.id_jadwal')
                ->get();

            $sourceDate  = Carbon::parse($block['rows'][0]['tanggal'])->toDateString();
            $sourceSlots = collect($block['rows'])
                ->sortBy('jam_mulai')
                ->map(fn($row) => [
                    'start' => substr((string) $row['jam_mulai'], 0, 5),
                    'end'   => substr((string) $row['jam_selesai'], 0, 5),
                    'room'  => (string) $row['ruangan'],
                ])->values()->all();

            $existingByStart = $current->groupBy(fn($row) => substr((string) $row->jam_mulai, 0, 5));
            if ($current->count() < count($sourceSlots)) {
                $report['missing_rows_before'] += count($sourceSlots) - $current->count();
            }
            if ($current->pluck('tanggal')->unique()->count() > 1) {
                $report['split_blocks_before']++;
            }

            // Insert only missing source sessions.
            $missing = [];
            foreach ($sourceSlots as $slot) {
                if (! $existingByStart->has($slot['start']) || $existingByStart[$slot['start']]->isEmpty()) {
                    $missing[] = $slot;
                }
            }

            $occupiedRooms     = [];
            $occupiedResources = [];
            $blockIds          = $current->pluck('id_jadwal')->map(fn($id) => (int) $id)->all();
            foreach (DB::table('jadwal')->whereNotIn('id_jadwal', $blockIds ?: [0])->get([
                'id_jadwal', 'id_dosen', 'id_rombel', 'id_ruangan', 'tanggal', 'jam_mulai', 'jam_selesai',
            ]) as $row) {
                $this->occupy($occupiedRooms, $row->tanggal, 'room:' . $row->id_ruangan, $row->jam_mulai, $row->jam_selesai);
                $this->occupy($occupiedResources, $row->tanggal, 'rombel:' . $row->id_rombel, $row->jam_mulai, $row->jam_selesai);
                if ((int) $row->id_dosen > 0) {
                    $this->occupy($occupiedResources, $row->tanggal, 'dosen:' . $row->id_dosen, $row->jam_mulai, $row->jam_selesai);
                }
            }

            // Rebuild the block on its source date first.
            $candidateDates = [$sourceDate];
            foreach ($current->pluck('tanggal')->unique()->all() as $date) {
                if (! in_array($date, $candidateDates, true)) {
                    $candidateDates[] = $date;
                }
            }
            for ($offset = 0; $offset < 5; $offset++) {
                $candidate = $weekStart->copy()->addDays($offset)->toDateString();
                if (! in_array($candidate, $candidateDates, true)) {
                    $candidateDates[] = $candidate;
                }
            }

            $target = $this->findAtomicPlacement(
                $candidateDates,
                $sourceSlots,
                $current,
                $rombel,
                $rooms,
                $occupiedRooms,
                $occupiedResources
            );

            if (! $target) {
                $report['unresolved_blocks'][] = [
                    'reason'        => 'no_atomic_placement',
                    'rombel'        => $block['rombel'],
                    'course'        => $block['course'],
                    'week'          => $block['week'],
                    'current_rows'  => $current->count(),
                    'expected_rows' => count($sourceSlots),
                ];
                continue;
            }

            [$date, $roomId] = $target;
            $dosenId         = $current->first()?->id_dosen;

            DB::transaction(function () use (
                $current, $missing, $sourceSlots, $date, $roomId, $rombel, $mkId, $dosenId, &$report
            ) {
                $currentRows = $current->sortBy(fn($row) => Carbon::parse($row->tanggal)->timestamp . '|' . substr((string) $row->jam_mulai, 0, 5) . '|' . $row->id_jadwal)->values();
                $keepCount   = min($currentRows->count(), count($sourceSlots));

                // Match by position because earlier repairs may change start times.
                for ($index = 0; $index < $keepCount; $index++) {
                    $row  = $currentRows[$index];
                    $slot = $sourceSlots[$index];
                    if ((string) $row->tanggal !== $date || substr((string) $row->jam_mulai, 0, 5) !== $slot['start']
                        || substr((string) $row->jam_selesai, 0, 5) !== $slot['end'] || (int) $row->id_ruangan !== $roomId) {
                        DB::table('jadwal')->where('id_jadwal', $row->id_jadwal)->update([
                            'tanggal'     => $date,
                            'hari'        => ucfirst(Carbon::parse($date)->locale('id')->dayName),
                            'jam_mulai'   => $slot['start'],
                            'jam_selesai' => $slot['end'],
                            'id_ruangan'  => $roomId,
                            'updated_at'  => now(),
                        ]);
                        $report['rows_repositioned']++;
                    }
                }

                for ($index = $keepCount; $index < count($sourceSlots); $index++) {
                    $slot = $sourceSlots[$index];
                    DB::table('jadwal')->insert([
                        'id_mk'       => $mkId,
                        'id_dosen'    => $dosenId,
                        'id_rombel'   => $rombel->id_rombel,
                        'id_kelas'    => $rombel->id_rombel,
                        'id_ruangan'  => $roomId,
                        'tanggal'     => $date,
                        'hari'        => ucfirst(Carbon::parse($date)->locale('id')->dayName),
                        'jam_mulai'   => $slot['start'],
                        'jam_selesai' => $slot['end'],
                        'status'      => 'Aktif',
                        'created_at'  => now(),
                        'updated_at'  => now(),
                    ]);
                    $report['rows_inserted']++;
                }

                $report['repaired_blocks']++;
            });
        }

        file_put_contents(
            storage_path('app/source-4sks-block-report.json'),
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    private function buildSourceBlocks(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $sks = (int) ($row['sks'] ?? $this->parseSks((string) ($row['mata_kuliah'] ?? '')));
            if ($sks < 4 || empty($row['tanggal']) || empty($row['rombel']) || empty($row['mata_kuliah'])) {
                continue;
            }

            $date           = Carbon::parse($row['tanggal'])->startOfDay();
            $week           = $date->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $key            = $week . '|' . $this->normalize((string) $row['rombel']) . '|' . $this->course((string) $row['mata_kuliah']);
            $groups[$key][] = $row;
        }

        $blocks = [];
        foreach ($groups as $rowsForBlock) {
            if (count($rowsForBlock) < 2) {
                continue;
            }

            $dates = array_values(array_unique(array_map(fn($row) => Carbon::parse($row['tanggal'])->toDateString(), $rowsForBlock)));
            if (count($dates) !== 1) {
                // Treat source groups spanning multiple dates as separate sessions.
                continue;
            }

            $first    = $rowsForBlock[0];
            $blocks[] = [
                'week'   => Carbon::parse($first['tanggal'])->startOfWeek(Carbon::MONDAY)->toDateString(),
                'rombel' => (string) $first['rombel'],
                'course' => (string) $first['mata_kuliah'],
                'rows'   => array_values($rowsForBlock),
            ];
        }

        return $blocks;
    }

    private function resolveRombel(string $name): ?object
    {
        $rows   = DB::table('rombel')->get(['id_rombel', 'nama_kelas', 'id_prodi', 'semester', 'jumlah_mahasiswa']);
        $needle = $this->normalize($name);

        $exact = $rows->first(fn($row) => $this->normalize((string) $row->nama_kelas) === $needle);
        if ($exact) {
            return $exact;
        }

        // Resolve A/B suffixes only when the base rombel is unambiguous.
        $base       = preg_replace('/\s+[ab]$/i', '', $needle) ?? $needle;
        $candidates = $rows->filter(fn($row) => $this->normalize((string) $row->nama_kelas) === $base)->values();
        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    private function resolveMk(string $name, int $idProdi): ?int
    {
        $needle = $this->course($name);
        $rows   = DB::table('mata_kuliah')->get(['id_mk', 'nama_mk', 'id_prodi']);

        $sameProdi = $rows->first(fn($row) => (int) $row->id_prodi === $idProdi && $this->course((string) $row->nama_mk) === $needle);
        if ($sameProdi) {
            return (int) $sameProdi->id_mk;
        }

        $any = $rows->first(fn($row) => $this->course((string) $row->nama_mk) === $needle);
        return $any ? (int) $any->id_mk : null;
    }

    private function findAtomicPlacement(array $dates, array $slots, $current, object $rombel, $rooms, array $occupiedRooms, array $occupiedResources): ?array
    {
        $students         = (int) $rombel->jumlah_mahasiswa;
        $candidateRoomIds = $current->pluck('id_ruangan')->filter()->map(fn($id) => (int) $id)->unique()->values()->all();
        $roomOrder        = [];
        foreach ($candidateRoomIds as $id) {
            $room = $rooms->firstWhere('id_ruangan', $id);
            if ($room) {
                $roomOrder[] = $room;
            }
        }
        foreach ($rooms as $room) {
            if (! in_array((int) $room->id_ruangan, $candidateRoomIds, true)) {
                $roomOrder[] = $room;
            }
        }

        foreach ($dates as $date) {
            $carbon = Carbon::parse($date);
            foreach ($roomOrder as $room) {
                if ((int) $room->kapasitas < $students || $this->blockedForDate($room, $carbon)) {
                    continue;
                }

                $fits = true;
                foreach ($slots as $slot) {
                    $start = substr((string) $slot['start'], 0, 5);
                    $end   = substr((string) $slot['end'], 0, 5);
                    if ($carbon->dayOfWeekIso === 5 && $this->minutes($start) < 12 * 60 && $this->minutes($end) > 12 * 60) {
                        $fits = false;
                        break;
                    }
                    if ($this->minutes($end) > 17 * 60) {
                        $fits = false;
                        break;
                    }
                    if ($this->occupied($occupiedRooms, $date, 'room:' . $room->id_ruangan, $start, $end)
                        || $this->occupied($occupiedResources, $date, 'rombel:' . $rombel->id_rombel, $start, $end)
                        || $this->occupied($occupiedResources, $date, 'dosen:' . ((int) ($current->first()?->id_dosen ?: 0)), $start, $end)) {
                        $fits = false;
                        break;
                    }
                }
                if ($fits) {
                    return [$date, (int) $room->id_ruangan];
                }
            }
        }

        return null;
    }

    private function hiddenRoom(object $room): bool
    {
        $hidden = ['lab diet', 'lab mikro', 'lab itp', 'lab anfis', 'lab komp', 'lab nifas', 'lab neonatus', 'lab inc', 'b4 03', 'b4 05', 'b4 06', 'd1 01', 'b3 04', 'b4 02', 'b4 01', 'f2 01'];
        return in_array($this->normalize((string) $room->nama_ruangan), $hidden, true);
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

    private function course(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        $value = str_replace('*', '', $value);
        return $this->normalize($value);
    }

    private function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function parseSks(string $name): int
    {
        return preg_match('/\((\d+)\s*SKS\)/i', $name, $m) ? (int) $m[1] : 0;
    }

    private function minutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));
        return $hours * 60 + $minutes;
    }

    private function occupy(array &$map, string $date, string $key, string $start, string $end): void
    {
        $map[$date][$key][] = [substr($start, 0, 5), substr($end, 0, 5)];
    }

    private function occupied(array $map, string $date, string $key, string $start, string $end): bool
    {
        foreach ($map[$date][$key] ?? [] as [$occupiedStart, $occupiedEnd]) {
            if ($occupiedStart < $end && $occupiedEnd > $start) {
                return true;
            }
        }
        return false;
    }
}
