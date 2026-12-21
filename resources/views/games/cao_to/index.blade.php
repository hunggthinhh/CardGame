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
        <div class="room-code-panel">
            MÃ PHÒNG: <strong>{{ $room->room_code }}</strong>
            <button type="button" class="table-btn" id="open-rules-btn" style="margin-left: 10px;">📖 Luật chơi</button>
            <div class="game-turn" id="game-turn">Đang tải ván chơi...</div>
        </div>
        <div
            class="table-preview game-table"
            id="room-table"
            data-room-id="{{ $room->id }}"
            data-state-url="{{ route('cao_to.state', $room) }}"
            data-action-url="{{ route('cao_to.action', $room) }}"
        >
            <div class="table-label">LIÊNG · CÀO TỐ 3 LÁ</div>
            <div class="table-play" id="table-play"></div>
            <div class="my-hand" id="my-hand"></div>
            @foreach ($players as $index => $membership)
                @php
                    $position = $positionNames[$index] ?? 'seat-top';
                    $isYou = $membership->user_id === $user->id;
                @endphp
                <div class="seat {{ $position }}{{ $isYou ? ' you' : '' }}" data-player-id="{{ $membership->user_id }}">
                    <strong class="seat-name">{{ $membership->user->display_name }}</strong>
                </div>
            @endforeach
            <div class="center-deck" id="center-deck"></div>
            <div class="deal-layer" id="deal-layer" aria-hidden="true"></div>
        </div>

        <section class="game-controls" id="game-controls" hidden>
            <div class="game-message" id="game-message" role="status"></div>
            <div class="bet-controls" id="bet-controls">
                <label class="bet-input-wrap">Tố thêm:
                    <input type="text" id="raise-amount-input" inputmode="numeric" data-comma-number autocomplete="off" value="1000">
                </label>
                <div class="bet-presets">
                    <button type="button" class="table-btn bet-preset" data-mult="1">1× sàn</button>
                    <button type="button" class="table-btn bet-preset" data-mult="2">2× sàn</button>
                    <button type="button" class="table-btn bet-preset" data-mult="5">5× sàn</button>
                </div>
            </div>
            <div class="game-buttons">
                <button class="btn btn-primary" id="ready-button" type="button" hidden>Sẵn sàng</button>
                <button class="table-btn danger" id="fold-button" type="button">Úp bỏ</button>
                <button class="btn btn-primary" id="call-button" type="button">Theo / Xem</button>
                <button class="btn btn-primary" id="raise-button" type="button">Tố thêm</button>
                <button class="btn btn-all-in" id="all-in-button" type="button">TẤT TAY</button>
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
            <p>Chờ từ 2 đến 6 người chơi để bắt đầu ván Liêng 3 lá.</p>
        </div>

        <div class="rules-modal" id="rules-modal" hidden>
            <div class="rules-modal-card" role="dialog" aria-modal="true" aria-label="Luật chơi Cào Tố 3 lá">
                <button type="button" class="rules-modal-close" id="close-rules-btn" aria-label="Đóng">✕</button>
                <img src="{{ asset('images/cao-to-rules.svg') }}?v={{ filemtime(public_path('images/cao-to-rules.svg')) }}" alt="Luật chơi Cào Tố 3 lá" class="game-rules-img">
            </div>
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
const positionLayouts = {
    2: ['seat-bottom', 'seat-top'],
    3: ['seat-bottom', 'seat-top-left', 'seat-top-right'],
    4: ['seat-bottom', 'seat-left', 'seat-top', 'seat-right'],
    5: ['seat-bottom', 'seat-top-left', 'seat-bottom-left', 'seat-top-right', 'seat-bottom-right'],
    6: ['seat-bottom', 'seat-top-left', 'seat-bottom-left', 'seat-top', 'seat-bottom-right', 'seat-top-right'],
};
const positionClasses = Object.values(positionLayouts).flat();
function orderPlayersForViewer(players, currentUserId) {
    const ordered = [...players].sort((left, right) => Number(left.seat_no) - Number(right.seat_no));
    const viewerIndex = ordered.findIndex(player => Number(player.id) === Number(currentUserId));
    return viewerIndex > 0
        ? [...ordered.slice(viewerIndex), ...ordered.slice(0, viewerIndex)]
        : ordered;
}
let requestInProgress = false;
let minimumRaise = 1000;
let animatedRoundId = null;
const suitSymbols = {S: '♠', C: '♣', D: '♦', H: '♥'};
const rankLabels = {'11': 'J', '12': 'Q', '13': 'K', '14': 'A'};

