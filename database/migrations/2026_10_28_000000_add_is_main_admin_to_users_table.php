<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('is_main_admin')->default(false);
        });

        DB::table('users')
            ->where('role', 'admin')
            ->whereRaw('LOWER(email) = ?', [strtolower(User::MAIN_ADMIN_EMAIL)])
            ->update(['is_main_admin' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('is_main_admin');
        });
    }
};
