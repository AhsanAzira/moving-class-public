<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserRoleRenameMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('role')->default('admin');
        });
        Schema::create('account_access_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('role');
        });

        DB::table('users')->insert([
            ['role' => 'admin'],
            ['role' => 'program_admin'],
        ]);
        DB::table('account_access_requests')->insert([
            ['role' => 'admin'],
            ['role' => 'program_admin'],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('account_access_requests');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_it_renames_roles_and_updates_the_default_and_can_be_rolled_back(): void
    {
        $migration = require base_path(
            'database/migrations/2026_10_30_000000_rename_user_roles_to_admin_akademik_and_admin_prodi.php'
        );

        $migration->up();

        self::assertSame(['admin_akademik', 'admin_prodi'], DB::table('users')->orderBy('id')->pluck('role')->all());
        self::assertSame(
            ['admin_akademik', 'admin_prodi'],
            DB::table('account_access_requests')->orderBy('id')->pluck('role')->all()
        );
        DB::statement('INSERT INTO users DEFAULT VALUES');
        $defaultUserId = (int) DB::getPdo()->lastInsertId();
        self::assertSame('admin_akademik', DB::table('users')->where('id', $defaultUserId)->value('role'));
        DB::table('users')->where('id', $defaultUserId)->delete();

        $migration->down();

        self::assertSame(['admin', 'program_admin'], DB::table('users')->orderBy('id')->pluck('role')->all());
        self::assertSame(
            ['admin', 'program_admin'],
            DB::table('account_access_requests')->orderBy('id')->pluck('role')->all()
        );
    }
}
