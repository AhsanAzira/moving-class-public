<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('rombel') || ! Schema::hasTable('prodi')) {
            return;
        }

        $strTlmId = DB::table('prodi')->where('nama_prodi', 'STr TLM')->value('id_prodi');
        if (! $strTlmId) {
            return;
        }

        DB::table('rombel')
            ->whereIn('nama_kelas', ['STr TLM SEM.1 C', 'STr TLM SEM.5'])
            ->update([
                'id_prodi'   => $strTlmId,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // These records belong to STr TLM; no reverse mapping is valid.
    }
};
