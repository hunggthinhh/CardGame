<?php

namespace App\Services;

use App\Models\GameRoom;
use App\Models\GameState;

class DefaultTablesService
{
    public function __construct(private readonly FixedAdminService $fixedAdminService) {}

    public function ensureDefaultTables(): void
    {
        $admin = $this->fixedAdminService->ensureFixedAdmin();

        $tables = [
            ['code' => 'BAN001', 'name' => 'Bàn 1', 'min_coins' => 0],
            ['code' => 'BAN002', 'name' => 'Bàn 2', 'min_coins' => 0],
            ['code' => 'BAN003', 'name' => 'Bàn 3', 'min_coins' => 1000],
            ['code' => 'BAN004', 'name' => 'Bàn 4', 'min_coins' => 1000],
            ['code' => 'BAN005', 'name' => 'Bàn 5', 'min_coins' => 5000],
            ['code' => 'BAN006', 'name' => 'Bàn 6', 'min_coins' => 5000],
            ['code' => 'BAN007', 'name' => 'Bàn 7', 'min_coins' => 10000],
            ['code' => 'BAN008', 'name' => 'Bàn 8', 'min_coins' => 20000],
        ];

        foreach ($tables as $table) {
            $room = GameRoom::query()->where('room_code', $table['code'])->first();

            if (! $room) {
                GameRoom::query()->create([
                    'room_code' => $table['code'],
                    'game_type' => 'tien_len',
                    'room_name' => $table['name'],
                    'password_hash' => null,
                    'min_coins' => $table['min_coins'],
                    'max_players' => 4,
                    'status' => 'waiting',
                    'created_by' => $admin->id,
                ]);
            } elseif ($room->status === 'finished' && $room->roomPlayers()->count() === 0) {
                GameState::query()->where('room_id', $room->id)->delete();
                $room->update(['status' => 'waiting']);
            }
        }
    }
}
