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

        $d3Tlm  = DB::table('prodi')->where('nama_prodi', 'D3 TLM')->value('id_prodi');
        $strTlm = DB::table('prodi')->where('nama_prodi', 'STr TLM')->value('id_prodi');

        DB::table('rombel')->whereIn('nama_kelas', [
            'D3 TLM SEM.1 A',
            'D3 TLM SEM.1 B',
        ])->update([
            'id_prodi'         => $d3Tlm,
            'semester'         => 1,
            'jumlah_mahasiswa' => 77,
            'updated_at'       => now(),
        ]);

        // Data Excel memisahkan kelas ini menjadi A (25) dan B (27). Jadwal
        // lama memakai nama gabungan, jadi jumlahnya disimpan sebagai total.
        DB::table('rombel')->where('nama_kelas', 'STr TLM SEM.5')->update([
            'id_prodi'         => $strTlm,
            'semester'         => 5,
            'jumlah_mahasiswa' => 52,
            'updated_at'       => now(),
        ]);

        file_put_contents(
            storage_path('app/fix-imported-rombel-mapping-report.json'),
            json_encode([
                'd3_tlm_sem_1_a_b'       => 77,
                'str_tlm_sem_5_gabungan' => 52,
                'belum_terpetakan'       => ['STr TLM SEM.1 C'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    public function down(): void
    {
        // Mapping tidak dikembalikan ke nilai nol karena nilai tersebut bukan
        // data resmi dari Excel.
    }
};
