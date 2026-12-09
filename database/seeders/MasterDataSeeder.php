<?php
namespace Database\Seeders;

use App\Support\CourseLocationTypes;
use App\Support\CourseTeachingMethods;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MasterDataSeeder extends Seeder
{
    private function dosenKey(string $name): string
    {
        $key = mb_strtolower(trim($name), 'UTF-8');
        $key = preg_replace('/[^\pL\pN]+/u', ' ', $key) ?? $key;
        $key = preg_replace('/\s+/u', ' ', $key) ?? $key;
        return trim($key);
    }

    public function resolveLecturerNames(string $source, array $officialNames): array
    {
        $sourceKey = $this->dosenKey($source);
        if ($sourceKey === '' || $sourceKey === $this->dosenKey('Dosen belum ditentukan')) {
            return [];
        }

        $officialByKey = [];
        foreach ($officialNames as $name) {
            $officialByKey[$this->dosenKey((string) $name)] = (string) $name;
        }

        $matches = [];
        $officialKeys = array_keys($officialByKey);
        usort($officialKeys, fn(string $left, string $right): int => strlen($right) <=> strlen($left));
        foreach ($officialKeys as $key) {
            if (preg_match('/(?:^|\s)(' . preg_quote($key, '/') . ')(?:$|\s)/u', $sourceKey, $match, PREG_OFFSET_CAPTURE)) {
                $matches[$key] = [
                    'name'     => $officialByKey[$key],
                    'position' => $match[1][1],
                    'length'   => strlen($key),
                ];
            } elseif (strlen($sourceKey) >= 8 && str_starts_with($key, $sourceKey . ' ')) {
                $matches[$key] = ['name' => $officialByKey[$key], 'position' => 0, 'length' => strlen($sourceKey)];
            }
        }

        if ($matches) {
            $matches = array_values($matches);
            usort($matches, fn(array $left, array $right): int => [$left['position'], -$left['length']] <=> [$right['position'], -$right['length']]);
            return array_values(array_map(fn(array $match): string => $match['name'], $matches));
        }

        $bestName  = null;
        $bestScore = 0.0;
        foreach ($officialByKey as $key => $name) {
            similar_text($sourceKey, $key, $score);
            if ($score > $bestScore) {
                $bestName  = $name;
                $bestScore = $score;
            }
        }

        return $bestScore >= 80 && $bestName !== null ? [$bestName] : [];
    }

    public function run(): void
    {
        $path = database_path('data/moving_class.json');
        if (! is_file($path)) {
            return;
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $now  = now();

        $prodiIds      = [];
        $programLevels = $data['prodi_jenjang'] ?? [];
        foreach ($data['prodi_names'] as $name) {
            $jenjang = array_key_exists($name, $programLevels)
                ? $programLevels[$name]
                : (Str::startsWith($name, 'D3') ? 'D3' : (Str::startsWith($name, 'STr') ? 'STr' : null));
            $id = DB::table('prodi')->where('nama_prodi', $name)->value('id_prodi');
            if (! $id) {
                $id = DB::table('prodi')->insertGetId([
                    'nama_prodi' => $name,
                    'jenjang'    => $jenjang,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], 'id_prodi');
            } else {
                DB::table('prodi')->where('id_prodi', $id)->update([
                    'jenjang'    => $jenjang,
                    'updated_at' => $now,
                ]);
            }
            $prodiIds[$name] = $id;
        }

        $officialNames = array_values(array_unique(array_map(
            fn(string $name): string => preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name),
            $data['lecturers']
        )));
        $existingByKey = [];
        foreach (DB::table('dosen')->orderBy('id_dosen')->get(['id_dosen', 'nama_dosen']) as $row) {
            $existingByKey[$this->dosenKey((string) $row->nama_dosen)] ??= (int) $row->id_dosen;
        }
        $dosenIdsByKey = [];
        foreach ($officialNames as $name) {
            $key = $this->dosenKey($name);
            $id  = $existingByKey[$key] ?? null;
            if ($id === null) {
                $id = (int) DB::table('dosen')->insertGetId([
                    'nama_dosen' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], 'id_dosen');
                $existingByKey[$key] = $id;
            } else {
                DB::table('dosen')->where('id_dosen', $id)->update([
                    'nama_dosen' => $name,
                    'updated_at' => $now,
                ]);
            }
            $dosenIdsByKey[$key] = $id;
        }

        foreach ($data['rooms'] as $room) {
            $roomName   = (string) ($room['name'] ?? $room['code'] ?? '');
            $roomValues = [
                'kapasitas'  => (int) ($room['capacity'] ?? 0),
                'jenis'      => $room['type'] ?: 'Teori',
                'status'     => $room['status'] ?: 'Aktif',
                'catatan'    => $room['note'],
                'updated_at' => $now,
                'created_at' => $now,
            ];
            DB::table('ruangan')->updateOrInsert(
                ['nama_ruangan' => $roomName],
                $roomValues
            );
        }

        foreach ($data['rombels'] as $rombel) {
            $prodiId = $prodiIds[$rombel['prodi']] ?? null;
            if (! $prodiId) {
                continue;
            }

            $existing = DB::table('rombel')->where('nama_kelas', $rombel['name'])->first();
            $values   = [
                'id_prodi'         => $prodiId,
                'semester'         => $rombel['semester'],
                'jumlah_mahasiswa' => $rombel['students'],
                'aktif'            => $rombel['active'] ?? true,
                'updated_at'       => $now,
            ];
            if ($existing) {
                DB::table('rombel')->where('id_rombel', $existing->id_rombel)->update($values);
            } else {
                DB::table('rombel')->insert($values + [
                    'nama_kelas' => $rombel['name'],
                    'aktif'      => $rombel['active'] ?? true,
                    'created_at' => $now,
                ]);
            }
        }

        foreach ($data['courses'] as $course) {
            $prodiId = $prodiIds[$course['prodi']] ?? null;
            if (! $prodiId) {
                continue;
            }

            $existing = DB::table('mata_kuliah')->where([
                'id_prodi' => $prodiId,
                'semester' => $course['semester'],
                'nama_mk'  => $course['name'],
            ])->first();

            if ($existing) {
                $mkId = $existing->id_mk;
                DB::table('mata_kuliah')->where('id_mk', $mkId)->update([
                    'sks'        => $course['sks'],
                    'metode'     => CourseTeachingMethods::encode(CourseTeachingMethods::normalize($course['method'])),
                    'updated_at' => $now,
                ]);
            } else {
                $mkId = DB::table('mata_kuliah')->insertGetId([
                    'id_prodi'     => $prodiId,
                    'nama_mk'      => $course['name'],
                    'sks'          => $course['sks'],
                    'semester'     => $course['semester'],
                    'metode'       => CourseTeachingMethods::encode(CourseTeachingMethods::normalize($course['method'])),
                    'jenis_tempat' => CourseLocationTypes::single($course['location_type']),
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ], 'id_mk');
            }

            DB::table('mata_kuliah_dosen')->where('id_mk', $mkId)->delete();
            $courseLecturerIds = [];
            foreach ($course['lecturers'] as $lecturer) {
                foreach ($this->resolveLecturerNames((string) $lecturer, $officialNames) as $name) {
                    $key = $this->dosenKey($name);
                    if (isset($dosenIdsByKey[$key])) {
                        $courseLecturerIds[$dosenIdsByKey[$key]] = $dosenIdsByKey[$key];
                    }
                }
            }
            foreach ($courseLecturerIds as $dosenId) {
                DB::table('mata_kuliah_dosen')->insertOrIgnore(['id_mk' => $mkId, 'id_dosen' => $dosenId]);
            }
        }
    }
}
