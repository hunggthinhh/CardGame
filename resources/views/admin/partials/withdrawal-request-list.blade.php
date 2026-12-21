<section class="admin-panel">
    <p class="muted">Có {{ number_format($pendingCount) }} yêu cầu đang chờ. Duyệt sẽ trừ xu trong giao dịch; từ chối không thay đổi số dư.</p>
    @if ($requests->isEmpty())
        <p class="muted">Chưa có yêu cầu rút xu nào.</p>
    @else
        <div class="table-wrap">
            <table class="admin-table">
                <thead>
                <tr>
                    <th>Mã</th>
                    <th>Thời gian</th>
                    <th>Người chơi</th>
                    <th>Số xu</th>
                    <th>Điện thoại</th>
                    <th>Trạng thái</th>
                    <th>Ghi chú</th>
                    <th>Thao tác</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($requests as $withdrawalRequest)
                    <tr>
                        <td>#{{ $withdrawalRequest->id }}</td>
                        <td>{{ $withdrawalRequest->created_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $withdrawalRequest->user?->display_name }} ({{ $withdrawalRequest->user?->username }})</td>
                        <td>{{ number_format($withdrawalRequest->amount) }}</td>
                        <td><a href="tel:{{ $withdrawalRequest->phone }}">{{ $withdrawalRequest->phone }}</a></td>
                        <td>
                            <span class="status {{ $withdrawalRequest->status === 'pending' ? 'locked' : 'active' }}">
                                {{ match ($withdrawalRequest->status) { 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối', default => 'Đang chờ' } }}
                            </span>
                        </td>
                        <td>{{ $withdrawalRequest->review_note ?? '—' }}</td>
                        <td>
                            @if ($withdrawalRequest->status === 'pending')
                                <div class="coin-adjust-form">
                                    <form method="post" action="{{ route('admin.withdrawal-requests.approve', $withdrawalRequest) }}" class="inline-form">
                                        @csrf
                                        <input class="coin-input" type="text" name="review_note" maxlength="255" placeholder="Ghi chú (không bắt buộc)">
                                        <button class="table-btn deposit" type="submit">Duyệt &amp; trừ xu</button>
                                    </form>
                                    <form method="post" action="{{ route('admin.withdrawal-requests.reject', $withdrawalRequest) }}" class="inline-form">
                                        @csrf
                                        <input class="coin-input" type="text" name="review_note" maxlength="255" placeholder="Lý do từ chối">
                                        <button class="table-btn danger" type="submit">Từ chối</button>
                                    </form>
                                </div>
                            @else
                                <span class="muted">{{ $withdrawalRequest->reviewer?->display_name ?? '—' }} · {{ $withdrawalRequest->reviewed_at?->format('d/m/Y H:i') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <nav aria-label="Phân trang yêu cầu rút xu" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px;">
            <span class="muted">
                Hiển thị {{ $requests->firstItem() }}–{{ $requests->lastItem() }}
                / {{ number_format($requests->total()) }} yêu cầu
            </span>
            <div style="display: flex; gap: 8px;">
                @if ($requests->previousPageUrl())
                    <a class="table-btn" href="{{ $requests->previousPageUrl() }}">Trang trước</a>
                @endif
                @if ($requests->nextPageUrl())
                    <a class="table-btn" href="{{ $requests->nextPageUrl() }}">Trang sau</a>
                @endif
            </div>
        </nav>
    @endif
</section>
