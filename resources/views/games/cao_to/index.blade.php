@extends('layouts.app')

@section('title', 'Cào Tố 3 lá | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('lobby') }}">← <span class="gold">QUAY LẠI SẢNH</span></a>
    <div class="user-menu">
        <b id="user-coins" data-suffix=" xu">🪙 {{ number_format($user->coins) }} xu</b>
        @include('partials.coin-bell')
        <form method="post" action="{{ route('logout') }}" class="inline-form">
            @csrf
            <button type="submit" class="link-btn">Đăng xuất</button>
        </form>
    </div>
</header>

<main class="game-placeholder">
    @if ($error)
        <div class="alert join-error">{{ $error }}</div>
    @endif

    @if (! $room)
        <section class="room-entry">
            <h2>{{ $needsPassword ? 'Nhập mật khẩu phòng' : 'Nhập mã phòng Cào Tố' }}</h2>
            <form method="get" action="{{ route('cao_to.index') }}" class="room-entry-form">
                <input name="code" value="{{ $pendingRoomCode }}" maxlength="6" pattern="[A-Za-z0-9]{6}" placeholder="Mã 6 ký tự" required>
                <input type="password" name="room_password" maxlength="50" placeholder="Mật khẩu phòng" {{ $needsPassword ? 'required autofocus' : '' }}>
                <button class="btn btn-primary" type="submit">Vào phòng</button>
            </form>
        </section>
    @else
        <div class="room-code-panel">MÃ PHÒNG: <strong>{{ $room->room_code }}</strong></div>
        <div
            class="table-preview game-table"
            id="room-table"
            data-room-id="{{ $room->id }}"
            data-state-url="{{ route('cao_to.state', $room) }}"
            data-action-url="{{ route('cao_to.action', $room) }}"
        >
            <div class="table-label">CÀO TỐ 3 LÁ</div>
            <div class="game-turn" id="game-turn">Đang tải ván chơi...</div>
            <div class="table-play" id="table-play"></div>
            @foreach ($players as $membership)
                @php
                    $position = $positionNames[$membership->seat_no] ?? 'seat-top';
                    $isYou = $membership->user_id === $user->id;
                @endphp
                <div class="seat {{ $position }}{{ $isYou ? ' you' : '' }}" data-player-id="{{ $membership->user_id }}">
                    {{ $membership->user->display_name }}<br>
                    <small>{{ $isYou ? 'Bạn' : $membership->user->username }}</small>
                </div>
            @endforeach
            <div class="center-deck" id="center-deck"></div>
        </div>

        <section class="game-controls" id="game-controls" hidden>
            <div class="game-message" id="game-message" role="status"></div>
            <div class="my-hand" id="my-hand"></div>
            <div class="bet-controls" id="bet-controls">
                <label class="bet-input-wrap">Mức tố thêm:
                    <input type="number" id="raise-amount-input" min="100" step="100" value="1000">
                </label>
                <div class="bet-presets">
                    <button type="button" class="table-btn bet-preset" data-mult="1">1x sàn</button>
                    <button type="button" class="table-btn bet-preset" data-mult="2">2x sàn</button>
                    <button type="button" class="table-btn bet-preset" data-mult="5">5x sàn</button>
                </div>
            </div>
            <div class="game-buttons">
                <button class="btn btn-primary" id="call-button" type="button">Theo / Xem</button>
                <button class="btn btn-primary" id="raise-button" type="button">Tố thêm</button>
                <button class="table-btn danger" id="fold-button" type="button">Úp bài</button>
                <button class="btn btn-primary" id="restart-button" type="button" hidden>Chơi ván mới</button>
            </div>
        </section>

        <form method="post" action="{{ route('cao_to.leave') }}" class="leave-room-form">
            @csrf
            <input type="hidden" name="room_id" value="{{ $room->id }}">
            <button class="table-btn danger" type="submit">Rời phòng</button>
        </form>

        <div class="notice" id="room-status">
            <strong>Đang tải trạng thái phòng...</strong>
            <p>Chờ ít nhất 2 người để bắt đầu ván Cào Tố 3 lá.</p>
        </div>
    @endif
</main>
@endsection

@if ($room)
@push('scripts')
<script>
const roomTable = document.getElementById('room-table');
const stateUrl = roomTable.dataset.stateUrl;
const actionUrl = roomTable.dataset.actionUrl;
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const positionNames = ['seat-bottom', 'seat-left', 'seat-top', 'seat-right'];
let requestInProgress = false;
const suitSymbols = {S: '♠', C: '♣', D: '♦', H: '♥'};
const rankLabels = {'11': 'J', '12': 'Q', '13': 'K', '14': 'A'};

function cardLabel(card) {
    const match = card.match(/^(\d+)([SCDH])$/);
    const rank = rankLabels[match[1]] || match[1];
    return rank + suitSymbols[match[2]];
}

function showError(message) {
    const box = document.getElementById('game-message');
    box.textContent = message;
    box.classList.add('error');
}

async function performAction(action, raiseAmount = 0) {
    if (requestInProgress) return;
    requestInProgress = true;
    try {
        const form = new FormData();
        form.append('action', action);
        if (raiseAmount > 0) {
            form.append('raise_amount', String(raiseAmount));
        }
        const response = await fetch(actionUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
            body: form,
        });
        const result = await response.json();
        if (!response.ok) {
            showError(result.error || 'Không thể thực hiện thao tác.');
        } else {
            document.getElementById('game-message').classList.remove('error');
            await refreshRoom();
        }
    } catch (error) {
        showError('Mất kết nối máy chủ. Vui lòng thử lại.');
        console.error(error);
    } finally {
        requestInProgress = false;
    }
}

