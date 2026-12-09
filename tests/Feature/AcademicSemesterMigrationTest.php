<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduleController;
use App\Support\SemesterCalendarFile;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class AcademicSemesterMigrationTest extends TestCase
{
    private string $semesterCalendarPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semesterCalendarPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('semester-calendar-', true) . '.json';
        app()->instance(SemesterCalendarFile::class, new SemesterCalendarFile($this->semesterCalendarPath));
        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi')->nullable();
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->string('nama_kelas')->nullable();
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan')->nullable();
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk')->nullable();
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->date('tanggal');
            $table->string('hari')->nullable();
            $table->time('jam_mulai')->nullable();
            $table->time('jam_selesai')->nullable();
            $table->unsignedBigInteger('id_mk')->nullable();
            $table->unsignedBigInteger('id_ruangan')->nullable();
            $table->unsignedBigInteger('id_rombel')->nullable();
            $table->unsignedBigInteger('id_dosen')->nullable();
            $table->timestamps();
        });
        Schema::create('schedule_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('schedule_id')->nullable();
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedBigInteger('id_ruangan')->nullable();
            $table->string('semester', 30)->nullable();
            $table->date('schedule_date')->nullable();
            $table->date('previous_date')->nullable();
            $table->string('action', 30);
            $table->string('reason', 100)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->text('before_data')->nullable();
            $table->text('after_data')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'tanggal' => '2026-09-14',
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
            'id_ruangan' => 1,
            'id_rombel' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->semesterCalendarPath)) {
            unlink($this->semesterCalendarPath);
        }
        Schema::dropIfExists('schedule_activity_logs');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('mata_kuliah');
        Schema::dropIfExists('ruangan');
        Schema::dropIfExists('rombel');
        Schema::dropIfExists('prodi');
        parent::tearDown();
    }

    public function test_existing_schedules_and_active_term_default_to_ganjil(): void
    {
        $migration = require database_path('migrations/2026_09_30_060000_add_academic_semester_to_schedules.php');
        $migration->up();

        self::assertSame('Semester Ganjil', DB::table('jadwal')->where('id_jadwal', 1)->value('semester_akademik'));
        self::assertSame('Semester Ganjil', DB::table('app_settings')->where('id_pengaturan', 1)->value('semester_aktif'));
    }

    public function test_admin_can_change_the_active_semester(): void
    {
        $migration = require database_path('migrations/2026_09_30_060000_add_academic_semester_to_schedules.php');
        $migration->up();

        app(ScheduleController::class)->updateActiveSemester(Request::create('/admin/semester', 'POST', [
            'semester_aktif' => 'Semester Genap',
        ]));

        self::assertSame('Semester Genap', DB::table('app_settings')->where('id_pengaturan', 1)->value('semester_aktif'));
    }

    public function test_admin_can_set_the_missing_genap_calendar_start_date(): void
    {
        $semesterMigration = require database_path('migrations/2026_09_30_060000_add_academic_semester_to_schedules.php');
        $semesterMigration->up();
        $calendarMigration = require database_path('migrations/2026_10_07_000000_add_semester_calendar_start_dates.php');
        $calendarMigration->up();

        $controller = app(ScheduleController::class);
        $controller->updateActiveSemester(Request::create('/admin/semester', 'POST', [
            'semester_aktif' => 'Semester Genap',
        ]));

        $response = $controller->setSemesterCalendarStart(Request::create('/admin/semester/kalender', 'POST', [
            'tanggal_mulai' => '2027-02-15',
        ]));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('2026-07-20', DB::table('app_settings')->value('tanggal_mulai_ganjil'));
        self::assertSame('2027-02-15', DB::table('app_settings')->value('tanggal_mulai_genap'));
        $persistedDates = app(SemesterCalendarFile::class)->read();
        self::assertSame('2026-07-20', $persistedDates['tanggal_mulai_ganjil']);
        self::assertSame('2027-02-15', $persistedDates['tanggal_mulai_genap']);

        DB::table('app_settings')->update([
            'tanggal_mulai_ganjil' => null,
            'tanggal_mulai_genap' => null,
        ]);
        $calendarMigration->up();
        self::assertSame('2026-07-20', DB::table('app_settings')->value('tanggal_mulai_ganjil'));
        self::assertSame('2027-02-15', DB::table('app_settings')->value('tanggal_mulai_genap'));

        $weekNumber = new ReflectionMethod(ScheduleController::class, 'mingguKeUntukTanggal');
        $weekNumber->setAccessible(true);
        self::assertSame(1, $weekNumber->invoke($controller, Carbon::parse('2027-02-15')));
        self::assertSame(16, $weekNumber->invoke($controller, Carbon::parse('2027-05-31')));
    }

    public function test_moving_semester_start_shifts_all_schedule_dates_and_weekdays(): void
    {
        $this->installSemesterCalendar();
        DB::table('jadwal')->insert([
            'id_jadwal' => 2,
            'tanggal' => '2027-02-15',
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
            'id_ruangan' => 2,
            'id_rombel' => 2,
            'semester_akademik' => 'Semester Genap',
        ]);

        $response = app(ScheduleController::class)->setSemesterCalendarStart(Request::create('/admin/semester/kalender', 'POST', [
            'tanggal_mulai' => '2026-07-27',
        ]));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('2026-09-21', DB::table('jadwal')->where('id_jadwal', 1)->value('tanggal'));
        self::assertSame('Senin', DB::table('jadwal')->where('id_jadwal', 1)->value('hari'));
        self::assertSame('2027-02-15', DB::table('jadwal')->where('id_jadwal', 2)->value('tanggal'));
        self::assertSame('2026-07-27', DB::table('app_settings')->value('tanggal_mulai_ganjil'));
    }

    public function test_moving_semester_start_is_rejected_when_it_conflicts_with_another_semester(): void
    {
        $this->installSemesterCalendar();
        DB::table('jadwal')->insert([
            'id_jadwal' => 2,
            'tanggal' => '2026-09-21',
            'hari' => 'Senin',
            'jam_mulai' => '08:30',
            'jam_selesai' => '10:10',
            'id_ruangan' => 1,
            'id_rombel' => 2,
            'semester_akademik' => 'Semester Genap',
        ]);

        app(ScheduleController::class)->setSemesterCalendarStart(Request::create('/admin/semester/kalender', 'POST', [
            'tanggal_mulai' => '2026-07-27',
        ]));

        self::assertSame('2026-09-14', DB::table('jadwal')->where('id_jadwal', 1)->value('tanggal'));
        self::assertSame('2026-07-20', DB::table('app_settings')->value('tanggal_mulai_ganjil'));
    }

    private function installSemesterCalendar(): void
    {
        $semesterMigration = require database_path('migrations/2026_09_30_060000_add_academic_semester_to_schedules.php');
        $semesterMigration->up();
        $calendarMigration = require database_path('migrations/2026_10_07_000000_add_semester_calendar_start_dates.php');
        $calendarMigration->up();
    }
}
