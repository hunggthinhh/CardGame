@extends('layouts.app')

@section('title', 'Lịch sử nạp / rút xu | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('admin.dashboard') }}">♠ CARD<span class="gold">GAME</span> / ADMIN</a>
    <div class="user-menu">
        <a class="table-btn" href="{{ route('admin.dashboard') }}">Quay lại quản trị</a>
        <form method="post" action="{{ route('logout') }}" class="inline-form">
            @csrf
            <button type="submit" class="link-btn">Đăng xuất</button>
        </form>
    </div>
</header>

<main class="lobby-wrap">
    <section class="admin-panel">
        <p class="eyebrow">LỊCH SỬ GIAO DỊCH</p>
        <h1>{{ $target->display_name }}</h1>
        <p class="muted">
            Tài khoản: {{ $target->username }} · Số dư hiện tại: {{ number_format($target->coins) }} xu
        </p>

        @if ($transactions->isEmpty())
            <p class="muted">Người chơi chưa có lịch sử nạp hoặc rút xu.</p>
        @else
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Thời gian</th>
                        <th>Loại</th>
                        <th>Số xu</th>
                        <th>Số dư sau giao dịch</th>
                        <th>Lý do</th>
                        <th>Người thực hiện</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($transactions as $transaction)
                        <tr>
                            <td>{{ $transaction->created_at?->format('d/m/Y H:i:s') ?? '—' }}</td>
                            <td>
                                <span class="status {{ $transaction->amount > 0 ? 'active' : 'locked' }}">
                                    {{ $transaction->amount > 0 ? 'Nạp' : 'Rút' }}
                                </span>
                            </td>
                            <td>{{ $transaction->amount > 0 ? '+' : '' }}{{ number_format($transaction->amount) }}</td>
                            <td>{{ number_format($transaction->balance_after) }}</td>
                            <td>{{ $transaction->reason }}</td>
                            <td>{{ $transaction->admin?->display_name ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <nav aria-label="Phân trang lịch sử giao dịch" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px;">
                <span class="muted">
                    Hiển thị {{ $transactions->firstItem() }}–{{ $transactions->lastItem() }}
                    / {{ number_format($transactions->total()) }} giao dịch
                </span>
                <div style="display: flex; gap: 8px;">
                    @if ($transactions->previousPageUrl())
                        <a class="table-btn" href="{{ $transactions->previousPageUrl() }}">Trang trước</a>
                    @endif
                    @if ($transactions->nextPageUrl())
                        <a class="table-btn" href="{{ $transactions->nextPageUrl() }}">Trang sau</a>
                    @endif
                </div>
            </nav>
        @endif
    </section>
</main>
@endsection