function renderState(data) {
    const controls = document.getElementById('game-controls');
    const turn = document.getElementById('game-turn');
    const status = document.getElementById('room-status');
    const coinsBadge = document.getElementById('user-coins');
    const seats = roomTable.querySelectorAll('.seat[data-player-id]');

    if (coinsBadge && typeof data.my_coins === 'number') {
        coinsBadge.textContent = '🪙 ' + Number(data.my_coins).toLocaleString() + ' xu';
    }

    // Đồng bộ danh sách ghế ngồi (tự thêm ghế mới nếu có người vừa vào)
    const activeIds = new Set(data.players.map(p => Number(p.id)));
    roomTable.querySelectorAll('.seat[data-player-id]').forEach(el => {
        if (!activeIds.has(Number(el.dataset.playerId))) {
            el.remove();
        }
    });

    data.players.forEach(player => {
        const isYou = Number(player.id) === Number(data.current_user_id);
        let seat = roomTable.querySelector('.seat[data-player-id="' + Number(player.id) + '"]');
        if (!seat) {
            seat = document.createElement('div');
            const posClass = positionNames[Number(player.seat_no)] || 'seat-top';
            seat.className = 'seat ' + posClass + (isYou ? ' you' : '');
            seat.dataset.playerId = String(player.id);
            roomTable.appendChild(seat);
        }

        let info = isYou ? 'Bạn' : escapeHtml(player.username);
        if (data.status !== 'waiting') {
            info += ' · Cược ' + Number(player.bet).toLocaleString() + ' xu';
            if (player.folded) {
                info += ' (Úp)';
            } else if (player.hand_label) {
                info += ' · ' + escapeHtml(player.hand_label);
            }
        }
        seat.innerHTML = escapeHtml(player.display_name) + '<br><small>' + info + '</small>';
    });

    const currentPlay = document.getElementById('table-play');
    currentPlay.innerHTML = '';

    const anteAmount = Number(data.ante || 1000);

    if (data.status === 'waiting') {
        controls.hidden = true;
        turn.textContent = 'Đang chờ thêm người chơi';
        const waitBetBox = document.createElement('div');
        waitBetBox.className = 'play-owner';
        waitBetBox.textContent = 'MỨC CƯỢC SÀN: ' + anteAmount.toLocaleString() + ' xu';
        currentPlay.appendChild(waitBetBox);
        status.innerHTML = '<strong>Đang chờ người chơi</strong><p>Ván Cào Tố 3 lá tự bắt đầu khi có ít nhất 2 người trong phòng.</p>';
        return;
    }

    controls.hidden = false;
    const isMyTurn = Number(data.turn_user_id) === Number(data.current_user_id);
    turn.textContent = data.status === 'finished'
        ? 'Ván chơi đã kết thúc'
        : (isMyTurn ? 'ĐẾN LƯỢT BẠN' : 'Đang chờ lượt đối thủ');
    status.innerHTML = '<strong>' + escapeHtml(data.message || '') + '</strong><p>Sáp &gt; Liêng &gt; Ba Tây &gt; 9..0 nút.</p>';

    const potBox = document.createElement('div');
    potBox.className = 'play-owner';
    potBox.textContent = 'SÀN: ' + anteAmount.toLocaleString() + ' xu · TỔNG POT: ' + Number(data.pot || 0).toLocaleString() + ' xu · CƯỢC HIỆN TẠI: ' + Number(data.current_bet || 0).toLocaleString() + ' xu';
    currentPlay.appendChild(potBox);

    const hand = document.getElementById('my-hand');
    hand.innerHTML = '';
    const me = data.players.find(player => Number(player.id) === Number(data.current_user_id));
    if (me && Array.isArray(me.hand)) {
        me.hand.forEach(card => hand.appendChild(makeCard(card)));
    }

    const canAct = isMyTurn && data.status === 'playing' && me && !me.folded;
    const ante = Number(data.ante || 1000);
    const toCall = me ? Math.max(0, Number(data.current_bet || 0) - Number(me.bet || 0)) : 0;
    const raiseInput = document.getElementById('raise-amount-input');

    if (raiseInput && !raiseInput.dataset.touched) {
        raiseInput.value = String(ante);
    }
    document.querySelectorAll('.bet-preset').forEach(btn => {
        btn.dataset.ante = String(ante);
    });

    const callBtn = document.getElementById('call-button');
    callBtn.disabled = !canAct;
    callBtn.textContent = toCall > 0 ? 'Theo (+' + toCall.toLocaleString() + ' xu)' : 'Xem bài';

    const raiseVal = Math.max(100, Number(raiseInput?.value || ante));
    document.getElementById('raise-button').disabled = !canAct;
    document.getElementById('raise-button').textContent = 'Tố +' + raiseVal.toLocaleString() + ' xu';
    document.getElementById('bet-controls').hidden = !canAct;
    document.getElementById('fold-button').disabled = !canAct;
    document.getElementById('restart-button').hidden = data.status !== 'finished';

    const msg = (data.message || '') + (me && me.hand_label ? ' | Bài của bạn: ' + me.hand_label : '');
    document.getElementById('game-message').textContent = msg;
}

