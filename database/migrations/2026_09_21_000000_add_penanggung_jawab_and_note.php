<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ruangan', function (Blueprint $table) {
            if (! Schema::hasColumn('ruangan', 'penanggung_jawab')) {
                $table->string('penanggung_jawab')->nullable()->after('catatan');
            }
            if (! Schema::hasColumn('ruangan', 'no_hp')) {
                $table->string('no_hp', 30)->nullable()->after('penanggung_jawab');
            }
        });

        Schema::table('jadwal', function (Blueprint $table) {
            if (! Schema::hasColumn('jadwal', 'catatan')) {
                $table->string('catatan', 255)->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ruangan', function (Blueprint $table) {
            if (Schema::hasColumn('ruangan', 'no_hp')) {
                $table->dropColumn('no_hp');
            }
            if (Schema::hasColumn('ruangan', 'penanggung_jawab')) {
                $table->dropColumn('penanggung_jawab');
            }
        });

        Schema::table('jadwal', function (Blueprint $table) {
            if (Schema::hasColumn('jadwal', 'catatan')) {
                $table->dropColumn('catatan');
            }
        });
    }
};
