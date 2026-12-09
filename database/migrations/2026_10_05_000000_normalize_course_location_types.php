<?php

use App\Support\CourseLocationTypes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mata_kuliah') || ! Schema::hasColumn('mata_kuliah', 'jenis_tempat')) {
            return;
        }

        DB::table('mata_kuliah')->select('id_mk', 'jenis_tempat')->orderBy('id_mk')->get()
            ->each(function (object $course): void {
                DB::table('mata_kuliah')->where('id_mk', $course->id_mk)->update([
                    'jenis_tempat' => CourseLocationTypes::encode(CourseLocationTypes::normalize($course->jenis_tempat)),
                ]);
            });
    }

    public function down(): void
    {
        // Data lama sudah dinormalisasi; pemetaan balik akan kehilangan informasi.
    }
};
