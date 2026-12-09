<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereIn('role', ['admin', 'academic_admin'])
            ->whereRaw('LOWER(email) <> ?', [User::MAIN_ADMIN_EMAIL])
            ->update(['role' => 'program_admin']);

        $duplicateProgram = DB::table('users')
            ->whereNotNull('id_prodi')
            ->select('id_prodi')
            ->groupBy('id_prodi')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateProgram) {
            throw new RuntimeException(
                "Multiple user accounts are assigned to program {$duplicateProgram->id_prodi}. "
                .'Resolve duplicate program assignments before applying the unique account limit.'
            );
        }

        Schema::table('users', function ($table): void {
            $table->unique('id_prodi', 'users_id_prodi_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function ($table): void {
            $table->dropUnique('users_id_prodi_unique');
        });
    }
};
