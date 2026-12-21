<section class="admin-overview-content" data-admin-section="overview">
    <h1>Tổng quan</h1>

    <form method="get" action="{{ $overviewAction }}" class="room-entry" style="display: flex; align-items: end; gap: 12px; flex-wrap: wrap;">
        <label for="overview-period" style="display: grid; gap: 7px; color: var(--muted); font-size: 13px;">
            Xem theo
            <select id="overview-period" name="period" class="perm-role-select">
                <option value="day" @selected($period === 'day')>Ngày hôm nay</option>
                <option value="week" @selected($period === 'week')>Tuần này</option>
                <option value="month" @selected($period === 'month')>Tháng này</option>
            </select>
        </label>
        <button class="btn btn-primary" type="submit">Lọc</button>
    </form>

    <section class="stats">
        <div class="stat">
            <span>Hoa hồng {{ $periodLabel }}</span>
            <strong>{{ number_format($periodCommission) }} xu</strong>
        </div>
        <div class="stat">
            <span>Số ván {{ $periodLabel }}</span>
            <strong>{{ number_format($periodGames) }}</strong>
        </div>
        <div class="stat">
            <span>Tổng hoa hồng đã ghi nhận</span>
            <strong>{{ number_format($totalCommission) }} xu</strong>
        </div>
    </section>

    <p class="muted" style="margin-top: 14px;">
        Hoa hồng được tính 4,5% trên pot sau khi hoàn trả cược không có đối thủ.
        Các ván trước khi bật tính năng này không có dữ liệu hoa hồng và không được ước tính lại.
    </p>

    <section class="admin-panel">
        <h2>Top 10 người nạp xu nhiều nhất · {{ $periodLabel }}</h2>
        <p class="muted">Tính giao dịch nạp do quản trị viên thực hiện trong khoảng thời gian đã chọn; không tính xu khởi tạo và tiền thắng trong game.</p>
        @if ($topDepositors->isEmpty())
            <p class="muted">Chưa có giao dịch nạp xu nào.</p>
        @else
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Hạng</th>
                        <th>Tài khoản</th>
                        <th>Tên người chơi</th>
                        <th>Tổng xu đã nạp</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($topDepositors as $depositor)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $depositor->username }}</td>
                            <td>{{ $depositor->display_name }}</td>
                            <td>{{ number_format((int) $depositor->total_deposited) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="admin-panel">
        <h2>Ván đấu · {{ $periodLabel }}</h2>
        @if ($recentGames->isEmpty())
            <p class="muted">Chưa có ván đấu nào.</p>
        @else
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Phòng</th>
                        <th>Người thắng</th>
                        <th>Pot tính phí</th>
                        <th>Hoa hồng 4,5%</th>
                        <th>Đã trả người chơi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($recentGames as $game)
                        <tr>
                            <td>{{ $game->played_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
                            <td>{{ $game->room?->room_code ?? '—' }}</td>
                            <td>{{ $game->winner?->display_name ?? '—' }}</td>
                            <td>{{ number_format((int) $game->pot_amount) }}</td>
                            <td>{{ number_format((int) $game->commission_amount) }}</td>
                            <td>{{ number_format(max(0, (int) $game->pot_amount - (int) $game->commission_amount)) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</section>
