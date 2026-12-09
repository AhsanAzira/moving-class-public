<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jadwal') && ! Schema::hasColumn('jadwal', 'semester_akademik')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->string('semester_akademik', 30)->default('Semester Ganjil')->after('tanggal');
            });
        }

        if (! Schema::hasTable('app_settings')) {
            Schema::create('app_settings', function (Blueprint $table): void {
                $table->id('id_pengaturan');
                $table->string('semester_aktif', 30)->default('Semester Ganjil');
                $table->timestamps();
            });
        }

        if (! DB::table('app_settings')->where('id_pengaturan', 1)->exists()) {
            DB::table('app_settings')->insert([
                'id_pengaturan' => 1,
                'semester_aktif' => 'Semester Ganjil',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('jadwal') && Schema::hasColumn('jadwal', 'semester_akademik')) {
            Schema::table('jadwal', function (Blueprint $table): void {
                $table->dropColumn('semester_akademik');
            });
        }

        Schema::dropIfExists('app_settings');
    }
};
