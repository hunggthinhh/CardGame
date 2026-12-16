@extends('layouts.app')

@section('title', 'Quản trị | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('lobby') }}">♠ CARD<span class="gold">GAME</span> / ADMIN</a>
    <form method="post" action="{{ route('logout') }}" class="inline-form">
        @csrf
        <button type="submit" class="link-btn">Đăng xuất</button>
    </form>
</header>

<main class="lobby-wrap">
    <p class="eyebrow">ADMIN CONTROL PANEL</p>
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

    <section class="admin-panel">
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
                <input type="number" name="initial_coins" value="{{ old('initial_coins', 100000) }}" min="0" required>
            </label>
            <button class="btn btn-primary" type="submit">Cấp tài khoản</button>
        </form>
    </section>

    <section class="admin-panel">
        <h2>Danh sách người chơi</h2>
        @if ($users->isEmpty())
            <p class="muted">Chưa có tài khoản người chơi nào.</p>
        @else
            <div class="table-wrap">
                <table class="admin-table">
                    <thead>
                    <tr>
                        <th>Tài khoản</th>
                        <th>Tên hiển thị</th>
                        <th>Xu</th>
                        <th>Trạng thái</th>
                        <th>Điều chỉnh xu</th>
                        <th>Hành động</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($users as $row)
                        <tr>
                            <td>{{ $row->username }}</td>
                            <td>{{ $row->display_name }}</td>
                            <td>{{ number_format($row->coins) }}</td>
                            <td>
                                <span class="status {{ $row->isActive() ? 'active' : 'locked' }}">
                                    {{ $row->isActive() ? 'Hoạt động' : 'Đã khóa' }}
                                </span>
                            </td>
                            <td>
                                <form method="post" action="{{ route('admin.users.coins', $row) }}" class="inline-form coin-adjust-form">
                                    @csrf
                                    <input type="number" name="amount" placeholder="+/- xu" required class="coin-input">
                                    <button class="table-btn" type="submit">Cập nhật</button>
                                </form>
                            </td>
                            <td>
                                <form method="post" action="{{ route('admin.users.status', $row) }}" class="inline-form">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $row->isActive() ? 'locked' : 'active' }}">
                                    <button class="table-btn {{ $row->isActive() ? 'danger' : '' }}" type="submit">
                                        {{ $row->isActive() ? 'Khóa' : 'Mở khóa' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="admin-panel">
        <h2>Tạo phòng Tiến lên miền Nam</h2>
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
                </select>
            </label>
            <label>Xu tối thiểu
                <input type="number" name="min_coins" value="{{ old('min_coins', 0) }}" min="0" required>
            </label>
            <button class="btn btn-primary" type="submit">Tạo mã phòng</button>
        </form>
    </section>

    <section class="admin-panel">
        <h2>Phòng Tiến lên đang quản lý</h2>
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
                        <th>Trạng thái</th>
                        <th>Hành động</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($rooms as $room)
                        <tr>
                            <td><strong class="room-code">{{ $room->room_code }}</strong></td>
                            <td>{{ $room->room_name }}</td>
                            <td>{{ $room->room_players_count }} / {{ $room->max_players }}</td>
                            <td>
                                {{ $room->status === 'waiting' ? 'Đang chờ' : ($room->status === 'playing' ? 'Đang chơi' : 'Đã đóng') }}
                            </td>
                            <td>
                                @if ($room->status !== 'finished')
                                    <form method="post" action="{{ route('admin.rooms.close', $room) }}" class="inline-form">
                                        @csrf
                                        <button class="table-btn danger" type="submit">Đóng phòng</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="admin-panel">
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
</main>
@endsection
