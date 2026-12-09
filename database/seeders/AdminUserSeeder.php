<?php
namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = User::MAIN_ADMIN_EMAIL;

        $existingMainAdmin = DB::table('users')
            ->where(function ($query) use ($email): void {
                $query->where('is_main_admin', true)
                    ->orWhere('email', $email);
            })
            ->first();

        if ($existingMainAdmin) {
            DB::table('users')->where('id', $existingMainAdmin->id)->update([
                'is_main_admin' => true,
                'updated_at'    => now(),
            ]);

            return;
        }

        DB::table('users')->insert([
            'name'          => 'Admin Penjadwalan',
            'email'         => $email,
            'password'      => Hash::make('admin123'),
            'role'          => 'admin_akademik',
            'is_main_admin' => true,
            'updated_at'    => now(),
            'created_at'    => now(),
        ]);
    }
}
