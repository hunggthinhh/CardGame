<div
    class="bell-wrap"
    id="coin-bell-wrap"
    data-fetch-url="{{ route('notifications.coins') }}"
    data-read-url="{{ route('notifications.coins.read') }}"
>
    <button type="button" class="bell-btn" id="coin-bell-btn" aria-label="Thông báo nạp rút xu" title="Thông báo nạp / rút xu">
        🔔
        <span class="bell-badge" id="coin-bell-badge" hidden>0</span>
    </button>
    <div class="bell-dropdown" id="coin-bell-dropdown" hidden>
        <div class="bell-dropdown-head">Thông báo nạp / rút xu</div>
        <div class="bell-dropdown-list" id="coin-bell-list">
            <p class="muted" style="margin:0;font-size:12px;">Chưa có thông báo nào.</p>
        </div>
    </div>
</div>
<div class="coin-toast" id="coin-toast" hidden></div>

@push('scripts')
<script>
(() => {
    const wrap = document.getElementById('coin-bell-wrap');
    if (!wrap) return;

    const btn = document.getElementById('coin-bell-btn');
    const badge = document.getElementById('coin-bell-badge');
    const dropdown = document.getElementById('coin-bell-dropdown');
    const list = document.getElementById('coin-bell-list');
    const toast = document.getElementById('coin-toast');
    const fetchUrl = wrap.dataset.fetchUrl;
    const readUrl = wrap.dataset.readUrl;
    const liveRequestLists = [...document.querySelectorAll('[data-live-request-list]')];
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let lastNotifiedId = Number(sessionStorage.getItem('last_coin_notified_id') || 0);
    let lastPendingCounts = null;
    let toastTimer = null;

    function escapeText(value) {
        const span = document.createElement('span');
        span.textContent = value;
        return span.innerHTML;
    }

    function showToast(text, isPlus) {
        if (!toast) return;
        toast.textContent = text;
        toast.className = 'coin-toast ' + (isPlus ? 'plus' : 'minus');
        toast.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => {
            toast.hidden = true;
        }, 5000);
    }

    function updatePendingRequestCounts(data) {
        if (typeof data.pending_deposit_count !== 'number' || typeof data.pending_withdrawal_count !== 'number') {
            return;
        }

        document.querySelectorAll('[data-admin-request-count="deposit"]').forEach(count => {
            count.textContent = String(data.pending_deposit_count);
        });
        document.querySelectorAll('[data-admin-request-count="withdrawal"]').forEach(count => {
            count.textContent = String(data.pending_withdrawal_count);
        });

        if (lastPendingCounts) {
            const newRequests = [];
            if (data.pending_deposit_count > lastPendingCounts.deposits) newRequests.push('nạp');
            if (data.pending_withdrawal_count > lastPendingCounts.withdrawals) newRequests.push('rút');
            if (newRequests.length > 0) {
                showToast('Có yêu cầu ' + newRequests.join(' và ') + ' xu mới', true);
            }
        }
        lastPendingCounts = {
            deposits: data.pending_deposit_count,
            withdrawals: data.pending_withdrawal_count,
        };
    }

    async function loadCoinNotifications() {
        try {
            const res = await fetch(fetchUrl, {
                headers: {'Accept': 'application/json', 'Cache-Control': 'no-cache'},
            });
            if (!res.ok) return;
            const data = await res.json();

            const coinsEl = document.getElementById('user-coins');
            if (coinsEl && typeof data.coins === 'number') {
                coinsEl.textContent = '🪙 ' + Number(data.coins).toLocaleString() + (coinsEl.dataset.suffix || '');
            }

            const unread = Number(data.unread_count || 0);
            badge.hidden = unread === 0;
            badge.textContent = unread > 9 ? '9+' : String(unread);
            updatePendingRequestCounts(data);

            if (!Array.isArray(data.items) || data.items.length === 0) {
                list.innerHTML = '<p class="muted" style="margin:0;font-size:12px;">Chưa có thông báo nạp / rút xu nào.</p>';
                return;
            }

            const newest = data.items[0];
            if (newest && newest.unread && Number(newest.id) > lastNotifiedId) {
                lastNotifiedId = Number(newest.id);
                sessionStorage.setItem('last_coin_notified_id', String(lastNotifiedId));
                showToast(newest.title, newest.amount > 0);
            }

            list.innerHTML = data.items.map(item => {
                const cls = item.amount > 0 ? 'plus' : 'minus';
                const unreadDot = item.unread ? '<span class="bell-unread-dot"></span>' : '';
                return '<div class="bell-item">' +
                    '<div class="bell-item-top">' +
                        '<strong class="' + cls + '">' + escapeText(item.title) + '</strong>' +
                        unreadDot +
                        '<small>' + escapeText(item.time) + '</small>' +
                    '</div>' +
                    '<div class="bell-item-desc">' + escapeText(item.reason) + ' · Số dư: ' + Number(item.balance_after).toLocaleString() + ' xu</div>' +
                '</div>';
            }).join('');
        } catch (err) {
            console.error(err);
        }
    }

    async function refreshLiveRequestList(container) {
        if (document.hidden) return;

        try {
            const response = await fetch(container.dataset.liveUrl, {
                headers: {'Accept': 'application/json', 'Cache-Control': 'no-cache'},
            });
            if (!response.ok) throw new Error('Could not refresh the admin coin request list.');

            const data = await response.json();
            if (typeof data.html !== 'string' || typeof data.version !== 'string') {
                throw new Error('The admin coin request refresh response is invalid.');
            }
            if (data.version === container.dataset.version) return;

            const focusedElement = document.activeElement;
            if (container.contains(focusedElement) && focusedElement.matches('input, textarea, select')) return;

            container.innerHTML = data.html;
            container.dataset.version = data.version;
        } catch (err) {
            console.error(err);
        }
    }

    btn.addEventListener('click', async event => {
        event.stopPropagation();
        const opening = dropdown.hidden;
        dropdown.hidden = !opening;

        if (opening && !badge.hidden) {
            try {
                await fetch(readUrl, {
                    method: 'POST',
                    headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'},
                });
                badge.hidden = true;
                badge.textContent = '0';
                list.querySelectorAll('.bell-unread-dot').forEach(dot => dot.remove());
            } catch (err) {
                console.error(err);
            }
        }
    });

    document.addEventListener('click', event => {
        if (!wrap.contains(event.target)) {
            dropdown.hidden = true;
        }
    });

    loadCoinNotifications();
    setInterval(loadCoinNotifications, 3000);
    liveRequestLists.forEach(container => {
        refreshLiveRequestList(container);
        setInterval(() => refreshLiveRequestList(container), 3000);
    });
})();
</script>
@endpush
