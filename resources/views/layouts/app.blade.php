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
function formatCommaNumberInput(input) {
    const digits = input.value.replace(/\D/g, '');
    input.value = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

function normalizeCommaNumberInput(input) {
    const cursor = input.selectionStart ?? input.value.length;
    const digitsBeforeCursor = input.value.slice(0, cursor).replace(/\D/g, '').length;
    const digits = input.value.replace(/\D/g, '');
    input.value = digits;
    const nextCursor = Math.min(digitsBeforeCursor, digits.length);
    input.setSelectionRange(nextCursor, nextCursor);
}

function initializeCommaNumberInput(input) {
    formatCommaNumberInput(input);
    input.addEventListener('focus', () => normalizeCommaNumberInput(input));
    input.addEventListener('input', () => normalizeCommaNumberInput(input));
    input.addEventListener('blur', () => formatCommaNumberInput(input));
}

document.querySelectorAll('[data-comma-number]').forEach(initializeCommaNumberInput);

document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', () => {
        if (form.classList.contains('js-ajax-coins')) {
            return;
        }
        form.querySelectorAll('[data-comma-number]').forEach(input => {
            input.value = input.value.replaceAll(',', '');
        });
    });
});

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