function cardLabel(card) {
    const match = card.match(/^(\d+)([SCDH])$/);
    const rank = rankLabels[match[1]] || match[1];
    return rank + suitSymbols[match[2]];
}

function suitOrderLabel(order) {
    return order === 'HDCS' ? 'Cơ > Rô > Chuồn > Bích' : 'Rô > Cơ > Chuồn > Bích';
}

function parseCoinAmount(value) {
    const amount = Number(String(value).replaceAll(',', ''));
    return Number.isFinite(amount) ? amount : 0;
}

function formatCoinAmount(value) {
    return Number(value).toLocaleString('en-US');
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

let knownPlayerMap = null;
let roomToastTimer = null;

function showRoomToast(text) {
    const toast = document.getElementById('coin-toast');
    if (!toast) return;
    toast.textContent = text;
    toast.className = 'coin-toast plus';
    toast.hidden = false;
    clearTimeout(roomToastTimer);
    roomToastTimer = setTimeout(() => {
        toast.hidden = true;
    }, 4000);
}

function renderState(data) {
    const controls = document.getElementById('game-controls');
    const turn = document.getElementById('game-turn');
    const status = document.getElementById('room-status');
    const coinsBadge = document.getElementById('user-coins');
    if (coinsBadge && typeof data.my_coins === 'number') {
        coinsBadge.textContent = '🪙 ' + Number(data.my_coins).toLocaleString() + ' xu';
    }

    const nextMap = new Map(data.players.map(p => [Number(p.id), p.display_name]));
    if (knownPlayerMap !== null) {
        for (const [id, name] of nextMap.entries()) {
            if (!knownPlayerMap.has(id) && id !== Number(data.current_user_id)) {
                showRoomToast(name + ' đã vào phòng!');
            }
        }
        for (const [id, name] of knownPlayerMap.entries()) {
            if (!nextMap.has(id) && id !== Number(data.current_user_id)) {
                showRoomToast(name + ' đã rời phòng.');
            }
        }
    }
    knownPlayerMap = nextMap;

    // Đồng bộ danh sách ghế ngồi (tự thêm ghế mới nếu có người vừa vào)
    const orderedPlayers = orderPlayersForViewer(data.players, data.current_user_id);
    const positions = positionLayouts[Math.max(2, Math.min(6, orderedPlayers.length))] || positionLayouts[6];
    const activeIds = new Set(orderedPlayers.map(p => Number(p.id)));
    roomTable.querySelectorAll('.seat[data-player-id]').forEach(el => {
        if (!activeIds.has(Number(el.dataset.playerId))) {
            el.remove();
        }
    });

    orderedPlayers.forEach((player, index) => {
        const isYou = Number(player.id) === Number(data.current_user_id);
        let seat = roomTable.querySelector('.seat[data-player-id="' + Number(player.id) + '"]');
        if (!seat) {
            seat = document.createElement('div');
            seat.className = 'seat';
            seat.dataset.playerId = String(player.id);
            roomTable.appendChild(seat);
        }
        seat.classList.remove(...positionClasses);
        seat.classList.add(positions[index] || 'seat-top');
        seat.classList.toggle('you', isYou);

        let info = isYou ? 'Bạn' : '';
        if (data.status === 'waiting' && player.ready) {
            info += (info ? ' · ' : '') + '✓ Sẵn sàng';
        } else if (data.status !== 'waiting') {
            info += (info ? ' · ' : '') + 'Cược ' + Number(player.bet).toLocaleString() + ' xu';
            if (player.folded) {
                info += ' (Úp bỏ)';
            } else if (player.all_in) {
                info += ' (Tất tay)';
            } else if (player.hand_label) {
                info += ' · ' + escapeHtml(player.hand_label);
            }
        }
        seat.replaceChildren();
        const name = document.createElement('strong');
        name.className = 'seat-name';
        name.textContent = player.display_name;
        const details = document.createElement('small');
        details.className = 'seat-details';
        details.textContent = info + (data.status !== 'waiting' && Number.isFinite(Number(player.stack))
            ? (info ? ' · ' : '') + 'Còn ' + Number(player.stack).toLocaleString()
            : '');
        seat.append(name);
        if (details.textContent) {
            seat.append(details);
        }

        const cards = document.createElement('div');
        cards.className = 'seat-cards';
        if (Array.isArray(player.hand) && !isYou) {
            player.hand.forEach(card => cards.appendChild(makeCard(card)));
        } else if (data.status !== 'waiting' && !player.folded && !Array.isArray(player.hand)) {
            for (let index = 0; index < Number(player.card_count || 0); index++) {
                cards.appendChild(makeCardBack());
            }
        }
        seat.appendChild(cards);
    });

    const currentPlay = document.getElementById('table-play');
    currentPlay.innerHTML = '';

    const anteAmount = Number(data.ante || 1000);
    minimumRaise = anteAmount;

    if (data.status === 'waiting') {
        const hasCountdown = data.ready_seconds_left !== null && data.ready_seconds_left !== undefined;
        controls.hidden = !hasCountdown;
        document.getElementById('bet-controls').hidden = true;
        document.getElementById('call-button').hidden = true;
        document.getElementById('raise-button').hidden = true;
        document.getElementById('all-in-button').hidden = true;
        document.getElementById('fold-button').hidden = true;
        document.getElementById('restart-button').hidden = true;

        const readyBtn = document.getElementById('ready-button');
        if (readyBtn) {
            readyBtn.hidden = !hasCountdown;
            readyBtn.disabled = !data.can_ready;
            readyBtn.textContent = data.can_ready ? 'Sẵn sàng' : 'Đã sẵn sàng ✓';
        }

        turn.textContent = hasCountdown
            ? 'Chuẩn bị ván mới'
            : 'Đang chờ thêm người chơi';

        if (hasCountdown) {
            const countdownEl = document.createElement('div');
            countdownEl.className = 'ready-countdown-center';
            countdownEl.textContent = Number(data.ready_seconds_left) + 's';
            currentPlay.appendChild(countdownEl);
        }

        const waitBetBox = document.createElement('div');
        waitBetBox.className = 'play-owner';
        waitBetBox.textContent = hasCountdown
            ? 'SẴN SÀNG: ' + (data.ready_user_ids?.length || 0) + '/' + (data.ready_required || 2) + ' · Sàn ' + anteAmount.toLocaleString() + ' xu'
            : 'MỨC CƯỢC SÀN: ' + anteAmount.toLocaleString() + ' xu';
        currentPlay.appendChild(waitBetBox);

        document.getElementById('game-message').textContent = data.message || '';
        status.innerHTML = '<strong>' + escapeHtml(data.message || 'Đang chờ người chơi') + '</strong><p>Tiền sàn: ' + anteAmount.toLocaleString() + ' xu · Chất khi hòa: ' + suitOrderLabel(data.suit_order) + '</p>';
        return;
    }

    document.getElementById('ready-button').hidden = true;
    document.getElementById('call-button').hidden = false;
    document.getElementById('raise-button').hidden = false;
    document.getElementById('all-in-button').hidden = false;
    document.getElementById('fold-button').hidden = false;
    controls.hidden = false;
    const isMyTurn = Number(data.turn_user_id) === Number(data.current_user_id);
    turn.textContent = data.status === 'finished'
        ? 'Ván chơi đã kết thúc'
        : (isMyTurn ? 'ĐẾN LƯỢT BẠN' : 'Đang chờ lượt đối thủ');
    status.innerHTML = '<strong>' + escapeHtml(data.message || '') + '</strong><p>Sáp &gt; Liêng &gt; Ảnh &gt; 9 đến 0 điểm · Chất khi hòa: ' + suitOrderLabel(data.suit_order) + '</p>';

    const potBox = document.createElement('div');
    potBox.className = 'play-owner';
    potBox.textContent = 'QUỸ GÀ: ' + Number(data.pot || 0).toLocaleString() + ' xu · Tiền sàn: ' + anteAmount.toLocaleString() + ' xu';
    currentPlay.appendChild(potBox);
    if (data.winners && data.winners.length) {
        const payoutText = document.createElement('div');
        payoutText.className = 'pot-winners';
        payoutText.textContent = 'Người thắng: ' + data.players
            .filter(player => data.winners.map(Number).includes(Number(player.id)))
            .map(player => player.display_name + ' +' + Number(data.payouts[player.id] || 0).toLocaleString())
            .join(' · ');
        currentPlay.appendChild(payoutText);
    }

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
        raiseInput.value = formatCoinAmount(ante);
    }
    document.querySelectorAll('.bet-preset').forEach(btn => {
        btn.dataset.ante = String(ante);
    });

    const callBtn = document.getElementById('call-button');
    callBtn.disabled = !canAct;
    callBtn.textContent = toCall > 0 ? 'Theo ' + toCall.toLocaleString() + ' xu' : 'Xem';

    const raiseVal = Math.max(ante, parseCoinAmount(raiseInput?.value || ante));
    const raiseButton = document.getElementById('raise-button');
    raiseButton.disabled = !canAct || Number(data.my_coins || 0) < toCall + raiseVal;
    raiseButton.textContent = 'Tố thêm';
    document.getElementById('bet-controls').hidden = !canAct;
    document.getElementById('fold-button').disabled = !canAct;
    document.getElementById('all-in-button').disabled = !canAct || Number(data.my_coins || 0) < 1;
    document.getElementById('all-in-button').textContent = 'Tất tay ' + Number(data.my_coins || 0).toLocaleString() + ' xu';
    document.getElementById('restart-button').hidden = data.status !== 'finished';

    const msg = (data.message || '') + (me && me.hand_label ? ' | Bài của bạn: ' + me.hand_label : '');
    document.getElementById('game-message').textContent = msg;

    animateDeal(data, orderedPlayers);
}

