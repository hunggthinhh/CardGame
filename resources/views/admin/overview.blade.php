@extends('layouts.app')

@section('title', 'Tổng quan quản trị | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('admin.home') }}" aria-label="Trang quản trị"><span>♠</span> ADMIN</a>
    <div class="user-menu">
        <a class="table-btn" href="{{ route('admin.dashboard') }}">Quản lý</a>
        @include('partials.coin-bell')
        <form method="post" action="{{ route('logout') }}" class="inline-form">
            @csrf
            <button type="submit" class="link-btn">Đăng xuất</button>
        </form>
    </div>
</header>

<main class="lobby-wrap">
    @include('admin.overview-content')
</main>
@endsection
