@extends('layouts.app')

@section('title', 'Tiến lên miền Nam | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('lobby') }}">← <span class="gold">QUAY LẠI SẢNH</span></a>
    <div class="user-menu"><b>🪙 {{ number_format($user->coins) }} xu</b></div>
</header>

<main class="game-placeholder">
    @if ($error)
        <div class="alert join-error">{{ $error }}</div>
    @endif

    @if (! $room)
        <section class="room-entry">
            <h2>Nhập mã phòng</h2>
            <form method="get" action="{{ route('tien_len.index') }}" class="room-entry-form">
                <input name="code" maxlength="6" pattern="[A-Za-z0-9]{6}" placeholder="Mã 6 ký tự" required>
                <button class="btn btn-primary" type="submit">Vào phòng</button>
            </form>
        </section>
    @else
        <div class="room-code-panel">MÃ PHÒNG: <strong>{{ $room->room_code }}</strong></div>
        <div
            class="table-preview game-table"
            id="room-table"
            data-room-id="{{ $room->id }}"
            data-state-url="{{ route('tien_len.state', $room) }}"
            data-action-url="{{ route('tien_len.action', $room) }}"
        >
            <div class="table-label">TIẾN LÊN MIỀN NAM</div>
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
            <div class="game-buttons">
                <button class="btn btn-primary" id="play-button" type="button">Đánh bài đã chọn</button>
                <button class="table-btn" id="pass-button" type="button">Bỏ lượt</button>
                <button class="btn btn-primary" id="restart-button" type="button" hidden>Chơi ván mới</button>
            </div>
        </section>

        <form method="post" action="{{ route('tien_len.leave') }}" class="leave-room-form">
            @csrf
            <input type="hidden" name="room_id" value="{{ $room->id }}">
            <button class="table-btn danger" type="submit">Rời phòng</button>
        </form>

        <div class="notice" id="room-status">
            <strong>Đang tải trạng thái phòng...</strong>
            <p>Chờ ít nhất 2 người để bắt đầu ván.</p>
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
const selectedCards = new Set();
let requestInProgress = false;
const suitSymbols = {S: '♠', C: '♣', D: '♦', H: '♥'};
const rankLabels = {'11': 'J', '12': 'Q', '13': 'K', '14': 'A', '15': '2'};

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

async function performAction(action, cards) {
    if (requestInProgress) return;
    requestInProgress = true;
    try {
        const form = new FormData();
        form.append('action', action);
        (cards || []).forEach(card => form.append('cards[]', card));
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
            selectedCards.clear();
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
    const seats = roomTable.querySelectorAll('.seat[data-player-id]');

    data.players.forEach(player => {
        const seat = [...seats].find(item => Number(item.dataset.playerId) === Number(player.id));
        if (seat) {
            seat.innerHTML = escapeHtml(player.display_name) + '<br><small>' +
                (Number(player.id) === Number(data.current_user_id) ? 'Bạn' : escapeHtml(player.username)) +
                (data.status !== 'waiting' ? ' · ' + player.card_count + ' lá' : '') + '</small>';
        }
    });

    if (data.status === 'waiting') {
        controls.hidden = true;
        turn.textContent = 'Đang chờ thêm người chơi';
        status.innerHTML = '<strong>Đang chờ người chơi</strong><p>Ván tự bắt đầu khi có ít nhất 2 người trong phòng.</p>';
        return;
    }

    controls.hidden = false;
    const isMyTurn = Number(data.turn_user_id) === Number(data.current_user_id);
    turn.textContent = data.status === 'finished'
        ? 'Ván chơi đã kết thúc'
        : (isMyTurn ? 'ĐẾN LƯỢT BẠN' : 'Đang chờ lượt đối thủ');
    status.innerHTML = '<strong>' + escapeHtml(data.message || '') + '</strong><p>Ván bài được đồng bộ trực tiếp giữa người chơi.</p>';

    const currentPlay = document.getElementById('table-play');
    currentPlay.innerHTML = '';
    if (data.trick) {
        const owner = data.players.find(player => Number(player.id) === Number(data.trick.owner_user_id));
        const title = document.createElement('div');
        title.className = 'play-owner';
        title.textContent = (owner ? owner.display_name : 'Người chơi') + ' đã đánh';
        currentPlay.appendChild(title);
        const cards = document.createElement('div');
        cards.className = 'played-hand';
        data.trick.cards.forEach(card => cards.appendChild(makeCard(card, false)));
        currentPlay.appendChild(cards);
    } else {
        currentPlay.textContent = 'Lượt mới';
    }

    const hand = document.getElementById('my-hand');
    hand.innerHTML = '';
    const me = data.players.find(player => Number(player.id) === Number(data.current_user_id));
    if (me && Array.isArray(me.hand)) {
        me.hand.forEach(card => {
            const button = makeCard(card, true);
            button.classList.toggle('selected', selectedCards.has(card));
            button.disabled = !isMyTurn || data.status !== 'playing';
            button.addEventListener('click', () => {
                if (selectedCards.has(card)) selectedCards.delete(card);
                else selectedCards.add(card);
                button.classList.toggle('selected', selectedCards.has(card));
            });
            hand.appendChild(button);
        });
    }

    document.getElementById('play-button').disabled = !isMyTurn || data.status !== 'playing';
    document.getElementById('pass-button').disabled = !isMyTurn || data.status !== 'playing' || !data.trick;
    document.getElementById('restart-button').hidden = data.status !== 'finished';
    document.getElementById('game-message').textContent = data.message || '';
}

function makeCard(card, selectable) {
    const match = card.match(/^(\d+)([SCDH])$/);
    const element = document.createElement(selectable ? 'button' : 'span');
    if (selectable) {
        element.type = 'button';
        element.className = 'playing-card';
    } else {
        element.className = 'playing-card face-up compact';
    }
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

document.getElementById('play-button').addEventListener('click', () => {
    performAction('play', [...selectedCards]);
});
document.getElementById('pass-button').addEventListener('click', () => performAction('pass'));
document.getElementById('restart-button').addEventListener('click', () => performAction('restart'));
refreshRoom();
setInterval(refreshRoom, 1500);
</script>
@endpush
@endif
