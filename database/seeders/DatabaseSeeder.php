<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AdminUserSeeder::class);
        $this->call(MasterDataSeeder::class);
        $this->call(RepairScheduleCapacitySeeder::class);
        $this->call(SynchronizeScheduleTimesSeeder::class);

        // Rebuild source 4-SKS blocks before balancing days.
        $this->call(SourceFourSksBlockSeeder::class);

        // Balance daily class load.
        $this->call(BalanceScheduleDaysSeeder::class);

        // Validate the final seeded state, after all seeders that can move schedules.
        $this->call(RepairScheduleCapacitySeeder::class);
        $this->call(ValidateScheduleCapacitySeeder::class);
    }
}
