<?php

namespace App\Http\Controllers;

use App\Models\GameRoom;
use App\Services\CaoToRoomService;
use App\Support\CommaSeparatedIntegerInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CaoToController extends Controller
{
    public function index(Request $request, CaoToRoomService $roomService): View
    {
        $user = $request->user();
        $error = null;
        $room = null;
        $needsPassword = false;
        $pendingRoomCode = '';

        if ($request->filled('code')) {
            $joinResult = $roomService->joinByCode(
                $user,
                (string) $request->query('code'),
                $request->query('room_password')
            );
            $room = $joinResult['room'];
            $error = $joinResult['error'];
            $needsPassword = (bool) ($joinResult['needs_password'] ?? false);
            $pendingRoomCode = (string) ($joinResult['room_code'] ?? strtoupper(trim((string) $request->query('code'))));
        } else {
            $room = $roomService->currentRoomFor($user);

            if (! $room && $request->boolean('random')) {
                $joinResult = $roomService->joinRandomRoom($user);
                $room = $joinResult['room'];
                $error = $joinResult['error'];
            }
        }

        $players = $room
            ? $room->roomPlayers()->with('user:id,username,display_name')->orderBy('seat_no')->get()
            : collect();

        if ($room) {
            $viewerIndex = $players->search(
                fn ($membership) => (int) $membership->user_id === (int) $user->id
            );
            if ($viewerIndex !== false) {
                $players = $players->slice($viewerIndex)
                    ->concat($players->take($viewerIndex))
                    ->values();
            }
        }

        $positionLayouts = [
            2 => ['seat-bottom', 'seat-top'],
            3 => ['seat-bottom', 'seat-top-left', 'seat-top-right'],
            4 => ['seat-bottom', 'seat-left', 'seat-top', 'seat-right'],
            5 => ['seat-bottom', 'seat-top-left', 'seat-bottom-left', 'seat-top-right', 'seat-bottom-right'],
            6 => ['seat-bottom', 'seat-top-left', 'seat-bottom-left', 'seat-top', 'seat-bottom-right', 'seat-top-right'],
        ];
        $layoutSize = max(2, min(6, $players->count()));

        return view('games.cao_to.index', [
            'user' => $user,
            'room' => $room,
            'players' => $players,
            'error' => $error,
            'needsPassword' => $needsPassword,
            'pendingRoomCode' => $pendingRoomCode,
            'positionNames' => $positionLayouts[$layoutSize],
        ]);
    }

    public function leave(Request $request, CaoToRoomService $roomService): RedirectResponse
    {
        $validated = $request->validate([
            'room_id' => ['required', 'integer', 'min:1'],
        ]);

        $roomService->leaveRoom($request->user(), (int) $validated['room_id']);

        return redirect()->route('lobby');
    }

    public function state(GameRoom $room, Request $request, CaoToRoomService $roomService): JsonResponse
    {
        $result = $roomService->getState($room, $request->user());

        return response()
            ->json($result['payload'], $result['statusCode'])
            ->header('Cache-Control', 'no-store');
    }

    public function action(GameRoom $room, Request $request, CaoToRoomService $roomService): JsonResponse
    {
        CommaSeparatedIntegerInput::normalize($request, ['raise_amount']);

        $action = (string) $request->input('action', '');
        if (! in_array($action, ['ready', 'call', 'raise', 'fold', 'all_in', 'restart'], true)) {
            return response()
                ->json(['error' => 'Yêu cầu không hợp lệ'], 400)
                ->header('Cache-Control', 'no-store');
        }

        $raiseAmount = (int) $request->input('raise_amount', 0);
        $result = $roomService->performAction($room, $request->user(), $action, $raiseAmount);

        return response()
            ->json($result['payload'], $result['statusCode'])
            ->header('Cache-Control', 'no-store');
    }
}
