<?php

use Database\Seeders\MasterDataSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function norm(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    private function normMk(string $value): string
    {
        $value = preg_replace('/\([^)]*\)/u', '', $value) ?? $value;
        $value = str_replace('*', '', $value);
        return $this->norm($value);
    }

    private function rombelAlias(string $value): ?string
    {
        return match ($this->norm($value)) {
            'd3 tlm sem 1 a', 'd3 tlm sem 1 b' => 'd3 tlm sem 1',
            default => null,
        };
    }

    private function parseSks(string $name): ?int
    {
        if (preg_match('/\((\d+)\s*SKS\)/i', $name, $m)) {
            return (int) $m[1];
        }
        return null;
    }

    public function up(): void
    {
        $path = database_path('data/source_schedule_weeks_9_16.json');
        if (! is_file($path)) {
            Log::warning('[import-jadwal] File source_schedule_weeks_9_16.json tidak ditemukan, migration dilewati.');
            return;
        }

        if (! Schema::hasTable('jadwal') || ! Schema::hasTable('rombel') || ! Schema::hasTable('mata_kuliah')
            || ! Schema::hasTable('dosen') || ! Schema::hasTable('ruangan')) {
            return;
        }

        // Fresh installs run migrations before db:seed, so import prerequisites
        // must exist before this migration resolves rooms and master records.
        (new MasterDataSeeder())->run();

        $rows = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $now  = now();

        $masterRombels = json_decode(
            file_get_contents(database_path('data/moving_class.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        )['rombels'] ?? [];
        $masterStudents = [];
        foreach ($masterRombels as $masterRombel) {
            $masterStudents[$this->norm((string) $masterRombel['name'])] = [
                'students' => (int) $masterRombel['students'],
                'prodi'    => (string) ($masterRombel['prodi'] ?? ''),
                'semester' => (int) ($masterRombel['semester'] ?? 0),
            ];
        }

        // --- Siapkan lookup dari data master yang sudah ada ---
        $rombelAll    = DB::table('rombel')->get(['id_rombel', 'nama_kelas', 'id_prodi']);
        $rombelByName = [];
        foreach ($rombelAll as $r) {
            $rombelByName[$this->norm($r->nama_kelas)] = $r;
        }

        $mkAll         = DB::table('mata_kuliah')->get(['id_mk', 'nama_mk', 'id_prodi', 'sks']);
        $mkByNameProdi = []; // key: normName|idProdi
        $mkByName      = []; // key: normName (fallback lintas prodi)
        foreach ($mkAll as $mk) {
            $key                                                = $this->normMk($mk->nama_mk);
            $mkByNameProdi[$key . '|' . ($mk->id_prodi ?? '0')] = $mk->id_mk;
            $mkByName[$key][]                                   = $mk->id_mk;
        }

        $ruanganAll    = DB::table('ruangan')->pluck('id_ruangan', 'kode_ruangan');
        $ruanganByCode = [];
        foreach ($ruanganAll as $code => $id) {
            $ruanganByCode[$this->norm((string) $code)] = $id;
        }

        // Dosen fallback bersama untuk mata kuliah yang belum ada dosennya
        $dosenFallbackId = DB::table('dosen')->where('nama_dosen', 'Dosen belum ditentukan')->value('id_dosen');
        if (! $dosenFallbackId) {
            $dosenFallbackId = DB::table('dosen')->insertGetId([
                'nama_dosen' => 'Dosen belum ditentukan',
                'created_at' => $now,
                'updated_at' => $now,
            ], 'id_dosen');
        }

        $mkDosenCache = []; // id_mk => id_dosen pertama

        $report = [
            'total_baris_sumber'      => count($rows),
            'berhasil_diimpor'        => 0,
            'rombel_baru_dibuat'      => [],
            'mata_kuliah_baru'        => [],
            'ruangan_tidak_ketemu'    => [],
            'rombel_tidak_terpetakan' => [],
            'dosen_fallback_dipakai'  => 0,
            'jadwal_dilewati_konflik' => [],
        ];

        foreach ($rows as $row) {
            // 1) Resolve rombel (buat baru kalau belum ada)
            $rombelKey = $this->norm($row['rombel']);
            $aliasKey  = $this->rombelAlias((string) $row['rombel']);
            $rombelKey = $this->norm($aliasKey ?? $row['rombel']);
            if (isset($rombelByName[$rombelKey])) {
                $rombel        = $rombelByName[$rombelKey];
                $idRombel      = $rombel->id_rombel;
                $idProdiRombel = $rombel->id_prodi;
            } else {
                if (! isset($masterStudents[$rombelKey])) {
                    $report['rombel_tidak_terpetakan'][] = $row['rombel'];
                    continue;
                }

                $master   = $masterStudents[$rombelKey];
                $idRombel = DB::table('rombel')->insertGetId([
                    'nama_kelas'       => $row['rombel'],
                    'id_prodi'         => DB::table('prodi')->where('nama_prodi', $master['prodi'])->value('id_prodi'),
                    'semester'         => $master['semester'],
                    'jumlah_mahasiswa' => $master['students'],
                    'aktif'            => true,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ], 'id_rombel');
                $idProdiRombel                  = DB::table('rombel')->where('id_rombel', $idRombel)->value('id_prodi');
                $rombelByName[$rombelKey]       = (object) ['id_rombel' => $idRombel, 'nama_kelas' => $row['rombel'], 'id_prodi' => $idProdiRombel];
                $report['rombel_baru_dibuat'][] = $row['rombel'];
            }

            // 2) Resolve mata kuliah (prioritaskan yang satu prodi dengan rombel)
            $mkKey = $this->normMk($row['mata_kuliah']);
            $idMk  = $mkByNameProdi[$mkKey . '|' . ($idProdiRombel ?? '0')] ?? null;
            if (! $idMk && isset($mkByName[$mkKey])) {
                $idMk = $mkByName[$mkKey][0];
            }
            if (! $idMk) {
                $idMk = DB::table('mata_kuliah')->insertGetId([
                    'id_prodi'     => $idProdiRombel,
                    'nama_mk'      => $row['mata_kuliah'],
                    'sks'          => $row['sks'] ?? $this->parseSks($row['mata_kuliah']) ?? 0,
                    'semester'     => null,
                    'metode'       => 'Teori',
                    'jenis_tempat' => 'Kelas',
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ], 'id_mk');
                $mkByName[$mkKey][]                                    = $idMk;
                $mkByNameProdi[$mkKey . '|' . ($idProdiRombel ?? '0')] = $idMk;
                $report['mata_kuliah_baru'][]                          = $row['mata_kuliah'];
            }

            // 3) Resolve dosen lewat pivot mata_kuliah_dosen (pakai fallback kalau kosong)
            if (! array_key_exists($idMk, $mkDosenCache)) {
                $mkDosenCache[$idMk] = DB::table('mata_kuliah_dosen')
                    ->where('id_mk', $idMk)
                    ->orderBy('id_dosen')
                    ->value('id_dosen');
            }
            $idDosen = $mkDosenCache[$idMk];
            if (! $idDosen) {
                $idDosen = $dosenFallbackId;
                $report['dosen_fallback_dipakai']++;
            }

            // 4) Resolve ruangan
            $ruanganKey = $this->norm($row['ruangan']);
            $idRuangan  = $ruanganByCode[$ruanganKey] ?? null;
            if (! $idRuangan) {
                $report['ruangan_tidak_ketemu'][] = $row['ruangan'] . ' (' . $row['rombel'] . ', ' . $row['tanggal'] . ')';
                continue; // tidak bisa booking ruangan yang tidak dikenal sistem
            }

            // Update this class/date/start without replacing a room conflict.
            $existing = DB::table('jadwal')
                ->where('id_rombel', $idRombel)
                ->where('tanggal', $row['tanggal'])
                ->where('jam_mulai', $row['jam_mulai'])
                ->first();

            $roomConflict = DB::table('jadwal')
                ->where('tanggal', $row['tanggal'])
                ->where('id_ruangan', $idRuangan)
                ->where('id_jadwal', '!=', $existing->id_jadwal ?? 0)
                ->where('jam_mulai', '<', $row['jam_selesai'])
                ->where('jam_selesai', '>', $row['jam_mulai'])
                ->exists();

            if ($roomConflict) {
                $report['jadwal_dilewati_konflik'][] = [
                    'rombel'      => $row['rombel'],
                    'mata_kuliah' => $row['mata_kuliah'],
                    'tanggal'     => $row['tanggal'],
                    'jam_mulai'   => $row['jam_mulai'],
                    'ruangan'     => $row['ruangan'],
                ];
                continue;
            }

            $values = [
                'id_kelas'    => $idRombel,
                'id_mk'       => $idMk,
                'id_dosen'    => $idDosen,
                'id_ruangan'  => $idRuangan,
                'hari'        => $row['hari'],
                'jam_selesai' => $row['jam_selesai'],
                'status'      => 'Aktif',
                'updated_at'  => $now,
            ];

            if ($existing) {
                DB::table('jadwal')->where('id_jadwal', $existing->id_jadwal)->update($values);
            } else {
                DB::table('jadwal')->insert($values + [
                    'id_rombel'  => $idRombel,
                    'tanggal'    => $row['tanggal'],
                    'jam_mulai'  => $row['jam_mulai'],
                    'created_at' => $now,
                ]);
            }
            $report['berhasil_diimpor']++;
        }

        $report['rombel_baru_dibuat']      = array_values(array_unique($report['rombel_baru_dibuat']));
        $report['mata_kuliah_baru']        = array_values(array_unique($report['mata_kuliah_baru']));
        $report['ruangan_tidak_ketemu']    = array_values(array_unique($report['ruangan_tidak_ketemu']));
        $report['rombel_tidak_terpetakan'] = array_values(array_unique($report['rombel_tidak_terpetakan']));

        @mkdir(storage_path('app'), 0755, true);
        file_put_contents(
            storage_path('app/import-jadwal-9-16-report.json'),
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        Log::info('[import-jadwal] Selesai.', [
            'berhasil'    => $report['berhasil_diimpor'],
            'rombel_baru' => count($report['rombel_baru_dibuat']),
            'mk_baru'     => count($report['mata_kuliah_baru']),
        ]);
    }

    public function down(): void
    {
        // Keep imported schedules because they may have been edited manually.
    }
};
