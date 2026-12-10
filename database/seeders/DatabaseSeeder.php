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

        $seedDemoAccounts = filter_var(
            env('RSPC_SEED_DEMO_ACCOUNTS', false),
            FILTER_VALIDATE_BOOLEAN
        );

        if (app()->isProduction() && ! $seedDemoAccounts) {
            $this->command?->warn('Demo users and entries were skipped in production.');

            return;
        }

        $this->call([
            DemoUsersSeeder::class,
            DemoContestantsSeeder::class,
        ]);
    }
}
