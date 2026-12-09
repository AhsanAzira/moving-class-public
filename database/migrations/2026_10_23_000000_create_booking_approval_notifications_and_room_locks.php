<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_approval_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('details');
            $table->boolean('is_read')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'is_read', 'created_at'], 'booking_approval_user_read_created_idx');
        });

        Schema::create('room_booking_locks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('id_ruangan')->constrained('ruangan', 'id_ruangan')->cascadeOnDelete();
            $table->date('tanggal');
            $table->time('jam_mulai');
            $table->string('owner_token_hash', 64);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['id_ruangan', 'tanggal', 'jam_mulai']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_booking_locks');
        Schema::dropIfExists('booking_approval_notifications');
    }
};