function makeCard(card) {
    const match = card.match(/^(\d+)([SCDH])$/);
    const element = document.createElement('span');
    element.className = 'playing-card face-up';
    const colorClass = match[2] === 'D' || match[2] === 'H' ? 'red-suit' : 'black-suit';
    const top = document.createElement('span');
    top.className = 'card-corner card-corner-top ' + colorClass;
    top.textContent = cardLabel(card);
    const center = document.createElement('span');
    center.className = 'card-center-suit ' + colorClass;
    center.textContent = suitSymbols[match[2]];
    const bottom = document.createElement('span');
    bottom.className = 'card-corner card-corner-bottom ' + colorClass;
    bottom.textContent = cardLabel(card);
    element.append(top, center, bottom);
    return element;
}

function makeCardBack() {
    const card = document.createElement('span');
    card.className = 'playing-card card-back';
    card.setAttribute('aria-label', 'Lá bài úp');
    return card;
}

function animateDeal(data, players) {
    const roundId = String(data.round_id || '');
    if (!roundId || roundId === animatedRoundId || data.status === 'waiting') {
        return;
    }

    animatedRoundId = roundId;
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    const layer = document.getElementById('deal-layer');
    const tableRect = roomTable.getBoundingClientRect();
    const tableStyle = window.getComputedStyle(roomTable);
    const borderLeft = parseFloat(tableStyle.borderLeftWidth) || 0;
    const borderTop = parseFloat(tableStyle.borderTopWidth) || 0;
    const destinations = players.map(player => {
        const isYou = Number(player.id) === Number(data.current_user_id);
        const target = isYou
            ? document.getElementById('my-hand')
            : roomTable.querySelector('.seat[data-player-id="' + Number(player.id) + '"] .seat-cards');
        if (!target) {
            return null;
        }

        const targetRect = target.getBoundingClientRect();
        return {
            x: targetRect.left + targetRect.width / 2 - tableRect.left - borderLeft,
            y: targetRect.top + targetRect.height / 2 - tableRect.top - borderTop,
        };
    }).filter(Boolean);

    layer.replaceChildren();
    roomTable.classList.add('dealing');
    let dealtCount = 0;
    for (let cardIndex = 0; cardIndex < 3; cardIndex++) {
        destinations.forEach((destination, playerIndex) => {
            const card = makeCardBack();
            card.classList.add('dealing-card');
            card.style.setProperty('--deal-x', (destination.x + (cardIndex - 1) * 12) + 'px');
            card.style.setProperty('--deal-y', destination.y + 'px');
            card.style.setProperty('--deal-rotation', ((playerIndex % 3) - 1) * 4 + 'deg');
            card.style.animationDelay = (dealtCount * 55) + 'ms';
            layer.appendChild(card);
            dealtCount++;
        });
    }

    if (dealtCount === 0) {
        roomTable.classList.remove('dealing');
        return;
    }

    window.setTimeout(() => {
        layer.replaceChildren();
        roomTable.classList.remove('dealing');
    }, ((dealtCount - 1) * 55) + 560);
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
        if (parseCoinAmount(raiseInputEl.value) < minimumRaise) {
            raiseInputEl.value = formatCoinAmount(minimumRaise);
        }
        document.getElementById('raise-button').textContent = 'Tố thêm';
    });
}

