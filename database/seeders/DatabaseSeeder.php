<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\FixedAdminService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(FixedAdminService::class)->ensureFixedAdmin();

        $demoPlayers = [
            ['username' => 'player1', 'display_name' => 'Người chơi 1'],
            ['username' => 'player2', 'display_name' => 'Người chơi 2'],
        ];

        foreach ($demoPlayers as $demo) {
            $user = User::query()->firstOrCreate(
                ['username' => $demo['username']],
                [
                    'password_hash' => Hash::make('Player@123'),
                    'password_encrypted' => Crypt::encryptString('Player@123'),
                    'display_name' => $demo['display_name'],
                    'coins' => 100000,
                    'role' => 'user',
                    'status' => 'active',
                ]
            );

            if (empty($user->password_encrypted)) {
                $user->update(['password_encrypted' => Crypt::encryptString('Player@123')]);
            }
        }
    }
}
