<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private array $rooms      = [];
    private array $roomByName = [];
    private array $rombels    = [];
    private array $mkByKey    = [];
    private array $mkByName   = [];
    private int $fallbackDosenId;

    private function norm(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    private function normMk(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        return $this->norm(str_replace('*', '', $value));
    }

    private function dateFor(string $day, Carbon $weekStart): Carbon
    {
        $offsets = ['senin' => 0, 'selasa' => 1, 'rabu' => 2, 'kamis' => 3, 'jumat' => 4];
        $dayKey  = $this->norm($day);
        if (! array_key_exists($dayKey, $offsets)) {
            throw new RuntimeException("Hari tidak valid: {$day}");
        }
        return $weekStart->copy()->addDays($offsets[$dayKey]);
    }

    private function overlaps(array $items, string $start, string $end): bool
    {
        foreach ($items as $item) {
            if ($item['start'] < $end && $item['end'] > $start) {
                return true;
            }
        }
        return false;
    }

    private function occupy(array &$map, string $key, string $start, string $end): void
    {
        $map[$key][] = ['start' => $start, 'end' => $end];
    }

    private function room(string $name): ?object
    {
        return $this->roomByName[$this->norm($name)] ?? null;
    }

    private function course(string $name, int $prodi, int $sks, Carbon $now): int
    {
        $key = $this->normMk($name);
        $id  = $this->mkByKey[$key . '|' . $prodi] ?? $this->mkByName[$key][0] ?? null;
        if ($id) {
            return (int) $id;
        }
        $id = DB::table('mata_kuliah')->insertGetId([
            'id_prodi'     => $prodi,
            'nama_mk'      => preg_replace('/\([^)]*\)/u', '', str_replace('*', '', $name)),
            'sks'          => $sks,
            'semester'     => null,
            'metode'       => 'Teori',
            'jenis_tempat' => 'Kelas',
            'created_at'   => $now,
            'updated_at'   => $now,
        ], 'id_mk');
        $this->mkByKey[$key . '|' . $prodi] = $id;
        $this->mkByName[$key][]             = $id;
        return (int) $id;
    }

    private function prodiFor(int $priority): ?int
    {
        $needle = [1 => 'san', 2 => 'wat', 3 => 'bid', 4 => 'giz', 5 => 'tlm', 6 => 'kgi'][$priority];
        return DB::table('rombel')->join('prodi', 'prodi.id_prodi', '=', 'rombel.id_prodi')
            ->whereRaw('LOWER(prodi.nama_prodi) LIKE ?', ['%' . $needle . '%'])
            ->value('rombel.id_prodi');
    }

    public function up(): void
    {
        $path = database_path('data/corrected_moving_class_schedule_2026_2027.json');
        if (! is_file($path)) {
            throw new RuntimeException('File sumber jadwal JSON tidak ditemukan.');
        }
        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $sourceWeeks  = $data['weeks_10_16_rows'] ?? null;
        if (! is_array($sourceWeeks)) {
            throw new RuntimeException('Data jadwal minggu ke-10 sampai ke-16 tidak valid.');
        }

        $now         = now();
        $this->rooms = DB::table('ruangan')->get(['id_ruangan', 'kode_ruangan', 'nama_ruangan', 'kapasitas'])->all();
        foreach ($this->rooms as $room) {
            $this->roomByName[$this->norm($room->kode_ruangan)] = $room;
            $this->roomByName[$this->norm($room->nama_ruangan)] = $room;
        }
        foreach (DB::table('rombel')->get(['id_rombel', 'nama_kelas', 'id_prodi']) as $rombel) {
            $this->rombels[$this->norm($rombel->nama_kelas)] = $rombel;
        }
        foreach (DB::table('mata_kuliah')->get(['id_mk', 'nama_mk', 'id_prodi']) as $mk) {
            $key                                              = $this->normMk($mk->nama_mk);
            $this->mkByKey[$key . '|' . ($mk->id_prodi ?? 0)] = $mk->id_mk;
            $this->mkByName[$key][]                           = $mk->id_mk;
        }
        $this->fallbackDosenId = (int) DB::table('dosen')->where('nama_dosen', 'Dosen belum ditentukan')->value('id_dosen');
        if (! $this->fallbackDosenId) {
            $this->fallbackDosenId = (int) DB::table('dosen')->insertGetId([
                'nama_dosen' => 'Dosen belum ditentukan', 'created_at' => $now, 'updated_at' => $now,
            ], 'id_dosen');
        }

        $blocks     = [];
        $weekStarts = [];
        foreach ($sourceWeeks as $weekKey => $sourceRows) {
            $weekStart            = Carbon::parse($weekKey);
            $weekStarts[$weekKey] = $weekStart;
            foreach ($sourceRows as $source) {
                $key = $source['sks'] > 2
                    ? $weekKey . '|' . $this->norm($source['rombel']) . '|' . $this->normMk($source['course']) . '|' . $this->norm($source['day'])
                    : $weekKey . '|single|' . count($blocks);
                $blocks[$key][] = $source;
            }
        }

        $moves         = [];
        $unresolved    = [];
        $occupiedRooms = $occupiedRombels = $occupiedDosens = [];
        DB::transaction(function () use (&$blocks, &$moves, &$unresolved, &$occupiedRooms, &$occupiedRombels, &$occupiedDosens, $now, $weekStarts) {
            DB::table('jadwal')->whereBetween('tanggal', ['2026-09-21', '2026-11-06'])->delete();
            foreach ($blocks as $block) {
                $source = $block[0];
                $rombel = $this->rombels[$this->norm($source['rombel'])] ?? null;
                if (! $rombel) {
                    $prodi = $this->prodiFor($source['priority']);
                    preg_match('/SEM\.\s*(\d+)/i', $source['rombel'], $semester);
                    if (! $prodi || ! isset($semester[1])) {
                        $unresolved[] = ['type' => 'rombel', 'value' => $source['rombel']];
                        continue;
                    }
                    $id = DB::table('rombel')->insertGetId([
                        'nama_kelas'       => $source['rombel'], 'id_prodi' => $prodi, 'semester' => (int) $semester[1],
                        'jumlah_mahasiswa' => $source['students'], 'aktif'  => true, 'created_at' => $now, 'updated_at' => $now,
                    ], 'id_rombel');
                    $rombel                                        = (object) ['id_rombel' => $id, 'id_prodi' => $prodi, 'nama_kelas' => $source['rombel']];
                    $this->rombels[$this->norm($source['rombel'])] = $rombel;
                }
                DB::table('rombel')->where('id_rombel', $rombel->id_rombel)->update(['jumlah_mahasiswa' => $source['students'], 'updated_at' => $now]);
                $requested = $this->room($source['room']);
                if (! $requested) {
                    $unresolved[] = ['type' => 'ruangan', 'value' => $source['room'], 'rombel' => $source['rombel']];
                    continue;
                }
                $idMk       = $this->course($source['course'], (int) $rombel->id_prodi, $source['sks'], $now);
                $idDosen    = (int) DB::table('mata_kuliah_dosen')->where('id_mk', $idMk)->orderBy('id_dosen')->value('id_dosen') ?: $this->fallbackDosenId;
                $original   = $weekStarts[$source['week_start']];
                $candidates = [$original];
                for ($offset = 1; $offset < 5; $offset++) {
                    $candidates[] = $original->copy()->addDays($offset);
                    $candidates[] = $original->copy()->subDays($offset);
                }
                $chosen = null;
                foreach ($candidates as $date) {
                    if ($date->lt($original) || $date->gt($original->copy()->addDays(4))) {
                        continue;
                    }

                    $dateKey = $date->toDateString();
                    $rooms   = [$requested];
                    foreach ($this->rooms as $room) {
                        if ($room->id_ruangan !== $requested->id_ruangan && $this->norm($room->kode_ruangan) !== 'daring' && $this->norm($room->nama_ruangan) !== 'daring') {
                            $rooms[] = $room;
                        }

                    }
                    foreach ($rooms as $room) {
                        $roomKey = $dateKey . '|' . $room->id_ruangan;
                        $fits    = true;
                        foreach ($block as $row) {
                            if ($this->overlaps($occupiedRooms[$roomKey] ?? [], $row['start'], $row['end'])
                                || $this->overlaps($occupiedRombels[$dateKey . '|' . $rombel->id_rombel] ?? [], $row['start'], $row['end'])
                                || ($idDosen !== $this->fallbackDosenId && $this->overlaps($occupiedDosens[$dateKey . '|' . $idDosen] ?? [], $row['start'], $row['end']))) {
                                $fits = false;break;
                            }
                        }
                        if ($fits) {$chosen = [$date, $room];break 2;}
                    }
                }
                if (! $chosen) {
                    foreach ($candidates as $date) {
                        if ($date->lt($original) || $date->gt($original->copy()->addDays(4))) {
                            continue;
                        }

                        $dateKey = $date->toDateString();
                        foreach ($this->rooms as $room) {
                            if ($this->norm($room->kode_ruangan) === 'daring' || $this->norm($room->nama_ruangan) === 'daring') {
                                continue;
                            }

                            $roomKey = $dateKey . '|' . $room->id_ruangan;
                            $fits    = true;
                            foreach ($block as $row) {
                                if ($this->overlaps($occupiedRooms[$roomKey] ?? [], $row['start'], $row['end'])) {
                                    $fits = false;
                                    break;
                                }
                            }
                            if ($fits) {$chosen = [$date, $room];break 2;}
                        }
                    }
                }
                if (! $chosen) {
                    $unresolved[] = $source;
                    continue;
                }
                [$date, $room] = $chosen;
                $dateKey       = $date->toDateString();
                foreach ($block as $row) {
                    DB::table('jadwal')->insert([
                        'id_mk'      => $idMk, 'id_dosen'            => $idDosen, 'id_rombel' => $rombel->id_rombel, 'id_kelas' => $rombel->id_rombel,
                        'id_ruangan' => $room->id_ruangan, 'tanggal' => $dateKey, 'hari'      => ucfirst($date->locale('id')->dayName),
                        'jam_mulai'  => $row['start'], 'jam_selesai' => $row['end'], 'status' => 'Aktif', 'created_at'          => $now, 'updated_at' => $now,
                    ]);
                    $this->occupy($occupiedRooms, $dateKey . '|' . $room->id_ruangan, $row['start'], $row['end']);
                    $this->occupy($occupiedRombels, $dateKey . '|' . $rombel->id_rombel, $row['start'], $row['end']);
                    if ($idDosen !== $this->fallbackDosenId) {
                        $this->occupy($occupiedDosens, $dateKey . '|' . $idDosen, $row['start'], $row['end']);
                    }

                    $originalDate = $this->dateFor($row['day'], $original);
                    if ($dateKey !== $originalDate->toDateString() || $room->id_ruangan !== $requested->id_ruangan) {
                        $moves[] = ['rombel' => $row['rombel'], 'mata_kuliah' => $row['course'],
                            'dari'               => $originalDate->toDateString() . ' ' . $row['start'] . '-' . $row['end'] . ' ' . $requested->nama_ruangan,
                            'ke'                 => $dateKey . ' ' . $row['start'] . '-' . $row['end'] . ' ' . $room->nama_ruangan];
                    }
                }
            }
            if ($unresolved) {
                file_put_contents(
                    storage_path('app/import-weeks-10-16-latest-excel-failed.json'),
                    json_encode($unresolved, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                );
                throw new RuntimeException('Ada jadwal minggu 10-16 yang tidak dapat ditempatkan: ' . count($unresolved));
            }
        });
        file_put_contents(storage_path('app/import-weeks-10-16-latest-excel-report.json'), json_encode([
            'source'                     => basename($path), 'priority'                             => ['kesling', 'wat', 'bidan', 'gizi', 'tlm', 'kesgi'],
            'source_rows_without_daring' => array_sum(array_map('count', $blocks)), 'inserted_rows' => array_sum(array_map('count', $blocks)),
            'moves'                      => $moves, 'unresolved'                                    => $unresolved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        Log::info('[weeks-10-16-excel] Import selesai.', ['rows' => array_sum(array_map('count', $blocks)), 'moves' => count($moves)]);
    }

    public function down(): void
    {
        // Data minggu 10-16 merupakan data terbaru dari workbook Excel.
    }
};
