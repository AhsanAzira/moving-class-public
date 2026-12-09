<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('narahubung', function (Blueprint $table): void {
            $table->id('id_narahubung');
            $table->string('scope_key')->unique();
            $table->foreignId('id_prodi')->nullable()->constrained('prodi', 'id_prodi')->cascadeOnDelete();
            $table->string('nama');
            $table->string('no_hp', 30);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('narahubung');
    }
};
