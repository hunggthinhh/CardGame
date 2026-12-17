<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CardGame')</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
</head>
<body class="@yield('body_class', 'lobby-page')">
@yield('content')
<button type="button" id="scroll-top-btn" class="scroll-top-btn" aria-label="Lên đầu trang" title="Lên đầu trang" hidden>↑</button>
@stack('scripts')
<script>
const scrollTopBtn = document.getElementById('scroll-top-btn');
if (scrollTopBtn) {
    window.addEventListener('scroll', () => {
        scrollTopBtn.hidden = window.scrollY <= 200;
    }, {passive: true});
    scrollTopBtn.addEventListener('click', () => {
        window.scrollTo({top: 0, behavior: 'smooth'});
    });
}
</script>
</body>
</html>
