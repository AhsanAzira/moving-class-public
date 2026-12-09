<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduleController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class ScheduleBlockedRoomTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan')->nullable();
            $table->text('catatan')->nullable();
        });
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
        });
        DB::table('app_settings')->insert([
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Ganjil',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('ruangan');
        Schema::dropIfExists('app_settings');
        parent::tearDown();
    }

    public function test_regular_room_notes_do_not_make_rooms_block_only(): void
    {
        DB::table('ruangan')->insert([
            ['id_ruangan' => 1, 'catatan' => 'GEDUNG C - Lantai 3'],
            ['id_ruangan' => 2, 'catatan' => 'Dipakai blok hanya minggu ke 9-10'],
        ]);

        $controller = new ScheduleController();
        $method = new ReflectionMethod(ScheduleController::class, 'blokRoomIds');
        $method->setAccessible(true);

        self::assertSame([2], $method->invoke($controller, Carbon::parse('2026-09-14')));
    }

    public function test_laboratories_are_not_hidden_from_the_schedule_room_grid(): void
    {
        DB::table('ruangan')->insert([
            ['id_ruangan' => 3, 'nama_ruangan' => 'Lab. Diet'],
            ['id_ruangan' => 4, 'nama_ruangan' => 'Lab. Mikro'],
            ['id_ruangan' => 5, 'nama_ruangan' => 'B4.03'],
        ]);

        $controller = new ScheduleController();
        $method = new ReflectionMethod(ScheduleController::class, 'ruanganTersembunyiIds');
        $method->setAccessible(true);

        self::assertSame([5], $method->invoke($controller));
    }

    public function test_online_courses_cannot_be_assigned_to_physical_rooms(): void
    {
        $controller = new ScheduleController();
        $method = new ReflectionMethod(ScheduleController::class, 'ruanganSesuaiMetodeMataKuliah');
        $method->setAccessible(true);

        self::assertFalse($method->invoke($controller, 'Teori', '["Teori"]', 'Daring'));
        self::assertFalse($method->invoke($controller, 'Praktik', '["Praktik"]', 'Daring'));
    }
}
