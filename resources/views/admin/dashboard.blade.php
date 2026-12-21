@extends('layouts.app')

@section('title', 'Quản trị | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('admin.home') }}" aria-label="Trang quản trị"><span>♠</span> ADMIN</a>
    <div class="user-menu">
        @include('partials.coin-bell')
        <form method="post" action="{{ route('logout') }}" class="inline-form">
            @csrf
            <button type="submit" class="link-btn">Đăng xuất</button>
        </form>
    </div>
</header>

<main class="admin-shell">
    <aside class="admin-menubar admin-sidebar-flush" aria-label="Menu quản trị">
        <p class="eyebrow" style="margin: 0 0 14px;">MENU QUẢN LÝ</p>
        <nav class="admin-nav">
            <button type="button" class="admin-nav-btn active" data-target="all">Tổng quan</button>
            @if ($currentUser->hasPermission('create_user'))
                <button type="button" class="admin-nav-btn" data-target="create-user">Tạo tài khoản</button>
            @endif
            @if ($currentUser->hasPermission('manage_players'))
                <button type="button" class="admin-nav-btn" data-target="player-list">Danh sách người chơi ({{ $users->count() }})</button>
                <a class="admin-nav-btn" href="{{ route('admin.deposit-requests') }}">Yêu cầu nạp (<span data-admin-request-count="deposit">{{ $pendingDepositRequests }}</span>)</a>
                <a class="admin-nav-btn" href="{{ route('admin.withdrawal-requests') }}">Yêu cầu rút (<span data-admin-request-count="withdrawal">{{ $pendingWithdrawalRequests }}</span>)</a>
                <button type="button" class="admin-nav-btn" data-target="coin-history">Lịch sử nạp / rút ({{ $coinTransactions->count() }})</button>
            @endif
            @if ($currentUser->hasPermission('create_room'))
                <button type="button" class="admin-nav-btn" data-target="create-room">Tạo phòng Cào Tố</button>
            @endif
            @if ($currentUser->hasPermission('manage_rooms'))
                <button type="button" class="admin-nav-btn" data-target="room-list">Phòng Cào Tố đang quản lý ({{ $rooms->count() }})</button>
            @endif
            @if ($currentUser->hasPermission('view_history'))
                <button type="button" class="admin-nav-btn" data-target="match-history">Lịch sử ván đấu ({{ $histories->count() }})</button>
            @endif
            @if ($currentUser->isAdmin())
                <button type="button" class="admin-nav-btn" data-target="permissions">Phân quyền</button>
            @endif
        </nav>
    </aside>

    <div class="admin-content">
        <p class="eyebrow">ADMIN CONTROL PANEL</p>
        @if ($currentUser->hasPermission('manage_players'))
            @include('admin.overview-content')
        @endif
        <h1>Quản lý tài khoản người chơi</h1>

        <section class="stats">
            <div class="stat">
                <span>Tổng người chơi</span>
                <strong>{{ number_format($totalUsers) }}</strong>
            </div>
            <div class="stat">
                <span>Tổng xu trong hệ thống</span>
                <strong>{{ number_format($totalCoins) }}</strong>
            </div>
        </section>

        @if (session('success'))
            <div class="success">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert">{{ $errors->first() }}</div>
        @endif
        <div id="admin-ajax-alert" hidden></div>

        <div class="admin-main">
        @if ($currentUser->hasPermission('create_user'))
            <section class="admin-panel" id="section-create-user" data-admin-section="create-user">
                <h2>Tạo tài khoản cho người chơi</h2>
                <p class="muted">Người chơi nhận tên đăng nhập và mật khẩu do Admin cấp.</p>
                <form method="post" action="{{ route('admin.users.store') }}" class="admin-form">
                    @csrf
                    <label>Tên đăng nhập
                        <input name="username" value="{{ old('username') }}" required minlength="4" maxlength="40" pattern="[A-Za-z0-9_]+" autocomplete="off">
                    </label>
                    <label>Tên hiển thị
                        <input name="display_name" value="{{ old('display_name') }}" required minlength="2" maxlength="60">
                    </label>
                    <label>Mật khẩu
                        <input type="password" name="password" required minlength="8" autocomplete="new-password">
                    </label>
                    <label>Xu khởi tạo
                        <input type="text" name="initial_coins" inputmode="numeric" data-comma-number value="{{ old('initial_coins', 100000) }}" required autocomplete="off">
                    </label>
                    <button class="btn btn-primary" type="submit">Cấp tài khoản</button>
                </form>
            </section>
        @endif

        @if ($currentUser->hasPermission('manage_players'))
            <section class="admin-panel" id="section-player-list" data-admin-section="player-list">
                <h2>Danh sách người chơi</h2>
                @if ($users->isEmpty())
                    <p class="muted">Chưa có tài khoản người chơi nào.</p>
                @else
                    <form id="player-search-form" class="room-entry-form" style="margin-top: 12px;">
                        <input id="player-search-input" placeholder="Tìm theo tên hiển thị hoặc tài khoản..." style="text-transform: none;">
                        <button class="btn btn-primary" type="submit">Tìm kiếm</button>
                        <button id="player-search-clear" class="table-btn" type="button" hidden>Xóa lọc</button>
                    </form>
                    <div class="table-wrap">
                        <table class="admin-table">
                            <thead>
                            <tr>
                                <th>STT</th>
                                <th>Tài khoản</th>
                                <th>Tên hiển thị</th>
                                <th>Mật khẩu</th>
                                <th>Đổi mật khẩu</th>
                                <th>Xu</th>
                                <th>Trạng thái</th>
                                <th>Nạp / Rút xu</th>
                                <th>Hành động</th>
                            </tr>
                            </thead>
                            <tbody id="player-table-body">
                            @foreach ($users as $row)
                                @php $plainPassword = $row->decryptedPassword(); @endphp
                                <tr data-player-search="{{ mb_strtolower($row->username.' '.$row->display_name) }}">
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $row->username }}</td>
                                    <td>{{ $row->display_name }}</td>
                                    <td>
                                        @if ($plainPassword !== null)
                                            <span class="pw-mask" data-password="{{ $plainPassword }}">••••••••</span>
                                            <button type="button" class="table-btn pw-toggle-btn">Xem</button>
                                        @else
                                            <span class="muted">Chưa lưu</span>
                                        @endif
                                    </td>
                                    <td>
                                        <form method="post" action="{{ route('admin.users.password', $row) }}" class="inline-form coin-adjust-form">
                                            @csrf
                                            <input type="text" name="new_password" minlength="8" placeholder="Mật khẩu mới" required class="coin-input" autocomplete="off">
                                            <button class="table-btn" type="submit">Đổi MK</button>
                                        </form>
                                    </td>
                                    <td class="js-user-coins">{{ number_format($row->coins) }}</td>
                                    <td>
                                        <span class="status js-user-status-badge {{ $row->isActive() ? 'active' : 'locked' }}">
                                            {{ $row->isActive() ? 'Hoạt động' : 'Đã khóa' }}
                                        </span>
                                    </td>
                                    <td>
                                        <form method="post" action="{{ route('admin.users.coins', $row) }}" class="inline-form coin-adjust-form js-ajax-coins">
                                            @csrf
                                            <input type="text" name="amount" inputmode="numeric" data-comma-number placeholder="Số xu" required class="coin-input coin-amount-input" autocomplete="off">
                                            <button class="table-btn deposit" type="submit" name="operation" value="deposit">Nạp</button>
                                            <button class="table-btn danger" type="submit" name="operation" value="withdraw">Rút</button>
                                        </form>
                                    </td>
                                    <td>
                                        <div class="coin-adjust-form">
                                            <form method="post" action="{{ route('admin.users.status', $row) }}" class="inline-form js-ajax-status">
                                                @csrf
                                                <input type="hidden" name="status" value="{{ $row->isActive() ? 'locked' : 'active' }}">
                                                <button class="table-btn {{ $row->isActive() ? 'danger' : '' }}" type="submit">
                                                    {{ $row->isActive() ? 'Khóa' : 'Mở khóa' }}
                                                </button>
                                            </form>
                                            <a class="table-btn" href="{{ route('admin.users.coins.history', $row) }}">Lịch sử xu</a>
                                            <form method="post" action="{{ route('admin.users.delete', $row) }}" class="inline-form js-ajax-delete-user" data-confirm="Bạn chắc chắn muốn xóa tài khoản {{ $row->username }}?">
                                                @csrf
                                                <button class="table-btn danger" type="submit">Xóa</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p id="player-search-empty" class="muted" hidden style="margin-top: 10px;">Không tìm thấy người chơi phù hợp.</p>
                @endif
            </section>
        @endif

        @if ($currentUser->hasPermission('manage_players'))
            <section class="admin-panel" id="section-coin-history" data-admin-section="coin-history">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                    <h2>Lịch sử nạp / rút xu</h2>
                    <a href="{{ route('admin.coins.export') }}" id="coin-history-export" class="table-btn">Xuất Excel (.xlsx)</a>
                </div>
                @if ($coinTransactions->isEmpty())
                    <p class="muted">Chưa có giao dịch nạp / rút xu nào.</p>
                @else
                    <form id="coin-filter-form" class="coin-filter-form">
                        <input id="coin-filter-player" type="text" placeholder="Tên hoặc tài khoản người chơi...">
                        <input id="coin-filter-admin" type="text" placeholder="Người thực hiện...">
                        <input id="coin-filter-date" type="date" aria-label="Ngày giao dịch" title="Chọn ngày">
                        <button class="btn btn-primary" type="submit">Lọc</button>
                        <button id="coin-filter-clear" class="table-btn" type="button" hidden>Xóa lọc</button>
                    </form>
                    <div class="table-wrap">
                        <table class="admin-table">
                            <thead>
                            <tr>
                                <th>STT</th>
                                <th>Người chơi</th>
                                <th>Loại</th>
                                <th>Số xu</th>
                                <th>Số dư sau</th>
                                <th>Lý do</th>
                                <th>Người thực hiện</th>
                                <th>Thời gian</th>
                            </tr>
                            </thead>
                            <tbody id="coin-history-body">
                            @foreach ($coinTransactions as $tx)
                                @php
                                    $playerSearch = $tx->user ? mb_strtolower($tx->user->display_name.' '.$tx->user->username) : '';
                                    $adminSearch = $tx->admin ? mb_strtolower($tx->admin->display_name.' '.$tx->admin->username) : '';
                                    $txDate = $tx->created_at?->format('Y-m-d') ?? '';
                                @endphp
                                <tr
                                    data-player="{{ $playerSearch }}"
                                    data-admin="{{ $adminSearch }}"
                                    data-date="{{ $txDate }}"
                                >
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $tx->user ? $tx->user->display_name.' ('.$tx->user->username.')' : '—' }}</td>
                                    <td>
                                        <span class="status {{ $tx->amount > 0 ? 'active' : 'locked' }}">
                                            {{ $tx->amount > 0 ? 'Nạp' : 'Rút' }}
                                        </span>
                                    </td>
                                    <td>{{ $tx->amount > 0 ? '+' : '' }}{{ number_format($tx->amount) }}</td>
                                    <td>{{ number_format($tx->balance_after) }}</td>
                                    <td>{{ $tx->reason }}</td>
                                    <td>{{ $tx->admin?->display_name ?? '—' }}</td>
                                    <td>{{ $tx->created_at?->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p id="coin-filter-empty" class="muted" hidden style="margin-top: 10px;">Không có giao dịch nạp / rút phù hợp.</p>
                @endif
            </section>
        @endif

        @if ($currentUser->hasPermission('create_room'))
            <section class="admin-panel" id="section-create-room" data-admin-section="create-room">
                <h2>Tạo phòng Cào Tố 3 lá</h2>
                <p class="muted">Admin tạo mã phòng; người chơi nhập mã chính xác để vào cùng bàn.</p>
                <form method="post" action="{{ route('admin.rooms.store') }}" class="admin-form">
                    @csrf
                    <label>Tên phòng
                        <input name="room_name" value="{{ old('room_name') }}" required minlength="2" maxlength="80" placeholder="Phòng đấu 1">
                    </label>
                    <label>Số người tối đa
                        <select name="max_players">
                            <option value="2">2 người</option>
                            <option value="3">3 người</option>
                            <option value="4" selected>4 người</option>
                            <option value="5">5 người</option>
                            <option value="6">6 người</option>
                        </select>
                    </label>
                    <label>Tiền sàn mỗi ván
                        <input type="text" name="ante" inputmode="numeric" data-comma-number value="{{ old('ante', 1000) }}" required autocomplete="off">
                    </label>
                    <label>Xu tối thiểu
                        <input type="text" name="min_coins" inputmode="numeric" data-comma-number value="{{ old('min_coins', 0) }}" required autocomplete="off">
                    </label>
                    <label>Thứ tự chất khi hòa
                        <select name="suit_order">
                            <option value="DHCS" @selected(old('suit_order', 'DHCS') === 'DHCS')>Rô &gt; Cơ &gt; Chuồn &gt; Bích</option>
                            <option value="HDCS" @selected(old('suit_order') === 'HDCS')>Cơ &gt; Rô &gt; Chuồn &gt; Bích</option>
                        </select>
                    </label>
                    <label>Mật khẩu phòng (để trống nếu công khai)
                        <input type="password" name="room_password" maxlength="50" placeholder="Không bắt buộc" autocomplete="new-password">
                    </label>
                    <button class="btn btn-primary" type="submit">Tạo mã phòng</button>
                </form>
            </section>
        @endif

        @if ($currentUser->hasPermission('manage_rooms'))
            <section class="admin-panel" id="section-room-list" data-admin-section="room-list">
                <h2>Phòng Cào Tố đang quản lý</h2>
                @if ($rooms->isEmpty())
                    <p class="muted">Chưa có phòng nào.</p>
                @else
                    <div class="table-wrap">
                        <table class="admin-table">
                            <thead>
                            <tr>
                                <th>Mã phòng</th>
                                <th>Tên phòng</th>
                                <th>Người</th>
                                <th>Tiền sàn</th>
                                <th>Trạng thái</th>
                                <th>Hành động</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($rooms as $room)
                                <tr>
                                    <td><strong class="room-code">{{ $room->room_code }}</strong></td>
                                    <td>{{ $room->hasPassword() ? '🔒 ' : '' }}{{ $room->room_name }}</td>
                                    <td>{{ $room->room_players_count }} / {{ $room->max_players }}</td>
                                    <td>{{ number_format($room->ante) }} xu</td>
                                    <td class="js-room-status">
                                        {{ $room->status === 'waiting' ? 'Đang chờ' : ($room->status === 'playing' ? 'Đang chơi' : 'Đã đóng') }}
                                    </td>
                                    <td>
                                        <div class="coin-adjust-form">
                                            @if ($room->status !== 'finished')
                                                <form method="post" action="{{ route('admin.rooms.close', $room) }}" class="inline-form js-ajax-room-toggle" data-close-url="{{ route('admin.rooms.close', $room) }}" data-reopen-url="{{ route('admin.rooms.reopen', $room) }}" data-mode="close">
                                                    @csrf
                                                    <button class="table-btn danger" type="submit">Đóng phòng</button>
                                                </form>
                                            @else
                                                <form method="post" action="{{ route('admin.rooms.reopen', $room) }}" class="inline-form js-ajax-room-toggle" data-close-url="{{ route('admin.rooms.close', $room) }}" data-reopen-url="{{ route('admin.rooms.reopen', $room) }}" data-mode="reopen">
                                                    @csrf
                                                    <button class="table-btn deposit" type="submit">Mở lại</button>
                                                </form>
                                            @endif
                                            <form method="post" action="{{ route('admin.rooms.delete', $room) }}" class="inline-form js-ajax-delete-room" data-confirm="Bạn chắc chắn muốn xóa {{ $room->room_name }} ({{ $room->room_code }})?">
                                                @csrf
                                                <button class="table-btn danger" type="submit">Xóa</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        @if ($currentUser->hasPermission('view_history'))
            <section class="admin-panel" id="section-match-history" data-admin-section="match-history">
                <h2>Lịch sử ván đấu gần đây</h2>
                @if ($histories->isEmpty())
                    <p class="muted">Chưa có ván đấu nào kết thúc.</p>
                @else
                    <div class="table-wrap">
                        <table class="admin-table">
                            <thead>
                            <tr>
                                <th>Phòng</th>
                                <th>Người thắng</th>
                                <th>Tóm tắt</th>
                                <th>Thời gian</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($histories as $history)
                                <tr>
                                    <td>{{ $history->room ? $history->room->room_code.' · '.$history->room->room_name : '—' }}</td>
                                    <td>{{ $history->winner?->display_name ?? '—' }}</td>
                                    <td>{{ $history->summary }}</td>
                                    <td>{{ $history->played_at?->format('d/m/Y H:i') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

        @if ($currentUser->isAdmin())
            <section class="admin-panel" id="section-permissions" data-admin-section="permissions">
                <h2>Phân quyền quản lý</h2>
                <p class="muted">Chọn các quyền quản trị cho từng tài khoản. Tài khoản được cấp quyền nào chỉ vào được đúng mục đó.</p>
                @if ($users->isEmpty())
                    <p class="muted">Chưa có tài khoản người chơi nào để phân quyền.</p>
                @else
                    <div class="table-wrap">
                        <table class="admin-table">
                            <thead>
                            <tr>
                                <th>STT</th>
                                <th>Tài khoản</th>
                                <th>Tên hiển thị</th>
                                <th>Quyền quản lý được cấp</th>
                                <th>Hành động</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($users as $row)
                                @php
                                    $formId = 'perm-form-'.$row->id;
                                    $grantedCount = count(array_intersect(array_keys($permissionLabels), $row->permissions ?? []));
                                    $preset = $grantedCount === 0 ? 'guest' : ($grantedCount === count($permissionLabels) ? 'admin' : 'custom');
                                @endphp
                                <tr>
                                    <td>{{ $row->username }}</td>
                                    <td>{{ $row->display_name }}</td>
                                    <td>
                                        <form id="{{ $formId }}" method="post" action="{{ route('admin.users.permissions', $row) }}">
                                            @csrf
                                            <select class="perm-role-select" data-form-id="{{ $formId }}">
                                                <option value="guest" @selected($preset === 'guest')>Khách</option>
                                                <option value="admin" @selected($preset === 'admin')>Admin (Quản lý)</option>
                                                <option value="custom" @selected($preset === 'custom')>Tùy chỉnh quyền</option>
                                            </select>
                                            <div class="perm-grid" id="{{ $formId }}-grid" {{ $preset !== 'custom' ? 'hidden' : '' }}>
                                                @foreach ($permissionLabels as $permKey => $permLabel)
                                                    <label class="perm-check">
                                                        <input
                                                            type="checkbox"
                                                            name="permissions[]"
                                                            value="{{ $permKey }}"
                                                            @checked($row->hasPermission($permKey))
                                                        >
                                                        <span>{{ $permLabel }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </form>
                                    </td>
                                    <td>
                                        <button type="submit" form="{{ $formId }}" class="table-btn">Lưu quyền</button>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif
        </div>
    </div>
</main>
@endsection

@push('scripts')
<script>
const navButtons = [...document.querySelectorAll('.admin-nav-btn[data-target]')];
const adminSections = [...document.querySelectorAll('[data-admin-section]')];
const storageKey = 'admin_active_section';

function setAdminSection(target) {
    navButtons.forEach(btn => {
        btn.classList.toggle('active', btn.dataset.target === target);
    });
    adminSections.forEach(section => {
        section.hidden = target !== 'all' && section.dataset.adminSection !== target;
    });
    sessionStorage.setItem(storageKey, target);
}

navButtons.forEach(btn => {
    btn.addEventListener('click', () => setAdminSection(btn.dataset.target));
});

const savedTarget = sessionStorage.getItem(storageKey);
if (savedTarget && navButtons.some(btn => btn.dataset.target === savedTarget)) {
    setAdminSection(savedTarget);
}

const playerSearchForm = document.getElementById('player-search-form');
const playerSearchInput = document.getElementById('player-search-input');
const playerSearchClear = document.getElementById('player-search-clear');
const playerSearchEmpty = document.getElementById('player-search-empty');
const playerRows = [...document.querySelectorAll('#player-table-body tr[data-player-search]')];

function filterPlayers() {
    const keyword = (playerSearchInput?.value || '').trim().toLowerCase();
    let visibleCount = 0;

    playerRows.forEach(row => {
        const text = row.dataset.playerSearch || '';
        const matched = keyword === '' || text.includes(keyword);
        row.hidden = !matched;
        if (matched) visibleCount++;
    });

    if (playerSearchEmpty) {
        playerSearchEmpty.hidden = visibleCount > 0;
    }
    if (playerSearchClear) {
        playerSearchClear.hidden = keyword === '';
    }
}

if (playerSearchForm) {
    playerSearchForm.addEventListener('submit', event => {
        event.preventDefault();
        filterPlayers();
    });
}

if (playerSearchInput) {
    playerSearchInput.addEventListener('input', filterPlayers);
}

if (playerSearchClear) {
    playerSearchClear.addEventListener('click', () => {
        playerSearchInput.value = '';
        filterPlayers();
    });
}

document.querySelectorAll('.perm-role-select').forEach(select => {
    select.addEventListener('change', () => {
        const formId = select.dataset.formId;
        const form = document.getElementById(formId);
        const grid = document.getElementById(formId + '-grid');
        const checkboxes = form.querySelectorAll('input[type="checkbox"][name="permissions[]"]');

        if (select.value === 'guest') {
            checkboxes.forEach(cb => { cb.checked = false; });
            if (grid) grid.hidden = true;
        } else if (select.value === 'admin') {
            checkboxes.forEach(cb => { cb.checked = true; });
            if (grid) grid.hidden = true;
        } else {
            if (grid) grid.hidden = false;
        }
    });
});

document.querySelectorAll('.pw-toggle-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const mask = btn.previousElementSibling;
        if (!mask) return;
        const shown = btn.dataset.shown === '1';
        mask.textContent = shown ? '••••••••' : mask.dataset.password;
        btn.textContent = shown ? 'Xem' : 'Ẩn';
        btn.dataset.shown = shown ? '0' : '1';
    });
});

const coinFilterForm = document.getElementById('coin-filter-form');
const coinFilterPlayer = document.getElementById('coin-filter-player');
const coinFilterAdmin = document.getElementById('coin-filter-admin');
const coinFilterDate = document.getElementById('coin-filter-date');
const coinFilterClear = document.getElementById('coin-filter-clear');
const coinFilterEmpty = document.getElementById('coin-filter-empty');
const coinRows = [...document.querySelectorAll('#coin-history-body tr[data-date]')];
const coinHistoryExport = document.getElementById('coin-history-export');

function filterCoinTransactions() {
    const playerKw = (coinFilterPlayer?.value || '').trim().toLowerCase();
    const adminKw = (coinFilterAdmin?.value || '').trim().toLowerCase();
    const selectedDate = coinFilterDate?.value || '';
    let visibleCount = 0;

    coinRows.forEach(row => {
        const rowPlayer = row.dataset.player || '';
        const rowAdmin = row.dataset.admin || '';
        const rowDate = row.dataset.date || '';

        const matchPlayer = playerKw === '' || rowPlayer.includes(playerKw);
        const matchAdmin = adminKw === '' || rowAdmin.includes(adminKw);
        const matchDate = selectedDate === '' || rowDate === selectedDate;

        const matched = matchPlayer && matchAdmin && matchDate;
        row.hidden = !matched;
        if (matched) visibleCount++;
    });

    if (coinFilterEmpty) {
        coinFilterEmpty.hidden = visibleCount > 0;
    }
    if (coinFilterClear) {
        const hasFilter = playerKw !== '' || adminKw !== '' || selectedDate !== '';
        coinFilterClear.hidden = !hasFilter;
    }
}

if (coinFilterForm) {
    coinFilterForm.addEventListener('submit', event => {
        event.preventDefault();
        filterCoinTransactions();
    });
}

[coinFilterPlayer, coinFilterAdmin].forEach(input => {
    if (input) input.addEventListener('input', filterCoinTransactions);
});

if (coinFilterDate) {
    coinFilterDate.addEventListener('change', filterCoinTransactions);
}

if (coinFilterClear) {
    coinFilterClear.addEventListener('click', () => {
        coinFilterPlayer.value = '';
        coinFilterAdmin.value = '';
        coinFilterDate.value = '';
        filterCoinTransactions();
    });
}

if (coinHistoryExport) {
    coinHistoryExport.addEventListener('click', event => {
        event.preventDefault();
        const url = new URL(coinHistoryExport.href);
        const filters = {
            player: coinFilterPlayer?.value.trim(),
            admin: coinFilterAdmin?.value.trim(),
            date: coinFilterDate?.value,
        };
        Object.entries(filters).forEach(([key, value]) => {
            if (value) url.searchParams.set(key, value);
        });
        window.location.assign(url);
    });
}

const adminAlertBox = document.getElementById('admin-ajax-alert');
const adminCsrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

function showAdminNotice(message, isError = false) {
    if (!adminAlertBox) return;
    adminAlertBox.textContent = message;
    adminAlertBox.className = isError ? 'alert' : 'success';
    adminAlertBox.hidden = false;
}

async function postAdminAjax(url, formData) {
    const res = await fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': adminCsrf,
            'Accept': 'application/json',
        },
        body: formData,
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
        throw new Error(data.error || data.message || 'Thao tác thất bại.');
    }
    return data;
}

