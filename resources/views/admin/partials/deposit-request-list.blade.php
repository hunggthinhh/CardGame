<section class="admin-panel">
    <p class="muted">Có {{ number_format($pendingCount) }} yêu cầu đang chờ quản trị viên xử lý.</p>
    @if ($requests->isEmpty())
        <p class="muted">Chưa có yêu cầu nạp xu nào.</p>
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
                @foreach ($requests as $depositRequest)
                    <tr>
                        <td>#{{ $depositRequest->id }}</td>
                        <td>{{ $depositRequest->created_at?->format('d/m/Y H:i') }}</td>
                        <td>{{ $depositRequest->user?->display_name }} ({{ $depositRequest->user?->username }})</td>
                        <td>{{ number_format($depositRequest->amount) }}</td>
                        <td><a href="tel:{{ $depositRequest->phone }}">{{ $depositRequest->phone }}</a></td>
                        <td>
                            <span class="status {{ $depositRequest->status === 'pending' ? 'locked' : 'active' }}">
                                {{ match ($depositRequest->status) { 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối', default => 'Đang chờ' } }}
                            </span>
                        </td>
                        <td>{{ $depositRequest->review_note ?? '—' }}</td>
                        <td>
                            @if ($depositRequest->status === 'pending')
                                <div class="coin-adjust-form">
                                    <form method="post" action="{{ route('admin.deposit-requests.approve', $depositRequest) }}" class="inline-form">
                                        @csrf
                                        <input class="coin-input" type="text" name="review_note" maxlength="255" placeholder="Ghi chú (không bắt buộc)">
                                        <button class="table-btn deposit" type="submit">Duyệt &amp; cộng xu</button>
                                    </form>
                                    <form method="post" action="{{ route('admin.deposit-requests.reject', $depositRequest) }}" class="inline-form">
                                        @csrf
                                        <input class="coin-input" type="text" name="review_note" maxlength="255" placeholder="Lý do từ chối">
                                        <button class="table-btn danger" type="submit">Từ chối</button>
                                    </form>
                                </div>
                            @else
                                <span class="muted">{{ $depositRequest->reviewer?->display_name ?? '—' }} · {{ $depositRequest->reviewed_at?->format('d/m/Y H:i') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <nav aria-label="Phân trang yêu cầu nạp xu" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px;">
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
