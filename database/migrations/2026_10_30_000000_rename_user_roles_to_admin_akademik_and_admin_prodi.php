<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('admin_akademik')->change();
        });

        DB::table('users')
            ->where('role', 'admin')
            ->update(['role' => 'admin_akademik']);
        DB::table('users')
            ->where('role', 'program_admin')
            ->update(['role' => 'admin_prodi']);

        DB::table('account_access_requests')
            ->where('role', 'admin')
            ->update(['role' => 'admin_akademik']);
        DB::table('account_access_requests')
            ->where('role', 'program_admin')
            ->update(['role' => 'admin_prodi']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('role')->default('admin')->change();
        });

        DB::table('users')
            ->where('role', 'admin_akademik')
            ->update(['role' => 'admin']);
        DB::table('users')
            ->where('role', 'admin_prodi')
            ->update(['role' => 'program_admin']);

        DB::table('account_access_requests')
            ->where('role', 'admin_akademik')
            ->update(['role' => 'admin']);
        DB::table('account_access_requests')
            ->where('role', 'admin_prodi')
            ->update(['role' => 'program_admin']);
    }
};
