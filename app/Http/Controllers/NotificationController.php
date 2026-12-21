<?php

namespace App\Http\Controllers;

use App\Models\CoinDepositRequest;
use App\Models\CoinTransaction;
use App\Models\CoinWithdrawalRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function coins(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            $items = CoinTransaction::query()
                ->with('user:id,display_name,username')
                ->whereNotNull('admin_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(static function (CoinTransaction $tx): array {
                    $targetName = $tx->user?->display_name ?? $tx->user?->username ?? 'người chơi';
                    $absAmount = number_format(abs($tx->amount));
                    $title = $tx->amount > 0
                        ? "Đã nạp thành công {$absAmount} xu cho {$targetName}"
                        : "Đã rút thành công {$absAmount} xu từ {$targetName}";

                    return [
                        'id' => $tx->id,
                        'amount' => $tx->amount,
                        'balance_after' => $tx->balance_after,
                        'title' => $title,
                        'reason' => $tx->reason,
                        'unread' => $tx->admin_read_at === null,
                        'time' => $tx->created_at?->format('d/m H:i') ?? '',
                    ];
                });

            $unreadCount = CoinTransaction::query()
                ->whereNotNull('admin_id')
                ->whereNull('admin_read_at')
                ->count();
        } else {
            $items = CoinTransaction::query()
                ->where('user_id', $user->id)
                ->whereNotNull('admin_id')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(10)
                ->get()
                ->map(static function (CoinTransaction $tx): array {
                    $absAmount = number_format(abs($tx->amount));
                    $title = $tx->amount > 0
                        ? "Đã nạp thành công {$absAmount} xu"
                        : "Đã rút thành công {$absAmount} xu";

                    return [
                        'id' => $tx->id,
                        'amount' => $tx->amount,
                        'balance_after' => $tx->balance_after,
                        'title' => $title,
                        'reason' => $tx->reason,
                        'unread' => $tx->read_at === null,
                        'time' => $tx->created_at?->format('d/m H:i') ?? '',
                    ];
                });

            $unreadCount = CoinTransaction::query()
                ->where('user_id', $user->id)
                ->whereNotNull('admin_id')
                ->whereNull('read_at')
                ->count();
        }

        $response = [
            'coins' => $user->fresh()?->coins ?? $user->coins,
            'unread_count' => $unreadCount,
            'items' => $items,
        ];
        if ($user->hasPermission('manage_players')) {
            $response['pending_deposit_count'] = CoinDepositRequest::query()->where('status', 'pending')->count();
            $response['pending_withdrawal_count'] = CoinWithdrawalRequest::query()->where('status', 'pending')->count();
        }

        return response()
            ->json($response)
            ->header('Cache-Control', 'no-store');
    }

    public function markCoinsRead(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            CoinTransaction::query()
                ->whereNotNull('admin_id')
                ->whereNull('admin_read_at')
                ->update(['admin_read_at' => now()]);
        } else {
            CoinTransaction::query()
                ->where('user_id', $user->id)
                ->whereNotNull('admin_id')
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        }

        return response()
            ->json(['ok' => true])
            ->header('Cache-Control', 'no-store');
    }
}
