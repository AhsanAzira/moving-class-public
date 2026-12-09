<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('schedule_id')->nullable();
            $table->unsignedBigInteger('id_prodi')->nullable();
            $table->unsignedBigInteger('id_ruangan')->nullable();
            $table->string('semester', 30)->nullable();
            $table->date('schedule_date')->nullable();
            $table->date('previous_date')->nullable();
            $table->string('action', 30);
            $table->string('reason', 100)->nullable();
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->json('before_data')->nullable();
            $table->json('after_data')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['semester', 'schedule_date'], 'schedule_activity_semester_date_idx');
            $table->index(['id_prodi', 'semester', 'schedule_date'], 'schedule_activity_prodi_semester_date_idx');
            $table->index(['id_ruangan', 'semester', 'schedule_date'], 'schedule_activity_room_semester_date_idx');
            $table->index(['action', 'created_at'], 'schedule_activity_action_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_activity_logs');
    }
};
