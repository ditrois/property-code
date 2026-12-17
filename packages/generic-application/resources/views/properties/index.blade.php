@extends('layouts.app')

@php
    $filterParts = [];
    if (request('type'))        $filterParts[] = request('type');
    if (request('search'))      $filterParts[] = '"' . request('search') . '"';
    $filterCtx = !empty($filterParts) ? ' (' . implode(' · ', $filterParts) . ')' : '';

    $listingTitle = 'Properti di Bali — Villa, Rumah & Tanah' . $filterCtx . ' | ' . \App\Support\CatalogueProfile::name();
    $listingDesc  = 'Jelajahi ' . ($properties->total() ?? 0) . '+ properti terverifikasi di Bali — villa, rumah, dan tanah investasi di Gianyar, Ubud, dan sekitarnya. Filter cepat berdasarkan tipe, lokasi, dan harga.';

    $canonicalProps = url('/properties');
    if (request('page') && request('page') > 1) {
        $canonicalProps .= '?page=' . (int) request('page');
    }
@endphp

@section('title', $listingTitle)
@section('description', $listingDesc)
@section('canonical', $canonicalProps)
@section('og_image', asset(\App\Support\CatalogueProfile::FALLBACK_ASSET))

@push('styles')
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Properti', 'item' => url('/properties')],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    @if($properties->count() > 0)
        <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'ItemList',
            'numberOfItems' => $properties->total(),
            'itemListElement' => collect($properties->items())->map(function ($p, $i) use ($properties) {
                return [
                    '@type' => 'ListItem',
                    'position' => ($properties->firstItem() ?? 1) + $i,
                    'url' => route('properties.show', $p['slug'] ?? $p['id']),
                    'name' => $p['title'],
                ];
            })->all(),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>
    @endif
@endpush

