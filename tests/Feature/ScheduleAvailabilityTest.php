<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduleController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ScheduleAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-12 09:00:00');

        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
            $table->date('tanggal_mulai_ganjil')->nullable();
            $table->date('tanggal_mulai_genap')->nullable();
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->text('catatan')->nullable();
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->boolean('aktif')->default(true);
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_ruangan');
            $table->unsignedBigInteger('id_rombel');
            $table->unsignedBigInteger('id_dosen')->nullable();
            $table->date('tanggal');
            $table->string('semester_akademik');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
        });

        DB::table('app_settings')->insert([
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Ganjil',
            'tanggal_mulai_ganjil' => '2026-07-20',
        ]);
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
        ]);
        DB::table('rombel')->insert([
            ['id_rombel' => 1, 'aktif' => true],
            ['id_rombel' => 2, 'aktif' => false],
        ]);
        DB::table('jadwal')->insert([
            [
                'id_jadwal' => 1,
                'id_ruangan' => 1,
                'id_rombel' => 1,
                'tanggal' => '2026-10-12',
                'semester_akademik' => 'Semester Ganjil',
                'jam_mulai' => '08:00',
                'jam_selesai' => '09:40',
            ],
            [
                'id_jadwal' => 2,
                'id_ruangan' => 1,
                'id_rombel' => 2,
                'tanggal' => '2026-10-12',
                'semester_akademik' => 'Semester Ganjil',
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:40',
            ],
            [
                'id_jadwal' => 3,
                'id_ruangan' => 1,
                'id_rombel' => 1,
                'tanggal' => '2026-10-12',
                'semester_akademik' => 'Semester Genap',
                'jam_mulai' => '12:00',
                'jam_selesai' => '13:40',
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (['jadwal', 'rombel', 'ruangan', 'app_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_availability_returns_only_active_schedules_in_the_selected_semester_and_date(): void
    {
        $response = app(ScheduleController::class)->availability(
            Request::create('/admin/jadwal/ketersediaan', 'GET', ['date' => '2026-10-12'])
        );

        $schedules = $response->getData(true)['schedules'];

        self::assertCount(1, $schedules);
        self::assertSame(1, $schedules[0]['id_jadwal']);
        self::assertSame(1, $schedules[0]['id_ruangan']);
        self::assertSame('08:00', $schedules[0]['jam_mulai']);
    }

    public function test_availability_rejects_dates_outside_the_active_semester_calendar(): void
    {
        $this->expectException(ValidationException::class);

        app(ScheduleController::class)->availability(
            Request::create('/admin/jadwal/ketersediaan', 'GET', ['date' => '2026-11-09'])
        );
    }
}
