<?php

use App\Support\CourseTeachingMethods;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mata_kuliah') || ! Schema::hasColumn('mata_kuliah', 'metode')) {
            return;
        }

        DB::table('mata_kuliah')->select('id_mk', 'metode')->orderBy('id_mk')->get()
            ->each(function (object $course): void {
                DB::table('mata_kuliah')->where('id_mk', $course->id_mk)->update([
                    'metode' => CourseTeachingMethods::encode(CourseTeachingMethods::normalize($course->metode)),
                ]);
            });
    }

    public function down(): void
    {
        // Original spellings cannot be reconstructed after normalization.
    }
};
