@extends('layouts.app')

@section('title', 'Sảnh game | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('lobby') }}"><span>♠</span> CARD<span class="gold">GAME</span></a>
    <div class="user-menu">
        <span>{{ $user->display_name }}</span>
        <b id="user-coins">🪙 {{ number_format($user->coins) }}</b>
        @if ($user->hasAnyAdminPermission())
            <a href="{{ route('admin.home') }}">Quản trị</a>
        @endif
        @include('partials.coin-bell')
        <form method="post" action="{{ route('logout') }}" class="inline-form">
            @csrf
            <button type="submit" class="link-btn">Đăng xuất</button>
        </form>
    </div>
</header>

<main class="lobby-wrap">
    <section class="welcome">
        <p class="eyebrow">CHÀO MỪNG ĐẾN SẢNH GAME</p>
        <h1>Chọn bàn chơi của bạn</h1>
        <p class="muted">Chơi giải trí bằng xu ảo, không quy đổi thành tiền thật.</p>
    </section>

    <section class="game-grid">
        <article class="game-card tienlen">
            <div class="game-icon">🂡</div>
            <div>
                <span class="game-tag">PHỔ BIẾN</span>
                <h2>Cào Tố 3 lá</h2>
                <p>Game Liêng 52 lá · 2–6 người · Tố một vòng</p>
                <a class="btn btn-primary" href="{{ route('cao_to.index', ['random' => 1]) }}">Vào game</a>
            </div>
        </article>
    </section>

    @if ($errors->any())
        <div class="alert">{{ $errors->first() }}</div>
    @endif
    @if (session('success'))
        <div class="success">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert">{{ session('warning') }}</div>
    @endif

    <aside class="admin-menubar" aria-label="Menu sảnh game">
        <nav class="admin-nav">
            <button type="button" class="admin-nav-btn lobby-nav-btn active" data-target="all">Tất cả</button>
            <button type="button" class="admin-nav-btn lobby-nav-btn" data-target="coin-deposit">Nạp xu</button>
            <button type="button" class="admin-nav-btn lobby-nav-btn" data-target="coin-withdrawal">Rút xu</button>
            <button type="button" class="admin-nav-btn lobby-nav-btn" data-target="create-room">Tạo phòng Cào Tố mới</button>
            <button type="button" class="admin-nav-btn lobby-nav-btn" data-target="join-room">Vào phòng Cào Tố bằng mã ({{ $activeRooms->count() }})</button>
        </nav>
    </aside>

    <section class="admin-panel" data-lobby-section="coin-deposit">
        <h2>Yêu cầu nạp xu</h2>
        <p class="muted">Gửi số xu cần nạp và số điện thoại. Quản trị viên sẽ liên hệ bạn để xác nhận.</p>
        <form method="post" action="{{ route('coin-deposit-requests.store') }}" class="admin-form">
            @csrf
            <label>Số xu cần nạp
                <input type="text" name="amount" inputmode="numeric" data-comma-number value="{{ old('amount') }}" required autocomplete="off">
            </label>
            <label>Số điện thoại liên hệ
                <input type="tel" name="phone" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" placeholder="Ví dụ: 09xxxxxxxx">
            </label>
            <button class="btn btn-primary" type="submit">Gửi yêu cầu</button>
        </form>

        @if ($depositRequests->isNotEmpty())
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Số xu</th>
                        <th>Trạng thái</th>
                        <th>Ghi chú quản trị</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($depositRequests as $depositRequest)
                        <tr>
                            <td>{{ $depositRequest->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ number_format($depositRequest->amount) }}</td>
                            <td>{{ match ($depositRequest->status) { 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối', default => 'Đang chờ' } }}</td>
                            <td>{{ $depositRequest->review_note ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="admin-panel" data-lobby-section="coin-withdrawal">
        <h2>Yêu cầu rút xu</h2>
        <p class="muted">Số dư hiện tại: {{ number_format($user->coins) }} xu. Xu chỉ bị trừ khi quản trị viên duyệt yêu cầu.</p>
        <form method="post" action="{{ route('coin-withdrawal-requests.store') }}" class="admin-form">
            @csrf
            <label>Số xu cần rút
                <input type="text" name="amount" inputmode="numeric" data-comma-number value="{{ old('amount') }}" required autocomplete="off">
            </label>
            <label>Số điện thoại liên hệ
                <input type="tel" name="phone" value="{{ old('phone') }}" required maxlength="20" autocomplete="tel" placeholder="Ví dụ: 09xxxxxxxx">
            </label>
            <button class="btn btn-primary" type="submit">Gửi yêu cầu rút</button>
        </form>

        @if ($withdrawalRequests->isNotEmpty())
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Số xu</th>
                        <th>Trạng thái</th>
                        <th>Ghi chú quản trị</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($withdrawalRequests as $withdrawalRequest)
                        <tr>
                            <td>{{ $withdrawalRequest->created_at?->format('d/m/Y H:i') }}</td>
                            <td>{{ number_format($withdrawalRequest->amount) }}</td>
                            <td>{{ match ($withdrawalRequest->status) { 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối', default => 'Đang chờ' } }}</td>
                            <td>{{ $withdrawalRequest->review_note ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="admin-panel" data-lobby-section="create-room">
        <h2>Tạo phòng Cào Tố mới</h2>
        <p class="muted">Bạn có thể tự mở bàn riêng và đặt mật khẩu phòng nếu muốn chơi cùng bạn bè.</p>
        <form method="post" action="{{ route('lobby.rooms.store') }}" class="admin-form">
            @csrf
            <label>Tên phòng
                <input name="room_name" value="{{ old('room_name') }}" required minlength="2" maxlength="80" placeholder="Bàn riêng của tôi">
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
                <input type="text" name="min_coins" inputmode="numeric" data-comma-number value="{{ old('min_coins', 1000) }}" required autocomplete="off">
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
            <button class="btn btn-primary" type="submit">Tạo &amp; vào phòng</button>
        </form>
    </section>

    <section class="room-entry" data-lobby-section="join-room">
        <h2>Vào phòng Cào Tố bằng mã</h2>
        <form method="get" action="{{ route('cao_to.index') }}" class="room-entry-form">
            <input name="code" maxlength="6" pattern="[A-Za-z0-9]{6}" placeholder="Nhập mã 6 ký tự" required>
            <input type="password" name="room_password" maxlength="50" placeholder="Mật khẩu phòng (nếu có)">
            <button class="btn btn-primary" type="submit">Vào phòng</button>
        </form>

        <form id="room-search-form" class="room-entry-form" style="margin-top: 12px;">
            <input id="room-search-input" name="q" value="{{ $search ?? '' }}" placeholder="Tìm theo tên bàn hoặc mã phòng..." style="text-transform: none;">
            <button class="btn btn-primary" type="submit">Tìm kiếm</button>
            <button id="room-search-clear" class="table-btn" type="button" hidden>Xóa lọc</button>
        </form>

        @if ($activeRooms->isNotEmpty())
            <div class="active-room-list" id="active-room-list">
                <h3 id="active-room-heading">Bàn chơi đang mở ({{ $activeRooms->count() }} bàn)</h3>
                @foreach ($activeRooms as $room)
                    <a
                        class="active-room"
                        href="{{ route('cao_to.index', ['code' => $room->room_code]) }}"
                        data-search="{{ mb_strtolower($room->room_name.' '.$room->room_code) }}"
                    >
                        <span>
                            <strong>{{ $room->hasPassword() ? '🔒 ' : '' }}{{ $room->room_name }}</strong>
                            <small>Mã {{ $room->room_code }} · Sàn {{ number_format($room->ante) }} xu</small>
                        </span>
                        <b>{{ $room->room_players_count }}/{{ $room->max_players }} người</b>
                    </a>
                @endforeach
                <p id="room-search-empty" class="muted" hidden style="margin-top: 10px;">Không tìm thấy bàn chơi phù hợp.</p>
            </div>
        @endif
    </section>

    <section class="notice">
        <strong>Nền tảng Laravel</strong>
        <p>Chơi Liêng 3 lá, tố trong một vòng, có Tất tay, quỹ phụ khi hết xu và lưu lịch sử ván đấu.</p>
    </section>
</main>
@endsection

@push('scripts')
<script>
const searchForm = document.getElementById('room-search-form');
const searchInput = document.getElementById('room-search-input');
const clearBtn = document.getElementById('room-search-clear');
const heading = document.getElementById('active-room-heading');
const emptyNotice = document.getElementById('room-search-empty');
const roomItems = [...document.querySelectorAll('#active-room-list .active-room')];

function filterRooms() {
    const keyword = searchInput.value.trim().toLowerCase();
    let visibleCount = 0;

    roomItems.forEach(item => {
        const text = item.dataset.search || '';
        const matched = keyword === '' || text.includes(keyword);
        item.style.display = matched ? '' : 'none';
        if (matched) visibleCount++;
    });

    if (heading) {
        heading.textContent = 'Bàn chơi đang mở (' + visibleCount + ' bàn)';
    }
    if (emptyNotice) {
        emptyNotice.hidden = visibleCount > 0;
    }
    if (clearBtn) {
        clearBtn.hidden = keyword === '';
    }
}

if (searchForm) {
    searchForm.addEventListener('submit', event => {
        event.preventDefault();
        filterRooms();
    });
}

if (clearBtn) {
    clearBtn.addEventListener('click', () => {
        searchInput.value = '';
        filterRooms();
    });
}

const lobbyNavButtons = [...document.querySelectorAll('.lobby-nav-btn')];
const lobbySections = [...document.querySelectorAll('[data-lobby-section]')];
const lobbyStorageKey = 'lobby_active_section';

function setLobbySection(target) {
    lobbyNavButtons.forEach(btn => {
        btn.classList.toggle('active', btn.dataset.target === target);
    });
    lobbySections.forEach(section => {
        section.hidden = target !== 'all' && section.dataset.lobbySection !== target;
    });
    sessionStorage.setItem(lobbyStorageKey, target);
}

lobbyNavButtons.forEach(btn => {
    btn.addEventListener('click', () => setLobbySection(btn.dataset.target));
});

const savedLobbyTarget = sessionStorage.getItem(lobbyStorageKey);
if (savedLobbyTarget && lobbyNavButtons.some(btn => btn.dataset.target === savedLobbyTarget)) {
    setLobbySection(savedLobbyTarget);
}

const lobbyRoomsUrl = @json(route('lobby.rooms'));
async function refreshLobbyRooms() {
    try {
        const res = await fetch(lobbyRoomsUrl, {
            headers: {'Accept': 'application/json', 'Cache-Control': 'no-cache'},
        });
        if (!res.ok) return;
        const data = await res.json();
        if (!Array.isArray(data.rooms)) return;

        const roomMap = new Map(data.rooms.map(r => [r.room_code, r]));
        roomItems.forEach(item => {
            const href = item.getAttribute('href') || '';
            const match = href.match(/code=([A-Za-z0-9]+)/);
            if (!match) return;
            const info = roomMap.get(match[1]);
            const countEl = item.querySelector('b');
            if (info && countEl) {
                countEl.textContent = info.player_count + '/' + info.max_players + ' người';
            }
        });
    } catch (err) {
        console.error(err);
    }
}

setInterval(refreshLobbyRooms, 2000);
</script>
@endpush
