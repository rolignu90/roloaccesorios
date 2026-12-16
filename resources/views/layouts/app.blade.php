<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Inventario') — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('brand/rolo-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@500;600;700&family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.default.min.css">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
    @include('partials.searchable-selects')
    <link rel="stylesheet" href="{{ asset('css/crm.css') }}?v={{ @filemtime(public_path('css/crm.css')) }}">
    @stack('head')
    <script>
        // Shared money formatter for page scripts: crmMoney(1234.5) → "$1,234.50", crmMoney(-12) → "-$12.00".
        window.crmMoney = (value) => {
            const n = Number(value) || 0;
            return (n < 0 ? '-' : '') + '$' + Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        };
    </script>
    <script>
        // Barcode scanners send US key codes; with a Spanish (Latin America) layout on Windows the "-" key arrives as "'".
        (() => {
            let last = 0;
            window.addEventListener('keydown', (e) => {
                const now = performance.now();
                const gap = now - last;
                last = now;
                if (e.key !== "'" || gap > 30 || e.ctrlKey || e.metaKey || e.altKey) return;
                const el = e.target;
                if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement)) return;
                try {
                    el.setRangeText('-', el.selectionStart, el.selectionEnd, 'end');
                } catch (_) {
                    return;
                }
                e.preventDefault();
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }, true);
        })();
    </script>
</head>
<body>
<a class="skip-link" href="#main">Saltar al contenido</a>
<button class="nav-backdrop" type="button" data-nav-backdrop aria-label="Cerrar menú"></button>
<div class="mobile-bar">
    <button class="menu-toggle" type="button" data-nav-open aria-label="Abrir menú" aria-expanded="false">
        <span></span>
        <span></span>
        <span></span>
    </button>
    <a class="mobile-bar-brand" href="{{ \App\Support\Navigation::homeUrl(auth()->user()) }}">
        <img src="{{ asset('brand/rolo-logo.png') }}" alt="ROLO Accesorios" width="36" height="36">
        <span>ROLO Accesorios</span>
    </a>
</div>
<div class="shell">
    <aside class="sidebar" data-sidebar>
        <button class="sidebar-close" type="button" data-nav-close aria-label="Cerrar menú">&times;</button>
        <a class="brand-block" href="{{ \App\Support\Navigation::homeUrl(auth()->user()) }}">
            <img class="brand-logo" src="{{ asset('brand/rolo-logo.png') }}" alt="" width="44" height="44">
            <span class="brand-text">
                <span class="brand-name">ROLO</span>
                <span class="brand-tag">CRM · Inventario</span>
            </span>
        </a>
        <nav class="nav" aria-label="Menú principal">
            @foreach (\App\Support\Navigation::sectionsFor(auth()->user()) as $navSection)
                @if ($navSection['label'] !== '')
                    <div class="nav-label">{{ $navSection['label'] }}</div>
                @endif
                @foreach ($navSection['items'] as $navItem)
                    @php $navActive = \App\Support\Navigation::itemIsActive(request(), $navItem); @endphp
                    <a href="{{ route($navItem['tabs'][0]['route']) }}" class="{{ $navActive ? 'active' : '' }}" @if ($navActive) aria-current="page" @endif>{{ $navItem['label'] }}</a>
                @endforeach
            @endforeach
        </nav>
        <div class="sidebar-footer">
            @auth
                <a href="{{ route('account.edit') }}" class="sidebar-user {{ request()->routeIs('account.*') ? 'active' : '' }}">
                    <strong>{{ auth()->user()->name }}</strong>
                    <span>{{ auth()->user()->role?->name ?? 'Sin rol' }} · Mi cuenta</span>
                </a>
            @endauth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Cerrar sesión</button>
            </form>
        </div>
    </aside>
    <main class="main" id="main" tabindex="-1">
        <div class="main-inner">
        @php $sectionTabs = \App\Support\Navigation::activeTabs(request()); @endphp
        @if ($sectionTabs)
            <nav class="section-tabs" aria-label="Secciones">
                @foreach ($sectionTabs as $tab)
                    <a href="{{ route($tab['route']) }}" class="{{ $tab['is_active'] ? 'active' : '' }}">{{ $tab['label'] }}</a>
                @endforeach
            </nav>
        @endif

        @if (session('success'))
            <div class="flash" role="status">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="errors" role="alert">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="errors" role="alert">
                <strong>Revisa el formulario:</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
        </div>
    </main>
</div>
<script>
(() => {
    const openBtn = document.querySelector('[data-nav-open]');
    const closeBtn = document.querySelector('[data-nav-close]');
    const backdrop = document.querySelector('[data-nav-backdrop]');
    const setOpen = (open) => {
        document.body.classList.toggle('nav-open', open);
        if (backdrop) backdrop.dataset.open = open ? '1' : '0';
        if (openBtn) openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    openBtn?.addEventListener('click', () => setOpen(true));
    closeBtn?.addEventListener('click', () => setOpen(false));
    backdrop?.addEventListener('click', () => setOpen(false));
    document.querySelectorAll('[data-sidebar] .nav a').forEach((link) => {
        link.addEventListener('click', () => setOpen(false));
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') setOpen(false);
    });
})();
document.addEventListener('click', (e) => {
    document.querySelectorAll('details.action-menu[open]').forEach((menu) => {
        if (!menu.contains(e.target)) menu.removeAttribute('open');
    });
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') document.querySelectorAll('details.action-menu[open]').forEach((menu) => menu.removeAttribute('open'));
});
</script>
@stack('scripts')
</body>
</html>
