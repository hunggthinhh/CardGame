@extends('layouts.app')

@section('title', 'Đăng nhập | CardGame')
@section('body_class', 'auth-page')

@section('content')
<main class="auth-card">
    <div class="brand-mark">♠</div>
    <p class="eyebrow">SẢNH GAME GIẢI TRÍ</p>
    <h1>Chào mừng trở lại</h1>
    <p class="muted">Đăng nhập để vào sảnh chơi.</p>

    @if ($errors->any())
        <div class="alert">{{ $errors->first() }}</div>
    @endif

    <form method="post" action="{{ route('login.attempt') }}" class="form">
        @csrf
        <label>Tên đăng nhập
            <input name="username" value="{{ old('username') }}" required autocomplete="username">
        </label>
        <label>Mật khẩu
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="btn btn-primary" type="submit">Đăng nhập</button>
    </form>

    <p class="form-foot">Tài khoản được cấp riêng bởi quản trị viên.</p>
</main>
@endsection
