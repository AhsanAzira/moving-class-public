<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'academic_admin')
            ->update(['role' => 'admin']);

        DB::table('account_access_requests')
            ->where('role', 'academic_admin')
            ->update(['role' => 'admin']);
    }

    public function down(): void
    {
        DB::table('users')
            ->where('role', 'admin')
            ->whereNull('id_prodi')
            ->whereRaw('LOWER(email) <> ?', ['admin@poltekkes.ac.id'])
            ->update(['role' => 'academic_admin']);

        DB::table('account_access_requests')
            ->where('role', 'admin')
            ->whereNull('id_prodi')
            ->update(['role' => 'academic_admin']);
    }
};
