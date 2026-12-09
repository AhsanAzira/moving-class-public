<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    private array $rooms         = [];
    private array $roomByKey     = [];
    private array $rombels       = [];
    private array $mks           = [];
    private array $mkByKey       = [];
    private array $mkByName      = [];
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

    private function dateForDay(string $day): Carbon
    {
        $offset = match ($this->norm($day)) {
            'senin'  => 0,
            'selasa' => 1,
            'rabu'   => 2,
            'kamis'  => 3,
            'jumat'  => 4,
            default  => throw new RuntimeException("Hari tidak valid: {$day}"),
        };

        return Carbon::create(2026, 9, 14)->addDays($offset);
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

    private function addOccupied(array &$occupied, string $key, string $start, string $end): void
    {
        $occupied[$key][] = ['start' => $start, 'end' => $end];
    }

    private function resolveRoom(string $name): ?object
    {
        return $this->roomByKey[$this->norm($name)] ?? null;
    }

    private function resolveMk(string $name, int $idProdi, int $sks, Carbon $now): int
    {
        $key  = $this->normMk($name);
        $idMk = $this->mkByKey[$key . '|' . $idProdi] ?? $this->mkByName[$key][0] ?? null;
        if ($idMk) {
            return (int) $idMk;
        }

        $idMk = DB::table('mata_kuliah')->insertGetId([
            'id_prodi'     => $idProdi,
            'nama_mk'      => preg_replace('/\([^)]*\)/u', '', str_replace('*', '', $name)),
            'sks'          => $sks,
            'semester'     => null,
            'metode'       => 'Teori',
            'jenis_tempat' => 'Kelas',
            'created_at'   => $now,
            'updated_at'   => $now,
        ], 'id_mk');
        $this->mkByKey[$key . '|' . $idProdi] = $idMk;
        $this->mkByName[$key][]               = $idMk;
        return (int) $idMk;
    }

    public function up(): void
    {
        $path = database_path('data/corrected_moving_class_schedule_2026_2027.json');
        if (! is_file($path)) {
            throw new RuntimeException('File sumber jadwal JSON tidak ditemukan.');
        }

        $data       = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $sourceRows = $data['week_9_rows'] ?? null;
        if (! is_array($sourceRows)) {
            throw new RuntimeException('Data jadwal minggu ke-9 tidak valid.');
        }

        $now         = now();
        $this->rooms = DB::table('ruangan')->get(['id_ruangan', 'kode_ruangan', 'nama_ruangan', 'kapasitas'])->all();
        foreach ($this->rooms as $room) {
            $this->roomByKey[$this->norm($room->kode_ruangan)] = $room;
            $this->roomByKey[$this->norm($room->nama_ruangan)] = $room;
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
                'nama_dosen' => 'Dosen belum ditentukan',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'id_dosen');
        }

        $blocks = [];
        foreach ($sourceRows as $index => $source) {
            $blockKey = $source['sks'] > 2
                ? $this->norm($source['rombel']) . '|' . $this->normMk($source['course']) . '|' . $this->norm($source['day'])
                : 'single|' . $index;
            $blocks[$blockKey][] = $source;
        }

        $moves           = [];
        $unresolved      = [];
        $occupiedRooms   = [];
        $occupiedRombels = [];
        $occupiedDosens  = [];

        DB::transaction(function () use (&$sourceRows, &$blocks, &$moves, &$unresolved, &$occupiedRooms, &$occupiedRombels, &$occupiedDosens, $now) {
            DB::table('jadwal')->whereBetween('tanggal', ['2026-09-14', '2026-09-18'])->delete();

            foreach ($blocks as $block) {
                $source = $block[0];
                $rombel = $this->rombels[$this->norm($source['rombel'])] ?? null;
                if (! $rombel) {
                    $prodiNeedle = match ($source['priority']) {
                        1 => 'san',
                        2 => 'wat',
                        3 => 'bid',
                        4 => 'giz',
                        5 => 'tlm',
                        6 => 'kgi',
                    };
                    $idProdi = DB::table('rombel')
                        ->join('prodi', 'prodi.id_prodi', '=', 'rombel.id_prodi')
                        ->whereRaw('LOWER(prodi.nama_prodi) LIKE ?', ['%' . $prodiNeedle . '%'])
                        ->value('rombel.id_prodi');
                    preg_match('/SEM\.\s*(\d+)/i', $source['rombel'], $semesterMatch);
                    if (! $idProdi || ! isset($semesterMatch[1])) {
                        $unresolved[] = ['type' => 'rombel', 'value' => $source['rombel']];
                        continue;
                    }
                    $idRombel = DB::table('rombel')->insertGetId([
                        'nama_kelas'       => $source['rombel'],
                        'id_prodi'         => $idProdi,
                        'semester'         => (int) $semesterMatch[1],
                        'jumlah_mahasiswa' => $source['students'],
                        'aktif'            => true,
                        'created_at'       => $now,
                        'updated_at'       => $now,
                    ], 'id_rombel');
                    $rombel = (object) [
                        'id_rombel'  => $idRombel,
                        'nama_kelas' => $source['rombel'],
                        'id_prodi'   => $idProdi,
                    ];
                    $this->rombels[$this->norm($source['rombel'])] = $rombel;
                }
                DB::table('rombel')->where('id_rombel', $rombel->id_rombel)->update([
                    'jumlah_mahasiswa' => $source['students'],
                    'updated_at'       => $now,
                ]);

                $requestedRoom = $this->resolveRoom($source['room']);
                if (! $requestedRoom) {
                    $unresolved[] = ['type' => 'ruangan', 'value' => $source['room'], 'rombel' => $source['rombel']];
                    continue;
                }

                $sks = 0;
                preg_match('/\((\d+)\s*SKS\)/i', $source['course'], $sksMatch);
                $idMk         = $this->resolveMk($source['course'], (int) $rombel->id_prodi, (int) ($sksMatch[1] ?? 0), $now);
                $idDosen      = (int) DB::table('mata_kuliah_dosen')->where('id_mk', $idMk)->orderBy('id_dosen')->value('id_dosen');
                $idDosen      = $idDosen ?: $this->fallbackDosenId;
                $originalDate = $this->dateForDay($source['day']);
                $dates        = [$originalDate];
                for ($offset = 1; $offset < 5; $offset++) {
                    $dates[] = $originalDate->copy()->addDays($offset);
                    $dates[] = $originalDate->copy()->subDays($offset);
                }

                $chosen = null;
                foreach ($dates as $date) {
                    if ($date->lt(Carbon::create(2026, 9, 14)) || $date->gt(Carbon::create(2026, 9, 18))) {
                        continue;
                    }
                    $dateKey = $date->toDateString();
                    $rooms   = [$requestedRoom];
                    foreach ($this->rooms as $room) {
                        $roomIsOnline = $this->norm($room->kode_ruangan) === 'daring' || $this->norm($room->nama_ruangan) === 'daring';
                        if ($room->id_ruangan !== $requestedRoom->id_ruangan && ! $roomIsOnline) {
                            $rooms[] = $room;
                        }
                    }
                    foreach ($rooms as $room) {
                        $isOnline  = $this->norm($room->kode_ruangan) === 'daring' || $this->norm($room->nama_ruangan) === 'daring';
                        $roomKey   = $dateKey . '|' . $room->id_ruangan;
                        $blockFits = true;
                        foreach ($block as $blockRow) {
                            if (! $isOnline && $this->overlaps($occupiedRooms[$roomKey] ?? [], $blockRow['start'], $blockRow['end'])) {
                                $blockFits = false;
                                break;
                            }
                            if ($this->overlaps($occupiedRombels[$dateKey . '|' . $rombel->id_rombel] ?? [], $blockRow['start'], $blockRow['end'])) {
                                $blockFits = false;
                                break;
                            }
                            if (! $isOnline && $idDosen !== $this->fallbackDosenId && $this->overlaps($occupiedDosens[$dateKey . '|' . $idDosen] ?? [], $blockRow['start'], $blockRow['end'])) {
                                $blockFits = false;
                                break;
                            }
                        }
                        if (! $blockFits) {
                            continue;
                        }
                        $chosen = [$date, $room, $isOnline];
                        break 2;
                    }
                }

                if (! $chosen) {
                    foreach ($dates as $date) {
                        if ($date->lt(Carbon::create(2026, 9, 14)) || $date->gt(Carbon::create(2026, 9, 18))) {
                            continue;
                        }
                        $dateKey = $date->toDateString();
                        foreach ($this->rooms as $room) {
                            $isOnline  = $this->norm($room->kode_ruangan) === 'daring' || $this->norm($room->nama_ruangan) === 'daring';
                            $roomKey   = $dateKey . '|' . $room->id_ruangan;
                            $blockFits = true;
                            foreach ($block as $blockRow) {
                                if ($isOnline || $this->overlaps($occupiedRooms[$roomKey] ?? [], $blockRow['start'], $blockRow['end'])) {
                                    $blockFits = false;
                                    break;
                                }
                            }
                            if ($blockFits) {
                                $chosen = [$date, $room, false];
                                break 2;
                            }
                        }
                    }
                }

                if (! $chosen) {
                    $unresolved[] = $source;
                    continue;
                }

                [$date, $room, $isOnline] = $chosen;
                $dateKey                  = $date->toDateString();
                $day                      = ucfirst($date->locale('id')->dayName);
                foreach ($block as $blockRow) {
                    DB::table('jadwal')->insert([
                        'id_mk'       => $idMk,
                        'id_dosen'    => $idDosen,
                        'id_rombel'   => $rombel->id_rombel,
                        'id_kelas'    => $rombel->id_rombel,
                        'id_ruangan'  => $room->id_ruangan,
                        'tanggal'     => $date->toDateString(),
                        'hari'        => $day,
                        'jam_mulai'   => $blockRow['start'],
                        'jam_selesai' => $blockRow['end'],
                        'status'      => 'Aktif',
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);

                    if (! $isOnline) {
                        $this->addOccupied($occupiedRooms, $dateKey . '|' . $room->id_ruangan, $blockRow['start'], $blockRow['end']);
                    }
                    $this->addOccupied($occupiedRombels, $dateKey . '|' . $rombel->id_rombel, $blockRow['start'], $blockRow['end']);
                    if ($idDosen !== $this->fallbackDosenId) {
                        $this->addOccupied($occupiedDosens, $dateKey . '|' . $idDosen, $blockRow['start'], $blockRow['end']);
                    }
                    if ($date->toDateString() !== $originalDate->toDateString() || $room->id_ruangan !== $requestedRoom->id_ruangan) {
                        $moves[] = [
                            'rombel'      => $blockRow['rombel'],
                            'mata_kuliah' => $blockRow['course'],
                            'dari'        => $originalDate->toDateString() . ' ' . $blockRow['start'] . '-' . $blockRow['end'] . ' ' . $requestedRoom->nama_ruangan,
                            'ke'          => $date->toDateString() . ' ' . $blockRow['start'] . '-' . $blockRow['end'] . ' ' . $room->nama_ruangan,
                        ];
                    }
                }
            }

            if ($unresolved) {
                file_put_contents(
                    storage_path('app/import-week9-latest-excel-failed.json'),
                    json_encode($unresolved, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                );
                throw new RuntimeException('Ada jadwal Excel yang tidak dapat ditempatkan: ' . count($unresolved));
            }
        });

        file_put_contents(storage_path('app/import-week9-latest-excel-report.json'), json_encode([
            'source'        => basename($path),
            'priority'      => ['kesling', 'wat', 'bidan', 'gizi', 'tlm', 'kesgi'],
            'source_rows'   => count($sourceRows),
            'inserted_rows' => count($sourceRows) - count($unresolved),
            'moves'         => $moves,
            'unresolved'    => $unresolved,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        Log::info('[week9-excel] Import selesai.', ['rows' => count($sourceRows), 'moves' => count($moves)]);
    }

    public function down(): void
    {
        // Jadwal minggu 9 merupakan data terbaru yang dapat diedit manual setelah import.
    }
};
