<?php

namespace App\Http\Controllers;

use App\Models\CoinTransaction;
use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\RoomPlayer;
use App\Models\User;
use App\Services\FixedAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(): View
    {
        $totalUsers = User::query()->where('role', 'user')->count();
        $totalCoins = (int) User::query()->sum('coins');

        $users = User::query()
            ->where('role', 'user')
            ->orderByDesc('created_at')
            ->get();

        $rooms = GameRoom::query()
            ->where('game_type', 'tien_len')
            ->withCount('roomPlayers')
            ->orderByDesc('created_at')
            ->get();

        $histories = GameHistory::query()
            ->with(['winner:id,display_name,username', 'room:id,room_code,room_name'])
            ->orderByDesc('played_at')
            ->limit(10)
            ->get();

        return view('admin.dashboard', [
            'totalUsers' => $totalUsers,
            'totalCoins' => $totalCoins,
            'users' => $users,
            'rooms' => $rooms,
            'histories' => $histories,
        ]);
    }

    public function createUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'regex:/^[a-zA-Z0-9_]{4,40}$/', 'unique:users,username'],
            'display_name' => ['required', 'string', 'min:2', 'max:60'],
            'password' => ['required', 'string', 'min:8'],
            'initial_coins' => ['required', 'integer', 'min:0'],
        ], [
            'username.required' => 'Vui lòng nhập tên đăng nhập.',
            'username.regex' => 'Tên đăng nhập phải có 4–40 ký tự, chỉ gồm chữ, số hoặc dấu gạch dưới.',
            'username.unique' => 'Tên đăng nhập đã tồn tại.',
            'display_name.required' => 'Vui lòng nhập tên hiển thị.',
            'display_name.min' => 'Tên hiển thị phải có từ 2 đến 60 ký tự.',
            'display_name.max' => 'Tên hiển thị phải có từ 2 đến 60 ký tự.',
            'password.min' => 'Mật khẩu người chơi cần ít nhất 8 ký tự.',
            'initial_coins.integer' => 'Số xu khởi tạo không hợp lệ.',
            'initial_coins.min' => 'Số xu khởi tạo không hợp lệ.',
        ]);

        DB::transaction(function () use ($validated, $request): void {
            $player = User::query()->create([
                'username' => trim($validated['username']),
                'password_hash' => Hash::make($validated['password']),
                'display_name' => trim($validated['display_name']),
                'coins' => (int) $validated['initial_coins'],
                'role' => 'user',
                'status' => 'active',
            ]);

            if ($player->coins > 0) {
                CoinTransaction::query()->create([
                    'user_id' => $player->id,
                    'admin_id' => $request->user()->id,
                    'amount' => $player->coins,
                    'balance_after' => $player->coins,
                    'reason' => 'Cấp xu khởi tạo khi tạo tài khoản',
                ]);
            }
        });

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã tạo tài khoản người chơi thành công.');
    }

    public function updateUserStatus(
        Request $request,
        User $target,
        FixedAdminService $fixedAdminService
    ): RedirectResponse {
        $status = $request->input('status') === 'locked' ? 'locked' : 'active';

        if ($target->isAdmin() || strtolower($target->username) === $fixedAdminService->fixedAdminUsername()) {
            return redirect()
                ->route('admin.dashboard')
                ->withErrors(['admin' => 'Không thể khóa tài khoản quản trị cố định.']);
        }

        $target->update(['status' => $status]);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', $status === 'locked' ? 'Đã khóa tài khoản người chơi.' : 'Đã mở khóa tài khoản người chơi.');
    }

    public function adjustUserCoins(Request $request, User $target): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'integer', 'not_in:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.required' => 'Vui lòng nhập số xu điều chỉnh.',
            'amount.integer' => 'Số xu điều chỉnh phải là số nguyên.',
            'amount.not_in' => 'Số xu điều chỉnh phải khác 0.',
        ]);

        $amount = (int) $validated['amount'];
        $reason = trim((string) ($validated['reason'] ?? '')) ?: ($amount > 0 ? 'Admin cộng xu' : 'Admin trừ xu');

        $error = DB::transaction(function () use ($target, $amount, $reason, $request): ?string {
            $lockedUser = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $newBalance = $lockedUser->coins + $amount;

            if ($newBalance < 0) {
                return 'Số dư xu sau điều chỉnh không thể nhỏ hơn 0.';
            }

            $lockedUser->update(['coins' => $newBalance]);

            CoinTransaction::query()->create([
                'user_id' => $lockedUser->id,
                'admin_id' => $request->user()->id,
                'amount' => $amount,
                'balance_after' => $newBalance,
                'reason' => $reason,
            ]);

            return null;
        });

        if ($error !== null) {
            return redirect()
                ->route('admin.dashboard')
                ->withErrors(['admin' => $error]);
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã cập nhật xu cho '.$target->display_name.'.');
    }

    public function createRoom(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'room_name' => ['required', 'string', 'min:2', 'max:80'],
            'max_players' => ['required', 'integer', 'between:2,4'],
            'min_coins' => ['required', 'integer', 'min:0'],
        ], [
            'room_name.required' => 'Vui lòng nhập tên phòng.',
            'room_name.min' => 'Tên phòng phải có từ 2 đến 80 ký tự.',
            'room_name.max' => 'Tên phòng phải có từ 2 đến 80 ký tự.',
            'max_players.between' => 'Số người trong phòng phải từ 2 đến 4.',
            'min_coins.min' => 'Mức xu tối thiểu không hợp lệ.',
        ]);

        do {
            $roomCode = strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
        } while (GameRoom::query()->where('room_code', $roomCode)->exists());

        GameRoom::query()->create([
            'room_code' => $roomCode,
            'game_type' => 'tien_len',
            'room_name' => trim($validated['room_name']),
            'min_coins' => (int) $validated['min_coins'],
            'max_players' => (int) $validated['max_players'],
            'status' => 'waiting',
            'created_by' => $request->user()->id,
        ]);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã tạo phòng Tiến lên. Mã phòng: '.$roomCode);
    }

    public function closeRoom(Request $request, GameRoom $room): RedirectResponse
    {
        if ($room->created_by !== $request->user()->id) {
            abort(403, 'Bạn không có quyền đóng phòng này.');
        }

        DB::transaction(function () use ($room): void {
            $room->update(['status' => 'finished']);
            RoomPlayer::query()->where('room_id', $room->id)->delete();
        });

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã đóng phòng.');
    }
}
