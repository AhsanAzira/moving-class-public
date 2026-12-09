<?php

use App\Support\SemesterCalendarFile;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        Schema::table('app_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('app_settings', 'tanggal_mulai_ganjil')) {
                $table->date('tanggal_mulai_ganjil')->nullable();
            }
            if (! Schema::hasColumn('app_settings', 'tanggal_mulai_genap')) {
                $table->date('tanggal_mulai_genap')->nullable();
            }
        });

        $dates = app(SemesterCalendarFile::class)->read();
        DB::table('app_settings')
            ->where('id_pengaturan', 1)
            ->update([
                'tanggal_mulai_ganjil' => $dates['tanggal_mulai_ganjil'] ?? '2026-07-20',
                'tanggal_mulai_genap' => $dates['tanggal_mulai_genap'],
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        $columns = array_values(array_filter(
            ['tanggal_mulai_ganjil', 'tanggal_mulai_genap'],
            fn(string $column): bool => Schema::hasColumn('app_settings', $column)
        ));

        if ($columns) {
            Schema::table('app_settings', function (Blueprint $table) use ($columns): void {
                $table->dropColumn($columns);
            });
        }
    }
};
