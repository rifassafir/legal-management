<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            WorkflowTemplateSeeder::class,
            DemoDataSeeder::class,
            LeaveSeeder::class,
        ]);
    }
}
