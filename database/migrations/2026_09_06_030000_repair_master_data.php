<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function norm(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    public function up(): void
    {
        $path = database_path('data/moving_class.json');
        if (! is_file($path)) {
            return;
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $now  = now();

        if (! Schema::hasTable('prodi') || ! Schema::hasTable('rombel') || ! Schema::hasTable('mata_kuliah') || ! Schema::hasTable('dosen') || ! Schema::hasTable('ruangan')) {
            return;
        }

        // 1) Pastikan seluruh prodi dari sumber tersedia.
        $prodiIds = [];
        foreach (($data['prodi_names'] ?? []) as $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }

            $id = DB::table('prodi')->where('nama_prodi', $name)->value('id_prodi');
            if (! $id) {
                $id = DB::table('prodi')->insertGetId([
                    'kode_prodi' => null,
                    'nama_prodi' => $name,
                    'jenjang'    => $this->jenjang($name),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], 'id_prodi');
            }
            $prodiIds[$name] = (int) $id;
        }

        // 2) Pastikan seluruh dosen sumber tersedia tanpa duplicate sederhana.
        $dosenIds = [];
        $allDosen = DB::table('dosen')->get(['id_dosen', 'nama_dosen']);
        foreach (($data['lecturers'] ?? []) as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
            if ($name === '') {
                continue;
            }

            $key = $this->norm($name);

            $found = null;
            foreach ($allDosen as $row) {
                if ($this->norm((string) $row->nama_dosen) === $key) {
                    $found = (int) $row->id_dosen;
                    break;
                }
            }

            if (! $found) {
                $found = (int) DB::table('dosen')->insertGetId([
                    'nama_dosen' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], 'id_dosen');
                $allDosen->push((object) ['id_dosen' => $found, 'nama_dosen' => $name]);
            }
            $dosenIds[$key] = $found;
        }

        // 3) Ruangan: upsert berdasarkan kode.
        foreach (($data['rooms'] ?? []) as $room) {
            $code = trim((string) ($room['code'] ?? ''));
            if ($code === '') {
                continue;
            }

            DB::table('ruangan')->updateOrInsert(
                ['kode_ruangan' => $code],
                [
                    'nama_ruangan' => (string) ($room['name'] ?? $code),
                    'lokasi'       => $room['location'] ?? null,
                    'lantai'       => $room['floor'] ?? null,
                    'kapasitas'    => (int) ($room['capacity'] ?? 0),
                    'jenis'        => $room['type'] ?: 'Teori',
                    'status'       => $room['status'] ?: 'Aktif',
                    'catatan'      => $room['note'] ?? null,
                    'updated_at'   => $now,
                ]
            );
        }

        // 4) Rombel: impor ulang jika sebelumnya kosong atau belum lengkap.
        foreach (($data['rombels'] ?? []) as $r) {
            $name      = trim((string) ($r['name'] ?? ''));
            $prodiName = trim((string) ($r['prodi'] ?? ''));
            if ($name === '' || ! isset($prodiIds[$prodiName])) {
                continue;
            }

            DB::table('rombel')->updateOrInsert(
                ['nama_kelas' => $name],
                [
                    'id_prodi'         => $prodiIds[$prodiName],
                    'semester'         => (int) ($r['semester'] ?? 1),
                    'jumlah_mahasiswa' => (int) ($r['students'] ?? 0),
                    'aktif'            => true,
                    'updated_at'       => $now,
                    'created_at'       => $now,
                ]
            );
        }

        // 5) Mata kuliah: impor ulang dan hubungkan dosen.
        foreach (($data['courses'] ?? []) as $course) {
            $name      = trim((string) ($course['name'] ?? ''));
            $prodiName = trim((string) ($course['prodi'] ?? ''));
            if ($name === '' || ! isset($prodiIds[$prodiName])) {
                continue;
            }

            $where = [
                'id_prodi' => $prodiIds[$prodiName],
                'semester' => (int) ($course['semester'] ?? 1),
                'nama_mk'  => $name,
            ];
            $mk = DB::table('mata_kuliah')->where($where)->first(['id_mk']);

            $payload = [
                'id_prodi'     => $prodiIds[$prodiName],
                'nama_mk'      => $name,
                'sks'          => (int) ($course['sks'] ?? 0),
                'semester'     => (int) ($course['semester'] ?? 1),
                'metode'       => $course['method'] ?? 'Teori',
                'jenis_tempat' => $course['location_type'] ?? 'Kelas',
                'updated_at'   => $now,
            ];

            if ($mk) {
                $mkId = (int) $mk->id_mk;
                DB::table('mata_kuliah')->where('id_mk', $mkId)->update($payload);
            } else {
                $mkId = (int) DB::table('mata_kuliah')->insertGetId($payload + ['created_at' => $now], 'id_mk');
            }

            if (Schema::hasTable('mata_kuliah_dosen')) {
                foreach (($course['lecturers'] ?? []) as $lecturer) {
                    $key = $this->norm((string) $lecturer);
                    if (isset($dosenIds[$key])) {
                        DB::table('mata_kuliah_dosen')->insertOrIgnore([
                            'id_mk'    => $mkId,
                            'id_dosen' => $dosenIds[$key],
                        ]);
                    }
                }
            }
        }
    }

    private function jenjang(string $name): ?string
    {
        $lower = mb_strtolower($name, 'UTF-8');
        if (str_starts_with($lower, 'd3 ')) {
            return 'D3';
        }

        if (str_starts_with($lower, 'str ')) {
            return 'STr';
        }

        return null;
    }

    public function down(): void
    {
        // Data repair migration is intentionally non-destructive.
    }
};