document.querySelectorAll('.bet-preset').forEach(btn => {
    btn.addEventListener('click', () => {
        const mult = Number(btn.dataset.mult || 1);
        const base = Number(btn.dataset.ante || 1000);
        if (raiseInputEl) {
            raiseInputEl.value = formatCoinAmount(base * mult);
            raiseInputEl.dataset.touched = '1';
            document.getElementById('raise-button').textContent = 'Tố thêm';
        }
    });
});

document.getElementById('ready-button').addEventListener('click', () => performAction('ready'));
document.getElementById('call-button').addEventListener('click', () => performAction('call'));
document.getElementById('raise-button').addEventListener('click', () => {
    const raiseAmount = Math.max(minimumRaise, parseCoinAmount(raiseInputEl?.value || minimumRaise));
    performAction('raise', raiseAmount);
});
document.getElementById('fold-button').addEventListener('click', () => performAction('fold'));
document.getElementById('all-in-button').addEventListener('click', () => performAction('all_in'));
document.getElementById('restart-button').addEventListener('click', () => performAction('restart'));

refreshRoom();
setInterval(refreshRoom, 1000);

const rulesModal = document.getElementById('rules-modal');
const openRulesBtn = document.getElementById('open-rules-btn');
const closeRulesBtn = document.getElementById('close-rules-btn');

if (openRulesBtn && rulesModal) {
    openRulesBtn.addEventListener('click', () => {
        rulesModal.hidden = false;
    });
}
if (closeRulesBtn && rulesModal) {
    closeRulesBtn.addEventListener('click', () => {
        rulesModal.hidden = true;
    });
}
if (rulesModal) {
    rulesModal.addEventListener('click', event => {
        if (event.target === rulesModal) {
            rulesModal.hidden = true;
        }
    });
}
</script>
@endpush
@endif
