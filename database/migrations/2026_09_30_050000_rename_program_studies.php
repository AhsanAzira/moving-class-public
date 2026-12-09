<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const RENAMES = [
        'STr Gizi dan Dietetika' => 'STr Gizi',
        'D3 Gigi' => 'D3 Kesehatan Gigi',
        'STr Keperawatan Gigi' => 'STr Kesehatan Gigi',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('prodi') || ! Schema::hasColumn('prodi', 'nama_prodi')) {
            return;
        }

        foreach (self::RENAMES as $oldName => $newName) {
            $sourceId = DB::table('prodi')->where('nama_prodi', $oldName)->value('id_prodi');
            if (! $sourceId) {
                continue;
            }

            $targetId = DB::table('prodi')->where('nama_prodi', $newName)->value('id_prodi');
            if ($targetId && (int) $targetId !== (int) $sourceId) {
                foreach (['rombel', 'mata_kuliah'] as $table) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, 'id_prodi')) {
                        DB::table($table)->where('id_prodi', $sourceId)->update(['id_prodi' => $targetId]);
                    }
                }

                DB::table('prodi')->where('id_prodi', $sourceId)->delete();
                continue;
            }

            $values = ['nama_prodi' => $newName];
            if (Schema::hasColumn('prodi', 'updated_at')) {
                $values['updated_at'] = now();
            }
            DB::table('prodi')->where('id_prodi', $sourceId)->update($values);
        }
    }

    public function down(): void
    {
        // Nama prodi yang sudah digabung tidak dapat dipisahkan secara aman.
    }
};
