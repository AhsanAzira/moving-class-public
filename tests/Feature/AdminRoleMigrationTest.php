<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminRoleMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('prodi', function (Blueprint $table): void {
            $table->id('id_prodi');
            $table->string('nama_prodi');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('email');
            $table->string('role');
            $table->unsignedBigInteger('id_prodi')->nullable();
        });
        DB::table('prodi')->insert(['id_prodi' => 1, 'nama_prodi' => 'Prodi Uji']);
        DB::table('users')->insert([
            ['id' => 1, 'email' => User::MAIN_ADMIN_EMAIL, 'role' => 'admin', 'id_prodi' => null],
            ['id' => 2, 'email' => 'academic@example.com', 'role' => 'admin', 'id_prodi' => null],
            ['id' => 3, 'email' => 'program@example.com', 'role' => 'admin', 'id_prodi' => 1],
            ['id' => 4, 'email' => 'user@example.com', 'role' => 'user', 'id_prodi' => null],
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('account_access_requests');
        Schema::dropIfExists('users');
        Schema::dropIfExists('prodi');

        parent::tearDown();
    }

    public function test_academic_admin_role_is_merged_into_admin(): void
    {
        $migration = require base_path(
            'database/migrations/2026_10_16_000000_add_account_access_requests_and_split_admin_roles.php'
        );
        $migration->up();

        self::assertSame('admin', DB::table('users')->where('id', 1)->value('role'));
        self::assertSame('academic_admin', DB::table('users')->where('id', 2)->value('role'));
        self::assertSame('program_admin', DB::table('users')->where('id', 3)->value('role'));
        self::assertSame('user', DB::table('users')->where('id', 4)->value('role'));
        self::assertTrue(Schema::hasTable('account_access_requests'));
        self::assertTrue(Schema::hasColumn('account_access_requests', 'reviewed_by'));

        DB::table('account_access_requests')->insert([
            'name' => 'Admin Akademik Lama',
            'email' => 'request@example.com',
            'role' => 'academic_admin',
            'id_prodi' => null,
            'password' => '',
            'requested_by' => 1,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $mergeMigration = require base_path(
            'database/migrations/2026_10_19_000000_merge_academic_admin_into_admin_role.php'
        );
        $mergeMigration->up();

        self::assertSame('admin', DB::table('users')->where('id', 2)->value('role'));
        self::assertSame(
            'admin',
            DB::table('account_access_requests')->where('email', 'request@example.com')->value('role')
        );

        $accountMigration = require base_path(
            'database/migrations/2026_10_19_010000_limit_admin_accounts_per_program.php'
        );
        $accountMigration->up();

        self::assertSame('admin', DB::table('users')->where('id', 1)->value('role'));
        self::assertSame('program_admin', DB::table('users')->where('id', 2)->value('role'));
        self::assertSame('program_admin', DB::table('users')->where('id', 3)->value('role'));
        $indexNames = array_column(Schema::getIndexes('users'), 'name');
        self::assertContains('users_id_prodi_unique', $indexNames);
    }
}