@section('content')
    {{-- =========================== PAGE HERO =========================== --}}
    <section class="relative overflow-hidden bg-slate-900 text-white">
        <div class="absolute inset-0">
            <img class="w-full h-full object-cover opacity-50"
                 src="{{ asset(\App\Support\CatalogueProfile::FALLBACK_ASSET) }}"
                 alt="" width="2000" height="900"
                 fetchpriority="high" decoding="async">
            <div class="absolute inset-0 bg-gradient-to-b from-slate-900/80 via-slate-900/60 to-slate-900"></div>
        </div>

        <div class="relative max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 pt-28 pb-20 sm:pt-36 sm:pb-24 lg:pt-44 lg:pb-28">
            <span class="inline-flex items-center gap-3 text-[11px] sm:text-xs font-medium tracking-[0.25em] uppercase text-gold">
                <span class="block w-8 h-px bg-gold"></span>
                Koleksi Properti
            </span>
            <h1 class="font-display mt-5 text-4xl sm:text-5xl lg:text-6xl font-medium leading-[1.05] max-w-3xl">
                Jelajahi properti
                <span class="italic text-gold">pilihan kami</span>
                di Bali.
            </h1>
            <p class="mt-5 max-w-xl text-base sm:text-lg text-slate-200/90 leading-relaxed">
                Filter berdasarkan tipe, lokasi, atau kebutuhan Anda — setiap listing sudah diverifikasi langsung oleh tim.
            </p>
        </div>
    </section>

    {{-- =========================== LISTING =========================== --}}
    <section class="bg-cream">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 py-12 sm:py-16 lg:py-20">
            <div class="flex flex-col lg:flex-row gap-8 lg:gap-12">

                {{-- ----- Filters ----- --}}
                <aside class="w-full lg:w-72 xl:w-80 lg:flex-shrink-0">
                    <div class="bg-white card-shadow lg:sticky lg:top-28">
                        <div class="px-6 py-5 border-b border-slate-100 flex items-center justify-between">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-slate-500">Filter</p>
                            <a href="/properties" class="text-xs tracking-wider uppercase text-slate-500 hover:text-gold transition-colors">Reset</a>
                            <button type="button" id="toggleFilters"
                                    class="lg:hidden inline-flex items-center gap-1.5 text-[11px] tracking-[0.18em] uppercase text-slate-700">
                                <span id="filterToggleText">Tampilkan</span>
                                <svg id="filterIcon" class="w-3.5 h-3.5 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        </div>

                        <form id="filterForm" method="GET" action="/properties"
                              class="hidden lg:block divide-y divide-slate-100">

                            <div class="px-6 py-5">
                                <label for="search" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Cari</label>
                                <input type="text" name="search" id="search" value="{{ request('search') }}"
                                       placeholder="Judul atau lokasi…"
                                       class="mt-2 block w-full bg-transparent text-sm text-slate-900 placeholder-slate-400 border-0 border-b border-slate-200 px-0 py-2 focus:ring-0 focus:border-slate-900">
                            </div>

                            <div class="px-6 py-5">
                                <label for="type" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Tipe</label>
                                <select id="type" name="type" data-custom-select data-placeholder="Semua">
                                    <option value="">Semua</option>
                                    <option value="Dijual" {{ request('type') == 'Dijual' ? 'selected' : '' }}>Dijual</option>
                                    <option value="Disewakan" {{ request('type') == 'Disewakan' ? 'selected' : '' }}>Disewakan</option>
                                </select>
                            </div>

                            <div class="px-6 py-5">
                                <label for="category_id" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Kategori</label>
                                <select id="category_id" name="category_id" data-custom-select data-placeholder="Semua Kategori">
                                    <option value="">Semua Kategori</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category['id'] }}" {{ request('category_id') == $category['id'] ? 'selected' : '' }}>
                                            {{ $category['name'] }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="px-6 py-5">
                                <label for="location_id" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Lokasi</label>
                                <select id="location_id" name="location_id" data-custom-select data-placeholder="Semua Lokasi">
                                    <option value="">Semua Lokasi</option>
                                    @foreach($locations as $location)
                                        <option value="{{ $location['id'] }}" data-depth="{{ $location['depth'] }}" {{ request('location_id') == $location['id'] ? 'selected' : '' }}>
                                            {{ $location['name'] }} ({{ $location['count'] }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="px-6 py-5">
                                <p class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Rentang Harga</p>
                                <div class="mt-2 grid grid-cols-2 gap-3">
                                    <input type="number" name="min_price" id="min_price"
                                           value="{{ request('min_price') }}" placeholder="Min"
                                           class="bg-transparent text-sm text-slate-900 placeholder-slate-400 border-0 border-b border-slate-200 px-0 py-2 focus:ring-0 focus:border-slate-900">
                                    <input type="number" name="max_price" id="max_price"
                                           value="{{ request('max_price') }}" placeholder="Max"
                                           class="bg-transparent text-sm text-slate-900 placeholder-slate-400 border-0 border-b border-slate-200 px-0 py-2 focus:ring-0 focus:border-slate-900">
                                </div>
                            </div>

                            <div class="px-6 py-5">
                                <p class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Luas Tanah (m²)</p>
                                <div class="mt-2 grid grid-cols-2 gap-3">
                                    <input type="number" name="min_area" id="min_area"
                                           value="{{ request('min_area') }}" placeholder="Min"
                                           class="bg-transparent text-sm text-slate-900 placeholder-slate-400 border-0 border-b border-slate-200 px-0 py-2 focus:ring-0 focus:border-slate-900">
                                    <input type="number" name="max_area" id="max_area"
                                           value="{{ request('max_area') }}" placeholder="Max"
                                           class="bg-transparent text-sm text-slate-900 placeholder-slate-400 border-0 border-b border-slate-200 px-0 py-2 focus:ring-0 focus:border-slate-900">
                                </div>
                            </div>

                            <div id="bedroomsFilter" class="px-6 py-5">
                                <label for="bedrooms" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Kamar Tidur</label>
                                <select id="bedrooms" name="bedrooms" data-custom-select data-placeholder="Semua">
                                    <option value="">Semua</option>
                                    @for($i = 1; $i <= 5; $i++)
                                        <option value="{{ $i }}" {{ request('bedrooms') == (string) $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>

                            <div id="bathroomsFilter" class="px-6 py-5">
                                <label for="bathrooms" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Kamar Mandi</label>
                                <select id="bathrooms" name="bathrooms" data-custom-select data-placeholder="Semua">
                                    <option value="">Semua</option>
                                    @for($i = 1; $i <= 4; $i++)
                                        <option value="{{ $i }}" {{ request('bathrooms') == (string) $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>

                            <div id="floorsFilter" class="px-6 py-5">
                                <label for="floors" class="block text-[10px] font-semibold tracking-[0.2em] uppercase text-slate-500">Jumlah Lantai</label>
                                <select id="floors" name="floors" data-custom-select data-placeholder="Semua">
                                    <option value="">Semua</option>
                                    @for($i = 1; $i <= 4; $i++)
                                        <option value="{{ $i }}" {{ request('floors') == (string) $i ? 'selected' : '' }}>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                        </form>

                        <div class="px-6 py-6 bg-cream/60 border-t border-slate-100">
                            <p class="text-[11px] tracking-[0.18em] uppercase text-slate-500">Butuh Bantuan?</p>
                            <p class="mt-2 font-display text-lg leading-tight text-slate-900">Kami bantu cari properti yang tepat.</p>
                            @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                               class="mt-4 inline-flex items-center justify-center w-full px-5 py-3 bg-slate-900 text-white text-xs font-semibold tracking-[0.18em] uppercase hover:bg-gold hover:text-slate-900 transition-colors">
                                <i class="fab fa-whatsapp mr-2 text-base"></i> Chat WhatsApp
                            </a>
@endif
                        </div>
                    </div>
                </aside>

                {{-- ----- Listings ----- --}}
                <div class="flex-1 min-w-0">
                    <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-8 sm:mb-10">
                        <div>
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Hasil Pencarian</p>
                            <p class="mt-2 font-display text-2xl sm:text-3xl text-slate-900 leading-tight">
                                {{ $properties->total() }} properti tersedia
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <label for="sort" class="text-[11px] tracking-[0.18em] uppercase text-slate-500 whitespace-nowrap">Urutkan</label>
                            <div class="min-w-[220px]">
                                @php $activeSort = request('sort', 'rekomendasi'); @endphp
                                <select id="sort" name="sort" form="filterForm" data-custom-select data-placeholder="Pilih urutan"
                                        onchange="document.getElementById('filterForm').submit()">
                                    <option value="rekomendasi" {{ $activeSort === 'rekomendasi' ? 'selected' : '' }}>Rekomendasi</option>
                                    <option value="price_low_high" {{ $activeSort === 'price_low_high' ? 'selected' : '' }}>Harga: rendah → tinggi</option>
                                    <option value="price_high_low" {{ $activeSort === 'price_high_low' ? 'selected' : '' }}>Harga: tinggi → rendah</option>
                                    <option value="newest" {{ $activeSort === 'newest' ? 'selected' : '' }}>Terbaru</option>
                                    <option value="name_asc" {{ $activeSort === 'name_asc' ? 'selected' : '' }}>Nama: A → Z</option>
                                    <option value="name_desc" {{ $activeSort === 'name_desc' ? 'selected' : '' }}>Nama: Z → A</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    @if($properties->count() > 0)
                        <div id="propertyGrid" class="grid gap-6 sm:gap-8 sm:grid-cols-2">
                            @foreach($properties as $property)
                                @include('partials.home-property-card', [
                                    'property' => $property,
                                    'categoryLabel' => $property['category'] ?? ($property['type'] ?? 'Properti'),
                                ])
                            @endforeach
                        </div>

                        @if($properties->hasMorePages())
                            <div class="mt-12 text-center">
                                <button id="loadMoreBtn"
                                        data-next-page="{{ $properties->currentPage() + 1 }}"
                                        data-last-page="{{ $properties->lastPage() }}"
                                        class="inline-flex items-center gap-2 px-8 py-3.5 border border-slate-900 text-xs font-semibold tracking-[0.2em] uppercase text-slate-900 hover:bg-slate-900 hover:text-white transition-colors">
                                    Tampilkan lebih banyak
                                </button>
                                <div id="loadingSpinner" class="hidden mt-4">
                                    <span class="inline-block w-6 h-6 border-2 border-slate-300 border-t-slate-900 rounded-full animate-spin"></span>
                                    <p class="text-slate-500 text-sm mt-2">Memuat properti…</p>
                                </div>
                            </div>
                        @endif
                    @else
                        <div class="bg-white card-shadow text-center py-16 px-6">
                            <div class="inline-flex items-center justify-center w-14 h-14 border border-gold text-gold">
                                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3" stroke-linecap="round"/></svg>
                            </div>
                            <h3 class="font-display mt-6 text-2xl text-slate-900">Tidak ada properti ditemukan</h3>
                            <p class="mt-3 text-sm text-slate-600 max-w-sm mx-auto">Tidak ada properti yang cocok dengan filter Anda. Coba sesuaikan kembali.</p>
                            <a href="/properties"
                               class="mt-6 inline-flex items-center px-6 py-3 border border-slate-900 text-xs font-semibold tracking-[0.2em] uppercase hover:bg-slate-900 hover:text-white transition-colors">
                                Reset Filter
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- =========================== CTA =========================== --}}
    <section class="relative overflow-hidden bg-slate-900 text-white">
        <div class="absolute inset-0 opacity-30">
            <img class="w-full h-full object-cover"
                 src="{{ asset(\App\Support\CatalogueProfile::FALLBACK_ASSET) }}"
                 alt="" width="1800" height="900"
                 loading="lazy" decoding="async">
            <div class="absolute inset-0 bg-gradient-to-r from-slate-900 via-slate-900/85 to-slate-900/60"></div>
        </div>
        <div class="relative max-w-5xl mx-auto px-5 sm:px-8 lg:px-12 py-20 sm:py-24 text-center">
            <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Tidak Ketemu?</span>
            <h2 class="font-display mt-4 text-3xl sm:text-4xl lg:text-5xl leading-tight">
                Ceritakan kebutuhan Anda —
                <span class="italic text-gold">kami carikan</span>.
            </h2>
            <div class="mt-9 flex flex-col sm:flex-row justify-center gap-3">
                @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center px-8 py-4 bg-gold text-slate-900 text-sm font-semibold tracking-[0.15em] uppercase hover:bg-white transition-colors">
                    <i class="fab fa-whatsapp mr-2 text-lg"></i> Chat WhatsApp
                </a>
@endif
            </div>
        </div>
    </section>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const toggleFilters = document.getElementById('toggleFilters');
            const filterForm = document.getElementById('filterForm');
            const filterIcon = document.getElementById('filterIcon');
            const filterToggleText = document.getElementById('filterToggleText');

            if (toggleFilters && filterForm) {
                toggleFilters.addEventListener('click', function() {
                    const open = filterForm.classList.toggle('hidden') === false;
                    if (filterIcon) filterIcon.style.transform = open ? 'rotate(180deg)' : 'rotate(0deg)';
                    if (filterToggleText) filterToggleText.textContent = open ? 'Sembunyikan' : 'Tampilkan';
                });
            }

            const categorySelect = document.getElementById('category_id');
            const bedroomsFilter = document.getElementById('bedroomsFilter');
            const bathroomsFilter = document.getElementById('bathroomsFilter');
            const floorsFilter = document.getElementById('floorsFilter');

            function toggleFiltersBasedOnCategory() {
                if (!categorySelect) return;
                const isLand = categorySelect.value === '1';
                if (bedroomsFilter)  bedroomsFilter.style.display  = isLand ? 'none' : 'block';
                if (bathroomsFilter) bathroomsFilter.style.display = isLand ? 'none' : 'block';
                if (floorsFilter)    floorsFilter.style.display    = isLand ? 'none' : 'block';
            }
            if (categorySelect) {
                toggleFiltersBasedOnCategory();
                categorySelect.addEventListener('change', toggleFiltersBasedOnCategory);
            }

            if (filterForm) {
                filterForm.querySelectorAll('select, input').forEach(input => {
                    if (input.type === 'text' || input.type === 'search' || input.type === 'number') {
                        let timeout;
                        input.addEventListener('input', function() {
                            clearTimeout(timeout);
                            timeout = setTimeout(() => filterForm.submit(), 800);
                        });
                    } else {
                        input.addEventListener('change', () => filterForm.submit());
                    }
                });
            }

            const loadMoreBtn = document.getElementById('loadMoreBtn');
            const loadingSpinner = document.getElementById('loadingSpinner');
            const propertyGrid = document.getElementById('propertyGrid');
            if (loadMoreBtn) {
                const loadedIds = new Set(
                    Array.from(propertyGrid.querySelectorAll('[data-property-id]'))
                        .map(el => el.dataset.propertyId)
                );

                loadMoreBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    const nextPage = parseInt(this.dataset.nextPage);
                    const lastPage = parseInt(this.dataset.lastPage);

                    loadMoreBtn.classList.add('hidden');
                    loadingSpinner.classList.remove('hidden');

                    const urlParams = new URLSearchParams(window.location.search);
                    urlParams.set('page', nextPage);

                    fetch(`/properties?${urlParams.toString()}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' }})
                        .then(r => r.text())
                        .then(html => {
                            const parser = new DOMParser();
                            const doc = parser.parseFromString(html, 'text/html');
                            const newCards = doc.querySelectorAll('#propertyGrid > a');
                            let appended = 0;
                            newCards.forEach(card => {
                                const id = card.dataset.propertyId;
                                if (id && loadedIds.has(id)) return;
                                if (id) loadedIds.add(id);
                                propertyGrid.appendChild(card);
                                appended++;
                            });

                            const hasMore = appended > 0 && nextPage < lastPage;
                            if (hasMore) {
                                loadMoreBtn.dataset.nextPage = nextPage + 1;
                                loadMoreBtn.classList.remove('hidden');
                            }
                            loadingSpinner.classList.add('hidden');
                        })
                        .catch(() => {
                            loadMoreBtn.classList.remove('hidden');
                            loadingSpinner.classList.add('hidden');
                            alert('Gagal memuat properti. Silakan coba lagi.');
                        });
                });
            }
        });
    </script>
    @endpush
@endsection
