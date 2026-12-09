<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduleController;
use App\Support\CourseLecturerDisplay;
use App\Support\ScheduleJsonFile;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MasterCourseLecturerUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-01 09:00:00');

        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi')->nullable();
        });
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedSmallInteger('semester')->nullable();
            $table->unsignedInteger('sks');
            $table->string('metode');
            $table->string('jenis_tempat');
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_mk', 'id_dosen']);
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->string('nama_kelas');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedSmallInteger('semester')->nullable();
            $table->unsignedInteger('jumlah_mahasiswa');
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->unsignedInteger('kapasitas');
            $table->string('jenis')->default('Teori');
            $table->string('status');
            $table->text('catatan')->nullable();
        });
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen')->nullable();
            $table->unsignedBigInteger('id_rombel')->nullable();
            $table->unsignedBigInteger('id_ruangan')->nullable();
            $table->date('tanggal');
            $table->string('hari')->nullable();
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->string('semester_akademik')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_jadwal', 'id_dosen']);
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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (['schedule_activity_logs', 'jadwal_dosen', 'jadwal', 'app_settings', 'ruangan', 'rombel', 'mata_kuliah_dosen', 'mata_kuliah', 'dosen', 'prodi'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_course_lecturer_update_only_changes_schedules_in_selected_rombel(): void
    {
        $this->seedCourseAndLecturers();
        DB::table('jadwal')->insert([
            ['id_jadwal' => 1, 'id_mk' => 1, 'id_dosen' => 1, 'id_rombel' => 1, 'tanggal' => '2026-10-05', 'jam_mulai' => '08:00', 'jam_selesai' => '09:40'],
            ['id_jadwal' => 2, 'id_mk' => 1, 'id_dosen' => 1, 'id_rombel' => 1, 'tanggal' => '2026-10-12', 'jam_mulai' => '08:00', 'jam_selesai' => '09:40'],
            ['id_jadwal' => 3, 'id_mk' => 1, 'id_dosen' => 1, 'id_rombel' => 2, 'tanggal' => '2026-10-19', 'jam_mulai' => '08:00', 'jam_selesai' => '09:40'],
        ]);
        DB::table('jadwal_dosen')->insert([
            ['id_jadwal' => 1, 'id_dosen' => 1],
            ['id_jadwal' => 2, 'id_dosen' => 1],
            ['id_jadwal' => 3, 'id_dosen' => 1],
        ]);

        app(ScheduleController::class)->updateMataKuliah(Request::create('/master/mata-kuliah', 'PUT', $this->payload([2])));

        self::assertSame([1], DB::table('mata_kuliah_dosen')->where('id_mk', 1)->pluck('id_dosen')->map(fn ($id) => (int) $id)->all());
        self::assertSame([2, 2, 1], DB::table('jadwal')->orderBy('id_jadwal')->pluck('id_dosen')->map(fn ($id) => (int) $id)->all());
        self::assertSame([2, 2, 1], DB::table('jadwal_dosen')->orderBy('id_jadwal')->pluck('id_dosen')->map(fn ($id) => (int) $id)->all());
        self::assertSame(['Teori', 'Praktik'], json_decode(DB::table('mata_kuliah')->where('id_mk', 1)->value('metode'), true));
        self::assertSame('Kelas', DB::table('mata_kuliah')->where('id_mk', 1)->value('jenis_tempat'));
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['metode' => 'Praktikum']);
        DB::table('mata_kuliah')->where('id_mk', 2)->update(['metode' => 'Teori/praktik']);
        $methodMigration = require database_path('migrations/2026_10_05_020000_normalize_course_teaching_methods.php');
        $methodMigration->up();
        self::assertSame(['Praktik'], json_decode(DB::table('mata_kuliah')->where('id_mk', 1)->value('metode'), true));
        self::assertSame(['Teori', 'Praktik'], json_decode(DB::table('mata_kuliah')->where('id_mk', 2)->value('metode'), true));
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['jenis_tempat' => 'kelas']);
        DB::table('mata_kuliah')->where('id_mk', 2)->update(['jenis_tempat' => 'DARING']);
        DB::table('mata_kuliah')->insert([
            'id_mk' => 3,
            'nama_mk' => 'Mata Kuliah Lab',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'Teori',
            'jenis_tempat' => 'Lab. Preklinik',
        ]);

        $migration = require database_path('migrations/2026_10_05_010000_reclassify_course_location_types.php');
        $migration->up();

        self::assertSame(['Kelas'], json_decode(DB::table('mata_kuliah')->where('id_mk', 1)->value('jenis_tempat'), true));
        self::assertSame(['Daring'], json_decode(DB::table('mata_kuliah')->where('id_mk', 2)->value('jenis_tempat'), true));
        self::assertSame(['Lab'], json_decode(DB::table('mata_kuliah')->where('id_mk', 3)->value('jenis_tempat'), true));

        $singleLocationMigration = require database_path('migrations/2026_10_05_030000_store_single_course_location_type.php');
        $singleLocationMigration->up();
        self::assertSame('Kelas', DB::table('mata_kuliah')->where('id_mk', 1)->value('jenis_tempat'));
        self::assertSame('Daring', DB::table('mata_kuliah')->where('id_mk', 2)->value('jenis_tempat'));
        self::assertSame('Lab', DB::table('mata_kuliah')->where('id_mk', 3)->value('jenis_tempat'));
    }

    public function test_course_lecturer_update_allows_time_conflicts(): void
    {
        $this->seedCourseAndLecturers();
        DB::table('jadwal')->insert([
            ['id_jadwal' => 1, 'id_mk' => 1, 'id_dosen' => 1, 'id_rombel' => 1, 'tanggal' => '2026-10-05', 'jam_mulai' => '08:00', 'jam_selesai' => '09:40'],
            ['id_jadwal' => 2, 'id_mk' => 2, 'id_dosen' => 2, 'id_rombel' => 2, 'tanggal' => '2026-10-05', 'jam_mulai' => '09:30', 'jam_selesai' => '11:10'],
        ]);
        DB::table('jadwal_dosen')->insert([
            ['id_jadwal' => 1, 'id_dosen' => 1],
            ['id_jadwal' => 2, 'id_dosen' => 2],
        ]);

        app(ScheduleController::class)->updateMataKuliah(Request::create('/master/mata-kuliah', 'PUT', $this->payload([2])));

        self::assertSame([2], DB::table('mata_kuliah_dosen')->where('id_mk', 1)->pluck('id_dosen')->map(fn ($id) => (int) $id)->all());
        self::assertSame(2, (int) DB::table('jadwal')->where('id_jadwal', 1)->value('id_dosen'));
        self::assertSame(2, (int) DB::table('jadwal_dosen')->where('id_jadwal', 1)->value('id_dosen'));
    }

    public function test_course_scheduling_details_cannot_change_when_schedules_exist(): void
    {
        $this->seedCourseAndLecturers();
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
        ]);

        app(ScheduleController::class)->updateMataKuliah(Request::create(
            '/master/mata-kuliah',
            'PUT',
            array_merge($this->payload([2]), ['sks' => 4])
        ));

        self::assertSame(2, (int) DB::table('mata_kuliah')->where('id_mk', 1)->value('sks'));
        self::assertSame(1, (int) DB::table('jadwal')->where('id_jadwal', 1)->count());
        self::assertSame([1], DB::table('mata_kuliah_dosen')->where('id_mk', 1)->pluck('id_dosen')->map(fn ($id) => (int) $id)->all());
    }

    public function test_scheduled_course_cannot_move_to_an_incompatible_room_type_or_semester(): void
    {
        $this->seedCourseAndLecturers();
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
        ]);

        app(ScheduleController::class)->updateMataKuliah(Request::create(
            '/master/mata-kuliah',
            'PUT',
            array_merge($this->payload([2]), ['semester' => 3])
        ));
        app(ScheduleController::class)->updateMataKuliah(Request::create(
            '/master/mata-kuliah',
            'PUT',
            array_merge($this->payload([2]), ['metode' => ['Praktik'], 'jenis_tempat' => 'Lab'])
        ));

        self::assertSame(1, (int) DB::table('mata_kuliah')->where('id_mk', 1)->value('semester'));
        self::assertSame('Kelas', DB::table('mata_kuliah')->where('id_mk', 1)->value('jenis_tempat'));
        self::assertSame('Teori', DB::table('ruangan')->where('id_ruangan', 1)->value('jenis'));
    }

    public function test_room_type_cannot_be_changed_when_it_would_invalidate_existing_course_schedules(): void
    {
        $this->seedCourseAndLecturers();
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
        ]);

        app(ScheduleController::class)->updateRuangan(Request::create('/master/ruangan', 'PUT', [
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
            'kapasitas' => 30,
            'jenis' => 'Praktik',
        ]));

        self::assertSame('Teori', DB::table('ruangan')->where('id_ruangan', 1)->value('jenis'));
        self::assertSame(1, (int) DB::table('jadwal')->where('id_jadwal', 1)->count());
    }

    public function test_schedule_can_be_edited_without_a_lecturer_and_shows_fallback_label(): void
    {
        $this->seedCourseAndLecturers();
        $this->mock(ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);
        DB::table('app_settings')->insert(['id_pengaturan' => 1, 'semester_aktif' => 'Semester Ganjil']);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_dosen' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
            'semester_akademik' => 'Semester Ganjil',
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 1, 'id_dosen' => 1]);

        $response = app(ScheduleController::class)->updateDrop(Request::create('/jadwal/update-drop', 'POST', [
            'id' => 1,
            'tanggal' => '2026-10-06',
            'jam_mulai' => '08:00',
            'id_ruangan' => 1,
            'id_dosen' => [],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertNull(DB::table('jadwal')->where('id_jadwal', 1)->value('id_dosen'));
        self::assertSame(0, DB::table('jadwal_dosen')->where('id_jadwal', 1)->count());

        $scheduleRows = collect([(object) ['id_jadwal' => 1, 'id_dosen' => null]]);
        app(CourseLecturerDisplay::class)->attach($scheduleRows);
        self::assertSame('Dosen belum ditentukan', $scheduleRows->first()->nama_dosen);
    }

    public function test_running_schedule_can_be_moved_to_another_room_without_changing_its_time(): void
    {
        Carbon::setTestNow('2026-10-05 10:30:00');
        $this->seedCourseAndLecturers();
        $this->mock(ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();
        DB::table('app_settings')->insert(['id_pengaturan' => 1, 'semester_aktif' => 'Semester Ganjil']);
        DB::table('ruangan')->insert([
            ['id_ruangan' => 1, 'nama_ruangan' => 'Ruang Lama', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
            ['id_ruangan' => 2, 'nama_ruangan' => 'Ruang Baru', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_dosen' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
            'semester_akademik' => 'Semester Ganjil',
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 1, 'id_dosen' => 1]);

        $response = app(ScheduleController::class)->updateDrop(Request::create('/jadwal/update-drop', 'POST', [
            'id' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '10:00',
            'id_ruangan' => 2,
            'id_dosen' => [1],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, (int) DB::table('jadwal')->where('id_jadwal', 1)->value('id_ruangan'));
        self::assertSame('10:00', DB::table('jadwal')->where('id_jadwal', 1)->value('jam_mulai'));
    }

    public function test_running_schedule_can_be_moved_to_a_future_time(): void
    {
        Carbon::setTestNow('2026-10-05 10:30:00');
        $this->seedCourseAndLecturers();
        $this->mock(ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();
        DB::table('app_settings')->insert(['id_pengaturan' => 1, 'semester_aktif' => 'Semester Ganjil']);
        DB::table('ruangan')->insert([
            ['id_ruangan' => 1, 'nama_ruangan' => 'Ruang Lama', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
            ['id_ruangan' => 2, 'nama_ruangan' => 'Ruang Baru', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_dosen' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
            'semester_akademik' => 'Semester Ganjil',
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 1, 'id_dosen' => 1]);

        $response = app(ScheduleController::class)->updateDrop(Request::create('/jadwal/update-drop', 'POST', [
            'id' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '11:00',
            'id_ruangan' => 2,
            'id_dosen' => [1],
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(2, (int) DB::table('jadwal')->where('id_jadwal', 1)->value('id_ruangan'));
        self::assertSame('11:00', DB::table('jadwal')->where('id_jadwal', 1)->value('jam_mulai'));
    }

    public function test_running_schedule_cannot_be_moved_to_a_time_that_has_already_started(): void
    {
        Carbon::setTestNow('2026-10-05 10:30:00');
        $this->seedCourseAndLecturers();
        DB::table('app_settings')->insert(['id_pengaturan' => 1, 'semester_aktif' => 'Semester Ganjil']);
        DB::table('ruangan')->insert([
            ['id_ruangan' => 1, 'nama_ruangan' => 'Ruang Lama', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
            ['id_ruangan' => 2, 'nama_ruangan' => 'Ruang Baru', 'kapasitas' => 30, 'jenis' => 'Teori', 'status' => 'Aktif'],
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_dosen' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
            'semester_akademik' => 'Semester Ganjil',
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 1, 'id_dosen' => 1]);

        $response = app(ScheduleController::class)->updateDrop(Request::create('/jadwal/update-drop', 'POST', [
            'id' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '10:05',
            'id_ruangan' => 2,
            'id_dosen' => [1],
        ]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(1, (int) DB::table('jadwal')->where('id_jadwal', 1)->value('id_ruangan'));
        self::assertSame('10:00', DB::table('jadwal')->where('id_jadwal', 1)->value('jam_mulai'));
    }

    public function test_running_schedule_can_be_deleted(): void
    {
        Carbon::setTestNow('2026-10-05 10:30:00');
        $this->seedCourseAndLecturers();
        $this->mock(ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();
        DB::table('app_settings')->insert(['id_pengaturan' => 1, 'semester_aktif' => 'Semester Ganjil']);
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Lama',
            'kapasitas' => 30,
            'jenis' => 'Teori',
            'status' => 'Aktif',
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_dosen' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-05',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
            'semester_akademik' => 'Semester Ganjil',
        ]);

        app(ScheduleController::class)->destroy(Request::create('/jadwal/hapus/1', 'POST'), 1);

        self::assertSame(0, DB::table('jadwal')->where('id_jadwal', 1)->count());
    }

    private function seedCourseAndLecturers(): void
    {
        DB::table('prodi')->insert(['id_prodi' => 1, 'nama_prodi' => 'Prodi Uji']);
        DB::table('dosen')->insert([
            ['id_dosen' => 1, 'nama_dosen' => 'Dosen Lama'],
            ['id_dosen' => 2, 'nama_dosen' => 'Dosen Baru'],
        ]);
        DB::table('mata_kuliah')->insert([
            ['id_mk' => 1, 'nama_mk' => 'Mata Kuliah Uji', 'id_prodi' => 1, 'semester' => 1, 'sks' => 2, 'metode' => 'Teori', 'jenis_tempat' => 'Kelas'],
            ['id_mk' => 2, 'nama_mk' => 'Mata Kuliah Lain', 'id_prodi' => 1, 'semester' => 1, 'sks' => 2, 'metode' => 'Teori', 'jenis_tempat' => 'Kelas'],
        ]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 1, 'id_dosen' => 1]);
        DB::table('rombel')->insert([
            ['id_rombel' => 1, 'nama_kelas' => 'D3 Bid Sem. 1 A', 'id_prodi' => 1, 'semester' => 1, 'jumlah_mahasiswa' => 20],
            ['id_rombel' => 2, 'nama_kelas' => 'D3 Bid Sem. 1 B', 'id_prodi' => 1, 'semester' => 1, 'jumlah_mahasiswa' => 20],
        ]);
    }

    private function payload(array $lecturerIds): array
    {
        return [
            'id_mk' => 1,
            'nama_mk' => 'Mata Kuliah Uji',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'both',
            'jenis_tempat' => 'Kelas',
            'id_dosen' => $lecturerIds,
        ];
    }
}
