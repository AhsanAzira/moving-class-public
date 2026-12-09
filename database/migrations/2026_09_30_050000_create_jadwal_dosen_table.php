<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('jadwal_dosen')) {
            Schema::create('jadwal_dosen', function (Blueprint $table) {
                $table->foreignId('id_jadwal')->constrained('jadwal', 'id_jadwal')->cascadeOnDelete();
                $table->foreignId('id_dosen')->constrained('dosen', 'id_dosen')->cascadeOnDelete();
                $table->primary(['id_jadwal', 'id_dosen']);
            });
        }

        DB::table('jadwal')
            ->whereNotNull('id_dosen')
            ->select('id_jadwal', 'id_mk', 'id_dosen')
            ->orderBy('id_jadwal')
            ->chunk(500, function ($schedules) {
                foreach ($schedules as $schedule) {
                    $lecturerIds = DB::table('mata_kuliah_dosen')
                        ->where('id_mk', $schedule->id_mk)
                        ->pluck('id_dosen')
                        ->all() ?: [$schedule->id_dosen];
                    foreach ($lecturerIds as $lecturerId) {
                        DB::table('jadwal_dosen')->insertOrIgnore([
                            'id_jadwal' => $schedule->id_jadwal,
                            'id_dosen' => $lecturerId,
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_dosen');
    }
};
