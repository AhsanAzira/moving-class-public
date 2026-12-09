<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->where('role', 'admin')
            ->whereNotNull('id_prodi')
            ->update(['role' => 'program_admin']);

        DB::table('users')
            ->where('role', 'admin')
            ->whereNull('id_prodi')
            ->whereRaw('LOWER(email) <> ?', ['admin@poltekkes.ac.id'])
            ->update(['role' => 'academic_admin']);

        Schema::create('account_access_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->index();
            $table->string('role');
            $table->foreignId('id_prodi')->nullable()->constrained('prodi', 'id_prodi')->nullOnDelete();
            $table->string('password');
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_access_requests');

        DB::table('users')
            ->whereIn('role', ['program_admin', 'academic_admin'])
            ->update(['role' => 'admin']);
    }
};
