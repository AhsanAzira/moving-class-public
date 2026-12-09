<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RenameProgramStudiesMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi')->unique();
            $table->timestamps();
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->unsignedBigInteger('id_prodi')->nullable();
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->unsignedBigInteger('id_prodi')->nullable();
        });
    }

    protected function tearDown(): void
    {
        foreach (['mata_kuliah', 'rombel', 'prodi'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_renames_programs_and_preserves_ids_and_relationships(): void
    {
        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => 'STr Gizi dan Dietetika'],
            ['id_prodi' => 2, 'nama_prodi' => 'D3 Gigi'],
            ['id_prodi' => 3, 'nama_prodi' => 'STr Keperawatan Gigi'],
        ]);
        DB::table('rombel')->insert(['id_rombel' => 10, 'id_prodi' => 1]);
        DB::table('mata_kuliah')->insert(['id_mk' => 20, 'id_prodi' => 2]);

        $migration = require database_path('migrations/2026_09_30_050000_rename_program_studies.php');
        $migration->up();

        self::assertSame('STr Gizi', DB::table('prodi')->where('id_prodi', 1)->value('nama_prodi'));
        self::assertSame('D3 Kesehatan Gigi', DB::table('prodi')->where('id_prodi', 2)->value('nama_prodi'));
        self::assertSame('STr Kesehatan Gigi', DB::table('prodi')->where('id_prodi', 3)->value('nama_prodi'));
        self::assertSame(1, DB::table('rombel')->where('id_rombel', 10)->value('id_prodi'));
        self::assertSame(2, DB::table('mata_kuliah')->where('id_mk', 20)->value('id_prodi'));
    }

    public function test_consolidates_old_program_into_existing_new_program(): void
    {
        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => 'D3 Gigi'],
            ['id_prodi' => 2, 'nama_prodi' => 'D3 Kesehatan Gigi'],
        ]);
        DB::table('rombel')->insert(['id_rombel' => 10, 'id_prodi' => 1]);

        $migration = require database_path('migrations/2026_09_30_050000_rename_program_studies.php');
        $migration->up();

        self::assertSame(1, DB::table('prodi')->count());
        self::assertSame(2, DB::table('rombel')->where('id_rombel', 10)->value('id_prodi'));
    }
}
