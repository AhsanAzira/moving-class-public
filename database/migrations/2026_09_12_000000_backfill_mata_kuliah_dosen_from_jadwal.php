<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadwal') || ! Schema::hasTable('mata_kuliah_dosen')) {
            return;
        }

        // Jadwal lama sudah menyimpan pasangan mata kuliah dan dosen yang nyata.
        $pairs = DB::table('jadwal')
            ->whereNotNull('id_mk')
            ->whereNotNull('id_dosen')
            ->select('id_mk', 'id_dosen')
            ->distinct()
            ->get();

        foreach ($pairs as $pair) {
            DB::table('mata_kuliah_dosen')->insertOrIgnore([
                'id_mk'    => (int) $pair->id_mk,
                'id_dosen' => (int) $pair->id_dosen,
            ]);
        }
    }

    public function down(): void
    {
        // Mapping hasil backfill tidak dihapus agar relasi yang sudah dipakai tetap aman.
    }
};
