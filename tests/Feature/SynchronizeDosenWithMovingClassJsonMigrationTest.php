<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SynchronizeDosenWithMovingClassJsonMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
            $table->timestamps();
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_mk', 'id_dosen']);
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_jadwal', 'id_dosen']);
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_dosen')->nullable();
        });
    }

    protected function tearDown(): void
    {
        foreach (['jadwal_dosen', 'jadwal', 'mata_kuliah_dosen', 'dosen'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_it_synchronizes_the_roster_and_preserves_matching_relations(): void
    {
        $officialNames = json_decode(
            file_get_contents(database_path('data/moving_class.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        )['lecturers'];

        $officialId = DB::table('dosen')->insertGetId([
            'nama_dosen' => $officialNames[0],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $aliasId = DB::table('dosen')->insertGetId([
            'nama_dosen' => $officialNames[1],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $obsoleteId = DB::table('dosen')->insertGetId([
            'nama_dosen' => 'Dosen Lama Tidak Terdaftar',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('mata_kuliah_dosen')->insert([
            ['id_mk' => 10, 'id_dosen' => $officialId],
            ['id_mk' => 11, 'id_dosen' => $aliasId],
            ['id_mk' => 12, 'id_dosen' => $obsoleteId],
        ]);
        DB::table('jadwal')->insert([
            ['id_jadwal' => 20, 'id_dosen' => $aliasId],
            ['id_jadwal' => 21, 'id_dosen' => $obsoleteId],
        ]);
        DB::table('jadwal_dosen')->insert([
            ['id_jadwal' => 20, 'id_dosen' => $aliasId],
            ['id_jadwal' => 21, 'id_dosen' => $obsoleteId],
        ]);

        $migration = require database_path('migrations/2026_10_08_113530_synchronize_dosen_with_moving_class_json.php');
        $migration->up();

        $officialNames = json_decode(
            file_get_contents(database_path('data/moving_class.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        )['lecturers'];

        self::assertSame(count($officialNames), DB::table('dosen')->count());
        self::assertSame([], DB::table('dosen')->whereNotIn('nama_dosen', $officialNames)->pluck('nama_dosen')->all());
        self::assertDatabaseHas('mata_kuliah_dosen', ['id_mk' => 10, 'id_dosen' => $officialId]);
        self::assertDatabaseHas('mata_kuliah_dosen', ['id_mk' => 11, 'id_dosen' => $aliasId]);
        self::assertDatabaseMissing('mata_kuliah_dosen', ['id_mk' => 12]);
        self::assertDatabaseHas('jadwal_dosen', ['id_jadwal' => 20, 'id_dosen' => $aliasId]);
        self::assertDatabaseMissing('jadwal_dosen', ['id_jadwal' => 21]);
        self::assertNull(DB::table('jadwal')->where('id_jadwal', 21)->value('id_dosen'));
        self::assertDatabaseMissing('dosen', ['id_dosen' => $obsoleteId]);
    }
}
