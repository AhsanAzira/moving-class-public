<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MasterDataSpreadsheet;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProgramAdminScheduleScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-01 08:00:00');

        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->foreignId('id_prodi')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
            $table->date('tanggal_mulai_ganjil')->nullable();
            $table->date('tanggal_mulai_genap')->nullable();
            $table->timestamps();
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->unsignedInteger('kapasitas')->default(100);
        });
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->unsignedBigInteger('id_prodi');
            $table->string('nama_kelas');
            $table->unsignedInteger('semester')->default(1);
            $table->unsignedInteger('jumlah_mahasiswa')->default(1);
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->string('nama_mk')->nullable();
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedSmallInteger('semester')->nullable();
            $table->unsignedInteger('sks')->nullable();
            $table->string('metode')->nullable();
            $table->string('jenis_tempat')->nullable();
            $table->timestamps();
        });
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
            $table->primary(['id_mk', 'id_dosen']);
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
        });
        Schema::create('jadwal', function (Blueprint $table): void {
            $table->id('id_jadwal');
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_rombel');
            $table->unsignedBigInteger('id_ruangan');
            $table->unsignedBigInteger('id_dosen')->nullable();
            $table->date('tanggal');
            $table->string('semester_akademik');
            $table->time('jam_mulai');
            $table->time('jam_selesai');
        });

        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => 'Prodi Satu'],
            ['id_prodi' => 2, 'nama_prodi' => 'Prodi Dua'],
        ]);
        DB::table('app_settings')->insert([
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Ganjil',
            'tanggal_mulai_ganjil' => '2026-07-20',
        ]);
        DB::table('ruangan')->insert(['id_ruangan' => 1]);
        DB::table('mata_kuliah')->insert([
            'id_mk' => 1,
            'nama_mk' => 'Mata Kuliah Lintas Prodi',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'Teori',
            'jenis_tempat' => 'Kelas',
        ]);
        DB::table('dosen')->insert(['id_dosen' => 1, 'nama_dosen' => 'Dosen Satu']);
        DB::table('rombel')->insert([
            ['id_rombel' => 1, 'id_prodi' => 1, 'nama_kelas' => 'Kelas Satu'],
            ['id_rombel' => 2, 'id_prodi' => 2, 'nama_kelas' => 'Kelas Dua'],
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 2,
            'id_mk' => 1,
            'id_rombel' => 2,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'semester_akademik' => 'Semester Ganjil',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach (['jadwal_dosen', 'jadwal', 'mata_kuliah_dosen', 'dosen', 'mata_kuliah', 'rombel', 'ruangan', 'app_settings', 'users', 'prodi'] as $table) {
            Schema::dropIfExists($table);
        }

        parent::tearDown();
    }

    public function test_program_admin_cannot_move_a_schedule_from_another_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->postJson(route('schedule.drop'), [
                'id' => 2,
                'tanggal' => '2026-10-19',
                'jam_mulai' => '10:00',
                'id_ruangan' => 1,
            ])
            ->assertForbidden()
            ->assertJsonPath('status', 'error');

        self::assertDatabaseHas('jadwal', [
            'id_jadwal' => 2,
            'id_rombel' => 2,
            'tanggal' => '2026-10-12',
        ]);
    }

    public function test_program_admin_cannot_delete_a_schedule_from_another_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->post(route('schedule.destroy', 2))
            ->assertForbidden();

        self::assertDatabaseHas('jadwal', [
            'id_jadwal' => 2,
            'id_rombel' => 2,
        ]);
    }

    public function test_program_admin_can_open_schedule_creation_route_for_validation(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->post(route('schedule.store'), [])
            ->assertSessionHasErrors(['id_mk', 'id_rombel', 'id_ruangan', 'tanggal', 'jam_mulai']);
    }

    public function test_program_admin_can_create_a_rombel_for_their_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->post(route('master.rombel.store'), [
                'nama_kelas' => 'Kelas Baru',
                'id_prodi' => 1,
                'semester' => 1,
                'jumlah_mahasiswa' => 30,
            ])
            ->assertSessionHasNoErrors();

        self::assertDatabaseHas('rombel', [
            'id_prodi' => 1,
            'nama_kelas' => 'Kelas Baru',
            'semester' => 1,
            'jumlah_mahasiswa' => 30,
        ]);
    }

    public function test_program_admin_cannot_create_a_rombel_for_another_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->post(route('master.rombel.store'), [
                'nama_kelas' => 'Kelas Terlarang',
                'id_prodi' => 2,
                'semester' => 1,
                'jumlah_mahasiswa' => 30,
            ])
            ->assertForbidden();

        self::assertDatabaseMissing('rombel', ['nama_kelas' => 'Kelas Terlarang']);
    }

    public function test_program_admin_can_update_a_rombel_in_their_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->put(route('master.rombel.update'), [
                'id_rombel' => 1,
                'id_prodi' => 1,
                'nama_kelas' => 'Kelas Satu Diperbarui',
                'semester' => 3,
                'jumlah_mahasiswa' => 28,
            ])
            ->assertSessionHasNoErrors();

        self::assertDatabaseHas('rombel', [
            'id_rombel' => 1,
            'id_prodi' => 1,
            'nama_kelas' => 'Kelas Satu Diperbarui',
            'semester' => 3,
            'jumlah_mahasiswa' => 28,
        ]);
    }

    public function test_program_admin_cannot_update_a_rombel_from_another_program_or_move_their_own(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);
        $this->actingAs($programAdmin);

        $this->put(route('master.rombel.update'), [
            'id_rombel' => 2,
            'id_prodi' => 1,
            'nama_kelas' => 'Kelas Dua Diambil Alih',
            'semester' => 1,
            'jumlah_mahasiswa' => 28,
        ])->assertForbidden();

        $this->put(route('master.rombel.update'), [
            'id_rombel' => 1,
            'id_prodi' => 2,
            'nama_kelas' => 'Kelas Satu Dipindahkan',
            'semester' => 1,
            'jumlah_mahasiswa' => 28,
        ])->assertForbidden();

        self::assertDatabaseHas('rombel', [
            'id_rombel' => 1,
            'id_prodi' => 1,
            'nama_kelas' => 'Kelas Satu',
        ]);
    }

    public function test_program_admin_can_delete_an_unused_rombel_in_their_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);
        $this->mock(MasterDataSpreadsheet::class, function ($mock): void {
            $mock->shouldReceive('syncJsonFromDatabase')->once();
        });

        $this->actingAs($programAdmin)
            ->delete(route('master.delete', ['type' => 'rombel', 'id' => 1]))
            ->assertSessionHas('success', 'Rombel berhasil dihapus.');

        self::assertDatabaseMissing('rombel', ['id_rombel' => 1]);
    }

    public function test_program_admin_can_delete_all_unused_rombel_only_in_their_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);
        $this->mock(MasterDataSpreadsheet::class, function ($mock): void {
            $mock->shouldReceive('syncJsonFromDatabase')->once();
        });

        $this->actingAs($programAdmin)
            ->delete(route('master.delete-all', ['type' => 'rombel']))
            ->assertSessionHas('success', 'Semua Rombel berhasil dihapus.');

        self::assertDatabaseMissing('rombel', ['id_rombel' => 1]);
        self::assertDatabaseHas('rombel', ['id_rombel' => 2, 'id_prodi' => 2]);
    }

    public function test_main_admin_cannot_delete_all_rooms_while_a_room_is_in_use(): void
    {
        $mainAdmin = User::query()->create([
            'name' => 'Admin Utama',
            'email' => User::MAIN_ADMIN_EMAIL,
            'password' => 'password123',
            'role' => 'admin_akademik',
        ]);

        $this->actingAs($mainAdmin)
            ->delete(route('master.delete-all', ['type' => 'ruangan']))
            ->assertSessionHas('error', 'Sebagian Ruangan masih digunakan dalam jadwal sehingga tidak dapat dihapus.');

        self::assertDatabaseHas('ruangan', ['id_ruangan' => 1]);
    }

    public function test_program_admin_cannot_delete_a_rombel_from_another_program(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->delete(route('master.delete', ['type' => 'rombel', 'id' => 2]))
            ->assertForbidden();

        self::assertDatabaseHas('rombel', ['id_rombel' => 2, 'id_prodi' => 2]);
    }

    public function test_program_admin_cannot_delete_a_rombel_that_is_used_by_a_schedule(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 3,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 1,
            'tanggal' => '2026-10-19',
            'semester_akademik' => 'Semester Ganjil',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
        ]);

        $this->actingAs($programAdmin)
            ->delete(route('master.delete', ['type' => 'rombel', 'id' => 1]))
            ->assertSessionHas('error', 'Rombel masih digunakan dalam jadwal sehingga tidak dapat dihapus.');

        self::assertDatabaseHas('rombel', ['id_rombel' => 1]);
    }

    public function test_program_admin_cannot_delete_other_master_data(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->delete(route('master.delete', ['type' => 'prodi', 'id' => 1]))
            ->assertForbidden();

        self::assertDatabaseHas('prodi', ['id_prodi' => 1]);
    }

    public function test_program_admin_can_preview_and_download_their_manual(): void
    {
        $programAdmin = $this->createProgramAdmin();
        $this->actingAs($programAdmin);

        $preview = $this->get(route('schedule.program-manual.preview'));
        $preview
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        self::assertStringContainsString('no-store', $preview->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $preview->headers->get('Cache-Control'));
        self::assertStringContainsString('inline', $preview->headers->get('Content-Disposition'));
        self::assertStringContainsString('panduan-admin-prodi.pdf', $preview->headers->get('Content-Disposition'));

        $download = $this->get(route('schedule.program-manual.download'));
        $download
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        self::assertStringContainsString('no-store', $download->headers->get('Cache-Control'));
        self::assertStringContainsString('private', $download->headers->get('Cache-Control'));
        self::assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        self::assertStringContainsString('panduan-admin-prodi.pdf', $download->headers->get('Content-Disposition'));
    }

    public function test_manager_cannot_open_the_program_admin_manual_endpoint(): void
    {
        $academicAdmin = User::query()->create([
            'name' => 'Admin Akademik',
            'email' => 'akademik@example.com',
            'password' => 'password123',
            'role' => 'admin_akademik',
        ]);

        $this->actingAs($academicAdmin)
            ->get(route('schedule.program-manual.preview'))
            ->assertForbidden();
    }

    public function test_program_admin_can_create_a_course_for_their_program(): void
    {
        $programAdmin = $this->createProgramAdmin();

        $this->actingAs($programAdmin)
            ->post(route('master.mk.store'), [
                'nama_mk' => 'Anatomi',
                'id_prodi' => 1,
                'semester' => 1,
                'sks' => 3,
                'metode' => ['Teori'],
                'jenis_tempat' => 'Kelas',
                'id_dosen' => [1],
            ])
            ->assertSessionHasNoErrors();

        self::assertDatabaseHas('mata_kuliah', [
            'nama_mk' => 'Anatomi',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 3,
        ]);
        self::assertDatabaseHas('mata_kuliah_dosen', ['id_mk' => 2, 'id_dosen' => 1]);
    }

    public function test_program_admin_can_create_and_update_a_course_without_lecturers(): void
    {
        $programAdmin = $this->createProgramAdmin();

        $this->actingAs($programAdmin)
            ->post(route('master.mk.store'), [
                'nama_mk' => 'Mata Kuliah Tanpa Dosen',
                'id_prodi' => 1,
                'semester' => 1,
                'sks' => 3,
                'metode' => ['Teori'],
                'jenis_tempat' => 'Kelas',
            ])
            ->assertSessionHasNoErrors();

        $courseId = (int) DB::table('mata_kuliah')->where('nama_mk', 'Mata Kuliah Tanpa Dosen')->value('id_mk');
        self::assertGreaterThan(0, $courseId);
        self::assertDatabaseMissing('mata_kuliah_dosen', ['id_mk' => $courseId]);

        $this->put(route('master.mk.update'), [
            'id_mk' => $courseId,
            'nama_mk' => 'Mata Kuliah Tanpa Dosen Diperbarui',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'semester' => 1,
            'sks' => 3,
            'metode' => ['Teori'],
            'jenis_tempat' => 'Kelas',
        ])->assertSessionHasNoErrors();

        self::assertDatabaseHas('mata_kuliah', [
            'id_mk' => $courseId,
            'nama_mk' => 'Mata Kuliah Tanpa Dosen Diperbarui',
        ]);
    }

    public function test_program_admin_cannot_create_a_course_for_another_program(): void
    {
        $programAdmin = $this->createProgramAdmin();

        $this->actingAs($programAdmin)
            ->post(route('master.mk.store'), [
                'nama_mk' => 'Mata Kuliah Terlarang',
                'id_prodi' => 2,
                'semester' => 1,
                'sks' => 3,
                'metode' => ['Teori'],
                'jenis_tempat' => 'Kelas',
                'id_dosen' => [1],
            ])
            ->assertForbidden();

        self::assertDatabaseMissing('mata_kuliah', ['nama_mk' => 'Mata Kuliah Terlarang']);
    }

    public function test_program_admin_can_update_a_course_in_their_program(): void
    {
        $programAdmin = $this->createProgramAdmin();
        DB::table('mata_kuliah')->insert([
            'id_mk' => 2,
            'nama_mk' => 'Mata Kuliah Lama',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'Teori',
            'jenis_tempat' => 'Kelas',
        ]);

        $this->actingAs($programAdmin)
            ->put(route('master.mk.update'), [
                'id_mk' => 2,
                'nama_mk' => 'Mata Kuliah Baru',
                'id_prodi' => 1,
                'id_rombel' => 1,
                'semester' => 3,
                'sks' => 4,
                'metode' => ['Praktik'],
                'jenis_tempat' => 'Lab',
                'id_dosen' => [1],
            ])
            ->assertSessionHasNoErrors();

        self::assertDatabaseHas('mata_kuliah', [
            'id_mk' => 2,
            'nama_mk' => 'Mata Kuliah Baru',
            'id_prodi' => 1,
            'semester' => 3,
            'sks' => 4,
        ]);
    }

    public function test_program_admin_cannot_update_a_course_or_rombel_outside_their_program(): void
    {
        $programAdmin = $this->createProgramAdmin();
        DB::table('mata_kuliah')->insert([
            'id_mk' => 2,
            'nama_mk' => 'Mata Kuliah Prodi Dua',
            'id_prodi' => 2,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'Teori',
            'jenis_tempat' => 'Kelas',
        ]);
        $this->actingAs($programAdmin);

        $payload = [
            'id_mk' => 2,
            'nama_mk' => 'Nama Baru',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'semester' => 1,
            'sks' => 2,
            'metode' => ['Teori'],
            'jenis_tempat' => 'Kelas',
            'id_dosen' => [1],
        ];
        $this->put(route('master.mk.update'), $payload)->assertForbidden();

        $payload['id_mk'] = 1;
        $payload['id_rombel'] = 2;
        $this->put(route('master.mk.update'), $payload)->assertForbidden();

        self::assertDatabaseHas('mata_kuliah', ['id_mk' => 2, 'nama_mk' => 'Mata Kuliah Prodi Dua']);
    }

    public function test_program_admin_can_delete_an_unused_course_in_their_program(): void
    {
        $programAdmin = $this->createProgramAdmin();
        DB::table('mata_kuliah')->insert([
            'id_mk' => 2,
            'nama_mk' => 'Mata Kuliah Tanpa Jadwal',
            'id_prodi' => 1,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'Teori',
            'jenis_tempat' => 'Kelas',
        ]);
        DB::table('mata_kuliah_dosen')->insert(['id_mk' => 2, 'id_dosen' => 1]);
        $this->mock(MasterDataSpreadsheet::class, function ($mock): void {
            $mock->shouldReceive('syncJsonFromDatabase')->once();
        });

        $this->actingAs($programAdmin)
            ->delete(route('master.delete', ['type' => 'mk', 'id' => 2]))
            ->assertSessionHas('success', 'Mata kuliah berhasil dihapus.');

        self::assertDatabaseMissing('mata_kuliah', ['id_mk' => 2]);
        self::assertDatabaseMissing('mata_kuliah_dosen', ['id_mk' => 2]);
    }

    public function test_program_admin_cannot_delete_a_course_from_another_program_or_a_scheduled_course(): void
    {
        $programAdmin = $this->createProgramAdmin();
        DB::table('mata_kuliah')->insert([
            'id_mk' => 2,
            'nama_mk' => 'Mata Kuliah Prodi Dua',
            'id_prodi' => 2,
            'semester' => 1,
            'sks' => 2,
            'metode' => 'Teori',
            'jenis_tempat' => 'Kelas',
        ]);

        $this->actingAs($programAdmin)
            ->delete(route('master.delete', ['type' => 'mk', 'id' => 2]))
            ->assertForbidden();

        $this->delete(route('master.delete', ['type' => 'mk', 'id' => 1]))
            ->assertSessionHas('error', 'Mata kuliah masih digunakan dalam jadwal sehingga tidak dapat dihapus.');

        self::assertDatabaseHas('mata_kuliah', ['id_mk' => 1]);
        self::assertDatabaseHas('mata_kuliah', ['id_mk' => 2]);
    }

    private function createProgramAdmin(): User
    {
        return User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);
    }

    public function test_program_admin_can_change_the_active_semester(): void
    {
        $programAdmin = User::query()->create([
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi-one@example.com',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]);

        $this->actingAs($programAdmin)
            ->post(route('schedule.semester'), ['semester_aktif' => 'Semester Genap'])
            ->assertRedirect();

        self::assertDatabaseHas('app_settings', [
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Genap',
        ]);
    }
}
