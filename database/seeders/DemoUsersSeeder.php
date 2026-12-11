<?php

namespace Database\Seeders;

use App\Models\Judge;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $seedDemoAccounts = filter_var(
            env('RSPC_SEED_DEMO_ACCOUNTS', false),
            FILTER_VALIDATE_BOOLEAN
        );

        if (app()->isProduction() && ! $seedDemoAccounts) {
            $this->command?->warn('Demo user seeding is disabled in production.');

            return;
        }

        $password = config('app.demo_password');

        if (! is_string($password) || $password === '') {
            throw new \LogicException('Set RSPC_DEMO_PASSWORD before seeding demo users.');
        }

        $admin = User::updateOrCreate(
            ['email' => 'admin@rspc.local'],
            [
                'name' => 'RSPC Demo Admin',
                'password' => Hash::make($password),
            ]
        );
        $admin->syncRoles('super_admin');

        $registrar = User::updateOrCreate(
            ['email' => 'registrar@rspc.local'],
            [
                'name' => 'RSPC Demo Registrar',
                'password' => Hash::make($password),
            ]
        );
        $registrar->syncRoles('registrar');

        $validator = User::updateOrCreate(
            ['email' => 'validator@rspc.local'],
            [
                'name' => 'RSPC Demo Validator',
                'password' => Hash::make($password),
            ]
        );
        $validator->syncRoles('validator');

        foreach (range(1, 5) as $number) {
            $name = sprintf('RSPC Demo Judge %02d', $number);
            $user = User::updateOrCreate(
                ['email' => sprintf('judge%02d@rspc.local', $number)],
                [
                    'name' => $name,
                    'password' => Hash::make($password),
                ]
            );
            $user->syncRoles('judge');

            Judge::updateOrCreate(
                ['user_id' => $user->id],
                ['name' => $name]
            );
        }
    }
}
