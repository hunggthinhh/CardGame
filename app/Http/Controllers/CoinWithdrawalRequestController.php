<?php

namespace App\Http\Controllers;

use App\Models\CoinTransaction;
use App\Models\CoinWithdrawalRequest;
use App\Models\User;
use App\Services\ZaloDepositRequestNotifier;
use App\Support\CommaSeparatedIntegerInput;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;

class CoinWithdrawalRequestController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $requests = CoinWithdrawalRequest::query()
            ->with(['user:id,username,display_name', 'reviewer:id,display_name'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(50);
        $pendingCount = CoinWithdrawalRequest::query()->where('status', 'pending')->count();
        $listHtml = view('admin.partials.withdrawal-request-list', [
            'requests' => $requests,
            'pendingCount' => $pendingCount,
        ])->render();
        $listVersion = hash('sha256', $listHtml);

        if ($request->expectsJson()) {
            return response()->json([
                'version' => $listVersion,
                'html' => $listHtml,
            ])->header('Cache-Control', 'no-store');
        }

        return view('admin.withdrawal-requests', [
            'listHtml' => $listHtml,
            'listVersion' => $listVersion,
        ]);
    }

    public function store(
        Request $request,
        ZaloDepositRequestNotifier $zalo
    ): RedirectResponse {
        CommaSeparatedIntegerInput::normalize($request, ['amount']);

        $validated = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9\s().-]{9,20}$/'],
        ], [
            'amount.required' => 'Vui lòng nhập số xu cần rút.',
            'amount.integer' => 'Số xu cần rút phải là số nguyên.',
            'amount.min' => 'Số xu cần rút phải lớn hơn 0.',
            'amount.max' => 'Số xu yêu cầu vượt giới hạn.',
            'phone.required' => 'Vui lòng nhập số điện thoại để quản trị viên liên hệ.',
            'phone.regex' => 'Số điện thoại không hợp lệ.',
        ]);

        $phone = preg_replace('/[\s().-]/', '', $validated['phone']);
        if (! is_string($phone) || preg_match('/^\+?[0-9]{9,15}$/', $phone) !== 1) {
            return back()->withErrors(['phone' => 'Số điện thoại phải có từ 9 đến 15 chữ số.'])->withInput();
        }

        $player = $request->user();
        if ((int) $validated['amount'] > $player->coins) {
            return back()
                ->withErrors(['amount' => 'Số xu yêu cầu lớn hơn số dư hiện tại.'])
                ->withInput();
        }

        $withdrawalRequest = CoinWithdrawalRequest::query()->create([
            'user_id' => $player->id,
            'amount' => (int) $validated['amount'],
            'phone' => $phone,
        ]);
        $withdrawalRequest->load('user:id,username,display_name');

        $zaloFailed = false;
        try {
            $zalo->notifyWithdrawalAdmin($withdrawalRequest);
        } catch (ConnectionException|RequestException|RuntimeException $exception) {
            Log::error('Could not notify the admin about a withdrawal request via Zalo.', [
                'request_id' => $withdrawalRequest->id,
                'error' => $exception->getMessage(),
            ]);
            $zaloFailed = true;
        }

        $response = back()->with('success', 'Đã gửi yêu cầu rút xu. Số dư chỉ bị trừ khi quản trị viên duyệt.');
        if ($zaloFailed) {
            $response->with('warning', 'Yêu cầu đã được lưu nhưng chưa gửi được thông báo Zalo.');
        }

        return $response;
    }

    public function approve(
        Request $request,
        CoinWithdrawalRequest $withdrawalRequest
    ): RedirectResponse {
        return $this->review($request, $withdrawalRequest, 'approved');
    }

    public function reject(
        Request $request,
        CoinWithdrawalRequest $withdrawalRequest
    ): RedirectResponse {
        return $this->review($request, $withdrawalRequest, 'rejected');
    }

    private function review(
        Request $request,
        CoinWithdrawalRequest $withdrawalRequest,
        string $status
    ): RedirectResponse {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);
        $reviewer = $request->user();

        $error = DB::transaction(function () use ($withdrawalRequest, $reviewer, $status, $validated): ?string {
            $lockedRequest = CoinWithdrawalRequest::query()
                ->whereKey($withdrawalRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedRequest->status !== 'pending') {
                return 'processed';
            }

            if ($status === 'approved') {
                $player = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();
                if ($player->coins < $lockedRequest->amount) {
                    return 'insufficient_balance';
                }

                $newBalance = $player->coins - $lockedRequest->amount;
                $player->update(['coins' => $newBalance]);
                CoinTransaction::query()->create([
                    'user_id' => $player->id,
                    'admin_id' => $reviewer->id,
                    'amount' => -$lockedRequest->amount,
                    'balance_after' => $newBalance,
                    'reason' => 'Rút xu theo yêu cầu #'.$lockedRequest->id,
                ]);
            }

            $lockedRequest->update([
                'status' => $status,
                'reviewed_by' => $reviewer->id,
                'review_note' => trim((string) ($validated['review_note'] ?? '')) ?: null,
                'reviewed_at' => now(),
            ]);

            return null;
        });

        if ($error === 'processed') {
            return redirect()
                ->route('admin.withdrawal-requests')
                ->withErrors(['request' => 'Yêu cầu này đã được xử lý trước đó.']);
        }
        if ($error === 'insufficient_balance') {
            return redirect()
                ->route('admin.withdrawal-requests')
                ->withErrors(['request' => 'Người chơi không còn đủ số dư để duyệt yêu cầu này.']);
        }

        return redirect()
            ->route('admin.withdrawal-requests')
            ->with('success', $status === 'approved'
                ? 'Đã duyệt yêu cầu và trừ xu của người chơi.'
                : 'Đã từ chối yêu cầu rút xu.');
    }
}
