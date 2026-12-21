<?php

namespace App\Http\Controllers;

use App\Models\CoinTransaction;
use App\Models\CoinDepositRequest;
use App\Models\CoinWithdrawalRequest;
use App\Models\GameHistory;
use App\Models\GameRoom;
use App\Models\GameState;
use App\Models\RoomPlayer;
use App\Models\User;
use App\Services\FixedAdminService;
use App\Support\CommaSeparatedIntegerInput;
use Illuminate\Support\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        $pendingDepositRequests = $currentUser->hasPermission('manage_players')
            ? CoinDepositRequest::query()->where('status', 'pending')->count()
            : 0;
        $pendingWithdrawalRequests = $currentUser->hasPermission('manage_players')
            ? CoinWithdrawalRequest::query()->where('status', 'pending')->count()
            : 0;
        $overviewData = $currentUser->hasPermission('manage_players')
            ? $this->getOverviewData($request)
            : [];

        return view('admin.dashboard', [
            'currentUser' => $currentUser,
            'totalUsers' => $totalUsers,
            'totalCoins' => $totalCoins,
            'users' => $users,
            'rooms' => $rooms,
            'histories' => $histories,
            'coinTransactions' => $coinTransactions,
            'pendingDepositRequests' => $pendingDepositRequests,
            'pendingWithdrawalRequests' => $pendingWithdrawalRequests,
            'permissionLabels' => User::ADMIN_PERMISSIONS,
            'overviewAction' => route('admin.home'),
            ...$overviewData,
        ]);
    }

    public function overview(Request $request): View
    {
        return view('admin.overview', [
            'overviewAction' => route('admin.overview'),
            ...$this->getOverviewData($request),
        ]);
    }

    /**
     * @return array{
     *     period: string,
     *     periodLabel: string,
     *     periodCommission: int,
     *     periodGames: int,
     *     totalCommission: int,
     *     topDepositors: \Illuminate\Support\Collection,
     *     recentGames: \Illuminate\Database\Eloquent\Collection
     * }
     */
    private function getOverviewData(Request $request): array
    {
        $validated = $request->validate([
            'period' => ['sometimes', 'in:day,week,month'],
        ]);
        $period = $validated['period'] ?? 'day';
        $now = now();
        $periodStart = match ($period) {
            'week' => $now->copy()->startOfWeek(Carbon::MONDAY),
            'month' => $now->copy()->startOfMonth(),
            default => $now->copy()->startOfDay(),
        };
        $periodEnd = match ($period) {
            'week' => $periodStart->copy()->addWeek(),
            'month' => $periodStart->copy()->addMonth(),
            default => $periodStart->copy()->addDay(),
        };
        $periodLabel = match ($period) {
            'week' => 'tuần này',
            'month' => 'tháng này',
            default => 'hôm nay',
        };

        $periodGamesQuery = GameHistory::query()
            ->where('played_at', '>=', $periodStart)
            ->where('played_at', '<', $periodEnd);
        $periodCommission = (int) (clone $periodGamesQuery)->sum('commission_amount');
        $periodGames = (int) (clone $periodGamesQuery)->count();
        $totalCommission = (int) GameHistory::query()->sum('commission_amount');

        $topDepositors = DB::table('coin_transactions')
            ->join('users', 'users.id', '=', 'coin_transactions.user_id')
            ->whereNotNull('coin_transactions.admin_id')
            ->where('coin_transactions.amount', '>', 0)
            ->where('coin_transactions.reason', '!=', 'Cấp xu khởi tạo khi tạo tài khoản')
            ->where('coin_transactions.created_at', '>=', $periodStart)
            ->where('coin_transactions.created_at', '<', $periodEnd)
            ->select(
                'users.id',
                'users.username',
                'users.display_name',
                DB::raw('SUM(coin_transactions.amount) as total_deposited')
            )
            ->groupBy('users.id', 'users.username', 'users.display_name')
            ->orderByDesc('total_deposited')
            ->orderBy('users.id')
            ->limit(10)
            ->get();

        $recentGames = GameHistory::query()
            ->with(['winner:id,display_name,username', 'room:id,room_code,room_name'])
            ->where('played_at', '>=', $periodStart)
            ->where('played_at', '<', $periodEnd)
            ->orderByDesc('played_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return [
            'period' => $period,
            'periodLabel' => $periodLabel,
            'periodCommission' => $periodCommission,
            'periodGames' => $periodGames,
            'totalCommission' => $totalCommission,
            'topDepositors' => $topDepositors,
            'recentGames' => $recentGames,
        ];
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

    public function exportCoinTransactions(Request $request): StreamedResponse
    {
        $filters = $request->validate([
            'player' => ['nullable', 'string', 'max:100'],
            'admin' => ['nullable', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $transactions = CoinTransaction::query()
            ->with(['user:id,username,display_name', 'admin:id,username,display_name'])
            ->whereNotNull('admin_id')
            ->when($filters['player'] ?? null, function ($query, string $search): void {
                $query->whereHas('user', function ($userQuery) use ($search): void {
                    $userQuery->where(function ($nameQuery) use ($search): void {
                        $nameQuery->where('username', 'like', "%{$search}%")
                            ->orWhere('display_name', 'like', "%{$search}%");
                    });
                });
            })
            ->when($filters['admin'] ?? null, function ($query, string $search): void {
                $query->whereHas('admin', function ($adminQuery) use ($search): void {
                    $adminQuery->where(function ($nameQuery) use ($search): void {
                        $nameQuery->where('username', 'like', "%{$search}%")
                            ->orWhere('display_name', 'like', "%{$search}%");
                    });
                });
            })
            ->when($filters['date'] ?? null, fn ($query, string $date) => $query->whereDate('created_at', $date))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Lịch sử nạp rút');
        $sheet->fromArray([[
            'Mã giao dịch',
            'Thời gian',
            'Tài khoản người chơi',
            'Tên người chơi',
            'Loại giao dịch',
            'Số xu',
            'Số dư sau giao dịch',
            'Lý do',
            'Người thực hiện',
            'Tài khoản quản trị',
        ]], null, 'A1');
        $sheet->getStyle('A1:J1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $row = 2;
        $transactions->chunk(500, function ($batch) use ($sheet, &$row): void {
            foreach ($batch as $transaction) {
                $textValues = [
                    'B' => $transaction->created_at?->format('Y-m-d H:i:s') ?? '',
                    'C' => $transaction->user?->username ?? '',
                    'D' => $transaction->user?->display_name ?? '',
                    'E' => $transaction->amount > 0 ? 'Nạp' : 'Rút',
                    'H' => $transaction->reason,
                    'I' => $transaction->admin?->display_name ?? '',
                    'J' => $transaction->admin?->username ?? '',
                ];

                $sheet->setCellValue("A{$row}", $transaction->id);
                foreach ($textValues as $column => $value) {
                    $sheet->setCellValueExplicit("{$column}{$row}", $value, DataType::TYPE_STRING);
                }
                $sheet->setCellValue("F{$row}", $transaction->amount);
                $sheet->setCellValue("G{$row}", $transaction->balance_after);
                $row++;
            }
        });

        $lastRow = max(1, $row - 1);
        $sheet->setAutoFilter("A1:J{$lastRow}");
        foreach (range('A', 'J') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->getStyle("F2:G{$lastRow}")
            ->getNumberFormat()
            ->setFormatCode('#,##0;[Red]-#,##0');

        $filename = 'lich-su-nap-rut-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(
            static fn () => (new Xlsx($spreadsheet))->save('php://output'),
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function createUser(Request $request): RedirectResponse
    {
        CommaSeparatedIntegerInput::normalize($request, ['initial_coins']);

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
        CommaSeparatedIntegerInput::normalize($request, ['amount']);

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
