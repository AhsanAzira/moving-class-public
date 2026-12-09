<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->where('email', 'mahasiswa@poltekkes.ac.id')->delete();
    }

    public function down(): void
    {
        // Akun mahasiswa tidak dipulihkan karena autentikasi mahasiswa sudah dihapus.
    }
};
