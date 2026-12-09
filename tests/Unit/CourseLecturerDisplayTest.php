<?php

namespace Tests\Unit;

use App\Support\CourseLecturerDisplay;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CourseLecturerDisplayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_jadwal', 'id_dosen']);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('jadwal_dosen');
        Schema::dropIfExists('dosen');
        parent::tearDown();
    }

    public function test_multiple_lecturers_are_joined_on_one_existing_schedule_row(): void
    {
        DB::table('dosen')->insert([
            ['id_dosen' => 1, 'nama_dosen' => 'Dosen Contoh 001'],
            ['id_dosen' => 2, 'nama_dosen' => 'Dosen Contoh 002'],
        ]);
        DB::table('jadwal_dosen')->insert([
            ['id_jadwal' => 5, 'id_dosen' => 1],
            ['id_jadwal' => 5, 'id_dosen' => 2],
        ]);
        $scheduleRows = collect([
            (object) ['id_jadwal' => 5, 'id_mk' => 20, 'nama_mk' => 'Biomedik Dasar (P)', 'id_dosen' => 1],
        ]);

        $displayRows = (new CourseLecturerDisplay())->attach($scheduleRows);

        self::assertCount(1, $displayRows);
        self::assertSame([1, 2], $displayRows->first()->id_dosen_list);
        self::assertSame(
            'Dosen Contoh 001 & Dosen Contoh 002',
            $displayRows->first()->nama_dosen
        );
    }

    public function test_course_without_lecturer_uses_the_display_fallback(): void
    {
        $displayRows = (new CourseLecturerDisplay())->attach(collect([
            (object) ['id_jadwal' => 6, 'id_mk' => 30, 'nama_mk' => 'Unassigned course', 'id_dosen' => null],
        ]));

        self::assertCount(1, $displayRows);
        self::assertSame('Dosen belum ditentukan', $displayRows->first()->nama_dosen);
    }

    public function test_legacy_schedules_share_one_lecturer_lookup(): void
    {
        DB::table('dosen')->insert([
            ['id_dosen' => 3, 'nama_dosen' => 'Lecturer One'],
            ['id_dosen' => 4, 'nama_dosen' => 'Lecturer Two'],
        ]);
        $scheduleRows = collect([
            (object) ['id_jadwal' => 7, 'id_mk' => 30, 'id_dosen' => 3],
            (object) ['id_jadwal' => 8, 'id_mk' => 31, 'id_dosen' => 4],
        ]);
        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $displayRows = (new CourseLecturerDisplay())->attach($scheduleRows);

        self::assertSame(['Lecturer One', 'Lecturer Two'], $displayRows->pluck('nama_dosen')->all());
        self::assertSame(2, $queryCount);
    }
}
