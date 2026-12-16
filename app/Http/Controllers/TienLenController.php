<?php

namespace App\Http\Controllers;

use App\Models\GameRoom;
use App\Services\TienLenRoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TienLenController extends Controller
{
    public function index(Request $request, TienLenRoomService $roomService): View
    {
        $user = $request->user();
        $error = null;
        $room = null;

        if ($request->filled('code')) {
            $joinResult = $roomService->joinByCode($user, (string) $request->query('code'));
            $room = $joinResult['room'];
            $error = $joinResult['error'];
        } else {
            $room = $roomService->currentRoomFor($user);
        }

        $players = $room
            ? $room->roomPlayers()->with('user:id,username,display_name')->get()
            : collect();

        return view('games.tien_len.index', [
            'user' => $user,
            'room' => $room,
            'players' => $players,
            'error' => $error,
            'positionNames' => ['seat-bottom', 'seat-left', 'seat-top', 'seat-right'],
        ]);
    }

    public function leave(Request $request, TienLenRoomService $roomService): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'min:1'],
        ]);

        $roomService->leaveRoom($request->user(), (int) $validated['room_id']);

        return redirect()->route('lobby');
    }

    public function state(GameRoom $room, Request $request, TienLenRoomService $roomService): JsonResponse
    {
        $result = $roomService->getState($room, $request->user());

        return response()
            ->json($result['payload'], $result['statusCode'])
            ->header('Cache-Control', 'no-store');
    }

    public function action(GameRoom $room, Request $request, TienLenRoomService $roomService): JsonResponse
    {
        $action = (string) $request->input('action', '');
        if (! in_array($action, ['play', 'pass', 'restart'], true)) {
            return response()
                ->json(['error' => 'Yêu cầu không hợp lệ'], 400)
                ->header('Cache-Control', 'no-store');
        }

        $cards = $request->input('cards', []);
        if (! is_array($cards)) {
            $cards = [];
        }

        $result = $roomService->performAction($room, $request->user(), $action, $cards);

        return response()
            ->json($result['payload'], $result['statusCode'])
            ->header('Cache-Control', 'no-store');
    }
}
