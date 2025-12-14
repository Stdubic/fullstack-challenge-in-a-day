<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Create test users with different balances
        $users = [
            [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'password' => Hash::make('password'),
                'balance' => 10000.00,
            ],
            [
                'name' => 'Trader One',
                'email' => 'trader1@example.com',
                'password' => Hash::make('password'),
                'balance' => 50000.00,
            ],
            [
                'name' => 'Trader Two',
                'email' => 'trader2@example.com',
                'password' => Hash::make('password'),
                'balance' => 25000.00,
            ],
            [
                'name' => 'Demo User',
                'email' => 'demo@example.com',
                'password' => Hash::make('password'),
                'balance' => 15000.00,
            ],
        ];

        foreach ($users as $userData) {
            User::firstOrCreate(
                ['email' => $userData['email']],
                $userData
            );
        }

        $this->command->info('Users seeded successfully!');
        $this->command->info('Login credentials:');
        $this->command->info('  - test@example.com / password');
        $this->command->info('  - trader1@example.com / password');
        $this->command->info('  - trader2@example.com / password');
        $this->command->info('  - demo@example.com / password');
    }
}
