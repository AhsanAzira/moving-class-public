<?php

namespace Tests\Feature;

use Database\Seeders\AdminUserSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('admin_akademik');
            $table->boolean('is_main_admin')->default(false);
            $table->rememberToken();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('users');
        parent::tearDown();
    }

    public function test_seeder_creates_the_admin_once_without_resetting_existing_credentials_or_role(): void
    {
        $seeder = new AdminUserSeeder();
        $seeder->run();

        $user = DB::table('users')->where('email', 'admin@poltekkes.ac.id')->first();
        self::assertNotNull($user);
        self::assertSame('Admin Penjadwalan', $user->name);
        self::assertSame('admin_akademik', $user->role);
        self::assertTrue(Hash::check('admin123', $user->password));

        DB::table('users')->where('email', 'admin@poltekkes.ac.id')->update([
            'password' => Hash::make('changed-password'),
            'role' => 'user',
        ]);
        $seeder->run();

        $user = DB::table('users')->where('email', 'admin@poltekkes.ac.id')->first();
        self::assertSame(1, DB::table('users')->where('email', 'admin@poltekkes.ac.id')->count());
        self::assertSame('user', $user->role);
        self::assertTrue(Hash::check('changed-password', $user->password));
    }
}
