<?php

namespace App\Http\Controllers;

use App\Models\CoinTransaction;
use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\GameState;
use App\Models\RoomPlayer;
use App\Models\User;
use App\Services\FixedAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $currentUser = $request->user();
        $totalUsers = User::query()->where('role', 'user')->count();
        $totalCoins = (int) User::query()->sum('coins');

        $users = ($currentUser->isAdmin() || $currentUser->hasPermission('manage_players'))
            ? User::query()->where('role', 'user')->orderByDesc('created_at')->get()
            : collect();

        $rooms = $currentUser->hasPermission('manage_rooms')
            ? GameRoom::query()
                ->where('game_type', 'tien_len')
                ->withCount('roomPlayers')
                ->orderByDesc('created_at')
                ->get()
            : collect();

        $histories = $currentUser->hasPermission('view_history')
            ? GameHistory::query()
                ->with(['winner:id,display_name,username', 'room:id,room_code,room_name'])
                ->orderByDesc('played_at')
                ->limit(10)
                ->get()
            : collect();

        $coinTransactions = $currentUser->hasPermission('manage_players')
            ? CoinTransaction::query()
                ->with(['user:id,username,display_name', 'admin:id,username,display_name'])
                ->whereNotNull('admin_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
            : collect();

        return view('admin.dashboard', [
            'currentUser' => $currentUser,
            'totalUsers' => $totalUsers,
            'totalCoins' => $totalCoins,
            'users' => $users,
            'rooms' => $rooms,
            'histories' => $histories,
            'coinTransactions' => $coinTransactions,
            'permissionLabels' => User::ADMIN_PERMISSIONS,
        ]);
    }

    public function userCoinHistory(User $target): View
    {
        $transactions = $target->coinTransactions()
            ->with('admin:id,username,display_name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('admin.user-coin-history', [
            'target' => $target,
            'transactions' => $transactions,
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
                'password_encrypted' => Crypt::encryptString($validated['password']),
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
    ): RedirectResponse|JsonResponse {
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

    public function updateUserPassword(
        Request $request,
        User $target,
        FixedAdminService $fixedAdminService
    ): RedirectResponse {
        if ($target->isAdmin() || strtolower($target->username) === $fixedAdminService->fixedAdminUsername()) {
            return redirect()
                ->route('admin.dashboard')
                ->withErrors(['admin' => 'Không thể đổi mật khẩu tài khoản quản trị cố định tại đây.']);
        }

        $validated = $request->validate([
            'new_password' => ['required', 'string', 'min:8', 'max:100'],
        ], [
            'new_password.required' => 'Vui lòng nhập mật khẩu mới.',
            'new_password.min' => 'Mật khẩu người chơi cần ít nhất 8 ký tự.',
        ]);

        $target->update([
            'password_hash' => Hash::make($validated['new_password']),
            'password_encrypted' => Crypt::encryptString($validated['new_password']),
        ]);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã đổi mật khẩu cho '.$target->display_name.'.');
    }

    public function deleteUser(
        Request $request,
        User $target,
        FixedAdminService $fixedAdminService
    ): RedirectResponse|JsonResponse {
        if (
            $target->isAdmin()
            || strtolower($target->username) === $fixedAdminService->fixedAdminUsername()
            || $target->id === $request->user()->id
        ) {
            return redirect()
                ->route('admin.dashboard')
                ->withErrors(['admin' => 'Không thể xóa tài khoản quản trị hoặc tài khoản đang đăng nhập.']);
        }

        $displayName = $target->display_name;

        DB::transaction(function () use ($target, $request): void {
            RoomPlayer::query()->where('user_id', $target->id)->delete();
            CoinTransaction::query()->where('user_id', $target->id)->delete();
            CoinTransaction::query()->where('admin_id', $target->id)->update(['admin_id' => null]);
            GameHistory::query()->where('winner_id', $target->id)->update(['winner_id' => null]);
            GameRoom::query()->where('created_by', $target->id)->update(['created_by' => $request->user()->id]);
            $target->delete();
        });

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã xóa tài khoản '.$displayName.'.');
    }

    public function adjustUserCoins(Request $request, User $target): RedirectResponse|JsonResponse
    {
        $amountInput = $request->input('amount');
        if (is_string($amountInput) && preg_match('/\A[0-9]{1,3}(?:,[0-9]{3})+\z/', $amountInput) === 1) {
            $request->merge(['amount' => str_replace(',', '', $amountInput)]);
        }

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'not_in:0'],
            'operation' => ['nullable', 'in:deposit,withdraw'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.required' => 'Vui lòng nhập số xu.',
            'amount.integer' => 'Số xu phải là số nguyên.',
            'amount.not_in' => 'Số xu phải khác 0.',
        ]);

        $rawAmount = (int) $validated['amount'];
        $operation = $validated['operation'] ?? null;

        if ($operation === 'deposit') {
            $amount = abs($rawAmount);
        } elseif ($operation === 'withdraw') {
            $amount = -abs($rawAmount);
        } else {
            $amount = $rawAmount;
        }

        $reason = trim((string) ($validated['reason'] ?? '')) ?: ($amount > 0 ? 'Admin nạp xu' : 'Admin rút xu');

        $error = DB::transaction(function () use ($target, $amount, $reason, $request): ?string {
            $lockedUser = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $newBalance = $lockedUser->coins + $amount;

            if ($newBalance < 0) {
                return 'Số dư xu sau khi rút không thể nhỏ hơn 0.';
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

        $actionText = $amount > 0
            ? 'Đã nạp '.number_format($amount).' xu cho '.$target->display_name.'.'
            : 'Đã rút '.number_format(abs($amount)).' xu từ '.$target->display_name.'.';

        return redirect()
            ->route('admin.dashboard')
            ->with('success', $actionText);
    }

    public function createRoom(Request $request): RedirectResponse
    {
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

        GameRoom::query()->create([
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

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã tạo phòng Cào Tố. Mã phòng: '.$roomCode);
    }

    public function updatePermissions(
        Request $request,
        User $target,
        FixedAdminService $fixedAdminService
    ): RedirectResponse {
        if ($target->isAdmin() || strtolower($target->username) === $fixedAdminService->fixedAdminUsername()) {
            return redirect()
                ->route('admin.dashboard')
                ->withErrors(['admin' => 'Không thể thay đổi phân quyền của tài khoản quản trị cố định.']);
        }

        $allowed = array_keys(User::ADMIN_PERMISSIONS);
        $requested = $request->input('permissions', []);
        if (! is_array($requested)) {
            $requested = [];
        }

        $clean = array_values(array_intersect($allowed, array_map('strval', $requested)));
        $target->update(['permissions' => $clean]);

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã cập nhật phân quyền cho '.$target->display_name.'.');
    }

    public function closeRoom(Request $request, GameRoom $room): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($room): void {
            $room->update(['status' => 'finished']);
            RoomPlayer::query()->where('room_id', $room->id)->delete();
            GameState::query()->where('room_id', $room->id)->delete();
        });

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Đã đóng phòng.',
                'status' => 'finished',
            ]);
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Đã đóng phòng.');
    }

    public function reopenRoom(Request $request, GameRoom $room): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($room): void {
            RoomPlayer::query()->where('room_id', $room->id)->delete();
            GameState::query()->where('room_id', $room->id)->delete();
            $room->update(['status' => 'waiting']);
        });

        $msg = 'Đã mở lại phòng '.$room->room_name.'.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'status' => 'waiting',
            ]);
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('success', $msg);
    }

    public function deleteRoom(Request $request, GameRoom $room): RedirectResponse|JsonResponse
    {
        $roomName = $room->room_name;
        $deletedId = $room->id;

        DB::transaction(function () use ($room): void {
            GameHistory::query()->where('room_id', $room->id)->update(['room_id' => null]);
            RoomPlayer::query()->where('room_id', $room->id)->delete();
            GameState::query()->where('room_id', $room->id)->delete();
            $room->delete();
        });

        $msg = 'Đã xóa bàn '.$roomName.'.';
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => $msg,
                'deleted_room_id' => $deletedId,
            ]);
        }

        return redirect()
            ->route('admin.dashboard')
            ->with('success', $msg);
    }
}
