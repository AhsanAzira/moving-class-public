<?php

use Database\Seeders\RepairScheduleCapacitySeeder;
use Database\Seeders\ValidateScheduleCapacitySeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(RepairScheduleCapacitySeeder::class)->run();
        app(ValidateScheduleCapacitySeeder::class)->run();
    }

    public function down(): void
    {
        // Schedule repairs are intentionally not reverted.
    }
};
