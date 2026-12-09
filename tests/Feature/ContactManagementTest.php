<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ContactManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
        });
        Schema::create('narahubung', function (Blueprint $table): void {
            $table->id('id_narahubung');
            $table->string('scope_key')->unique();
            $table->foreignId('id_prodi')->nullable()->constrained('prodi', 'id_prodi')->cascadeOnDelete();
            $table->string('nama');
            $table->string('no_hp', 30);
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->foreignId('id_prodi')->nullable()->constrained('prodi', 'id_prodi')->nullOnDelete();
            $table->rememberToken();
            $table->timestamps();
        });
        DB::table('prodi')->insert([
            ['id_prodi' => 1, 'nama_prodi' => 'D3 Keperawatan'],
            ['id_prodi' => 2, 'nama_prodi' => 'D3 Kebidanan'],
        ]);
        $this->actingAs(User::query()->create([
            'name' => 'Admin Prodi',
            'email' => 'prodi@example.test',
            'password' => 'password123',
            'role' => 'admin_prodi',
            'id_prodi' => 1,
        ]));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('narahubung');
        Schema::dropIfExists('prodi');
        parent::tearDown();
    }

    public function test_program_admin_can_set_and_update_only_own_contact_number(): void
    {
        $this->get(route('admin.contacts'))
            ->assertOk()
            ->assertSee('Nomor Narahubung Prodi')
            ->assertSee('D3 Keperawatan')
            ->assertDontSee('Nama narahubung')
            ->assertDontSee('Hapus');

        $this->post(route('admin.contacts.store'), [
            'no_hp' => '081234567890',
        ])->assertRedirect(route('admin.contacts'));

        self::assertDatabaseHas('narahubung', [
            'scope_key' => 'prodi:1',
            'id_prodi' => 1,
            'no_hp' => '081234567890',
        ]);

        $this->post(route('admin.contacts.store'), [
            'id_prodi' => 2,
            'no_hp' => '081298765432',
        ])->assertRedirect(route('admin.contacts'));
        self::assertDatabaseMissing('narahubung', ['scope_key' => 'prodi:2']);

        $this->post(route('admin.contacts.store'), [
            'no_hp' => '081298765432',
        ])->assertRedirect(route('admin.contacts'));

        self::assertSame(1, DB::table('narahubung')->where('id_prodi', 1)->count());
        self::assertDatabaseHas('narahubung', [
            'scope_key' => 'prodi:1',
            'no_hp' => '081298765432',
        ]);
        $this->get(route('admin.contacts'))
            ->assertOk()
            ->assertSee('value="081298765432"', false)
            ->assertDontSee('Hapus kontak')
            ->assertDontSee('Nama narahubung');
    }

    public function test_program_admin_cannot_access_another_program_contact_or_account_management(): void
    {
        DB::table('narahubung')->insert([
            'scope_key' => 'prodi:2',
            'id_prodi' => 2,
            'nama' => 'Narahubung Prodi',
            'no_hp' => '081234567891',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('admin.users'))->assertRedirect(route('schedule.index'));
        $this->put('/admin/contacts/1')->assertNotFound();
        $this->delete('/admin/contacts/1')->assertNotFound();
        self::assertDatabaseHas('narahubung', ['scope_key' => 'prodi:2']);
    }
}
