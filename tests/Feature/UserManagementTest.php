<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
            $table->timestamps();
        });
        Schema::create('narahubung', function (Blueprint $table): void {
            $table->id('id_narahubung');
            $table->string('scope_key')->unique();
            $table->foreignId('id_prodi')->nullable()->constrained('prodi', 'id_prodi')->cascadeOnDelete();
            $table->string('nama');
            $table->string('no_hp', 30);
            $table->timestamps();
        });
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->id('id_pengaturan');
            $table->string('semester_aktif');
            $table->date('tanggal_mulai_ganjil')->nullable();
            $table->date('tanggal_mulai_genap')->nullable();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->foreignId('id_prodi')->nullable()->constrained('prodi', 'id_prodi')->nullOnDelete();
            $table->boolean('is_main_admin')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('account_access_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->index();
            $table->string('role');
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->string('password');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('requested_by_name')->nullable();
            $table->string('requested_by_email')->nullable();
            $table->string('status')->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewed_by_name')->nullable();
            $table->string('reviewed_by_email')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => 'D3 Keperawatan'],
            ['id_prodi' => 2, 'nama_prodi' => 'D3 Kebidanan'],
        ]);
        DB::table('app_settings')->insert([
            'id_pengaturan' => 1,
            'semester_aktif' => 'Semester Ganjil',
            'tanggal_mulai_ganjil' => '2026-07-20',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('account_access_requests');
        Schema::dropIfExists('users');
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('narahubung');
        Schema::dropIfExists('prodi');

        parent::tearDown();
    }

    public function test_main_admin_can_add_an_account_directly_without_approval(): void
    {
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');

        $this->actingAs($mainAdmin)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Tambah akun')
            ->assertSee('Tambah akun admin prodi')
            ->assertDontSee('Ajukan akun baru')
            ->assertDontSee('Kirim untuk persetujuan')
            ->assertSee('Riwayat akun')
            ->assertSee('account-requests-list is-scrollable', false)
            ->assertSee('aria-label="Akun admin yang sedang masuk"', false)
            ->assertSee('Test Admin')
            ->assertSee(User::MAIN_ADMIN_EMAIL)
            ->assertDontSee('Manajemen Pengguna')
            ->assertDontSee('Edit nama akun admin');

        $this->post(route('admin.users.store'), [
            'name' => 'Admin Prodi Baru',
            'email' => 'New.Admin@example.com',
            'id_prodi' => 1,
            'no_hp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success', 'Akun baru berhasil ditambahkan dan langsung aktif.');

        $created = User::query()->where('email', 'new.admin@example.com')->firstOrFail();
        self::assertSame('admin_prodi', $created->role);
        self::assertSame(1, (int) $created->id_prodi);
        self::assertTrue(Hash::check('password123', $created->password));
        self::assertDatabaseHas('narahubung', [
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'no_hp' => '081234567890',
        ]);
        $request = DB::table('account_access_requests')->where('email', 'new.admin@example.com')->first();
        self::assertNotNull($request);
        self::assertSame('admin_prodi', $request->role);
        self::assertSame('created', $request->status);
        self::assertSame('', $request->password);
        self::assertSame(1, (int) $request->id_prodi);
        self::assertSame((int) $mainAdmin->id, (int) $request->requested_by);
        self::assertSame((int) $mainAdmin->id, (int) $request->reviewed_by);

        $this->actingAs($mainAdmin)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('new.admin@example.com')
            ->assertSee('Terbuat')
            ->assertSee(Carbon::parse($request->created_at)->format('d/m/Y H:i'))
            ->assertSee('Dibuat oleh')
            ->assertSee('Test Admin')
            ->assertDontSee('Setujui')
            ->assertDontSee('Tolak');
    }

    public function test_only_main_admin_can_manage_accounts_and_academic_account_is_not_creatable(): void
    {
        $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $academicAdmin = $this->makeUser('academic@example.com', 'admin_akademik');

        $this->actingAs($academicAdmin)
            ->get(route('admin.users'))
            ->assertRedirect(route('schedule.index'));

        self::assertFalse($academicAdmin->canManageAccess());
    }

    public function test_legacy_account_requests_are_read_only_history_without_approval_actions(): void
    {
        $requester = $this->makeUser('program-admin@example.com', 'admin_prodi', 1);
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $requestId = $this->createRequest($requester, 'new-admin@example.com', 'admin_prodi', 1);

        $this->actingAs($mainAdmin)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('new-admin@example.com')
            ->assertSee('Riwayat lama')
            ->assertDontSee('Setujui')
            ->assertDontSee('Tolak')
            ->assertDontSee('Disetujui');

        $this->post("/admin/users/{$requestId}/approve")->assertNotFound();
        $this->post("/admin/users/{$requestId}/reject")->assertNotFound();

        self::assertDatabaseHas('account_access_requests', [
            'id' => $requestId,
            'status' => 'pending',
        ]);
    }

    public function test_program_admin_cannot_manage_accounts(): void
    {
        $programAdmin = $this->makeUser('program-admin@example.com', 'admin_prodi', 1);

        $this->actingAs($programAdmin)
            ->get(route('admin.users'))
            ->assertRedirect(route('schedule.index'));

        $this->post(route('admin.users.store'), [
            'name' => 'Akun Prodi Manipulasi',
            'email' => 'tampered@example.com',
            'id_prodi' => 2,
            'no_hp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('schedule.index'));

        self::assertDatabaseMissing('account_access_requests', ['email' => 'tampered@example.com']);

        self::assertDatabaseMissing('account_access_requests', ['email' => 'own-program@example.com']);
        self::assertDatabaseMissing('users', ['email' => 'own-program@example.com']);
    }

    public function test_managers_can_delete_linked_accounts_without_losing_request_history(): void
    {
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $accountToDelete = $this->makeUser('academic@example.com', 'admin_prodi', 2);
        $requestByDeletedAccount = $this->createRequest(
            $accountToDelete,
            'requested-by-deleted@example.com',
            'admin_prodi',
            1
        );

        $otherRequester = $this->makeUser('program-admin@example.com', 'admin_prodi', 1);
        $reviewedByDeletedAccount = $this->createRequest(
            $otherRequester,
            'reviewed-by-deleted@example.com',
            'admin_prodi',
            1
        );
        DB::table('account_access_requests')->where('id', $reviewedByDeletedAccount)->update([
            'status' => 'approved',
            'reviewed_by' => $accountToDelete->id,
            'reviewed_by_name' => $accountToDelete->name,
            'reviewed_by_email' => $accountToDelete->email,
        ]);

        $this->actingAs($mainAdmin)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Hapus akun')
            ->assertSee('data-confirm-card', false)
            ->assertSee('accountConfirmModal', false)
            ->assertSee('data-confirm-message="Akses akun ini akan langsung dicabut dan penghapusan dicatat pada riwayat akun."', false)
            ->assertDontSee('onsubmit="return confirm(', false)
            ->assertSee('academic@example.com');

        $this->delete(route('admin.users.destroy', $accountToDelete->id))
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success');

        self::assertDatabaseMissing('users', ['id' => $accountToDelete->id]);
        self::assertDatabaseHas('account_access_requests', [
            'id' => $requestByDeletedAccount,
            'requested_by' => null,
            'requested_by_name' => 'Test Admin',
            'requested_by_email' => 'academic@example.com',
            'status' => 'cancelled',
            'password' => '',
            'reviewed_by' => $mainAdmin->id,
            'reviewed_by_name' => $mainAdmin->name,
        ]);
        self::assertDatabaseHas('account_access_requests', [
            'id' => $reviewedByDeletedAccount,
            'reviewed_by' => null,
            'reviewed_by_name' => 'Test Admin',
            'reviewed_by_email' => 'academic@example.com',
            'status' => 'approved',
        ]);
        self::assertDatabaseHas('account_access_requests', [
            'name' => 'Test Admin',
            'email' => 'academic@example.com',
            'role' => 'admin_prodi',
            'status' => 'deleted',
            'password' => '',
            'requested_by' => null,
            'reviewed_by' => $mainAdmin->id,
            'reviewed_by_name' => $mainAdmin->name,
            'reviewed_by_email' => $mainAdmin->email,
        ]);

        $this->get(route('admin.users'))
            ->assertOk()
            ->assertSee('academic@example.com')
            ->assertSee('Dihapus')
            ->assertSee('Dihapus oleh')
            ->assertSee('Test Admin');

        $programAccount = $this->makeUser('program-to-delete@example.com', 'admin_prodi', 1);
        $this->actingAs($mainAdmin)
            ->delete(route('admin.users.destroy', $programAccount->id))
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success');
        self::assertDatabaseMissing('users', ['id' => $programAccount->id]);
    }

    public function test_account_deletion_cannot_remove_main_admin_or_current_user(): void
    {
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $otherAcademic = $this->makeUser('academic@example.com', 'admin_prodi', 1);

        $this->actingAs($mainAdmin)
            ->delete(route('admin.users.destroy', $mainAdmin->id))
            ->assertForbidden();

        $this->actingAs($otherAcademic)
            ->delete(route('admin.users.destroy', $otherAcademic->id))
            ->assertRedirect(route('schedule.index'));

        self::assertDatabaseHas('users', ['id' => $mainAdmin->id]);
        self::assertDatabaseHas('users', ['id' => $otherAcademic->id]);
    }

    public function test_program_admin_cannot_access_user_management(): void
    {
        $requester = $this->makeUser('program-admin@example.com', 'admin_prodi', 1);
        $requestId = $this->createRequest($requester, 'pending@example.com', 'admin_akademik');

        $this->actingAs($requester)
            ->get(route('admin.users'))
            ->assertRedirect(route('schedule.index'));

        $this->post(route('admin.users.store'), [
            'name' => 'Akun Terlarang',
            'email' => 'blocked@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('schedule.index'));
        $this->post("/admin/users/{$requestId}/approve")->assertNotFound();
        self::assertDatabaseMissing('users', ['email' => 'blocked@example.com']);

        $this->get(route('admin.contacts'))
            ->assertOk()
            ->assertSee('Nomor Narahubung Prodi')
            ->assertSee('D3 Keperawatan');
        $this->post(route('schedule.store'))
            ->assertSessionHasErrors(['id_mk', 'id_rombel', 'id_ruangan', 'tanggal', 'jam_mulai']);
        $this->post(route('schedule.auto'))->assertRedirect(route('schedule.index'));

    }

    public function test_only_one_active_program_admin_can_be_created_per_program(): void
    {
        $requester = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $this->actingAs($requester);

        $this->post(route('admin.users.store'), [
            'name' => 'Admin Prodi Satu',
            'email' => 'prodi1@example.com',
            'id_prodi' => 1,
            'no_hp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('admin.users'));

        $this->post(route('admin.users.store'), [
            'name' => 'Admin Prodi Duplikat',
            'email' => 'prodi2@example.com',
            'id_prodi' => 1,
            'no_hp' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('id_prodi');

        self::assertSame(1, DB::table('users')->where('role', 'admin_prodi')->where('id_prodi', 1)->count());
    }

    public function test_main_admin_can_edit_account_program_contact_and_reset_password(): void
    {
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $account = $this->makeUser('program@example.com', 'admin_prodi', 1);
        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'nama' => 'Narahubung Prodi',
            'no_hp' => '081234567890',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($mainAdmin)
            ->put(route('admin.users.update', $account->id), [
                'name' => 'Admin Prodi Diperbarui',
                'email' => 'program.updated@example.com',
                'id_prodi' => 2,
                'no_hp' => '081298765432',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success');

        $account->refresh();
        self::assertSame('Admin Prodi Diperbarui', $account->name);
        self::assertSame('program.updated@example.com', $account->email);
        self::assertSame(2, (int) $account->id_prodi);
        self::assertTrue(Hash::check('newpassword123', $account->password));
        self::assertDatabaseMissing('narahubung', ['scope_key' => 'prodi:1']);
        self::assertDatabaseHas('narahubung', [
            'scope_key' => 'prodi:2',
            'id_prodi' => 2,
            'no_hp' => '081298765432',
        ]);
        $updateLog = DB::table('account_access_requests')
            ->where('email', 'program.updated@example.com')
            ->where('status', 'updated')
            ->first();
        self::assertNotNull($updateLog);
        self::assertSame('Admin Prodi Diperbarui', $updateLog->name);
        self::assertSame('admin_prodi', $updateLog->role);
        self::assertSame(2, (int) $updateLog->id_prodi);
        self::assertSame((int) $mainAdmin->id, (int) $updateLog->requested_by);
        self::assertSame($mainAdmin->email, $updateLog->requested_by_email);
        self::assertSame('', $updateLog->password);

        $this->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Diperbarui')
            ->assertSee('Diperbarui oleh')
            ->assertSee($mainAdmin->name)
            ->assertSee(Carbon::parse($updateLog->created_at)->format('d/m/Y H:i'));
    }

    public function test_main_admin_email_can_be_updated_without_losing_management_access(): void
    {
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');

        $this->actingAs($mainAdmin)
            ->put(route('admin.users.update', $mainAdmin->id), [
                'name' => 'Admin Penjadwalan',
                'email' => 'admin.updated@example.com',
                'no_hp' => '081298765432',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertRedirect(route('admin.users'))
            ->assertSessionHas('success');

        $mainAdmin->refresh();
        self::assertSame('admin.updated@example.com', $mainAdmin->email);
        self::assertTrue($mainAdmin->is_main_admin);
        self::assertTrue($mainAdmin->canManageAccess());

        $this->actingAs($mainAdmin)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('admin.updated@example.com');
    }

    public function test_program_admin_cannot_be_moved_to_another_occupied_program(): void
    {
        $mainAdmin = $this->makeUser(User::MAIN_ADMIN_EMAIL, 'admin_akademik');
        $firstAccount = $this->makeUser('first@example.com', 'admin_prodi', 1);
        $this->makeUser('second@example.com', 'admin_prodi', 2);

        $this->actingAs($mainAdmin)
            ->put(route('admin.users.update', $firstAccount->id), [
                'name' => $firstAccount->name,
                'email' => $firstAccount->email,
                'id_prodi' => 2,
                'no_hp' => '081298765432',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertSessionHasErrors('id_prodi');

        self::assertSame(1, (int) $firstAccount->fresh()->id_prodi);
    }

    private function makeUser(string $email, string $role, ?int $idProdi = null): User
    {
        return User::query()->create([
            'name' => 'Test Admin',
            'email' => $email,
            'password' => 'password123',
            'role' => $role,
            'id_prodi' => $idProdi,
        ]);
    }

    private function createRequest(User $requester, string $email, string $role, ?int $idProdi = null): int
    {
        return (int) DB::table('account_access_requests')->insertGetId([
            'name' => 'Admin Diminta',
            'email' => $email,
            'role' => $role,
            'id_prodi' => $idProdi,
            'password' => Hash::make('password123'),
            'requested_by' => $requester->id,
            'requested_by_name' => $requester->name,
            'requested_by_email' => $requester->email,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
