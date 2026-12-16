<?php

namespace App\Http\Controllers;

use App\Models\GameRoom;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LobbyController extends Controller
{
    public function index(Request $request): View
    {
        $activeRooms = GameRoom::query()
            ->where('status', 'waiting')
            ->where('game_type', 'tien_len')
            ->withCount('roomPlayers')
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (GameRoom $room): bool => $room->room_players_count < $room->max_players)
            ->values();

        return view('lobby', [
            'user' => $request->user(),
            'activeRooms' => $activeRooms,
        ]);
    }
}
