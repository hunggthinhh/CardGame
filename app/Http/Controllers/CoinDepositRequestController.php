<?php

namespace App\Http\Controllers;

use App\Models\CoinDepositRequest;
use App\Models\CoinTransaction;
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

class CoinDepositRequestController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        $requests = CoinDepositRequest::query()
            ->with(['user:id,username,display_name', 'reviewer:id,display_name'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->paginate(50);
        $pendingCount = CoinDepositRequest::query()->where('status', 'pending')->count();
        $listHtml = view('admin.partials.deposit-request-list', [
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

        return view('admin.deposit-requests', [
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
            'amount.required' => 'Vui lòng nhập số xu cần nạp.',
            'amount.integer' => 'Số xu cần nạp phải là số nguyên.',
            'amount.min' => 'Số xu cần nạp phải lớn hơn 0.',
            'amount.max' => 'Số xu yêu cầu vượt giới hạn.',
            'phone.required' => 'Vui lòng nhập số điện thoại để quản trị viên liên hệ.',
            'phone.regex' => 'Số điện thoại không hợp lệ.',
        ]);

        $phone = preg_replace('/[\s().-]/', '', $validated['phone']);
        if (! is_string($phone) || preg_match('/^\+?[0-9]{9,15}$/', $phone) !== 1) {
            return back()->withErrors(['phone' => 'Số điện thoại phải có từ 9 đến 15 chữ số.'])->withInput();
        }

        $depositRequest = CoinDepositRequest::query()->create([
            'user_id' => $request->user()->id,
            'amount' => (int) $validated['amount'],
            'phone' => $phone,
        ]);
        $depositRequest->load('user:id,username,display_name');

        $zaloFailed = false;
        try {
            $zalo->notifyAdmin($depositRequest);
        } catch (ConnectionException|RequestException|RuntimeException $exception) {
            Log::error('Could not notify the admin about a deposit request via Zalo.', [
                'request_id' => $depositRequest->id,
                'error' => $exception->getMessage(),
            ]);
            $zaloFailed = true;
        }

        $response = back()->with('success', 'Đã gửi yêu cầu nạp xu. Quản trị viên sẽ liên hệ bạn để xác nhận.');
        if ($zaloFailed) {
            $response->with('warning', 'Yêu cầu đã được lưu nhưng chưa gửi được thông báo Zalo.');
        }

        return $response;
    }

    public function approve(
        Request $request,
        CoinDepositRequest $depositRequest
    ): RedirectResponse {
        return $this->review($request, $depositRequest, 'approved');
    }

    public function reject(
        Request $request,
        CoinDepositRequest $depositRequest
    ): RedirectResponse {
        return $this->review($request, $depositRequest, 'rejected');
    }

    private function review(
        Request $request,
        CoinDepositRequest $depositRequest,
        string $status
    ): RedirectResponse {
        $validated = $request->validate([
            'review_note' => ['nullable', 'string', 'max:255'],
        ]);
        $reviewer = $request->user();

        $reviewedRequest = DB::transaction(function () use ($depositRequest, $reviewer, $status, $validated): ?CoinDepositRequest {
            $lockedRequest = CoinDepositRequest::query()
                ->whereKey($depositRequest->id)
                ->lockForUpdate()
                ->firstOrFail();
            if ($lockedRequest->status !== 'pending') {
                return null;
            }

            if ($status === 'approved') {
                $player = User::query()->whereKey($lockedRequest->user_id)->lockForUpdate()->firstOrFail();
                $newBalance = $player->coins + $lockedRequest->amount;
                $player->update(['coins' => $newBalance]);
                CoinTransaction::query()->create([
                    'user_id' => $player->id,
                    'admin_id' => $reviewer->id,
                    'amount' => $lockedRequest->amount,
                    'balance_after' => $newBalance,
                    'reason' => 'Nạp xu theo yêu cầu #'.$lockedRequest->id,
                ]);
            }

            $lockedRequest->update([
                'status' => $status,
                'reviewed_by' => $reviewer->id,
                'review_note' => trim((string) ($validated['review_note'] ?? '')) ?: null,
                'reviewed_at' => now(),
            ]);

            return $lockedRequest->fresh(['reviewer:id,display_name']);
        });

        if (! $reviewedRequest) {
            return redirect()
                ->route('admin.deposit-requests')
                ->withErrors(['request' => 'Yêu cầu này đã được xử lý trước đó.']);
        }

        return redirect()
            ->route('admin.deposit-requests')
            ->with('success', $status === 'approved'
                ? 'Đã duyệt yêu cầu và cộng xu cho người chơi.'
                : 'Đã từ chối yêu cầu nạp xu.');
    }
}
