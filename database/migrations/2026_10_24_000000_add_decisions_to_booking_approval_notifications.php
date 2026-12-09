<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_approval_notifications', function (Blueprint $table): void {
            $table->string('decision_status')->default('pending')->after('is_read');
            $table->timestamp('decided_at')->nullable()->after('decision_status');
            $table->foreignId('id_jadwal')->nullable()->after('decided_at')
                ->constrained('jadwal', 'id_jadwal')->nullOnDelete();
            $table->index(
                ['user_id', 'decision_status', 'created_at'],
                'booking_approval_user_decision_created_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('booking_approval_notifications', function (Blueprint $table): void {
            $table->dropIndex('booking_approval_user_decision_created_idx');
            $table->dropForeign(['id_jadwal']);
            $table->dropColumn(['decision_status', 'decided_at', 'id_jadwal']);
        });
    }
};