function makeCard(card) {
    const match = card.match(/^(\d+)([SCDH])$/);
    const element = document.createElement('span');
    element.className = 'playing-card face-up';
    element.style.display = 'grid';
    element.style.placeItems = 'center';
    element.textContent = cardLabel(card);
    if (match[2] === 'D' || match[2] === 'H') element.classList.add('red-suit');
    return element;
}

function escapeHtml(value) {
    const element = document.createElement('span');
    element.textContent = value;
    return element.innerHTML;
}

async function refreshRoom() {
    try {
        const response = await fetch(stateUrl, {
            headers: {
                'Cache-Control': 'no-cache',
                'Accept': 'application/json',
            },
        });
        const data = await response.json();
        if (!response.ok) {
            showError(data.error || 'Không thể tải trạng thái phòng.');
            return;
        }
        renderState(data);
    } catch (error) {
        console.error(error);
    }
}

const raiseInputEl = document.getElementById('raise-amount-input');
if (raiseInputEl) {
    raiseInputEl.addEventListener('input', () => {
        raiseInputEl.dataset.touched = '1';
        const val = Math.max(100, Number(raiseInputEl.value || 1000));
        document.getElementById('raise-button').textContent = 'Tố +' + val.toLocaleString() + ' xu';
    });
}

document.querySelectorAll('.bet-preset').forEach(btn => {
    btn.addEventListener('click', () => {
        const mult = Number(btn.dataset.mult || 1);
        const base = Number(btn.dataset.ante || 1000);
        if (raiseInputEl) {
            raiseInputEl.value = String(base * mult);
            raiseInputEl.dataset.touched = '1';
            document.getElementById('raise-button').textContent = 'Tố +' + (base * mult).toLocaleString() + ' xu';
        }
    });
});

document.getElementById('call-button').addEventListener('click', () => performAction('call'));
document.getElementById('raise-button').addEventListener('click', () => {
    const raiseAmount = Math.max(100, Number(raiseInputEl?.value || 1000));
    performAction('raise', raiseAmount);
});
document.getElementById('fold-button').addEventListener('click', () => performAction('fold'));
document.getElementById('restart-button').addEventListener('click', () => performAction('restart'));

refreshRoom();
setInterval(refreshRoom, 1500);
</script>
@endpush
@endif