document.querySelectorAll('.js-ajax-coins').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const formData = new FormData(form);
        const amountInput = form.querySelector('input[name="amount"]');
        if (amountInput) {
            formData.set('amount', amountInput.value.replaceAll(',', ''));
        }
        if (event.submitter && event.submitter.name) {
            formData.set(event.submitter.name, event.submitter.value);
        }
        try {
            const data = await postAdminAjax(form.action, formData);
            const row = form.closest('tr');
            const coinsCell = row?.querySelector('.js-user-coins');
            if (coinsCell && typeof data.coins === 'number') {
                coinsCell.textContent = Number(data.coins).toLocaleString();
            }
            if (amountInput) amountInput.value = '';
            showAdminNotice(data.message);
        } catch (err) {
            showAdminNotice(err.message, true);
        }
    });
});

document.querySelectorAll('.js-ajax-status').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const data = await postAdminAjax(form.action, new FormData(form));
            const row = form.closest('tr');
            const badge = row?.querySelector('.js-user-status-badge');
            const hiddenInput = form.querySelector('input[name="status"]');
            const btn = form.querySelector('button[type="submit"]');
            const isActive = data.status === 'active';
            if (badge) {
                badge.textContent = isActive ? 'Hoạt động' : 'Đã khóa';
                badge.className = 'status js-user-status-badge ' + (isActive ? 'active' : 'locked');
            }
            if (hiddenInput) hiddenInput.value = isActive ? 'locked' : 'active';
            if (btn) {
                btn.textContent = isActive ? 'Khóa' : 'Mở khóa';
                btn.className = 'table-btn ' + (isActive ? 'danger' : '');
            }
            showAdminNotice(data.message);
        } catch (err) {
            showAdminNotice(err.message, true);
        }
    });
});

