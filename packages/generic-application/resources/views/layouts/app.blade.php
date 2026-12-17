<!DOCTYPE html>
<html lang="id">
@php
    $siteName       = \App\Support\CatalogueProfile::name();
    $defaultTitle   = \App\Support\CatalogueProfile::name() . ' — Property Agent spesialis di Gianyar, Bali';
    $defaultDesc    = \App\Support\CatalogueProfile::name() . ' adalah property agent spesialis kawasan Gianyar dan sekitarnya. Villa, rumah, dan tanah investasi terverifikasi di lokasi paling dicari di Bali.';
    $pageTitle      = trim($__env->yieldContent('title', $defaultTitle));
    $pageDesc       = trim($__env->yieldContent('description', $defaultDesc));
    $pageCanonical  = trim($__env->yieldContent('canonical', url()->current()));
    $pageOgImage    = trim($__env->yieldContent('og_image', asset(\App\Support\CatalogueProfile::FALLBACK_ASSET)));
    $pageOgType     = trim($__env->yieldContent('og_type', 'website'));
    $pageRobots     = trim($__env->yieldContent('robots', 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1'));
    $homeUrl        = url('/');
@endphp
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f172a">
    <title>{{ $pageTitle }}</title>

    <meta name="description" content="{{ $pageDesc }}">
    <meta name="robots" content="{{ $pageRobots }}">
    <meta name="author" content="{{ $siteName }}">
    <link rel="canonical" href="{{ $pageCanonical }}">
    <link rel="alternate" hreflang="id" href="{{ $pageCanonical }}">
    <link rel="alternate" hreflang="x-default" href="{{ $pageCanonical }}">

    {{-- Open Graph --}}
    <meta property="og:type" content="{{ $pageOgType }}">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDesc }}">
    <meta property="og:url" content="{{ $pageCanonical }}">
    <meta property="og:image" content="{{ $pageOgImage }}">
    <meta property="og:image:alt" content="{{ $pageTitle }}">
    <meta property="og:locale" content="id_ID">

    {{-- Twitter Card --}}
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDesc }}">
    <meta name="twitter:image" content="{{ $pageOgImage }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset(\App\Support\CatalogueProfile::FALLBACK_ASSET) }}">
    <link rel="sitemap" type="application/xml" title="Sitemap" href="{{ url('/sitemap.xml') }}">

    @php($mediaOrigin = parse_url(media_url('property/photos/__origin__.jpg')))
    @if(isset($mediaOrigin['scheme'], $mediaOrigin['host']))
        <link rel="preconnect" href="{{ $mediaOrigin['scheme'] }}://{{ $mediaOrigin['host'] }}{{ isset($mediaOrigin['port']) ? ':' . $mediaOrigin['port'] : '' }}" crossorigin>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    @if (config('catalogue-profile.external_assets') === true)
        <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,400;9..144,500;9..144,600&display=swap" rel="stylesheet">

        <link rel="preload"
              as="style"
              href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css"
              onload="this.onload=null;this.rel='stylesheet'">
        <noscript>
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
        </noscript>
    @endif

    {{-- Site-wide Organization + WebSite JSON-LD --}}
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'RealEstateAgent',
                '@id' => $homeUrl . '#organization',
                'name' => $siteName,
                'url' => $homeUrl,
                'logo' => asset(\App\Support\CatalogueProfile::FALLBACK_ASSET),
                'image' => asset(\App\Support\CatalogueProfile::FALLBACK_ASSET),
                'telephone' => \App\Support\CatalogueProfile::telephone(),
                'areaServed' => [
                    ['@type' => 'AdministrativeArea', 'name' => 'Gianyar, Bali'],
                    ['@type' => 'AdministrativeArea', 'name' => 'Bali'],
                ],
                'sameAs' => array_values(array_filter([
                    \App\Support\CatalogueProfile::social('tiktok'),
                    \App\Support\CatalogueProfile::social('instagram'),
                ])),
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressRegion' => 'Bali',
                    'addressCountry' => 'ID',
                ],
            ],
            [
                '@type' => 'WebSite',
                '@id' => $homeUrl . '#website',
                'url' => $homeUrl,
                'name' => $siteName,
                'description' => $defaultDesc,
                'publisher' => ['@id' => $homeUrl . '#organization'],
                'inLanguage' => 'id-ID',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => $homeUrl . '/properties?search={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>

    <style>
        /* ---- Shared design tokens ---- */
        .font-display { font-family: 'Fraunces', Georgia, 'Times New Roman', serif; font-optical-sizing: auto; letter-spacing: -0.01em; }
        .text-gold { color: #c9a36a; }
        .bg-gold { background-color: #c9a36a; }
        .border-gold { border-color: #c9a36a; }
        .ring-gold { --tw-ring-color: #c9a36a; }
        .hover\:text-gold:hover { color: #c9a36a; }
        .hover\:bg-gold:hover { background-color: #c9a36a; }
        .hover\:border-gold:hover { border-color: #c9a36a; }
        .bg-cream { background-color: #faf6ef; }
        .divider-gold { width: 56px; height: 2px; background: #c9a36a; }
        .card-shadow { box-shadow: 0 1px 2px rgba(15,23,42,.04), 0 8px 24px -12px rgba(15,23,42,.10); }
        .card-shadow-hover:hover { box-shadow: 0 2px 4px rgba(15,23,42,.05), 0 16px 40px -16px rgba(15,23,42,.18); }

        /* ---- Floating header behaviour ---- */
        .site-header {
            position: fixed;
            top: 0; left: 0; right: 0;
            z-index: 50;
            transition: background-color .25s ease, color .25s ease, border-color .25s ease, box-shadow .25s ease;
        }
        .site-header.is-transparent { background: transparent; color: #fff; border-bottom: 1px solid rgba(255,255,255,.08); }
        .site-header.is-solid       { background: rgba(15, 23, 42, .92); -webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px); color: #fff; border-bottom: 1px solid rgba(255,255,255,.08); box-shadow: 0 1px 2px rgba(15,23,42,.20); }

        .site-nav-link { position: relative; }
        .site-nav-link::after { content:''; position:absolute; left:0; right:0; bottom:-6px; height:1px; background:#c9a36a; transform:scaleX(0); transform-origin:center; transition: transform .25s ease; }
        .site-nav-link:hover::after, .site-nav-link.is-active::after { transform:scaleX(1); }

        /* Mobile menu */
        .mobile-menu { transform: translateY(-12px); opacity: 0; visibility: hidden; transition: transform .25s ease, opacity .25s ease, visibility .25s ease; }
        .mobile-menu.is-open { transform: translateY(0); opacity: 1; visibility: visible; }

        /* ---- Custom select ---- */
        .cs-wrap { position: relative; }
        .cs-wrap.is-open { z-index: 40; }
        .cs-wrap > select { position: absolute; opacity: 0; pointer-events: none; width: 1px; height: 1px; }
        .cs-button {
            display: flex; align-items: center; justify-content: space-between; gap: .75rem;
            width: 100%; padding: .5rem 0;
            background: transparent; color: inherit;
            font-size: .875rem; font-weight: 500; line-height: 1.25rem;
            text-align: left; cursor: pointer;
            border: 0; border-bottom: 1px solid transparent;
            transition: border-color .15s ease;
        }
        .cs-button:focus { outline: none; }
        .cs-wrap.is-bordered .cs-button { border-bottom-color: rgb(226 232 240); }
        .cs-wrap.is-bordered .cs-button:hover, .cs-wrap.is-open .cs-button { border-bottom-color: rgb(15 23 42); }
        .cs-button-label { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .cs-button-label.is-placeholder { color: rgb(100 116 139); font-weight: 400; }
        .cs-button .cs-chev { width: 14px; height: 14px; flex-shrink: 0; transition: transform .2s ease; opacity: .6; }
        .cs-wrap.is-open .cs-chev { transform: rotate(180deg); }

        .cs-panel {
            position: fixed;
            background: #fff; color: rgb(15 23 42);
            border: 1px solid rgb(226 232 240);
            box-shadow: 0 12px 32px -16px rgba(15, 23, 42, .25);
            max-height: 280px; overflow-y: auto; overflow-x: hidden;
            z-index: 100;
            opacity: 0; transform: translateY(-4px); pointer-events: none;
            transition: opacity .15s ease, transform .15s ease;
        }
        .cs-panel.is-open { opacity: 1; transform: translateY(0); pointer-events: auto; }
        .cs-search { position: sticky; top: 0; padding: .625rem .75rem; background: #fff; border-bottom: 1px solid rgb(241 245 249); }
        .cs-search input { width: 100%; padding: .5rem .625rem; border: 1px solid rgb(226 232 240); font-size: .8125rem; outline: none; }
        .cs-search input:focus { border-color: rgb(15 23 42); }
        .cs-options { padding: .25rem 0; }
        .cs-option {
            display: flex; align-items: center; justify-content: space-between; gap: .5rem;
            padding: .625rem 1rem; font-size: .875rem; cursor: pointer;
            transition: background-color .12s ease, color .12s ease;
        }
        .cs-option:hover, .cs-option.is-active { background: #faf6ef; color: #c9a36a; }
        .cs-option.is-selected { color: rgb(15 23 42); font-weight: 600; }
        .cs-option.is-selected::after { content: '✓'; color: #c9a36a; font-weight: 700; }
        .cs-option-empty { padding: 1rem; text-align: center; font-size: .8125rem; color: rgb(100 116 139); }

        body { padding-top: 0; }
    </style>

    @stack('styles')
</head>
<body class="bg-white text-slate-900 antialiased">

    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[100] focus:px-4 focus:py-2 focus:bg-gold focus:text-slate-900 focus:text-sm focus:font-semibold">Skip to content</a>

    {{-- =========================== HEADER =========================== --}}
    <header id="siteHeader" class="site-header is-transparent" role="banner">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12">
            <div class="flex items-center justify-between h-16 sm:h-20">
                <a href="{{ route('home') }}" class="flex items-center gap-2 group" aria-label="{{ \App\Support\CatalogueProfile::name() }} — Beranda">
                    <span class="font-display text-lg sm:text-xl tracking-tight">
                        {{ \App\Support\CatalogueProfile::name() }}
                    </span>
                </a>

                {{-- No Lelang entry here, in the mobile menu, or in the footer:
                     the lelang surface is unlisted and reached only by the exact
                     link the Buffer reels and Marketplace posts carry. Its pages
                     stay indexable — sitemap and robots.txt are untouched — so
                     this is about what the site advertises, not what Google
                     sees. Guarded by LelangNavigationTest. --}}
                <nav class="hidden md:flex items-center gap-10 text-[13px] font-medium tracking-[0.12em] uppercase" aria-label="Navigasi utama">
                    <a href="{{ route('home') }}" class="site-nav-link {{ request()->routeIs('home') ? 'is-active' : '' }}">Beranda</a>
                    <a href="{{ route('properties.index') }}" class="site-nav-link {{ request()->routeIs('properties.*') ? 'is-active' : '' }}">Properti</a>
                    <a href="{{ route('home') }}#contact" class="site-nav-link">Kontak</a>
                </nav>

                <div class="hidden md:flex items-center">
                    @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-2 px-5 py-2.5 bg-gold text-slate-900 text-xs font-semibold tracking-[0.15em] uppercase hover:bg-white transition-colors">
                        <i class="fab fa-whatsapp text-base"></i> Hubungi
                    </a>
@endif
                </div>

                <button id="mobileMenuToggle" type="button" aria-label="Buka menu" aria-controls="mobileMenu" aria-expanded="false"
                        class="md:hidden inline-flex items-center justify-center w-10 h-10">
                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6">
                        <path d="M4 7h16M4 12h16M4 17h16" stroke-linecap="round"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Mobile menu --}}
        <div id="mobileMenu" class="mobile-menu md:hidden absolute inset-x-0 top-full bg-slate-900/96 backdrop-blur border-t border-white/10">
            <div class="max-w-7xl mx-auto px-5 sm:px-8 py-6 flex flex-col gap-1 text-white">
                <a href="{{ route('home') }}" class="py-3 px-2 text-sm tracking-[0.15em] uppercase border-b border-white/5 {{ request()->routeIs('home') ? 'text-gold' : '' }}">Beranda</a>
                <a href="{{ route('properties.index') }}" class="py-3 px-2 text-sm tracking-[0.15em] uppercase border-b border-white/5 {{ request()->routeIs('properties.*') ? 'text-gold' : '' }}">Properti</a>
                <a href="{{ route('home') }}#contact" class="py-3 px-2 text-sm tracking-[0.15em] uppercase border-b border-white/5">Kontak</a>
                @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                   class="mt-4 inline-flex items-center justify-center gap-2 px-5 py-3.5 bg-gold text-slate-900 text-xs font-semibold tracking-[0.15em] uppercase hover:bg-white transition-colors">
                    <i class="fab fa-whatsapp text-base"></i> Hubungi via WhatsApp
                </a>
@endif
            </div>
        </div>
    </header>

    {{-- Page Content --}}
    <main id="main-content" role="main">
        @yield('content')
    </main>

    {{-- =========================== FOOTER =========================== --}}
    <footer class="bg-slate-900 text-slate-300" role="contentinfo">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 pt-16 pb-10">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-10 lg:gap-12">
                <div class="md:col-span-5">
                    <p class="font-display text-2xl text-white">
                        {{ \App\Support\CatalogueProfile::name() }}
                    </p>
                    <div class="divider-gold mt-5"></div>
                    <p class="mt-5 text-sm leading-relaxed max-w-md">
                        Property agent spesialis kawasan Gianyar dan sekitarnya — fokus pada villa, rumah, dan tanah investasi yang sudah terverifikasi.
                    </p>
                </div>

                <div class="md:col-span-3">
                    <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Tautan</p>
                    <ul class="mt-5 space-y-3 text-sm">
                        <li><a href="{{ route('home') }}" class="hover:text-white transition-colors">Beranda</a></li>
                        <li><a href="{{ route('properties.index') }}" class="hover:text-white transition-colors">Properti</a></li>
                        <li><a href="{{ route('home') }}#contact" class="hover:text-white transition-colors">Kontak</a></li>
                    </ul>
                </div>

                <div id="contact" class="md:col-span-4">
                    <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Hubungi</p>
                    <ul class="mt-5 space-y-3 text-sm">
                        <li>
                            @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 hover:text-white transition-colors">
                                <i class="fab fa-whatsapp text-gold"></i> WhatsApp
                            </a>
@endif
                        </li>
                        <li class="flex items-center gap-4 pt-2">
                            @if ($catalogueSocial = \App\Support\CatalogueProfile::social('tiktok'))
<a href="{{ $catalogueSocial }}" target="_blank" rel="noopener" aria-label="TikTok"
                               class="w-9 h-9 inline-flex items-center justify-center border border-white/20 hover:border-gold hover:text-gold transition-colors">
                                <i class="fab fa-tiktok"></i>
                            </a>
@endif
                            @if ($catalogueSocial = \App\Support\CatalogueProfile::social('instagram'))
<a href="{{ $catalogueSocial }}" target="_blank" rel="noopener" aria-label="Instagram"
                               class="w-9 h-9 inline-flex items-center justify-center border border-white/20 hover:border-gold hover:text-gold transition-colors">
                                <i class="fab fa-instagram"></i>
                            </a>
@endif
                        </li>
                    </ul>
                </div>
            </div>

            <div class="mt-14 pt-6 border-t border-white/10 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-400">
                <p>&copy; {{ date('Y') }} {{ \App\Support\CatalogueProfile::name() }}. Hak Cipta Dilindungi.</p>
                <div class="flex items-center gap-4">
                    <a href="{{ route('legal.privacy') }}" class="hover:text-white transition-colors">Privacy</a>
                    <span class="text-slate-600">·</span>
                    <a href="{{ route('legal.terms') }}" class="hover:text-white transition-colors">Terms</a>
                    <span class="text-slate-600">·</span>
                    <a href="{{ route('legal.data-deletion') }}" class="hover:text-white transition-colors">Data Deletion</a>
                </div>
            </div>
        </div>
    </footer>

    <script>
        (function() {
            const header = document.getElementById('siteHeader');
            const toggle = document.getElementById('mobileMenuToggle');
            const menu   = document.getElementById('mobileMenu');

            function applyHeaderState() {
                if (!header) return;
                if (window.scrollY > 24) {
                    header.classList.remove('is-transparent');
                    header.classList.add('is-solid');
                } else {
                    header.classList.remove('is-solid');
                    header.classList.add('is-transparent');
                }
            }
            applyHeaderState();
            window.addEventListener('scroll', applyHeaderState, { passive: true });

            if (toggle && menu) {
                toggle.addEventListener('click', function () {
                    const opened = menu.classList.toggle('is-open');
                    toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
                    toggle.setAttribute('aria-label', opened ? 'Tutup menu' : 'Buka menu');
                });
            }
        })();

        /* ---- Custom select progressive enhancement ---- */
        (function () {
            function enhanceSelect(select) {
                if (select.dataset.csReady === '1') return;
                select.dataset.csReady = '1';

                const wrap = document.createElement('div');
                wrap.className = 'cs-wrap';
                if (select.dataset.customSelectBordered !== 'false') wrap.classList.add('is-bordered');
                select.parentNode.insertBefore(wrap, select);
                wrap.appendChild(select);

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'cs-button';
                button.setAttribute('aria-haspopup', 'listbox');
                button.setAttribute('aria-expanded', 'false');

                const labelSpan = document.createElement('span');
                labelSpan.className = 'cs-button-label';
                button.appendChild(labelSpan);

                const chev = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                chev.setAttribute('viewBox', '0 0 24 24');
                chev.setAttribute('fill', 'none');
                chev.setAttribute('stroke', 'currentColor');
                chev.setAttribute('stroke-width', '2');
                chev.setAttribute('class', 'cs-chev');
                chev.innerHTML = '<path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/>';
                button.appendChild(chev);
                wrap.appendChild(button);

                const panel = document.createElement('div');
                panel.className = 'cs-panel';
                panel.setAttribute('role', 'listbox');

                const searchable = select.options.length > 8;
                let searchInput = null;
                if (searchable) {
                    const searchWrap = document.createElement('div');
                    searchWrap.className = 'cs-search';
                    searchInput = document.createElement('input');
                    searchInput.type = 'text';
                    searchInput.placeholder = 'Cari…';
                    searchInput.setAttribute('aria-label', 'Cari opsi');
                    searchWrap.appendChild(searchInput);
                    panel.appendChild(searchWrap);
                }

                const optionsList = document.createElement('div');
                optionsList.className = 'cs-options';
                panel.appendChild(optionsList);
                // Append to body so any ancestor stacking context / transform
                // can't trap or clip the panel.
                document.body.appendChild(panel);

                function renderOptions(filter) {
                    optionsList.innerHTML = '';
                    const needle = (filter || '').trim().toLowerCase();
                    let visibleCount = 0;
                    Array.from(select.options).forEach(function (opt, i) {
                        const text = opt.textContent.replace(/\s+/g, ' ').trim();
                        if (needle && text.toLowerCase().indexOf(needle) === -1) return;
                        const row = document.createElement('div');
                        row.className = 'cs-option';
                        row.setAttribute('role', 'option');
                        row.dataset.value = opt.value;
                        row.dataset.index = String(i);
                        const depth = parseInt(opt.dataset.depth || '0', 10);
                        if (depth > 0) {
                            row.style.paddingLeft = (12 + depth * 16) + 'px';
                        }
                        if (opt.selected) row.classList.add('is-selected');
                        row.innerHTML = '<span>' + escapeHtml(text || '—') + '</span>';
                        row.addEventListener('mousedown', function (e) { e.preventDefault(); selectOption(i); });
                        optionsList.appendChild(row);
                        visibleCount++;
                    });
                    if (visibleCount === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'cs-option-empty';
                        empty.textContent = 'Tidak ada hasil';
                        optionsList.appendChild(empty);
                    }
                }

                function escapeHtml(s) {
                    return String(s).replace(/[&<>"']/g, function (c) {
                        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
                    });
                }

                function syncLabel() {
                    const opt = select.options[select.selectedIndex];
                    const text = opt ? opt.textContent.replace(/\s+/g, ' ').trim() : '';
                    const isPlaceholder = !opt || opt.value === '';
                    labelSpan.textContent = text || (select.dataset.placeholder || '—');
                    labelSpan.classList.toggle('is-placeholder', isPlaceholder);
                }

                function selectOption(index) {
                    select.selectedIndex = index;
                    syncLabel();
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    close();
                }

                function positionPanel() {
                    const rect = button.getBoundingClientRect();
                    panel.style.left = rect.left + 'px';
                    panel.style.width = rect.width + 'px';

                    const viewportH = window.innerHeight || document.documentElement.clientHeight;
                    const spaceBelow = viewportH - rect.bottom;
                    const panelMaxHeight = 280;

                    if (spaceBelow < panelMaxHeight + 16 && rect.top > spaceBelow) {
                        // Drop above when the button is near the bottom of the viewport.
                        panel.style.top = '';
                        panel.style.bottom = (viewportH - rect.top + 8) + 'px';
                    } else {
                        panel.style.bottom = '';
                        panel.style.top = (rect.bottom + 8) + 'px';
                    }
                }

                function open() {
                    document.querySelectorAll('.cs-wrap.is-open').forEach(function (w) { w.classList.remove('is-open'); });
                    document.querySelectorAll('.cs-panel.is-open').forEach(function (p) { p.classList.remove('is-open'); });
                    wrap.classList.add('is-open');
                    panel.classList.add('is-open');
                    button.setAttribute('aria-expanded', 'true');
                    renderOptions(searchInput ? searchInput.value : '');
                    positionPanel();
                    if (searchInput) {
                        setTimeout(function () { searchInput.focus(); }, 0);
                    }
                    window.addEventListener('scroll', positionPanel, true);
                    window.addEventListener('resize', positionPanel);
                }

                function close() {
                    wrap.classList.remove('is-open');
                    panel.classList.remove('is-open');
                    button.setAttribute('aria-expanded', 'false');
                    window.removeEventListener('scroll', positionPanel, true);
                    window.removeEventListener('resize', positionPanel);
                }

                button.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (wrap.classList.contains('is-open')) close(); else open();
                });

                if (searchInput) {
                    searchInput.addEventListener('input', function () { renderOptions(searchInput.value); });
                    searchInput.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape') { e.preventDefault(); close(); button.focus(); }
                    });
                    searchInput.addEventListener('click', function (e) { e.stopPropagation(); });
                }

                document.addEventListener('click', function (e) {
                    if (!wrap.contains(e.target) && !panel.contains(e.target)) close();
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && wrap.classList.contains('is-open')) {
                        close(); button.focus();
                    }
                });

                // External code may still update select.value (e.g. resetting).
                select.addEventListener('change', syncLabel);

                syncLabel();
            }

            function init() {
                document.querySelectorAll('select[data-custom-select]').forEach(enhanceSelect);
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init);
            } else {
                init();
            }
        })();
    </script>

    @stack('scripts')
</body>
</html>
