<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('dosen')->orderBy('id_dosen')->get(['id_dosen', 'nama_dosen']);
        $kept = [];

        foreach ($rows as $row) {
            $name = preg_replace('/\s+/u', ' ', trim((string) $row->nama_dosen));
            if ($name === '') {
                DB::table('dosen')->where('id_dosen', $row->id_dosen)->delete();
                continue;
            }

            $key = mb_strtolower($name, 'UTF-8');
            if (! isset($kept[$key])) {
                $kept[$key] = $row->id_dosen;
                if ($name !== $row->nama_dosen) {
                    DB::table('dosen')->where('id_dosen', $row->id_dosen)->update([
                        'nama_dosen' => $name,
                        'updated_at' => now(),
                    ]);
                }
                continue;
            }

            $keepId      = $kept[$key];
            $duplicateId = $row->id_dosen;

            // Pindahkan seluruh relasi sebelum menghapus record duplikat.
            $mkRows = DB::table('mata_kuliah_dosen')->where('id_dosen', $duplicateId)->get(['id_mk']);
            foreach ($mkRows as $mkRow) {
                DB::table('mata_kuliah_dosen')->updateOrInsert(
                    ['id_mk' => $mkRow->id_mk, 'id_dosen' => $keepId],
                    []
                );
            }
            DB::table('mata_kuliah_dosen')->where('id_dosen', $duplicateId)->delete();

            if (DB::getSchemaBuilder()->hasColumn('jadwal', 'id_dosen')) {
                DB::table('jadwal')->where('id_dosen', $duplicateId)->update([
                    'id_dosen'   => $keepId,
                    'updated_at' => now(),
                ]);
            }

            DB::table('dosen')->where('id_dosen', $duplicateId)->delete();
        }
    }

    public function down(): void
    {
        // Deduplication is intentionally irreversible: deleting duplicate master rows
        // cannot safely reconstruct which duplicate ID should be restored.
    }
};
