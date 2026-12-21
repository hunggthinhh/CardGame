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
    const cursor = input.selectionStart ?? input.value.length;
    const digitsBeforeCursor = input.value.slice(0, cursor).replace(/\D/g, '').length;
    const digits = input.value.replace(/\D/g, '');
    const formatted = digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    input.value = formatted;

    let nextCursor = 0;
    let digitsAtCursor = 0;
    while (nextCursor < formatted.length && digitsAtCursor < digitsBeforeCursor) {
        if (formatted[nextCursor] !== ',') {
            digitsAtCursor++;
        }
        nextCursor++;
    }
    if (formatted[nextCursor] === ',') {
        nextCursor++;
    }
    input.setSelectionRange(nextCursor, nextCursor);
}

document.querySelectorAll('[data-comma-number]').forEach(input => {
    input.value = input.value.replace(/\D/g, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    input.addEventListener('input', () => formatCommaNumberInput(input));
});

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
