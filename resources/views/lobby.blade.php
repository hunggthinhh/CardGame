@extends('layouts.app')

@section('title', 'Sảnh game | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('lobby') }}"><span>♠</span> CARD<span class="gold">GAME</span></a>
    <div class="user-menu">
        <span>{{ $user->display_name }}</span>
        <b>🪙 {{ number_format($user->coins) }}</b>
        @if ($user->isAdmin())
            <a href="{{ route('admin.dashboard') }}">Quản trị</a>
        @endif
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
                <h2>Tiến lên miền Nam</h2>
                <p>Game bài 52 lá · 2–4 người</p>
                <a class="btn btn-primary" href="{{ route('tien_len.index') }}">Vào game</a>
            </div>
        </article>
        <article class="game-card totom">
            <div class="game-icon">🎴</div>
            <div>
                <span class="game-tag">TRUYỀN THỐNG</span>
                <h2>Tổ Tôm</h2>
                <p>Game bài dân gian · Đang chuẩn bị</p>
                <button class="btn btn-disabled" disabled>Sắp ra mắt</button>
            </div>
        </article>
    </section>

    <section class="room-entry">
        <h2>Vào phòng Tiến lên bằng mã</h2>
        <form method="get" action="{{ route('tien_len.index') }}" class="room-entry-form">
            <input name="code" maxlength="6" pattern="[A-Za-z0-9]{6}" placeholder="Nhập mã 6 ký tự" required>
            <button class="btn btn-primary" type="submit">Vào phòng</button>
        </form>

        @if ($activeRooms->isNotEmpty())
            <div class="active-room-list">
                <h3>Phòng đang mở</h3>
                @foreach ($activeRooms as $room)
                    <a class="active-room" href="{{ route('tien_len.index', ['code' => $room->room_code]) }}">
                        <span>
                            <strong>{{ $room->room_name }}</strong>
                            <small>Mã {{ $room->room_code }}</small>
                        </span>
                        <b>{{ $room->room_players_count }}/{{ $room->max_players }} người</b>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    <section class="notice">
        <strong>Nền tảng Laravel</strong>
        <p>Người chơi vào bàn bằng mã phòng do Admin cung cấp. Hỗ trợ chơi Tiến lên miền Nam đồng bộ giữa các người chơi và lưu lịch sử ván đấu.</p>
    </section>
</main>
@endsection