document.querySelectorAll('.js-ajax-delete-user').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
        try {
            const data = await postAdminAjax(form.action, new FormData(form));
            form.closest('tr')?.remove();
            showAdminNotice(data.message);
        } catch (err) {
            showAdminNotice(err.message, true);
        }
    });
});

document.querySelectorAll('.js-ajax-room-toggle').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const data = await postAdminAjax(form.action, new FormData(form));
            const row = form.closest('tr');
            const statusCell = row?.querySelector('.js-room-status');
            const btn = form.querySelector('button[type="submit"]');
            const isFinished = data.status === 'finished';
            if (statusCell) statusCell.textContent = isFinished ? 'Đã đóng' : 'Đang chờ';
            form.action = isFinished ? form.dataset.reopenUrl : form.dataset.closeUrl;
            if (btn) {
                btn.textContent = isFinished ? 'Mở lại' : 'Đóng phòng';
                btn.className = 'table-btn ' + (isFinished ? 'deposit' : 'danger');
            }
            showAdminNotice(data.message);
        } catch (err) {
            showAdminNotice(err.message, true);
        }
    });
});

document.querySelectorAll('.js-ajax-delete-room').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (form.dataset.confirm && !confirm(form.dataset.confirm)) return;
        try {
            const data = await postAdminAjax(form.action, new FormData(form));
            form.closest('tr')?.remove();
            showAdminNotice(data.message);
        } catch (err) {
            showAdminNotice(err.message, true);
        }
    });
});
</script>
@endpush
