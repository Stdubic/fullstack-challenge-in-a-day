<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Database\Seeder;

class AssetSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Get users
        $testUser = User::where('email', 'test@example.com')->first();
        $trader1 = User::where('email', 'trader1@example.com')->first();
        $trader2 = User::where('email', 'trader2@example.com')->first();

        if (! $testUser || ! $trader1 || ! $trader2) {
            $this->command->warn('Users not found. Please run UserSeeder first.');

            return;
        }

        // Create assets for test users
        $assets = [
            // Test User - has some BTC
            [
                'user_id' => $testUser->id,
                'symbol' => 'BTC',
                'amount' => 0.5,
                'locked_amount' => 0,
            ],
            [
                'user_id' => $testUser->id,
                'symbol' => 'ETH',
                'amount' => 2.0,
                'locked_amount' => 0,
            ],
            // Trader 1 - has BTC and ETH
            [
                'user_id' => $trader1->id,
                'symbol' => 'BTC',
                'amount' => 1.5,
                'locked_amount' => 0,
            ],
            [
                'user_id' => $trader1->id,
                'symbol' => 'ETH',
                'amount' => 10.0,
                'locked_amount' => 0,
            ],
            // Trader 2 - has some BTC
            [
                'user_id' => $trader2->id,
                'symbol' => 'BTC',
                'amount' => 0.8,
                'locked_amount' => 0,
            ],
        ];

        foreach ($assets as $assetData) {
            Asset::updateOrCreate(
                [
                    'user_id' => $assetData['user_id'],
                    'symbol' => $assetData['symbol'],
                ],
                $assetData
            );
        }

        $this->command->info('Assets seeded successfully!');
    }
}
