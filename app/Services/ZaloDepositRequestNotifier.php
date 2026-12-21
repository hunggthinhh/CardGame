<?php

namespace App\Services;

use App\Models\CoinDepositRequest;
use App\Models\CoinWithdrawalRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ZaloDepositRequestNotifier
{
    /**
     * @throws ConnectionException
     */
    public function notifyAdmin(CoinDepositRequest $depositRequest): void
    {
        $depositRequest->loadMissing('user');
        $this->send(sprintf(
            "Yêu cầu nạp xu mới #%d\nNgười chơi: %s (%s)\nSố xu: %s\nĐiện thoại: %s",
            $depositRequest->id,
            $depositRequest->user?->display_name ?? 'Không rõ',
            $depositRequest->user?->username ?? 'Không rõ',
            number_format($depositRequest->amount),
            $depositRequest->phone
        ));
    }

    /**
     * @throws ConnectionException
     */
    public function notifyWithdrawalAdmin(CoinWithdrawalRequest $withdrawalRequest): void
    {
        $withdrawalRequest->loadMissing('user');
        $this->send(sprintf(
            "Yêu cầu rút xu mới #%d\nNgười chơi: %s (%s)\nSố xu: %s\nĐiện thoại: %s",
            $withdrawalRequest->id,
            $withdrawalRequest->user?->display_name ?? 'Không rõ',
            $withdrawalRequest->user?->username ?? 'Không rõ',
            number_format($withdrawalRequest->amount),
            $withdrawalRequest->phone
        ));
    }

    /**
     * @throws ConnectionException
     */
    private function send(string $text): void
    {
        $accessToken = (string) config('services.zalo.oa_access_token');
        $adminUserId = (string) config('services.zalo.admin_user_id');

        if ($accessToken === '' || $adminUserId === '') {
            throw new RuntimeException('Zalo OA access token or admin recipient ID is not configured.');
        }

        $response = Http::timeout(5)
            ->connectTimeout(2)
            ->withHeaders(['access_token' => $accessToken])
            ->post('https://openapi.zalo.me/v3.0/oa/message/cs', [
                'recipient' => ['user_id' => $adminUserId],
                'message' => ['text' => $text],
            ])
            ->throw();

        if ((int) $response->json('error', 0) !== 0) {
            throw new RuntimeException('Zalo OA rejected the coin-request notification.');
        }
    }
}
