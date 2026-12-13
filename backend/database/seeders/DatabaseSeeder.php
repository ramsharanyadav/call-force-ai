<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
        $admin = User::firstOrCreate(['email' => env('SUPER_ADMIN_EMAIL', 'admin@callforceai.test')], [
            'name' => 'Call Force AI Admin', 'password' => env('SUPER_ADMIN_PASSWORD', 'ChangeMe-123456'), 'is_active' => true,
        ]);
        $admin->syncRoles('Super Admin');

        $demoUsers = [
            [
                'email' => env('FINANCE_USER_EMAIL', 'finance@callforceai.test'),
                'name' => 'Call Force AI Finance',
                'password' => env('FINANCE_USER_PASSWORD', 'ChangeMe-Finance-123456'),
                'role' => 'Finance',
            ],
            [
                'email' => env('SUPPORT_USER_EMAIL', 'support@callforceai.test'),
                'name' => 'Call Force AI Support',
                'password' => env('SUPPORT_USER_PASSWORD', 'ChangeMe-Support-123456'),
                'role' => 'Support',
            ],
        ];

        foreach ($demoUsers as $demoUser) {
            $user = User::firstOrCreate(['email' => $demoUser['email']], [
                'name' => $demoUser['name'],
                'password' => $demoUser['password'],
                'is_active' => true,
            ]);
            $user->syncRoles($demoUser['role']);
        }

        $this->call(DemoDataSeeder::class);
    }
}
