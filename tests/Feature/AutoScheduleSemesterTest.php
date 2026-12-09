<?php

namespace Tests\Feature;

use App\Http\Controllers\ScheduleController;
use App\Support\ScheduleJsonFile;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AutoScheduleSemesterTest extends TestCase
{
    private string $scheduleJsonPath;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array']);
        $this->scheduleJsonPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('schedule-json-', true) . '.json';
        app()->instance(ScheduleJsonFile::class, new ScheduleJsonFile($this->scheduleJsonPath));

        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
            $table->date('tanggal_mulai_ganjil')->nullable();
            $table->date('tanggal_mulai_genap')->nullable();
        });
        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk');
            $table->unsignedBigInteger('id_prodi');
            $table->unsignedSmallInteger('semester');
            $table->unsignedInteger('sks');
            $table->string('metode')->default('["Teori"]');
            $table->string('jenis_tempat')->default('Kelas');
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
        });
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->string('nama_kelas');
            $table->unsignedBigInteger('id_prodi');
            $table->unsignedSmallInteger('semester');
            $table->unsignedInteger('jumlah_mahasiswa');
            $table->boolean('aktif')->default(true);
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->unsignedInteger('kapasitas');
            $table->string('jenis')->default('Teori');
            $table->string('status');
            $table->text('catatan')->nullable();
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen')->nullable();
            $table->unsignedBigInteger('id_kelas')->nullable();
            $table->unsignedBigInteger('id_rombel');
            $table->unsignedBigInteger('id_ruangan');
            $table->date('tanggal');
            $table->string('semester_akademik');
            $table->string('hari');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->string('status')->nullable();
            $table->timestamps();
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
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

        DB::table('app_settings')->insert([
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Ganjil',
            'tanggal_mulai_ganjil' => '2026-07-20',
            'tanggal_mulai_genap' => '2027-02-15',
        ]);
        DB::table('prodi')->insert(['id_prodi' => 1, 'nama_prodi' => 'Prodi Uji']);
        DB::table('mata_kuliah')->insert([
            ['id_mk' => 1, 'nama_mk' => 'MK Semester 1', 'id_prodi' => 1, 'semester' => 1, 'sks' => 3],
            ['id_mk' => 2, 'nama_mk' => 'MK Semester 2', 'id_prodi' => 1, 'semester' => 2, 'sks' => 5],
        ]);
        DB::table('mata_kuliah_dosen')->insert([
            ['id_mk' => 1, 'id_dosen' => 11],
            ['id_mk' => 2, 'id_dosen' => 22],
        ]);
        DB::table('dosen')->insert([
            ['id_dosen' => 11, 'nama_dosen' => 'Dosen Ganjil'],
            ['id_dosen' => 22, 'nama_dosen' => 'Dosen Genap'],
            ['id_dosen' => 12, 'nama_dosen' => 'Dosen Pendamping'],
            ['id_dosen' => 33, 'nama_dosen' => 'Dosen Prioritas'],
            ['id_dosen' => 44, 'nama_dosen' => 'Dosen Belum Ditentukan'],
        ]);
        DB::table('rombel')->insert([
            ['id_rombel' => 1, 'nama_kelas' => 'Kelas Ganjil', 'id_prodi' => 1, 'semester' => 1, 'jumlah_mahasiswa' => 20, 'aktif' => true],
            ['id_rombel' => 2, 'nama_kelas' => 'Kelas Genap', 'id_prodi' => 1, 'semester' => 2, 'jumlah_mahasiswa' => 20, 'aktif' => true],
        ]);
        DB::table('ruangan')->insert([
            'id_ruangan' => 1,
            'nama_ruangan' => 'Ruang Uji',
            'kapasitas' => 40,
            'status' => 'Aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if (is_file($this->scheduleJsonPath)) {
            unlink($this->scheduleJsonPath);
        }
        foreach (['schedule_activity_logs', 'jadwal_dosen', 'jadwal', 'ruangan', 'rombel', 'mata_kuliah_dosen', 'mata_kuliah', 'dosen', 'prodi', 'app_settings'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_auto_schedule_reads_odd_semester_courses_and_database_sks_package(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 1, 'id_dosen' => 12]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')->orderBy('jam_mulai')->get();
        self::assertCount(2, $created);
        self::assertSame([1, 1], $created->pluck('id_mk')->map(fn($id) => (int) $id)->all());
        self::assertSame(['09:55', '13:00'], $created->pluck('jam_mulai')->all());
        self::assertSame(['Semester Ganjil'], $created->pluck('semester_akademik')->unique()->all());
        $jsonSchedules = json_decode(file_get_contents($this->scheduleJsonPath), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(2, $jsonSchedules);
        self::assertSame([1, 2], array_column($jsonSchedules, 'id_jadwal'));
        self::assertSame(
            [11, 12, 11, 12],
            DB::table('jadwal_dosen')->orderBy('id_jadwal')->orderBy('id_dosen')->pluck('id_dosen')->map(fn($id) => (int) $id)->all()
        );
    }

    public function test_auto_schedule_does_not_create_sessions_in_the_past_of_the_current_week(): void
    {
        Carbon::setTestNow('2026-10-07 10:00:00');

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')->orderBy('jam_mulai')->get();
        self::assertCount(2, $created);
        self::assertSame(['2026-10-07', '2026-10-07'], $created->pluck('tanggal')->all());
        self::assertSame(['13:00', '14:55'], $created->pluck('jam_mulai')->all());
    }

    public function test_auto_schedule_allows_assigned_lecturers_to_teach_at_the_same_time(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['sks' => 2]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 1, 'id_dosen' => 12]);
        DB::table('ruangan')->insert([
            'id_ruangan' => 2,
            'nama_ruangan' => 'Ruang Tidak Aktif',
            'kapasitas' => 40,
            'jenis' => 'Teori',
            'status' => 'Tidak Aktif',
        ]);

        $blockers = [];
        foreach (range(0, 4) as $day) {
            foreach (['08:00', '09:55', '13:00', '14:55'] as $slot) {
                if ($day === 0 && $slot === '08:00') {
                    continue;
                }
                $blockers[] = $this->roomBlocker($day, $slot);
            }
        }
        DB::table('jadwal')->insert($blockers);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1000,
            'id_mk' => 99,
            'id_dosen' => 12,
            'id_kelas' => 99,
            'id_rombel' => 99,
            'id_ruangan' => 2,
            'tanggal' => '2026-10-05',
            'semester_akademik' => 'Semester Ganjil',
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('jadwal_dosen')->insert(['id_jadwal' => 1000, 'id_dosen' => 12]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')->where('id_mk', 1)->first();
        self::assertNotNull($created);
        self::assertSame('08:00', $created->jam_mulai);
        self::assertSame('09:40', $created->jam_selesai);
        self::assertSame(1, (int) $created->id_ruangan);
    }

    public function test_auto_schedule_places_courses_over_two_sks_before_two_sks_courses(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['sks' => 2]);
        DB::table('mata_kuliah')->insert([
            'id_mk' => 3,
            'nama_mk' => 'MK Prioritas',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 3,
        ]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 3, 'id_dosen' => 33]);

        $occupiedSlots = ['08:00', '09:55', '13:00', '14:55'];
        $blockers = [];
        foreach (range(1, 4) as $day) {
            foreach ($occupiedSlots as $slot) {
                $blockers[] = $this->roomBlocker($day, $slot);
            }
        }
        foreach (['13:00', '14:55'] as $slot) {
            $blockers[] = $this->roomBlocker(0, $slot);
        }
        DB::table('jadwal')->insert($blockers);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')
            ->where('semester_akademik', 'Semester Ganjil')
            ->where('id_rombel', 1)
            ->orderBy('jam_mulai')
            ->get();
        self::assertCount(2, $created);
        self::assertSame([3, 3], $created->pluck('id_mk')->map(fn($id) => (int) $id)->all());
        self::assertSame(['08:00', '09:55'], $created->pluck('jam_mulai')->all());
    }

    public function test_auto_schedule_prioritizes_eight_sks_over_two_sks_when_only_one_slot_is_free(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['sks' => 2]);
        DB::table('mata_kuliah')->insert([
            'id_mk' => 3,
            'nama_mk' => 'MK Delapan SKS',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 8,
        ]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 3, 'id_dosen' => 33]);

        $blockers = [];
        foreach (range(0, 4) as $day) {
            foreach (['08:00', '09:55', '13:00', '14:55'] as $slot) {
                if ($day === 0 && $slot === '08:00') {
                    continue;
                }
                $blockers[] = $this->roomBlocker($day, $slot);
            }
        }
        DB::table('jadwal')->insert($blockers);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')
            ->where('semester_akademik', 'Semester Ganjil')
            ->where('tanggal', '2026-10-05')
            ->where('jam_mulai', '08:00')
            ->first();
        self::assertNotNull($created);
        self::assertSame(3, (int) $created->id_mk);
    }

    public function test_auto_schedule_reads_even_semester_courses_and_schedules_five_sks_as_three_sessions(): void
    {
        Carbon::setTestNow('2027-03-01 07:00:00');
        DB::table('app_settings')->where('id_pengaturan', 1)->update([
            'semester_aktif' => 'Semester Genap',
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 1,
            'id_mk' => 1,
            'id_dosen' => 11,
            'id_kelas' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2027-03-01',
            'semester_akademik' => 'Semester Ganjil',
            'hari' => 'Senin',
            'jam_mulai' => '08:00',
            'jam_selesai' => '09:40',
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2027-03-01',
        ]));

        $created = DB::table('jadwal')->where('semester_akademik', 'Semester Genap')->orderBy('jam_mulai')->get();
        self::assertCount(3, $created);
        self::assertSame([2, 2, 2], $created->pluck('id_mk')->map(fn($id) => (int) $id)->all());
        self::assertSame(['09:55', '13:00', '14:55'], $created->pluck('jam_mulai')->all());
        self::assertCount(1, $created->pluck('tanggal')->unique());
        self::assertSame(1, DB::table('jadwal')->where('semester_akademik', 'Semester Ganjil')->count());
        $jsonSchedules = json_decode(file_get_contents($this->scheduleJsonPath), true, 512, JSON_THROW_ON_ERROR);
        self::assertCount(4, $jsonSchedules);
        self::assertSame([1, 2, 3, 4], array_column($jsonSchedules, 'id_jadwal'));
    }

    public function test_auto_schedule_does_not_assign_a_practice_room_to_a_course_with_class_location(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('ruangan')->where('id_ruangan', 1)->update(['kapasitas' => 10]);
        DB::table('ruangan')->insert([
            [
                'id_ruangan' => 2,
                'nama_ruangan' => 'Lab. Uji',
                'kapasitas' => 40,
                'jenis' => 'Praktik',
                'status' => 'Aktif',
            ],
            [
                'id_ruangan' => 3,
                'nama_ruangan' => 'Laboratorium Uji',
                'kapasitas' => 40,
                'jenis' => 'Praktik',
                'status' => 'Aktif',
            ],
        ]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        self::assertSame(0, DB::table('jadwal')->count());
    }

    public function test_auto_schedule_skips_courses_labelled_for_lab(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['metode' => '["Praktik"]']);
        DB::table('mata_kuliah')->where('id_mk', 1)->update(['jenis_tempat' => 'Lab']);
        DB::table('ruangan')->where('id_ruangan', 1)->update(['jenis' => 'Praktik']);
        DB::table('ruangan')->insert([
            'id_ruangan' => 2,
            'nama_ruangan' => 'Lab. Uji',
            'kapasitas' => 40,
            'jenis' => 'Praktik',
            'status' => 'Aktif',
        ]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        self::assertSame(0, DB::table('jadwal')->count());
    }

    public function test_auto_schedule_skips_lab_rooms_for_class_location_courses(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah')->where('id_mk', 1)->update([
            'metode' => '["Praktik"]',
            'jenis_tempat' => 'Kelas',
        ]);
        DB::table('ruangan')->where('id_ruangan', 1)->update(['kapasitas' => 10]);
        DB::table('ruangan')->insert([
            [
                'id_ruangan' => 2,
                'nama_ruangan' => 'Lab. Uji',
                'kapasitas' => 40,
                'jenis' => 'Praktik',
                'status' => 'Aktif',
            ],
            [
                'id_ruangan' => 3,
                'nama_ruangan' => 'Laboratorium Uji',
                'kapasitas' => 40,
                'jenis' => 'Praktik',
                'status' => 'Aktif',
            ],
        ]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        self::assertSame(0, DB::table('jadwal')->count());
    }

    public function test_auto_schedule_includes_courses_without_assigned_lecturers(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah_dosen')->where('id_mk', 1)->delete();

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')->where('id_mk', 1)->get();
        self::assertCount(2, $created);
        self::assertSame([null, null], $created->pluck('id_dosen')->all());
        self::assertSame(0, DB::table('jadwal_dosen')->count());
    }

    public function test_auto_schedule_includes_courses_with_only_fallback_lecturer_assignments(): void
    {
        Carbon::setTestNow('2026-10-05 07:00:00');
        DB::table('mata_kuliah_dosen')->where('id_mk', 1)->delete();
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 1, 'id_dosen' => 44]);

        app(ScheduleController::class)->generateAutoSchedule(Request::create('/admin/jadwal/auto', 'POST', [
            'week_start' => '2026-10-05',
        ]));

        $created = DB::table('jadwal')->where('id_mk', 1)->get();
        self::assertCount(2, $created);
        self::assertSame([null, null], $created->pluck('id_dosen')->all());
        self::assertSame(0, DB::table('jadwal_dosen')->count());
    }

    private function roomBlocker(int $day, string $start): array
    {
        $date = Carbon::parse('2026-10-05')->addDays($day);

        return [
            'id_mk' => 99,
            'id_dosen' => 99,
            'id_kelas' => 99,
            'id_rombel' => 99,
            'id_ruangan' => 1,
            'tanggal' => $date->toDateString(),
            'semester_akademik' => 'Semester Ganjil',
            'hari' => $date->translatedFormat('l'),
            'jam_mulai' => $start,
            'jam_selesai' => Carbon::createFromFormat('H:i', $start)->addMinutes(100)->format('H:i'),
            'status' => 'Aktif',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
