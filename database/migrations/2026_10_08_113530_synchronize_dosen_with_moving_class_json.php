<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dosen')) {
            throw new RuntimeException('Tabel dosen tidak tersedia untuk sinkronisasi.');
        }

        $path = database_path('data/moving_class.json');
        if (! is_file($path)) {
            throw new RuntimeException('File database/data/moving_class.json tidak ditemukan.');
        }

        $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $lecturers = $data['lecturers'] ?? null;
        if (! is_array($lecturers) || $lecturers === []) {
            throw new RuntimeException('Daftar lecturers pada moving_class.json kosong atau tidak valid.');
        }

        $officialNames = array_values(array_unique(array_filter(
            $lecturers,
            fn(mixed $name): bool => is_string($name) && trim($name) !== ''
        )));
        if (count($officialNames) !== count($lecturers)) {
            throw new RuntimeException('Daftar lecturers harus berisi nama dosen yang valid dan unik.');
        }

        DB::transaction(function () use ($officialNames): void {
            $rows = DB::table('dosen')->orderBy('id_dosen')->get(['id_dosen', 'nama_dosen']);
            $officialByKey = [];
            foreach ($officialNames as $name) {
                $officialByKey[$this->normalize($name)] = $name;
            }

            $targetIds = [];
            $sourceIdTargets = [];
            foreach ($rows as $row) {
                $key = $this->normalize((string) $row->nama_dosen);
                $targetName = $officialByKey[$key] ?? null;
                if ($targetName !== null && ! isset($targetIds[$targetName])) {
                    $targetIds[$targetName] = (int) $row->id_dosen;
                }
            }

            foreach ($officialNames as $name) {
                if (! isset($targetIds[$name])) {
                    $values = ['nama_dosen' => $name];
                    if (Schema::hasColumn('dosen', 'created_at')) {
                        $values['created_at'] = now();
                    }
                    if (Schema::hasColumn('dosen', 'updated_at')) {
                        $values['updated_at'] = now();
                    }
                    $targetIds[$name] = (int) DB::table('dosen')->insertGetId($values, 'id_dosen');
                } else {
                    $values = ['nama_dosen' => $name];
                    if (Schema::hasColumn('dosen', 'updated_at')) {
                        $values['updated_at'] = now();
                    }
                    DB::table('dosen')->where('id_dosen', $targetIds[$name])->update($values);
                }
            }

            foreach ($rows as $row) {
                $key = $this->normalize((string) $row->nama_dosen);
                $targetName = $officialByKey[$key] ?? null;
                $sourceIdTargets[(int) $row->id_dosen] = $targetName !== null
                    ? $targetIds[$targetName]
                    : null;
            }

            foreach (['mata_kuliah_dosen' => 'id_mk', 'jadwal_dosen' => 'id_jadwal'] as $table => $ownerColumn) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $pairs = DB::table($table)->get([$ownerColumn, 'id_dosen']);
                DB::table($table)->delete();
                foreach ($pairs as $pair) {
                    $newLecturerId = $sourceIdTargets[(int) $pair->id_dosen] ?? null;
                    if ($newLecturerId !== null) {
                        DB::table($table)->insertOrIgnore([
                            $ownerColumn => $pair->{$ownerColumn},
                            'id_dosen' => $newLecturerId,
                        ]);
                    }
                }
            }

            if (Schema::hasTable('jadwal') && Schema::hasColumn('jadwal', 'id_dosen')) {
                foreach ($rows as $row) {
                    $newLecturerId = $sourceIdTargets[(int) $row->id_dosen] ?? null;
                    if ((int) $row->id_dosen !== $newLecturerId) {
                        DB::table('jadwal')
                            ->where('id_dosen', $row->id_dosen)
                            ->update(['id_dosen' => $newLecturerId]);
                    }
                }
            }

            DB::table('dosen')->whereNotIn('id_dosen', array_values($targetIds))->delete();
        });
    }

    public function down(): void
    {
        // Removed lecturer rows and their former names cannot be reconstructed safely.
    }

    private function normalize(string $name): string
    {
        $name = mb_strtolower(trim($name), 'UTF-8');
        $name = preg_replace('/[^\pL\pN]+/u', ' ', $name) ?? $name;
        return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }
};
