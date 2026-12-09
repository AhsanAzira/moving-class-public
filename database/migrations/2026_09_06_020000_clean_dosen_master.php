<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function key(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = preg_replace('/[^\\pL\\pN]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\\s+/u', ' ', $value) ?? $value;
        return trim($value);
    }

    private function core(string $value): string
    {
        $value = preg_replace('/\\s+/u', ' ', trim($value)) ?? trim($value);
        $value = preg_replace('/\\b\\d+\\.\\s*/u', '', $value) ?? $value;
        return trim(preg_split('/,/', $value, 2)[0] ?? $value);
    }

    public function up(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('dosen')) {
            return;
        }

        $jsonPath  = database_path('data/moving_class.json');
        $canonical = [];
        if (is_file($jsonPath)) {
            $data = json_decode(file_get_contents($jsonPath), true);
            foreach (($data['lecturers'] ?? []) as $name) {
                $name = preg_replace('/\\s+/u', ' ', trim((string) $name));
                $k    = $this->key($name);
                if ($k !== '') {
                    $canonical[$k] = $name;
                }

            }
        }

        $oldRows          = DB::table('dosen')->orderBy('id_dosen')->get(['id_dosen', 'nama_dosen']);
        $mapping          = [];
        $canonicalDisplay = $canonical;

        // Detect every canonical name contained in a legacy concatenated field.
        $sortedCanonical = array_keys($canonical);
        usort($sortedCanonical, fn($a, $b) => strlen($b) <=> strlen($a));

        foreach ($oldRows as $row) {
            $raw        = preg_replace('/\\s+/u', ' ', trim((string) $row->nama_dosen)) ?? (string) $row->nama_dosen;
            $normalized = $this->key($raw);
            $matched    = [];

            foreach ($sortedCanonical as $ck) {
                if ($ck !== '' && preg_match('/(?:^|\s)' . preg_quote($ck, '/') . '(?:$|\s)/u', $normalized)) {
                    $matched[] = $ck;
                }
            }

            if (! $matched) {
                $core = $this->core($raw);
                $ck   = $this->key($core);
                if ($ck !== '') {
                    $matched[]             = $ck;
                    $canonicalDisplay[$ck] = $core;
                }
            }

            $matched                 = array_values(array_unique($matched));
            $mapping[$row->id_dosen] = $matched;
        }

        // Create one physical row per canonical lecturer, reusing the lowest old ID when possible.
        $keeperByKey = [];
        foreach ($mapping as $oldId => $keys) {
            foreach ($keys as $ck) {
                if (! isset($keeperByKey[$ck])) {
                    $keeperByKey[$ck] = (int) $oldId;
                }

            }
        }

        foreach ($canonicalDisplay as $ck => $display) {
            $display = preg_replace('/\\s+/u', ' ', trim((string) $display)) ?? (string) $display;
            if ($display === '') {
                continue;
            }

            if (isset($keeperByKey[$ck])) {
                DB::table('dosen')->where('id_dosen', $keeperByKey[$ck])->update([
                    'nama_dosen' => $display,
                    'updated_at' => now(),
                ]);
            } else {
                $keeperByKey[$ck] = DB::table('dosen')->insertGetId([
                    'nama_dosen' => $display,
                    'created_at' => now(),
                    'updated_at' => now(),
                ], 'id_dosen');
            }
        }

        // Rebuild MK ↔ dosen relation so a concatenated lecturer cell becomes separate lecturers.
        if (DB::getSchemaBuilder()->hasTable('mata_kuliah_dosen')) {
            $mkRows   = DB::table('mata_kuliah_dosen')->get(['id_mk', 'id_dosen']);
            $newPairs = [];
            foreach ($mkRows as $mkRow) {
                foreach ($mapping[$mkRow->id_dosen] ?? [] as $ck) {
                    if (isset($keeperByKey[$ck])) {
                        $newPairs[$mkRow->id_mk . ':' . $keeperByKey[$ck]] = [
                            'id_mk'    => $mkRow->id_mk,
                            'id_dosen' => $keeperByKey[$ck],
                        ];
                    }
                }
            }
            DB::table('mata_kuliah_dosen')->delete();
            foreach ($newPairs as $pair) {
                DB::table('mata_kuliah_dosen')->insertOrIgnore($pair);
            }
        }

        // Jadwal only accepts one lecturer ID; use the first canonical lecturer from a legacy concatenated value.
        if (DB::getSchemaBuilder()->hasTable('jadwal')) {
            foreach ($mapping as $oldId => $keys) {
                $targetKey = $keys[0] ?? null;
                if ($targetKey && isset($keeperByKey[$targetKey])) {
                    DB::table('jadwal')->where('id_dosen', $oldId)->update([
                        'id_dosen'   => $keeperByKey[$targetKey],
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        // Remove old duplicate rows after all foreign-key references have been redirected.
        $keepIds = array_values(array_unique(array_map('intval', array_values($keeperByKey))));
        if ($keepIds) {
            DB::table('dosen')->whereNotIn('id_dosen', $keepIds)->delete();
        }
    }

    public function down(): void
    {
        // Intentionally irreversible. The migration consolidates legacy duplicate IDs.
    }
};
