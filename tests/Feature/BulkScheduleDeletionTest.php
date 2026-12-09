<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduleController;
use App\Support\ScheduleJsonFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BulkScheduleDeletionTest extends TestCase
{
    private string $scheduleJsonPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scheduleJsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('schedule-json-', true) . '.json';
        app()->instance(ScheduleJsonFile::class, new ScheduleJsonFile($this->scheduleJsonPath));
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
        });
        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->unsignedBigInteger('id_prodi');
            $table->string('nama_kelas')->default('Kelas Uji');
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk')->default('Mata Kuliah Uji');
            $table->unsignedInteger('sks')->default(2);
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan')->default('Ruang Uji');
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_mk')->default(1);
            $table->unsignedBigInteger('id_dosen')->nullable();
            $table->unsignedBigInteger('id_rombel');
            $table->unsignedBigInteger('id_ruangan')->default(1);
            $table->date('tanggal');
            $table->string('semester_akademik');
            $table->string('hari')->default('Senin');
            $table->time('jam_mulai')->default('08:00:00');
            $table->time('jam_selesai')->default('09:40:00');
            $table->string('status')->nullable();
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

        DB::table('app_settings')->insert(['id_pengaturan' => 1, 'semester_aktif' => 'Semester Ganjil']);
        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => 'Prodi Satu'],
            ['id_prodi' => 2, 'nama_prodi' => 'Prodi Dua'],
        ]);
        DB::table('rombel')->insert([
            ['id_rombel' => 1, 'id_prodi' => 1, 'nama_kelas' => 'Kelas Satu'],
            ['id_rombel' => 2, 'id_prodi' => 2, 'nama_kelas' => 'Kelas Dua'],
        ]);
        DB::table('mata_kuliah')->insert(['id_mk' => 1, 'nama_mk' => 'Mata Kuliah Uji', 'sks' => 2]);
        DB::table('ruangan')->insert(['id_ruangan' => 1, 'nama_ruangan' => 'Ruang Uji']);
    }

    protected function tearDown(): void
    {
        if (is_file($this->scheduleJsonPath)) {
            unlink($this->scheduleJsonPath);
        }
        foreach (['schedule_activity_logs', 'jadwal', 'ruangan', 'mata_kuliah', 'rombel', 'prodi', 'app_settings'] as $table) {
            Schema::dropIfExists($table);
        }
        parent::tearDown();
    }

    public function test_bulk_delete_for_one_prodi_is_limited_to_the_selected_week(): void
    {
        $this->insertSchedules([
            [1, 1, '2026-10-05', 'Semester Ganjil'],
            [2, 1, '2026-10-09', 'Semester Ganjil'],
            [3, 1, '2026-10-12', 'Semester Ganjil'],
            [4, 2, '2026-10-06', 'Semester Ganjil'],
            [5, 1, '2026-10-06', 'Semester Genap'],
        ]);

        app(ScheduleController::class)->destroyByPeriod(Request::create('/jadwal/hapus-periode', 'POST', [
            'id_prodi' => 1,
            'id_rombel' => 'all',
            'period' => 'week',
            'date' => '2026-10-07',
        ]));

        self::assertSame([3, 4, 5], DB::table('jadwal')->orderBy('id_jadwal')->pluck('id_jadwal')->map(fn($id) => (int) $id)->all());
        self::assertDatabaseHas('schedule_activity_logs', [
            'schedule_id' => 1,
            'action' => 'deleted',
            'reason' => 'Jadwal dihapus massal',
        ]);
        $jsonSchedules = json_decode(file_get_contents($this->scheduleJsonPath), true, 512, JSON_THROW_ON_ERROR);
        $jsonIds = array_column($jsonSchedules, 'id_jadwal');
        sort($jsonIds);
        self::assertSame([3, 4, 5], $jsonIds);

        app(ScheduleController::class)->destroyByPeriod(Request::create('/jadwal/hapus-periode', 'POST', [
            'id_prodi' => 1,
            'id_rombel' => 1,
            'period' => 'day',
            'date' => '2026-10-12',
        ]));

        self::assertSame([4, 5], DB::table('jadwal')->orderBy('id_jadwal')->pluck('id_jadwal')->map(fn($id) => (int) $id)->all());
        $jsonSchedules = json_decode(file_get_contents($this->scheduleJsonPath), true, 512, JSON_THROW_ON_ERROR);
        $jsonIds = array_column($jsonSchedules, 'id_jadwal');
        sort($jsonIds);
        self::assertSame([4, 5], $jsonIds);
    }

    public function test_bulk_delete_for_all_prodi_is_limited_to_the_selected_day(): void
    {
        $this->insertSchedules([
            [1, 1, '2026-10-06', 'Semester Ganjil'],
            [2, 2, '2026-10-06', 'Semester Ganjil'],
            [3, 1, '2026-10-07', 'Semester Ganjil'],
            [4, 2, '2026-10-06', 'Semester Genap'],
        ]);

        app(ScheduleController::class)->destroyByPeriod(Request::create('/jadwal/hapus-periode', 'POST', [
            'id_prodi' => 'all',
            'id_rombel' => 'all',
            'period' => 'day',
            'date' => '2026-10-06',
        ]));

        self::assertSame([3, 4], DB::table('jadwal')->orderBy('id_jadwal')->pluck('id_jadwal')->map(fn($id) => (int) $id)->all());
        $this->insertSchedules([
            [1, 1, '2026-10-06', 'Semester Ganjil'],
            [2, 2, '2026-10-06', 'Semester Ganjil'],
        ]);

        app(ScheduleController::class)->destroyByPeriod(Request::create('/jadwal/hapus-periode', 'POST', [
            'id_prodi' => 'all',
            'id_rombel' => 1,
            'period' => 'day',
            'date' => '2026-10-06',
        ]));

        self::assertSame([2, 3, 4], DB::table('jadwal')->orderBy('id_jadwal')->pluck('id_jadwal')->map(fn($id) => (int) $id)->all());
    }

    public function test_bulk_delete_for_sixteen_weeks_uses_the_displayed_semester_window(): void
    {
        $this->insertSchedules([
            [1, 1, '2026-07-20', 'Semester Ganjil'],
            [2, 2, '2026-11-06', 'Semester Ganjil'],
            [3, 1, '2026-11-09', 'Semester Ganjil'],
            [4, 1, '2026-10-06', 'Semester Genap'],
        ]);

        app(ScheduleController::class)->destroyByPeriod(Request::create('/jadwal/hapus-periode', 'POST', [
            'id_prodi' => 'all',
            'id_rombel' => 'all',
            'period' => 'all',
        ]));

        self::assertSame([3, 4], DB::table('jadwal')->orderBy('id_jadwal')->pluck('id_jadwal')->map(fn($id) => (int) $id)->all());
    }

    public function test_deleting_one_schedule_removes_it_from_the_json_mirror(): void
    {
        $this->insertSchedules([
            [1, 1, '2026-10-06', 'Semester Ganjil'],
        ]);

        app(ScheduleController::class)->destroy(Request::create('/jadwal/1/hapus', 'DELETE'), 1);

        self::assertSame(0, DB::table('jadwal')->count());
        self::assertDatabaseHas('schedule_activity_logs', [
            'schedule_id' => 1,
            'action' => 'deleted',
            'reason' => 'Jadwal dihapus',
        ]);
        self::assertSame([], json_decode(file_get_contents($this->scheduleJsonPath), true, 512, JSON_THROW_ON_ERROR));
    }

    private function insertSchedules(array $rows): void
    {
        foreach ($rows as [$id, $rombelId, $date, $semester]) {
            DB::table('jadwal')->insert([
                'id_jadwal' => $id,
                'id_mk' => 1,
                'id_dosen' => null,
                'id_rombel' => $rombelId,
                'id_ruangan' => 1,
                'tanggal' => $date,
                'semester_akademik' => $semester,
                'hari' => 'Senin',
                'jam_mulai' => '08:00:00',
                'jam_selesai' => '09:40:00',
                'status' => 'Aktif',
            ]);
        }
    }
}
