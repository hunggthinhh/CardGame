<?php

namespace App\Http\Controllers;

use App\Models\GameRoom;
use App\Services\CaoToRoomService;
use App\Services\DefaultTablesService;
use App\Support\CommaSeparatedIntegerInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LobbyController extends Controller
{
    public function index(Request $request, DefaultTablesService $defaultTablesService): View
    {
        $defaultTablesService->ensureDefaultTables();

        $search = trim((string) $request->query('q', ''));

        $activeRooms = GameRoom::query()
            ->where('status', 'waiting')
            ->where('game_type', 'tien_len')
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('room_name', 'like', $like)
                        ->orWhere('room_code', 'like', $like);
                });
            })
            ->withCount('roomPlayers')
            ->orderByRaw("CASE WHEN room_code LIKE 'BAN%' THEN 0 ELSE 1 END")
            ->orderBy('room_code')
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (GameRoom $room): bool => $room->room_players_count < $room->max_players)
            ->values();

        return view('lobby', [
            'user' => $request->user(),
            'activeRooms' => $activeRooms,
            'search' => $search,
            'depositRequests' => $request->user()
                ->coinDepositRequests()
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(),
            'withdrawalRequests' => $request->user()
                ->coinWithdrawalRequests()
                ->orderByDesc('created_at')
                ->limit(5)
                ->get(),
        ]);
    }

    public function rooms(): JsonResponse
    {
        $rooms = GameRoom::query()
            ->where('status', 'waiting')
            ->where('game_type', 'tien_len')
            ->withCount('roomPlayers')
            ->get(['id', 'room_code', 'room_name', 'max_players', 'ante'])
            ->map(static fn (GameRoom $room): array => [
                'id' => $room->id,
                'room_code' => $room->room_code,
                'player_count' => $room->room_players_count,
                'max_players' => $room->max_players,
            ]);

        return response()
            ->json(['rooms' => $rooms])
            ->header('Cache-Control', 'no-store');
    }

    public function createRoom(Request $request, CaoToRoomService $roomService): RedirectResponse
    {
        CommaSeparatedIntegerInput::normalize($request, ['ante', 'min_coins']);

        $request->merge([
            'ante' => $request->input('ante') ?? max(1, (int) ($request->input('min_coins') ?: 1000)),
            'suit_order' => $request->input('suit_order') ?? 'DHCS',
        ]);

        $validated = $request->validate([
            'room_name' => ['required', 'string', 'min:2', 'max:80'],
            'max_players' => ['required', 'integer', 'between:2,6'],
            'min_coins' => ['required', 'integer', 'min:0'],
            'ante' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'suit_order' => ['required', 'in:DHCS,HDCS'],
            'room_password' => ['nullable', 'string', 'max:50'],
        ], [
            'room_name.required' => 'Vui lòng nhập tên phòng.',
            'room_name.min' => 'Tên phòng phải có từ 2 đến 80 ký tự.',
            'room_name.max' => 'Tên phòng phải có từ 2 đến 80 ký tự.',
            'max_players.between' => 'Số người trong phòng phải từ 2 đến 6.',
            'min_coins.min' => 'Mức xu tối thiểu không hợp lệ.',
            'ante.min' => 'Tiền sàn phải lớn hơn 0.',
            'suit_order.in' => 'Thứ tự chất bài không hợp lệ.',
        ]);

        $rawPassword = trim((string) ($validated['room_password'] ?? ''));

        do {
            $roomCode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (GameRoom::query()->where('room_code', $roomCode)->exists());

        $room = GameRoom::query()->create([
            'room_code' => $roomCode,
            'game_type' => 'tien_len',
            'room_name' => trim($validated['room_name']),
            'password_hash' => $rawPassword !== '' ? Hash::make($rawPassword) : null,
            'min_coins' => (int) $validated['min_coins'],
            'ante' => (int) $validated['ante'],
            'suit_order' => $validated['suit_order'],
            'max_players' => (int) $validated['max_players'],
            'status' => 'waiting',
            'created_by' => $request->user()->id,
        ]);

        $roomService->joinByCode($request->user(), $room->room_code, $rawPassword);

        return redirect()->route('cao_to.index');
    }
}
