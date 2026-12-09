<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            ConferenceCatalogSeeder::class,
        ]);

        if (app()->isProduction()) {
            $this->command?->warn('Demo users and entries were skipped in production.');

            return;
        }

        $this->call([
            DemoUsersSeeder::class,
            DemoContestantsSeeder::class,
        ]);
    }
}
