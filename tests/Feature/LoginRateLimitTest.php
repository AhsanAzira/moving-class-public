<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LoginRateLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->rememberToken();
            $table->timestamps();
        });

        \Illuminate\Support\Facades\DB::table('users')->insert([
            'name' => 'Admin Uji',
            'email' => 'admin@example.com',
            'password' => Hash::make('correct-password'),
            'role' => 'admin_akademik',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('users');
        RateLimiter::clear('admin@example.com|127.0.0.1');

        parent::tearDown();
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login', [
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'correct-password',
        ])
            ->assertSessionHasErrors('email')
            ->assertSessionDoesntHaveErrors(['password']);
    }

    public function test_password_recovery_is_removed_from_login_and_routes(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Lupa kata sandi?');

        $this->get('/forgot-password')->assertNotFound();
        $this->post('/forgot-password')->assertNotFound();
        $this->get('/reset-password/test-token')->assertNotFound();
        $this->post('/reset-password')->assertNotFound();
    }

    public function test_successful_login_clears_failed_attempts_and_requires_admin_role_for_admin_page(): void
    {
        RateLimiter::hit('admin@example.com|127.0.0.1', 60);

        $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'correct-password',
        ])->assertRedirect(route('schedule.index'));

        $this->assertAuthenticated();
        self::assertSame(0, RateLimiter::attempts('admin@example.com|127.0.0.1'));
    }

    public function test_authenticated_non_admin_can_open_login_and_switch_to_admin_account(): void
    {
        \Illuminate\Support\Facades\DB::table('users')->insert([
            'name' => 'Pengguna Uji',
            'email' => 'user@example.com',
            'password' => Hash::make('user-password'),
            'role' => 'user',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/login', [
            'email' => 'user@example.com',
            'password' => 'user-password',
        ])->assertRedirect(route('public.beranda'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('akun non-admin');

        $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'correct-password',
        ])->assertRedirect(route('schedule.index'));

        $this->assertAuthenticatedAs(\App\Models\User::where('email', 'admin@example.com')->first());
    }

    public function test_role_default_migration_keeps_existing_admins_and_defaults_new_users_to_user(): void
    {
        $migration = require database_path('migrations/2026_10_13_010000_set_neutral_role_default.php');
        $migration->up();

        \Illuminate\Support\Facades\DB::table('users')->insert([
            'name' => 'Pengguna Baru',
            'email' => 'new@example.com',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        self::assertSame(
            'admin_akademik',
            \Illuminate\Support\Facades\DB::table('users')->where('email', 'admin@example.com')->value('role')
        );
        self::assertSame(
            'user',
            \Illuminate\Support\Facades\DB::table('users')->where('email', 'new@example.com')->value('role')
        );
    }
}
