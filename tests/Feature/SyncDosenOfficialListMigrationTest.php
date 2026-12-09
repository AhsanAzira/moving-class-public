<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SyncDosenOfficialListMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
            $table->timestamps();
        });
        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk');
            $table->unsignedBigInteger('id_prodi')->nullable();
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_mk', 'id_dosen']);
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->timestamps();
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_jadwal', 'id_dosen']);
        });
    }

    protected function tearDown(): void
    {
        foreach (['jadwal_dosen', 'jadwal', 'mata_kuliah_dosen', 'mata_kuliah', 'prodi', 'dosen'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_combined_names_split_into_course_and_schedule_links_and_table_matches_official_list(): void
    {
        $master = json_decode(
            file_get_contents(database_path('data/moving_class.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $officialNames = $master['lecturers'];
        $migration = require database_path('migrations/2026_09_30_040000_sync_dosen_to_official_list.php');

        $sourceCourse = null;
        $sourceLecturers = [];
        foreach ($master['courses'] as $course) {
            foreach ($course['lecturers'] ?? [] as $lecturer) {
                $sourceLecturers = array_merge($sourceLecturers, $migration->resolveNames((string) $lecturer));
            }
            if ($sourceLecturers !== []) {
                $sourceCourse = $course;
                break;
            }
        }
        self::assertNotNull($sourceCourse);
        $sourceLecturers = array_values(array_unique($sourceLecturers));

        $combined = implode(' ', \array_slice($officialNames, 0, 2));
        $combinedId = DB::table('dosen')->insertGetId([
            'nama_dosen' => $combined,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => $sourceCourse['prodi']],
        ]);
        DB::table('mata_kuliah')->insert([
            ['id_mk' => 1, 'nama_mk' => 'Combined Source Course', 'id_prodi' => 1],
            ['id_mk' => 2, 'nama_mk' => 'No Source Course', 'id_prodi' => 1],
            ['id_mk' => 3, 'nama_mk' => $sourceCourse['name'], 'id_prodi' => 1],
        ]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 1, 'id_dosen' => $combinedId]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_dosen' => $combinedId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 1, 'id_dosen' => $combinedId]);

        $fallbackId = DB::table('dosen')->insertGetId([
            'nama_dosen' => 'Dosen belum ditentukan',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 2, 'id_dosen' => $fallbackId]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 3, 'id_dosen' => $fallbackId]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 2,
            'id_mk' => 2,
            'id_dosen' => $fallbackId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 2, 'id_dosen' => $fallbackId]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 3,
            'id_mk' => 3,
            'id_dosen' => $fallbackId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 3, 'id_dosen' => $fallbackId]);

        self::assertSame([
            $officialNames[0],
            $officialNames[1],
        ], $migration->resolveNames($combined));
        $migration->up();

        self::assertSame(\count($officialNames), DB::table('dosen')->count());
        self::assertSame(2, DB::table('mata_kuliah_dosen')->where('id_mk', 1)->count());
        self::assertSame(2, DB::table('jadwal_dosen')->where('id_jadwal', 1)->count());
        self::assertSame(0, DB::table('dosen')->where('id_dosen', $combinedId)->where('nama_dosen', $combined)->count());
        self::assertSame(0, DB::table('dosen')->where('id_dosen', $fallbackId)->count());
        self::assertSame(0, DB::table('mata_kuliah_dosen')->where('id_mk', 2)->count());
        self::assertNull(DB::table('jadwal')->where('id_jadwal', 2)->value('id_dosen'));
        self::assertSame(0, DB::table('jadwal_dosen')->where('id_jadwal', 2)->count());
        self::assertSame(\count($sourceLecturers), DB::table('mata_kuliah_dosen')->where('id_mk', 3)->count());
        self::assertSame(\count($sourceLecturers), DB::table('jadwal_dosen')->where('id_jadwal', 3)->count());
    }
}
