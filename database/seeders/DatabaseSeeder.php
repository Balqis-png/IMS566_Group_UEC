<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Ordered strictly by foreign-key dependency sequence.
        $this->call([
            StateSeeder::class,
            IprmsaBranchSeeder::class,
            CampusSeeder::class,
            RoleSeeder::class,
            PermissionSeeder::class,
            EventCategorySeeder::class,
        ]);

        if (app()->environment(['local', 'development', 'testing'])) {
            $this->call([
                DevelopmentSampleDataSeeder::class,
            ]);
        }
    }
}