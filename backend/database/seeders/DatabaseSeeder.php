<?php
namespace Database\Seeders;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;
    public function run():void
    {
        $this->call(RolePermissionSeeder::class);
        $admin=User::firstOrCreate(['email'=>env('SUPER_ADMIN_EMAIL','admin@callforceai.test')],[
            'name'=>'Call Force AI Admin','password'=>env('SUPER_ADMIN_PASSWORD','ChangeMe-123456'),'is_active'=>true,
        ]);
        $admin->syncRoles('Super Admin');
        $this->call(DemoDataSeeder::class);
    }
}
