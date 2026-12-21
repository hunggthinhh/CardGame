@extends('layouts.app')

@section('title', 'Yêu cầu rút xu | CardGame')

@section('content')
<header class="topbar">
    <a class="brand" href="{{ route('admin.home') }}" aria-label="Trang quản trị"><span>♠</span> ADMIN</a>
    <div class="user-menu">
        <a class="table-btn" href="{{ route('admin.dashboard') }}">Quản lý</a>
        <a class="table-btn" href="{{ route('admin.home') }}">Tổng quan</a>
        <a class="table-btn" href="{{ route('admin.deposit-requests') }}">Yêu cầu nạp</a>
        @include('partials.coin-bell')
        <form method="post" action="{{ route('logout') }}" class="inline-form">
            @csrf
            <button type="submit" class="link-btn">Đăng xuất</button>
        </form>
    </div>
</header>

<main class="lobby-wrap">
    <p class="eyebrow">QUẢN LÝ GIAO DỊCH</p>
    <h1>Yêu cầu rút xu</h1>

    @if (session('success'))
        <div class="success">{{ session('success') }}</div>
    @endif
    @if (session('warning'))
        <div class="alert">{{ session('warning') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert">{{ $errors->first() }}</div>
    @endif

    <div
        id="live-withdrawal-request-list"
        data-live-request-list
        data-live-url="{{ request()->fullUrl() }}"
        data-version="{{ $listVersion }}"
    >{!! $listHtml !!}</div>
</main>
@endsection
