<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicController;
use App\Models\User;
use App\Support\ScheduleJsonFile;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PublicScheduleSemesterTest extends TestCase
{
    private function seedAcademicContact(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'academic',
            'id_prodi' => null,
            'nama' => 'Narahubung Akademik',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function roomMoveLockToken(): string
    {
        $response = $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan')
            ->assertOk();
        preg_match('/name="booking_lock_token" value="([^"]+)"/', $response->getContent(), $matches);

        return $matches[1] ?? '';
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-01 08:00:00');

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
        Schema::create('narahubung', function (Blueprint $table): void {
            $table->id('id_narahubung');
            $table->string('scope_key')->unique();
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedBigInteger('id_ruangan')->nullable();
            $table->string('nama');
            $table->string('no_hp', 30);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->timestamps();
        });
        Schema::create('booking_approval_notifications', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->text('details');
            $table->boolean('is_read')->default(false);
            $table->string('decision_status')->default('pending');
            $table->timestamp('decided_at')->nullable();
            $table->unsignedBigInteger('id_jadwal')->nullable();
            $table->timestamps();
        });
        Schema::create('room_booking_locks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('id_ruangan');
            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->string('owner_token_hash', 64);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['id_ruangan', 'tanggal', 'jam_mulai']);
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
        Schema::create('rombel', function (Blueprint $table): void {
            $table->id('id_rombel');
            $table->unsignedBigInteger('id_prodi');
            $table->string('nama_kelas');
            $table->unsignedSmallInteger('semester');
            $table->unsignedInteger('jumlah_mahasiswa');
            $table->boolean('aktif');
        });
        Schema::create('mata_kuliah', function (Blueprint $table): void {
            $table->id('id_mk');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->string('nama_mk');
            $table->unsignedInteger('sks');
            $table->unsignedSmallInteger('semester')->nullable();
            $table->string('metode')->default('Teori');
            $table->string('jenis_tempat')->default('Kelas');
        });
        Schema::create('dosen', function (Blueprint $table): void {
            $table->id('id_dosen');
            $table->string('nama_dosen');
        });
        Schema::create('ruangan', function (Blueprint $table): void {
            $table->id('id_ruangan');
            $table->string('nama_ruangan');
            $table->unsignedInteger('kapasitas');
            $table->string('jenis');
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
            $table->string('hari')->nullable();
            $table->time('jam_mulai');
            $table->time('jam_selesai');
            $table->string('status')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('jadwal_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_jadwal');
            $table->unsignedBigInteger('id_dosen');
        });
        Schema::create('mata_kuliah_dosen', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_mk');
            $table->unsignedBigInteger('id_dosen');
        });

        DB::table('app_settings')->insert([
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Ganjil',
            'tanggal_mulai_ganjil' => '2026-07-20',
            'tanggal_mulai_genap' => '2027-02-15',
        ]);
        DB::table('prodi')->insert(['id_prodi' => 1, 'nama_prodi' => 'Prodi Uji']);
        DB::table('users')->insert([
            [
                'id' => 1,
                'name' => 'Admin Akademik',
                'email' => 'admin@poltekkes.ac.id',
                'password' => 'password',
                'role' => 'admin_akademik',
                'id_prodi' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => 2,
                'name' => 'Admin Prodi Uji',
                'email' => 'admin.prodi@example.test',
                'password' => 'password',
                'role' => 'admin_prodi',
                'id_prodi' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('rombel')->insert([
            [
                'id_rombel' => 1,
                'id_prodi' => 1,
                'nama_kelas' => 'Kelas Ganjil',
                'semester' => 1,
                'jumlah_mahasiswa' => 30,
                'aktif' => true,
            ],
            [
                'id_rombel' => 2,
                'id_prodi' => 1,
                'nama_kelas' => 'Kelas Genap',
                'semester' => 2,
                'jumlah_mahasiswa' => 30,
                'aktif' => true,
            ],
        ]);
        DB::table('mata_kuliah')->insert([
            ['id_mk' => 1, 'id_prodi' => 1, 'nama_mk' => 'Mata Kuliah Ganjil', 'sks' => 2, 'semester' => 1],
            ['id_mk' => 2, 'id_prodi' => 1, 'nama_mk' => 'Mata Kuliah Genap', 'sks' => 2, 'semester' => 2],
        ]);
        DB::table('ruangan')->insert([
            [
                'id_ruangan' => 1,
                'nama_ruangan' => 'Ruang Uji',
                'kapasitas' => 30,
                'jenis' => 'Teori',
                'status' => 'Aktif',
            ],
            [
                'id_ruangan' => 2,
                'nama_ruangan' => 'Ruang Tujuan',
                'kapasitas' => 40,
                'jenis' => 'Teori',
                'status' => 'Aktif',
            ],
            [
                'id_ruangan' => 3,
                'nama_ruangan' => 'Ruang Terlalu Kecil',
                'kapasitas' => 29,
                'jenis' => 'Teori',
                'status' => 'Aktif',
            ],
            [
                'id_ruangan' => 4,
                'nama_ruangan' => 'Ruang Terpakai',
                'kapasitas' => 50,
                'jenis' => 'Teori',
                'status' => 'Aktif',
            ],
        ]);
        DB::table('jadwal')->insert([
            [
                'id_jadwal' => 1,
                'id_mk' => 1,
                'id_rombel' => 1,
                'id_ruangan' => 1,
                'tanggal' => '2026-10-05',
                'semester_akademik' => 'Semester Ganjil',
                'jam_mulai' => '08:00',
                'jam_selesai' => '09:40',
            ],
            [
                'id_jadwal' => 2,
                'id_mk' => 2,
                'id_rombel' => 2,
                'id_ruangan' => 1,
                'tanggal' => '2027-02-15',
                'semester_akademik' => 'Semester Genap',
                'jam_mulai' => '08:00',
                'jam_selesai' => '09:40',
            ],
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 3,
            'id_mk' => 2,
            'id_rombel' => 2,
            'id_ruangan' => 4,
            'tanggal' => '2027-02-22',
            'semester_akademik' => 'Semester Genap',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
        ]);
    }

    protected function tearDown(): void
    {
        foreach ([
            'room_booking_locks',
            'booking_approval_notifications',
            'schedule_activity_logs',
            'users',
            'mata_kuliah_dosen',
            'jadwal_dosen',
            'jadwal',
            'ruangan',
            'dosen',
            'mata_kuliah',
            'rombel',
            'narahubung',
            'prodi',
            'app_settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_public_schedule_includes_ganjil_data_when_admin_has_genap_active(): void
    {
        DB::table('app_settings')->where('id_pengaturan', 1)->update([
            'semester_aktif' => 'Semester Genap',
        ]);

        $response = app(PublicController::class)->jadwalSemuaRuangan(
            Request::create('/jadwal-ruang-all', 'GET', ['week' => '2026-10-05'])
        );

        self::assertSame(
            ['Mata Kuliah Ganjil'],
            $response->getData()['rows']->pluck('nama_mk')->all()
        );
    }

    public function test_public_schedule_includes_genap_data_when_admin_has_ganjil_active(): void
    {
        DB::table('app_settings')->where('id_pengaturan', 1)->update([
            'semester_aktif' => 'Semester Ganjil',
        ]);

        $response = app(PublicController::class)->jadwalSemuaRuangan(
            Request::create('/jadwal-ruang-all', 'GET', ['week' => '2027-02-15'])
        );

        self::assertSame(
            ['Mata Kuliah Genap'],
            $response->getData()['rows']->pluck('nama_mk')->all()
        );
    }

    public function test_existing_schedule_links_open_room_move_form_from_both_public_schedule_pages(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'academic',
            'id_prodi' => null,
            'nama' => 'Narahubung Akademik',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $allRoomsResponse = $this->get('/jadwal-ruang-all?week=2026-10-05');
        $perRoomResponse = $this->get('/jadwal-per-ruang?id_ruangan=1&week=2026-10-05');

        $allRoomsResponse->assertOk();
        $allRoomsResponse->assertSee('aksi=pindah_ruangan');
        $allRoomsResponse->assertSee('Ajukan perpindahan ruangan');
        $allRoomsResponse->assertSee('bi-calendar2-plus', false);
        $allRoomsResponse->assertSee('class="wa-link room-booking-link"', false);
        $perRoomResponse->assertOk();
        $perRoomResponse->assertSee('aksi=pindah_ruangan');
        $perRoomResponse->assertSee('Ajukan perpindahan ruangan');
        $perRoomResponse->assertSee('bi-calendar2-plus', false);
        $perRoomResponse->assertSee('class="wa-link room-booking-link"', false);
    }

    public function test_profile_video_is_only_shown_below_the_availability_form(): void
    {
        $schedulePages = [
            '/jadwal-ruang-all?week=2026-10-05',
            '/jadwal-per-ruang?id_ruangan=1&week=2026-10-05',
            '/jadwal-per-prodi?id_prodi=1&week=2026-10-05',
        ];

        foreach ($schedulePages as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('public-video-panel', false);
        }

        $homeResponse = $this->get('/')->assertOk();
        $html = $homeResponse->getContent();
        $searchButtonPosition = strpos($html, 'Cari ketersediaan');
        $videoPosition = strpos($html, 'public-video-panel');

        self::assertIsInt($searchButtonPosition);
        self::assertIsInt($videoPosition);
        self::assertGreaterThan($searchButtonPosition, $videoPosition);
    }

    public function test_room_move_form_only_shows_program_contact_when_it_is_configured(): void
    {
        $url = '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan';

        $this->get($url)
            ->assertOk()
            ->assertSee('Belum ada nomor narahubung akun admin yang tersedia.')
            ->assertDontSee('Narahubung Prodi Uji');

        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'nama' => 'Narahubung Prodi Uji',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get($url)
            ->assertOk()
            ->assertSee('Narahubung Prodi Uji');
    }

    public function test_room_booking_form_shows_the_selected_program_contact_by_name(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'nama' => 'Narahubung Prodi Uji',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_prodi=1&id_rombel=1')
            ->assertOk()
            ->assertSee('Narahubung Prodi Uji');
    }

    public function test_room_booking_form_keeps_unselected_program_contact_hidden_until_a_prodi_is_selected(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'nama' => 'Narahubung Prodi Uji',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1')
            ->assertOk()
            ->assertSee('<option value="program" data-prodi-contact-option', false)
            ->assertSee('hidden', false);
    }

    public function test_room_booking_form_hides_program_contact_when_it_is_not_configured(): void
    {
        $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_prodi=1&id_rombel=1')
            ->assertOk()
            ->assertSee('Belum ada nomor narahubung akun admin yang tersedia.')
            ->assertDontSee('Narahubung Prodi Uji')
            ->assertSee('<option value="program" data-prodi-contact-option', false)
            ->assertSee('hidden', false);
    }

    public function test_room_booking_form_serializes_program_contact_ids_without_delimiter_whitespace(): void
    {
        DB::table('narahubung')->insert([
            [
                'scope_key' => 'prodi:1',
                'id_prodi' => 1,
                'nama' => 'Narahubung Prodi Satu',
                'no_hp' => '081298765432',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'scope_key' => 'prodi:2',
                'id_prodi' => 2,
                'nama' => 'Narahubung Prodi Dua',
                'no_hp' => '081298765433',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_prodi=1&id_rombel=1')
            ->assertOk()
            ->assertSee('new Set([1,2].map(String))', false);
    }

    public function test_completed_schedules_show_a_notice_instead_of_the_room_move_form_link(): void
    {
        Carbon::setTestNow('2026-10-01 10:00:00');
        DB::table('jadwal')->where('id_jadwal', 1)->update([
            'tanggal' => '2026-10-01',
        ]);

        $schedulePages = [
            '/jadwal-ruang-all?week=2026-10-01',
            '/jadwal-per-ruang?id_ruangan=1&week=2026-10-01',
            '/jadwal-per-prodi?id_prodi=1&week=2026-10-01',
        ];

        foreach ($schedulePages as $url) {
            $this->get($url)
                ->assertOk()
                ->assertSee('public-schedule-ended', false)
                ->assertSee('Sudah selesai')
                ->assertSee('08:00')
                ->assertSee('09:40')
                ->assertDontSee('id_jadwal=1&amp;aksi=pindah_ruangan', false);
        }

        foreach (array_slice($schedulePages, 0, 2) as $url) {
            $this->get($url)
                ->assertSee('data-public-schedule-complete', false)
                ->assertSee('class="wa-link room-booking-link border-0 bg-transparent"', false)
                ->assertSee('bi-calendar2-check', false)
                ->assertSee('Jadwal sudah selesai');
        }
    }

    public function test_room_move_cannot_use_legacy_room_contact_without_an_account_contact(): void
    {
        $response = $this->post(
            '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
            [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_jadwal' => 2,
                'id_ruangan' => 2,
                'tanggal' => '2027-02-16',
                'jam_mulai' => '13:00',
                'booking_lock_token' => $this->roomMoveLockToken(),
                'kontak_tujuan' => 'academic',
            ]
        );

        $response->assertSessionHasErrors('kontak_tujuan');
    }

    public function test_room_move_can_be_sent_to_the_selected_program_contact(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'nama' => 'Narahubung Prodi Uji',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post(
            '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
            [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_jadwal' => 2,
                'id_ruangan' => 2,
                'tanggal' => '2027-02-16',
                'jam_mulai' => '13:00',
                'booking_lock_token' => $this->roomMoveLockToken(),
                'kontak_tujuan' => 'program',
            ]
        );

        $response->assertOk()->assertViewIs('public.whatsapp-redirect');
        parse_str((string) parse_url($response->viewData('appLink'), PHP_URL_QUERY), $appQuery);
        self::assertSame('6281298765432', $appQuery['phone']);
        self::assertStringStartsWith('Yth. Bapak/Ibu Narahubung Prodi Uji', $appQuery['text']);
        self::assertDatabaseCount('booking_approval_notifications', 0);
        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'web'])
            ->assertRedirect($response->viewData('webLink'));
        self::assertDatabaseHas('booking_approval_notifications', ['user_id' => 2]);
    }

    public function test_booking_can_be_sent_to_the_academic_contact(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'academic',
            'id_prodi' => null,
            'nama' => 'Narahubung Akademik',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->post('/pengajuan-peminjaman-ruangan?id_ruangan=2', [
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 2,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '10:00',
            'kontak_tujuan' => 'academic',
        ]);

        $response->assertOk()->assertViewIs('public.whatsapp-redirect');
        parse_str((string) parse_url($response->viewData('appLink'), PHP_URL_QUERY), $appQuery);
        self::assertSame('6281298765432', $appQuery['phone']);
        self::assertStringStartsWith('Yth. Bapak/Ibu Narahubung Akademik', $appQuery['text']);
        self::assertStringContainsString('• Mata kuliah: Mata Kuliah Ganjil', $appQuery['text']);
        self::assertDatabaseCount('booking_approval_notifications', 0);
        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertRedirect($response->viewData('appLink'));
        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertStatus(410);

        $notification = DB::table('booking_approval_notifications')->first();
        self::assertSame(1, DB::table('booking_approval_notifications')->count());
        self::assertSame(1, (int) $notification->user_id);
        $details = json_decode($notification->details, true);
        self::assertSame('Ahsan', $details['nama_pemohon']);
        self::assertSame('081234567890', $details['nomor_hp']);
        self::assertSame(1, $details['id_mk']);
        self::assertSame(1, $details['id_rombel']);
        self::assertSame(2, $details['id_ruangan']);
    }

    public function test_booking_notification_is_sent_only_to_the_selected_program_admin(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'nama' => 'Narahubung Prodi Uji',
            'no_hp' => '081298765432',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/pengajuan-peminjaman-ruangan?id_ruangan=2', [
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 2,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '10:00',
            'kontak_tujuan' => 'program',
        ])->assertOk()->assertViewIs('public.whatsapp-redirect');

        self::assertDatabaseCount('booking_approval_notifications', 0);
        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'web'])
            ->assertRedirect();
        self::assertDatabaseHas('booking_approval_notifications', ['user_id' => 2]);
        self::assertDatabaseMissing('booking_approval_notifications', ['user_id' => 1]);
    }

    public function test_booking_slot_is_claimed_only_on_submission_and_blocks_other_users(): void
    {
        $this->seedAcademicContact();
        $url = '/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=10:00';

        $firstForm = $this->get($url)->assertOk();
        preg_match('/name="booking_lock_token" value="([^"]+)"/', $firstForm->getContent(), $firstToken);
        self::assertDatabaseCount('room_booking_locks', 0);
        $otherToken = \Illuminate\Support\Str::random(40);
        $this->withSession(['public_booking_lock_1_2026-10-12_10:00' => $otherToken])
            ->get($url)
            ->assertOk();

        $this->post($url, [
            'booking_lock_token' => $firstToken[1],
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '10:00',
            'kontak_tujuan' => 'academic',
        ])->assertOk()->assertViewIs('public.whatsapp-redirect');

        $this->post($url, [
            'booking_lock_token' => $otherToken,
            'nama_pemohon' => 'Pemohon Kedua',
            'nim_nip' => 'NIM654321',
            'nomor_hp' => '081234567891',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '10:00',
            'kontak_tujuan' => 'academic',
        ])->assertStatus(409)->assertViewIs('public.room-busy');
        self::assertDatabaseCount('booking_approval_notifications', 0);

        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertRedirect();
        self::assertDatabaseCount('booking_approval_notifications', 1);
    }

    public function test_booking_form_owner_can_submit_using_the_lock_token_from_the_form(): void
    {
        $this->seedAcademicContact();
        $url = '/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09:00';
        $form = $this->get($url)->assertOk();
        preg_match('/name="booking_lock_token" value="([^"]+)"/', $form->getContent(), $matches);
        self::assertNotEmpty($matches[1] ?? null, 'The booking form must include its reservation token.');

        $this->post($url, [
            'booking_lock_token' => $matches[1],
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => '1',
            'id_rombel' => '1',
            'id_mk' => '1',
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => '1',
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'kontak_tujuan' => 'academic',
        ])->assertOk()->assertViewIs('public.whatsapp-redirect');

        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertRedirect();
        $this->post($url, [
            'booking_lock_token' => $matches[1],
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'kontak_tujuan' => 'academic',
        ])->assertStatus(409)->assertViewIs('public.room-busy');
        self::assertDatabaseCount('booking_approval_notifications', 1);

        self::assertDatabaseHas('room_booking_locks', [
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00:00',
        ]);
        self::assertDatabaseHas('booking_approval_notifications', ['user_id' => 1]);
        $notification = DB::table('booking_approval_notifications')->first();
        $this->actingAs(User::findOrFail(1))
            ->post("/admin/pengajuan/{$notification->id}/tolak")
            ->assertRedirect();
        $this->postJson("/admin/pengajuan/{$notification->id}/whatsapp/app")
            ->assertOk()
            ->assertJsonPath('decision_status', 'rejected');
        self::assertDatabaseMissing('room_booking_locks', [
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00:00',
        ]);
    }

    public function test_schedule_activity_page_shows_usage_and_scopes_program_admin_to_own_prodi(): void
    {
        $response = $this->actingAs(User::findOrFail(1))
            ->get('/admin/log-penggunaan');

        $response
            ->assertOk()
            ->assertViewIs('admin.schedule-activity.index')
            ->assertSee('data-print-report', false)
            ->assertSee('schedule-activity-print-daily', false)
            ->assertSee('Cetak PDF')
            ->assertSee('Program studi: Semua prodi')
            ->assertSee('Penggunaan berdasarkan hari dan jam mulai')
            ->assertSee('Penggunaan ruangan per program studi')
            ->assertSee('Rincian jadwal dan waktu penggunaan')
            ->assertSee('Riwayat perubahan jadwal')
            ->assertSee('afterprint', false)
            ->assertSee('schedule-activity-accordion-heading', false)
            ->assertSee('Log Penggunaan Moving Class')
            ->assertDontSee('Statistik berdasarkan jadwal yang tercatat.')
            ->assertDontSee('schedule-activity-chart-caption', false)
            ->assertSee('Penggunaan ruangan per prodi')
            ->assertSee('Hari dan jam mulai')
            ->assertSee('Jumlah penggunaan per tanggal')
            ->assertSee('date-chart-bar', false)
            ->assertSee('Jumlah sesi kelas')
            ->assertSee('Tanggal')
            ->assertSee('Rata-rata per hari')
            ->assertSee('Tanggal tersibuk')
            ->assertSee('Ruang Uji')
            ->assertSee('Mata Kuliah Ganjil')
            ->assertViewHas('dailyChart', fn ($points): bool => $points->contains(
                fn ($point): bool => $point->count > 0
            ))
            ->assertViewHas('timeHeatmap', fn ($rows): bool => $rows->contains(
                fn ($row): bool => $row->counts->contains(fn (int $count): bool => $count > 0)
            ))
            ->assertViewHas('dailyChartWidth', fn (int $width): bool => $width > 840);

        preg_match_all('/class="date-chart-label"[^>]*>(\d{2}\/\d{2}\/\d{4})<\/text>/', $response->getContent(), $dateLabels);
        self::assertCount($response->viewData('dailyChart')->count(), $dateLabels[1]);

        $this->actingAs(User::findOrFail(2))
            ->get('/admin/log-penggunaan?id_prodi=1')
            ->assertOk()
            ->assertViewIs('admin.schedule-activity.index')
            ->assertSee('data-print-report', false)
            ->assertSee('schedule-activity-print-daily', false)
            ->assertSee('Cetak PDF')
            ->assertSee('Program studi: Prodi Uji')
            ->assertSee('Penggunaan berdasarkan hari dan jam mulai')
            ->assertSee('Penggunaan ruangan per program studi')
            ->assertSee('Rincian jadwal dan waktu penggunaan')
            ->assertSee('Riwayat perubahan jadwal')
            ->assertSee('Mata Kuliah Ganjil')
            ->assertDontSee('name="id_prodi"', false);
    }

    public function test_weekly_schedule_pdf_preview_is_available_to_academic_and_program_admins(): void
    {
        foreach ([1, 2] as $userId) {
            $this->actingAs(User::findOrFail($userId))
                ->get('/admin?week=2026-10-05')
                ->assertOk()
                ->assertSee('Cetak PDF')
                ->assertSee('id="btnCetakPdf"', false)
                ->assertDontSee('target="_blank"', false);

            $preview = $this->actingAs(User::findOrFail($userId))
                ->get('/admin?week=2026-10-05')
                ->assertOk()
                ->assertSee('schedule-print-preview', false)
                ->assertSee('schedule-print-heading', false)
                ->assertSee('Jadwal Ruangan')
                ->assertSee('Program studi')
                ->assertSee('schedule-print-table', false)
                ->assertSee('window.print()', false)
                ->assertSee("body.classList.add('schedule-print-preview')", false)
                ->assertSee('btnCetakPdf', false)
                ->assertSee('Mahasiswa');

            if ($userId === 1) {
                $preview->assertSee('Semua prodi');
            } else {
                $preview->assertSee('Prodi Uji');
            }
        }
    }

    public function test_submission_conflict_returns_to_availability_instead_of_redirecting_back_to_form(): void
    {
        $this->seedAcademicContact();
        $url = '/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09:00';
        $form = $this->get($url)->assertOk();
        preg_match('/name="booking_lock_token" value="([^"]+)"/', $form->getContent(), $matches);
        DB::table('room_booking_locks')->insert([
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'owner_token_hash' => hash('sha256', \Illuminate\Support\Str::random(40)),
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post($url, [
            'booking_lock_token' => $matches[1],
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'kontak_tujuan' => 'academic',
        ])->assertStatus(409)
            ->assertViewIs('public.room-busy')
            ->assertViewHas('backUrl', route('public.ketersediaan', [
                'id_ruangan' => 1,
                'tanggal' => '2026-10-12',
            ]));
    }

    public function test_booking_form_does_not_hold_slot_until_user_submits(): void
    {
        $this->seedAcademicContact();
        $url = '/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09:00';
        $form = $this->get($url)->assertOk();
        preg_match('/name="booking_lock_token" value="([^"]+)"/', $form->getContent(), $matches);
        self::assertDatabaseCount('room_booking_locks', 0);

        $this->post($url, [
            'booking_lock_token' => $matches[1],
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'kontak_tujuan' => 'academic',
        ])->assertOk()->assertViewIs('public.whatsapp-redirect');
        self::assertDatabaseCount('room_booking_locks', 1);
    }

    public function test_booking_lock_is_extended_then_persisted_until_admin_decision(): void
    {
        $this->seedAcademicContact();
        $url = '/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09:00';
        $form = $this->get($url)->assertOk();
        preg_match('/name="booking_lock_token" value="([^"]+)"/', $form->getContent(), $matches);
        $this->post($url, [
            'booking_lock_token' => $matches[1],
            'nama_pemohon' => 'Ahsan',
            'nim_nip' => 'NIM123456',
            'nomor_hp' => '081234567890',
            'id_prodi' => 1,
            'id_rombel' => 1,
            'id_mk' => 1,
            'jenis_penggunaan' => 'Kegiatan lainnya',
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'kontak_tujuan' => 'academic',
        ])->assertOk()->assertViewIs('public.whatsapp-redirect');
        $lock = DB::table('room_booking_locks')->first();
        $initialExpiry = Carbon::parse($lock->expires_at);

        Carbon::setTestNow(Carbon::now()->addMinutes(5));
        $this->postJson('/pengajuan-peminjaman-ruangan/kunci', [
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'token' => $matches[1],
        ])->assertOk()->assertJson(['locked' => true]);
        $renewedExpiry = Carbon::parse(DB::table('room_booking_locks')->first()->expires_at);
        self::assertTrue($renewedExpiry->gt($initialExpiry));
        self::assertTrue($renewedExpiry->equalTo(Carbon::now()->addMinutes(10)));

        Carbon::setTestNow(Carbon::now()->addMinutes(9));
        $this->postJson('/pengajuan-peminjaman-ruangan/kunci', [
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'token' => $matches[1],
        ])->assertOk()->assertJson(['locked' => true]);

        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertRedirect();
        $this->deleteJson('/pengajuan-peminjaman-ruangan/kunci', [
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '09:00',
            'token' => $matches[1],
        ])->assertNoContent();
        self::assertNull(DB::table('room_booking_locks')->value('expires_at'));
        Carbon::setTestNow(Carbon::now()->addDays(30));
        self::assertContains(
            '09:00',
            $this->getJson('/pengajuan-peminjaman-ruangan/kunci?id_ruangan=1&tanggal=2026-10-12')
                ->assertOk()
                ->json('jam_terkunci')
        );
    }

    public function test_booking_form_shows_a_return_action_without_a_timeout(): void
    {
        $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09:00')
            ->assertOk()
            ->assertSee('/cek-ketersediaan?id_ruangan=1', false)
            ->assertDontSee('data-booking-lock-countdown', false)
            ->assertDontSee('Sisa waktu pengisian:')
            ->assertSee('Kembali')
            ->assertDontSee('10 menit');
    }

    public function test_availability_marks_a_locked_slot_and_disables_its_contact_icon(): void
    {
        $this->seedAcademicContact();
        DB::table('room_booking_locks')->insert([
            'id_ruangan' => 1,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '10:00',
            'owner_token_hash' => hash('sha256', 'active-lock'),
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get('/cek-ketersediaan?id_ruangan=1&tanggal=2026-10-12')
            ->assertOk()
            ->assertSee('Sedang dipilih')
            ->assertSee('disabled data-room-booking-slot', false)
            ->assertSee('bi-calendar2-plus', false)
            ->assertSee('bi-calendar2-lock', false);

        $lockedStarts = $this->getJson('/pengajuan-peminjaman-ruangan/kunci?id_ruangan=1&tanggal=2026-10-12')
            ->assertOk()
            ->json('jam_terkunci');
        self::assertContains('09:55', $lockedStarts);
        self::assertContains('10:00', $lockedStarts);
        self::assertContains('11:35', $lockedStarts);
        self::assertNotContains('11:40', $lockedStarts);

    }

    public function test_admin_can_approve_a_booking_and_create_its_schedule(): void
    {
        $this->mock(ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();

        DB::table('booking_approval_notifications')->insert([
            'user_id' => 1,
            'details' => json_encode([
                'nama_pemohon' => 'Ahsan',
                'nomor_hp' => '081234567890',
                'prodi' => 'Prodi Uji',
                'rombel' => 'Kelas Ganjil',
                'nama_ruangan' => 'Ruang Uji',
                'jam_selesai' => '11:40',
                'id_prodi' => 1,
                'id_rombel' => 1,
                'id_mk' => 1,
                'id_ruangan' => 2,
                'tanggal' => '2026-10-12',
                'jam_mulai' => '10:00',
            ]),
            'is_read' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $admin = User::query()->findOrFail(1);
        $this->actingAs($admin);
        $header = view('admin.partials.booking-approval-notifications')->render();
        self::assertStringContainsString('bi-bell', $header);
        self::assertStringContainsString('setInterval', $header);

        $pollResponse = $this->get('/admin/pengajuan/notifikasi')
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
        self::assertStringContainsString('Ahsan', $pollResponse->json('menu_html'));
        self::assertStringContainsString('Setujui', $pollResponse->json('menu_html'));
        self::assertStringContainsString('Tolak', $pollResponse->json('menu_html'));

        $this->actingAs($admin)
            ->from('/admin')
            ->post('/admin/pengajuan/1/terima')
            ->assertRedirect('/admin/pengajuan/1/keputusan');
        $decisionPage = $this->get('/admin/pengajuan/1/keputusan')
            ->assertOk()
            ->assertSee('admin-account-identity')
            ->assertSee('Pilihan ini langsung menyimpan keputusan')
            ->assertSee('data-destination="app"', false)
            ->assertSee('data-destination="web"', false)
            ->assertDontSee('about:blank')
            ->assertDontSee('Saya sudah mengirim pesan');
        self::assertStringNotContainsString('Informasi Publik', $decisionPage->getContent());
        self::assertStringContainsString('no-store', $decisionPage->headers->get('Cache-Control'));

        $this->get('/admin')->assertOk()->assertSee('Setujui')->assertSee('Tolak');
        $this->get('/admin/pengajuan/1/terima')->assertOk();

        self::assertDatabaseHas('booking_approval_notifications', [
            'id' => 1,
            'decision_status' => 'pending',
            'id_jadwal' => null,
        ]);
        self::assertDatabaseCount('jadwal', 3);

        $whatsappResponse = $this->postJson('/admin/pengajuan/1/whatsapp/app')
            ->assertOk()
            ->assertJsonPath('decision_status', 'approved')
            ->assertJsonPath('schedule_id', 4)
            ->assertJsonPath('message', 'Pengajuan disetujui dan jadwal #4 berhasil dibuat.');
        self::assertStringStartsWith(
            'whatsapp://send?phone=6281234567890&text=',
            $whatsappResponse->json('whatsapp_url')
        );

        self::assertDatabaseHas('booking_approval_notifications', [
            'id' => 1,
            'user_id' => 1,
            'is_read' => true,
            'decision_status' => 'approved',
            'id_jadwal' => 4,
        ]);
        self::assertDatabaseHas('jadwal', [
            'id_jadwal' => 4,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 2,
            'tanggal' => '2026-10-12',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
            'semester_akademik' => 'Semester Ganjil',
        ]);
        self::assertDatabaseHas('schedule_activity_logs', [
            'schedule_id' => 4,
            'action' => 'created',
            'reason' => 'Jadwal dibuat',
        ]);
    }

    public function test_admin_notification_menu_includes_history_beyond_the_eight_most_recent_entries(): void
    {
        $notifications = [];
        for ($index = 1; $index <= 9; $index++) {
            $notifications[] = [
                'user_id' => 1,
                'details' => json_encode(['nama_pemohon' => 'Pemohon ' . $index]),
                'decision_status' => 'rejected',
                'created_at' => now()->subMinutes($index),
                'updated_at' => now()->subMinutes($index),
            ];
        }
        DB::table('booking_approval_notifications')->insert($notifications);

        $response = $this->actingAs(User::query()->findOrFail(1))
            ->get('/admin/pengajuan/notifikasi')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        self::assertStringContainsString('Pemohon 9', $response->json('menu_html'));
        self::assertStringContainsString('booking-approval-item', $response->json('menu_html'));
    }

    public function test_admin_can_reject_a_booking_without_creating_a_schedule(): void
    {
        DB::table('booking_approval_notifications')->insert([
            'user_id' => 1,
            'details' => json_encode([
                'nama_pemohon' => 'Ahsan',
                'nomor_hp' => '081234567890',
                'prodi' => 'Prodi Uji',
                'rombel' => 'Kelas Ganjil',
                'nama_ruangan' => 'Ruang Uji',
                'tanggal' => '2026-10-12',
                'jam_mulai' => '10:00',
                'jam_selesai' => '11:40',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail(1))
            ->post('/admin/pengajuan/1/tolak')
            ->assertRedirect('/admin/pengajuan/1/keputusan');
        $this->get('/admin/pengajuan/1/keputusan')
            ->assertOk()
            ->assertDontSee('Saya sudah mengirim pesan');

        self::assertDatabaseHas('booking_approval_notifications', [
            'id' => 1,
            'decision_status' => 'pending',
        ]);
        $whatsappResponse = $this->postJson('/admin/pengajuan/1/whatsapp/web')
            ->assertOk()
            ->assertJsonPath('decision_status', 'rejected');
        self::assertStringStartsWith(
            'https://web.whatsapp.com/send?phone=6281234567890&text=',
            $whatsappResponse->json('whatsapp_url')
        );

        self::assertDatabaseHas('booking_approval_notifications', [
            'id' => 1,
            'decision_status' => 'rejected',
            'is_read' => true,
        ]);
        self::assertDatabaseCount('jadwal', 3);
    }

    public function test_booking_approval_is_owned_by_the_notified_admin_and_is_idempotent(): void
    {
        $this->mock(ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();

        DB::table('booking_approval_notifications')->insert([
            'user_id' => 1,
            'details' => json_encode([
                'nama_pemohon' => 'Ahsan',
                'nomor_hp' => '081234567890',
                'prodi' => 'Prodi Uji',
                'rombel' => 'Kelas Ganjil',
                'nama_ruangan' => 'Ruang Uji',
                'jam_selesai' => '11:40',
                'id_prodi' => 1,
                'id_rombel' => 1,
                'id_mk' => 1,
                'id_ruangan' => 2,
                'tanggal' => '2026-10-12',
                'jam_mulai' => '10:00',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail(2))
            ->post('/admin/pengajuan/1/terima')
            ->assertNotFound();
        self::assertDatabaseCount('jadwal', 3);

        $admin = User::query()->findOrFail(1);
        $this->actingAs($admin)
            ->post('/admin/pengajuan/1/terima')
            ->assertRedirect('/admin/pengajuan/1/keputusan');
        $this->get('/admin/pengajuan/1/keputusan')->assertOk();
        $this->postJson('/admin/pengajuan/1/whatsapp/app')
            ->assertOk()
            ->assertJsonPath('decision_status', 'approved');
        $this->postJson('/admin/pengajuan/1/whatsapp/app')
            ->assertStatus(409);
        $this->actingAs($admin)
            ->from('/admin')
            ->post('/admin/pengajuan/1/terima')
            ->assertRedirect('/admin')
            ->assertSessionHas('error', 'Pengajuan ini sudah diputuskan sebelumnya.');

        self::assertDatabaseCount('jadwal', 4);
    }

    public function test_booking_approval_rechecks_roster_conflicts_before_creating_a_schedule(): void
    {
        DB::table('booking_approval_notifications')->insert([
            'user_id' => 1,
            'details' => json_encode([
                'nama_pemohon' => 'Ahsan',
                'nomor_hp' => '081234567890',
                'prodi' => 'Prodi Uji',
                'rombel' => 'Kelas Ganjil',
                'nama_ruangan' => 'Ruang Uji',
                'jam_selesai' => '11:40',
                'id_prodi' => 1,
                'id_rombel' => 1,
                'id_mk' => 1,
                'id_ruangan' => 2,
                'tanggal' => '2026-10-12',
                'jam_mulai' => '10:00',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('jadwal')->insert([
            'id_jadwal' => 4,
            'id_mk' => 1,
            'id_rombel' => 1,
            'id_ruangan' => 3,
            'tanggal' => '2026-10-12',
            'semester_akademik' => 'Semester Ganjil',
            'jam_mulai' => '10:00',
            'jam_selesai' => '11:40',
        ]);

        $this->actingAs(User::query()->findOrFail(1))
            ->from('/admin')
            ->post('/admin/pengajuan/1/terima')
            ->assertRedirect('/admin/pengajuan/1/keputusan');
        $this->get('/admin/pengajuan/1/keputusan')->assertOk();
        $this->postJson('/admin/pengajuan/1/whatsapp/app')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Jadwal berbenturan dengan ruangan atau rombel pada waktu yang dipilih.');

        self::assertDatabaseHas('booking_approval_notifications', [
            'id' => 1,
            'decision_status' => 'pending',
            'id_jadwal' => null,
        ]);
        self::assertDatabaseCount('jadwal', 4);
    }

    public function test_booking_form_locks_course_until_a_roster_is_selected(): void
    {
        $response = $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_prodi=1');

        $response->assertOk();
        $response->assertSee('MATA KULIAH');
        $response->assertSee('id="id_mk" name="id_mk" class="form-select" required disabled', false);
        $response->assertSee('data-courses=', false);
        $response->assertSee('Mata Kuliah Ganjil');
        $response->assertSee('data-room-capacity="30"', false);
        $response->assertSee('data-students="30"', false);
        $response->assertSee('Kapasitas ruangan tidak mencukupi');
    }

    public function test_booking_rejects_a_course_not_assigned_to_the_selected_roster(): void
    {
        $this->from('/pengajuan-peminjaman-ruangan?id_ruangan=2')
            ->post('/pengajuan-peminjaman-ruangan?id_ruangan=2', [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_prodi' => 1,
                'id_rombel' => 1,
                'id_mk' => 2,
                'jenis_penggunaan' => 'Kuliah',
                'id_ruangan' => 1,
                'tanggal' => '2026-10-12',
                'jam_mulai' => '09:00',
                'kontak_tujuan' => 'academic',
            ])
            ->assertSessionHasErrors('id_mk');
    }

    public function test_public_availability_date_limit_includes_both_semesters(): void
    {
        $response = app(PublicController::class)->beranda(Request::create('/', 'GET'));
        $expectedLastDay = Carbon::parse('2027-02-15')
            ->startOfWeek(Carbon::MONDAY)
            ->addWeeks(15)
            ->addDays(4)
            ->toDateString();

        self::assertSame($expectedLastDay, $response->getData()['batasTanggal']);
    }

    public function test_booking_form_locks_date_selected_from_an_available_slot(): void
    {
        $response = $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09%3A00');

        $response->assertOk();
        $response->assertSee('/cek-ketersediaan?id_ruangan=1&amp;tanggal=2026-10-12', false);
        $response->assertSee('readonly aria-readonly="true"', false);
        $response->assertSee('name="tanggal" value="2026-10-12"', false);
        $response->assertSee('id="jamMulaiTampilan"', false);
        $response->assertSee('name="jam_mulai" type="hidden" value="09:00"', false);
        $response->assertSee('name="nim_nip"', false);
        $response->assertSee('name="nomor_hp" type="tel"', false);
    }

    public function test_public_booking_requires_a_valid_applicant_whatsapp_number(): void
    {
        $this->from('/pengajuan-peminjaman-ruangan?id_ruangan=2')
            ->post('/pengajuan-peminjaman-ruangan?id_ruangan=2', [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '1234',
                'id_prodi' => 1,
                'id_rombel' => 1,
                'id_mk' => 1,
                'jenis_penggunaan' => 'Kuliah',
                'id_ruangan' => 2,
                'tanggal' => '2026-10-12',
                'jam_mulai' => '09:00',
                'kontak_tujuan' => 'academic',
            ])
            ->assertSessionHasErrors('nomor_hp');
    }

    public function test_booking_request_cannot_change_the_selected_slot_start_time(): void
    {
        $this->seedAcademicContact();

        $this->from('/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09%3A00')
            ->post(
                '/pengajuan-peminjaman-ruangan?id_ruangan=1&tanggal=2026-10-12&jam_mulai=09%3A00',
                [
                    'nama_pemohon' => 'Ahsan',
                    'nim_nip' => 'NIM123456',
                    'nomor_hp' => '081234567890',
                    'id_prodi' => 1,
                    'id_rombel' => 1,
                    'id_mk' => 1,
                    'jenis_penggunaan' => 'Kuliah',
                    'id_ruangan' => 1,
                    'tanggal' => '2026-10-12',
                    'jam_mulai' => '10:00',
                    'kontak_tujuan' => 'academic',
                ]
            )
            ->assertSessionHasErrors('jam_mulai');
    }

    public function test_booking_form_keeps_date_picker_when_no_slot_date_was_selected(): void
    {
        $response = $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1');

        $response->assertOk();
        $response->assertSee('class="btn btn-light"', false);
        self::assertMatchesRegularExpression('/>\s*Kembali/', $response->getContent());
        $response->assertDontSee('bi-arrow-left', false)
            ->assertSee('Kirim pengajuan')
            ->assertDontSee('Kirim pengajuan ke WhatsApp');
        $response->assertSee('id="tanggal" name="tanggal" type="date"', false);
    }

    public function test_room_move_form_shows_source_schedule_and_editable_destination_fields(): void
    {
        $response = $this->get('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan');

        $response->assertOk();
        $response->assertSee('Form Permintaan Pindah Ruangan');
        $response->assertSee('Mata Kuliah Genap');
        $response->assertSee('RUANGAN YANG DIMOHONKAN');
        $response->assertSee('name="id_ruangan"', false);
        $response->assertSee('name="tanggal" type="date"', false);
        $response->assertSee('<select id="jam_mulai" name="jam_mulai"', false);
        $response->assertSee('value="09:40" selected', false);
        $response->assertSee('data-times-url=', false);
        $response->assertDontSee('id="tanggalTampilan"', false);
        $response->assertDontSee('data-room-move-countdown', false);
        $response->assertDontSee('Sisa waktu pengisian:');
        $response->assertSee('bi-calendar2-plus', false);
        $response->assertDontSee('Durasi mengikuti jadwal saat ini.');
        $response->assertDontSee('Hanya ruangan yang tersedia dan berkapasitas cukup');
    }

    public function test_room_move_request_uses_a_distinct_whatsapp_message_template(): void
    {
        $this->seedAcademicContact();

        $response = $this->post(
            '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
            [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_jadwal' => 2,
                'id_ruangan' => 2,
                'tanggal' => '2027-02-16',
                'jam_mulai' => '13:00',
                'booking_lock_token' => $this->roomMoveLockToken(),
                'kontak_tujuan' => 'academic',
            ]
        );

        $response->assertOk();
        $response->assertViewIs('public.whatsapp-redirect');
        self::assertDatabaseCount('booking_approval_notifications', 0);
        parse_str((string) parse_url($response->viewData('appLink'), PHP_URL_QUERY), $appQuery);
        self::assertStringContainsString('*JADWAL SAAT INI*', $appQuery['text']);
        self::assertStringContainsString('• NIM/NIP pemohon: NIM123456', $appQuery['text']);
        self::assertStringContainsString('• Nomor HP/WhatsApp pemohon: 081234567890', $appQuery['text']);
        self::assertStringContainsString('*RUANGAN DAN WAKTU YANG DIMOHONKAN*', $appQuery['text']);
        self::assertStringContainsString('Ruang Tujuan', $appQuery['text']);
        self::assertStringContainsString('Selasa, 16 Februari 2027', $appQuery['text']);
        self::assertStringContainsString('13:00–14:40', $appQuery['text']);
        self::assertStringContainsString("Hormat saya,\nAhsan", $appQuery['text']);

        self::assertDatabaseCount('booking_approval_notifications', 0);
        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'web'])
            ->assertRedirect($response->viewData('webLink'));
        $notification = DB::table('booking_approval_notifications')->first();
        self::assertNotNull($notification);
        self::assertSame(1, (int) $notification->user_id);
        $details = json_decode($notification->details, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('room_move', $details['type']);
        self::assertSame(2, $details['id_jadwal']);
        self::assertSame('Ruang Uji', $details['nama_ruangan_asal']);
        self::assertSame('Ruang Tujuan', $details['nama_ruangan']);
        self::assertSame('2027-02-16', $details['tanggal']);
        self::assertSame('13:00', $details['jam_mulai']);
        self::assertDatabaseCount('room_booking_locks', 1);
    }

    public function test_admin_can_approve_a_room_move_notification_without_creating_another_schedule(): void
    {
        $this->seedAcademicContact();
        $response = $this->post(
            '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
            [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_jadwal' => 2,
                'id_ruangan' => 2,
                'tanggal' => '2027-02-16',
                'jam_mulai' => '13:00',
                'booking_lock_token' => $this->roomMoveLockToken(),
                'kontak_tujuan' => 'academic',
            ]
        );
        $response->assertOk();
        self::assertDatabaseCount('booking_approval_notifications', 0);
        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertRedirect($response->viewData('appLink'));
        $notificationId = (int) DB::table('booking_approval_notifications')->value('id');
        $this->mock(\App\Support\ScheduleJsonFile::class)
            ->shouldReceive('syncFromDatabase')
            ->once();

        $this->actingAs(User::findOrFail(1));
        $pollResponse = $this->getJson('/admin/pengajuan/notifikasi')
            ->assertOk()
            ->assertJson(['unread_count' => 1]);
        self::assertStringContainsString('Permintaan pindah ruangan', $pollResponse->json('menu_html'));
        self::assertStringContainsString('Ruang Uji', $pollResponse->json('menu_html'));

        $this->post("/admin/pengajuan/{$notificationId}/terima")
            ->assertRedirect("/admin/pengajuan/{$notificationId}/keputusan");
        $this->get("/admin/pengajuan/{$notificationId}/keputusan")
            ->assertOk()
            ->assertDontSee('Saya sudah mengirim pesan');

        self::assertDatabaseHas('jadwal', [
            'id_jadwal' => 2,
            'id_ruangan' => 1,
            'tanggal' => '2027-02-15',
        ]);
        $this->postJson("/admin/pengajuan/{$notificationId}/whatsapp/app")
            ->assertOk()
            ->assertJsonPath('decision_status', 'approved')
            ->assertJsonPath('message', 'Perpindahan jadwal #2 berhasil disetujui.');

        self::assertDatabaseHas('jadwal', [
            'id_jadwal' => 2,
            'id_ruangan' => 2,
            'tanggal' => '2027-02-16',
            'jam_mulai' => '13:00',
            'jam_selesai' => '14:40',
        ]);
        self::assertSame(3, DB::table('jadwal')->count());
        self::assertDatabaseHas('booking_approval_notifications', [
            'id' => $notificationId,
            'decision_status' => 'approved',
            'id_jadwal' => 2,
        ]);
        self::assertDatabaseHas('schedule_activity_logs', [
            'schedule_id' => 2,
            'action' => 'moved',
            'reason' => 'Perpindahan ruangan disetujui',
        ]);
        self::assertDatabaseMissing('room_booking_locks', [
            'id_ruangan' => 2,
            'tanggal' => '2027-02-16',
            'jam_mulai' => '13:00:00',
        ]);
    }

    public function test_room_move_availability_filters_capacity_and_updates_when_time_changes(): void
    {
        $availableTimes = $this->getJson('/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-22');
        $atTen = $this->getJson('/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-22&jam_mulai=10%3A00');
        $atSourceRoomTime = $this->getJson('/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-15&jam_mulai=09%3A40');
        $atOne = $this->getJson('/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-22&jam_mulai=13%3A00');

        $availableTimes->assertOk()->assertJsonStructure(['jam_mulai']);
        self::assertContains('08:00', $availableTimes->json('jam_mulai'));
        $atSourceRoomTime->assertOk();
        self::assertContains(
            1,
            array_column($atSourceRoomTime->json('ruangan'), 'id_ruangan')
        );
        $atTen->assertOk();
        self::assertEqualsCanonicalizing(
            [1, 2],
            array_column($atTen->json('ruangan'), 'id_ruangan')
        );
        $atOne->assertOk();
        self::assertEqualsCanonicalizing(
            [1, 2, 4],
            array_column($atOne->json('ruangan'), 'id_ruangan')
        );
        self::assertNotContains(3, array_column($atOne->json('ruangan'), 'id_ruangan'));
    }

    public function test_room_move_availability_excludes_hidden_rooms_and_rooms_with_incompatible_course_type(): void
    {
        DB::table('mata_kuliah')->where('id_mk', 2)->update([
            'metode' => json_encode(['Praktik']),
            'jenis_tempat' => 'Lab',
        ]);
        DB::table('ruangan')->insert([
            [
                'id_ruangan' => 5,
                'nama_ruangan' => 'B4.03',
                'kapasitas' => 40,
                'jenis' => 'Praktik',
                'status' => 'Aktif',
            ],
            [
                'id_ruangan' => 6,
                'nama_ruangan' => 'Lab Uji',
                'kapasitas' => 40,
                'jenis' => 'Praktik',
                'status' => 'Aktif',
            ],
        ]);

        $response = $this->getJson(
            '/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-22&jam_mulai=13%3A00'
        )->assertOk();

        $availableRoomIds = array_column($response->json('ruangan'), 'id_ruangan');
        self::assertContains(6, $availableRoomIds);
        self::assertNotContains(5, $availableRoomIds);
        self::assertNotContains(2, $availableRoomIds);
    }

    public function test_room_move_request_allows_the_current_room_for_a_new_time(): void
    {
        $this->seedAcademicContact();

        $response = $this->post(
            '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
            [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_jadwal' => 2,
                'id_ruangan' => 1,
                'tanggal' => '2027-02-16',
                'jam_mulai' => '10:00',
                'booking_lock_token' => $this->roomMoveLockToken(),
                'kontak_tujuan' => 'academic',
            ]
        );

        $response->assertOk()->assertViewIs('public.whatsapp-redirect');
        parse_str((string) parse_url($response->viewData('appLink'), PHP_URL_QUERY), $appQuery);
        self::assertStringContainsString('Ruang Uji', $appQuery['text']);
        self::assertStringContainsString('10:00–11:40', $appQuery['text']);
    }

    public function test_rejecting_a_room_move_releases_its_room_for_another_request(): void
    {
        $this->seedAcademicContact();
        $response = $this->post(
            '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
            [
                'nama_pemohon' => 'Ahsan',
                'nim_nip' => 'NIM123456',
                'nomor_hp' => '081234567890',
                'id_jadwal' => 2,
                'id_ruangan' => 2,
                'tanggal' => '2027-02-16',
                'jam_mulai' => '13:00',
                'booking_lock_token' => $this->roomMoveLockToken(),
                'kontak_tujuan' => 'academic',
            ]
        )->assertOk();
        self::assertDatabaseCount('booking_approval_notifications', 0);
        self::assertDatabaseHas('room_booking_locks', [
            'id_ruangan' => 2,
            'tanggal' => '2027-02-16',
            'jam_mulai' => '13:00:00',
        ]);
        self::assertNotContains(
            2,
            array_column(
                $this->getJson('/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-16&jam_mulai=14%3A00')
                    ->assertOk()
                    ->json('ruangan'),
                'id_ruangan'
            )
        );

        $this->post('/pengajuan-peminjaman-ruangan/whatsapp', ['destination' => 'app'])
            ->assertRedirect($response->viewData('appLink'));
        $notificationId = (int) DB::table('booking_approval_notifications')->value('id');
        $this->actingAs(User::findOrFail(1))
            ->post("/admin/pengajuan/{$notificationId}/tolak")
            ->assertRedirect("/admin/pengajuan/{$notificationId}/keputusan");
        $this->get("/admin/pengajuan/{$notificationId}/keputusan")->assertOk();
        $this->postJson("/admin/pengajuan/{$notificationId}/whatsapp/app")
            ->assertOk()
            ->assertJsonPath('decision_status', 'rejected');

        self::assertDatabaseMissing('room_booking_locks', [
            'id_ruangan' => 2,
            'tanggal' => '2027-02-16',
            'jam_mulai' => '13:00:00',
        ]);
        self::assertContains(
            2,
            array_column(
                $this->getJson('/pengajuan-peminjaman-ruangan/ruangan-tersedia?id_jadwal=2&tanggal=2027-02-16&jam_mulai=13%3A00')
                    ->assertOk()
                    ->json('ruangan'),
                'id_ruangan'
            )
        );
    }

    public function test_room_move_request_rejects_a_destination_without_enough_capacity(): void
    {
        $this->seedAcademicContact();

        $this->from('/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan')
            ->post(
                '/pengajuan-peminjaman-ruangan?id_ruangan=1&id_jadwal=2&aksi=pindah_ruangan',
                [
                    'nama_pemohon' => 'Ahsan',
                    'nim_nip' => 'NIM123456',
                    'nomor_hp' => '081234567890',
                    'id_jadwal' => 2,
                    'id_ruangan' => 3,
                    'tanggal' => '2027-02-16',
                    'jam_mulai' => '10:00',
                    'booking_lock_token' => $this->roomMoveLockToken(),
                    'kontak_tujuan' => 'academic',
                ]
            )
            ->assertSessionHasErrors('id_ruangan');
    }

    public function test_booking_form_provides_semester_specific_roster_options_from_selected_date(): void
    {
        $response = app(PublicController::class)->formPengajuan(
            Request::create('/pengajuan-peminjaman-ruangan', 'GET', [
                'id_ruangan' => 1,
                'id_prodi' => 1,
                'id_rombel' => 2,
                'tanggal' => '2027-02-15',
            ])
        );
        $viewData = $response->getData();

        self::assertSame('Semester Genap', $viewData['semesterTanggal']);
        self::assertSame(
            [1, 2],
            $viewData['rombelList']->pluck('id_rombel')->map(fn ($id) => (int) $id)->sort()->values()->all()
        );
        self::assertSame(2, (int) $viewData['idRombel']);
    }

    public function test_booking_form_selects_odd_rosters_for_dates_in_the_odd_term(): void
    {
        $response = app(PublicController::class)->formPengajuan(
            Request::create('/pengajuan-peminjaman-ruangan', 'GET', [
                'id_ruangan' => 1,
                'id_prodi' => 1,
                'id_rombel' => 1,
                'tanggal' => '2026-10-12',
            ])
        );
        $viewData = $response->getData();

        self::assertSame('Semester Ganjil', $viewData['semesterTanggal']);
        self::assertSame(1, (int) $viewData['idRombel']);
    }

    public function test_public_program_roster_filter_uses_the_selected_week_semester(): void
    {
        $response = app(PublicController::class)->jadwalPerProdi(
            Request::create('/jadwal-per-prodi', 'GET', [
                'id_prodi' => 1,
                'week' => '2027-02-15',
            ])
        );

        self::assertSame(
            [2],
            $response->getData()['rombelList']->pluck('id_rombel')->map(fn ($id) => (int) $id)->all()
        );
    }

    public function test_public_program_week_date_can_select_past_weeks_while_room_pages_keep_today_as_minimum(): void
    {
        $minimumDate = Carbon::today()->toDateString();
        $weekStart = Carbon::today()->startOfWeek(Carbon::MONDAY)->toDateString();
        $programResponse = $this->get('/jadwal-per-prodi?id_prodi=1&week=2026-09-23');
        $semesterStartWeek = '2026-07-20';
        $programResponse->assertOk()
            ->assertSee('value="2026-09-21"', false)
            ->assertSee('min="'.$semesterStartWeek.'"', false)
            ->assertViewHas('senin', fn (Carbon $senin) => $senin->toDateString() === '2026-09-21');

        $roomUrls = [
            '/jadwal-ruang-all?week=2026-09-23',
            '/jadwal-per-ruang?id_ruangan=1&week=2026-09-23',
        ];

        foreach ($roomUrls as $url) {
            $response = $this->get($url);
            $response->assertOk()
                ->assertSee('value="'.$minimumDate.'"', false)
                ->assertSee('min="'.$minimumDate.'"', false)
                ->assertViewHas('senin', fn (Carbon $senin) => $senin->toDateString() === $weekStart);
        }
    }

    public function test_public_schedule_pages_validate_malformed_week_parameters(): void
    {
        $urls = [
            '/jadwal-per-prodi?id_prodi=1&week=not-a-date',
            '/jadwal-ruang-all?week=not-a-date',
            '/jadwal-per-ruang?id_ruangan=1&week=not-a-date',
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertSessionHasErrors('week');
        }
    }

    public function test_public_day_date_inputs_exclude_past_dates_and_default_to_today(): void
    {
        $today = Carbon::today()->toDateString();
        $urls = [
            '/jadwal-ruang-all?mode=hari&tanggal=2026-09-28',
            '/jadwal-per-ruang?id_ruangan=1&mode=hari&tanggal=2026-09-28',
        ];

        foreach ($urls as $url) {
            $response = $this->get($url);
            $response->assertOk()
                ->assertSee('value="'.$today.'"', false)
                ->assertSee('min="'.$today.'"', false)
                ->assertSee('data-today="'.$today.'"', false);
        }
    }
}
