@extends('layouts.app')

@section('title', \App\Support\CatalogueProfile::name() . ' — Property Agent Spesialis Gianyar & Ubud')
@section('description', 'Property agent terpercaya di Bali. Villa, rumah, dan tanah investasi terverifikasi di Gianyar, Ubud, dan kawasan paling dicari. Konsultasi gratis via WhatsApp.')
@section('canonical', url('/'))
@section('og_image', asset(\App\Support\CatalogueProfile::FALLBACK_ASSET))

@push('styles')
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'CollectionPage',
        'name' => 'Beranda — ' . \App\Support\CatalogueProfile::name(),
        'description' => 'Property agent terpercaya di Bali. Villa, rumah, dan tanah investasi terverifikasi.',
        'url' => url('/'),
        'isPartOf' => ['@id' => url('/') . '#website'],
        'about' => ['@id' => url('/') . '#organization'],
        'inLanguage' => 'id-ID',
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    @if($rumahMurah->count() > 0 || $tanahMurah->count() > 0)
        @php
            $featured = $rumahMurah->concat($tanahMurah)->take(8);
            $itemList = [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'itemListElement' => $featured->values()->map(function ($p, $i) {
                    return [
                        '@type' => 'ListItem',
                        'position' => $i + 1,
                        'url' => route('properties.show', $p['slug'] ?? $p['id']),
                        'name' => $p['title'],
                    ];
                })->all(),
            ];
        @endphp
        <script type="application/ld+json">
        {!! json_encode($itemList, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>
    @endif
@endpush

@section('content')
    {{-- =========================== HERO =========================== --}}
    <section class="relative overflow-hidden bg-slate-900 text-white">
        <div class="absolute inset-0">
            <img class="w-full h-full object-cover opacity-60"
                 src="{{ asset(\App\Support\CatalogueProfile::FALLBACK_ASSET) }}"
                 alt="Bali villa"
                 width="2000" height="1200"
                 fetchpriority="high"
                 decoding="async">
            <div class="absolute inset-0 bg-gradient-to-b from-slate-900/70 via-slate-900/50 to-slate-900"></div>
        </div>

        <div class="relative max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 pt-28 pb-32 sm:pt-36 sm:pb-40 lg:pt-44 lg:pb-48">
            <span class="inline-flex items-center gap-2 text-[11px] sm:text-xs font-medium tracking-[0.25em] uppercase text-gold">
                <span class="block w-8 h-px bg-gold"></span>
                {{ \App\Support\CatalogueProfile::name() }}
            </span>
            <h1 class="font-display mt-5 text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-medium leading-[1.05] max-w-4xl">
                Properti pilihan,
                <span class="italic text-gold">terkurasi</span>
                untuk Anda di Bali.
            </h1>
            <p class="mt-6 max-w-xl text-base sm:text-lg text-slate-200/90 leading-relaxed">
                Villa, rumah, dan tanah investasi di kawasan paling dicari — Gianyar, Ubud, dan sekitarnya. Setiap listing diverifikasi langsung oleh tim kami.
            </p>
            <div class="mt-8 flex flex-col sm:flex-row gap-3">
                <a href="/properties"
                   class="inline-flex items-center justify-center px-7 py-3.5 bg-gold text-slate-900 text-sm font-semibold tracking-wide rounded-none hover:bg-white transition-colors">
                    Jelajahi Properti
                    <svg class="ml-2 w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
                @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center px-7 py-3.5 border border-white/40 text-sm font-semibold tracking-wide hover:bg-white hover:text-slate-900 transition-colors">
                    <i class="fab fa-whatsapp mr-2 text-base"></i> Konsultasi Gratis
                </a>
@endif
            </div>
        </div>

        {{-- Search bar pinned at the bottom of the hero --}}
        <div class="relative max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 -mt-16 sm:-mt-20 lg:-mt-24 pb-px z-10">
            <form action="/properties" method="GET" id="featured"
                  class="bg-white text-slate-900 shadow-xl rounded-sm">
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
                    <div class="p-5 lg:p-6">
                        <label for="type" class="block text-[10px] font-semibold tracking-[0.18em] uppercase text-slate-500">Tipe</label>
                        <select id="type" name="type" data-custom-select data-custom-select-bordered="false" data-placeholder="Semua">
                            <option value="">Semua</option>
                            <option value="Dijual">Dijual</option>
                            <option value="Disewakan">Disewakan</option>
                        </select>
                    </div>
                    <div class="p-5 lg:p-6">
                        <label for="category_id" class="block text-[10px] font-semibold tracking-[0.18em] uppercase text-slate-500">Kategori</label>
                        <select id="category_id" name="category_id" data-custom-select data-custom-select-bordered="false" data-placeholder="Semua Kategori">
                            <option value="">Semua Kategori</option>
                            @foreach($categories as $category)
                                <option value="{{ $category['id'] }}">{{ $category['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="p-5 lg:p-6 lg:col-span-1">
                        <label for="location_id" class="block text-[10px] font-semibold tracking-[0.18em] uppercase text-slate-500">Lokasi</label>
                        <select id="location_id" name="location_id" data-custom-select data-custom-select-bordered="false" data-placeholder="Semua Lokasi">
                            <option value="">Semua Lokasi</option>
                            @foreach($locations as $location)
                                <option value="{{ $location['id'] }}" data-depth="{{ $location['depth'] }}">{{ $location['name'] }} ({{ $location['count'] }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="p-5 lg:p-6">
                        <label for="max_price" class="block text-[10px] font-semibold tracking-[0.18em] uppercase text-slate-500">Harga Maks.</label>
                        <select id="max_price" name="max_price" data-custom-select data-custom-select-bordered="false" data-placeholder="Semua Harga">
                            <option value="">Semua Harga</option>
                            <option value="500000000">Dibawah 500 JT</option>
                            <option value="1000000000">Dibawah 1 M</option>
                            <option value="2000000000">Dibawah 2 M</option>
                            <option value="2000000001">2 M+</option>
                        </select>
                    </div>
                    <button type="submit"
                            class="bg-gold hover:bg-white text-slate-900 text-sm font-semibold tracking-[0.15em] uppercase px-6 py-5 lg:py-0 transition-colors flex items-center justify-center gap-2">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3" stroke-linecap="round"/></svg>
                        Cari
                    </button>
                </div>
            </form>
        </div>
    </section>

    {{-- =========================== STATS BAND =========================== --}}
    @php
        $publishedCount = $publishedCount ?? 0;
        $locationCount = $locations->count();
        $categoryCount = $categories->count();
    @endphp
    <section class="bg-cream border-y border-slate-200/60">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 py-10 sm:py-14">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-y-8 gap-x-4 text-center lg:text-left">
                <div>
                    <p class="font-display text-3xl sm:text-4xl text-slate-900">{{ $publishedCount }}+</p>
                    <p class="mt-1 text-xs sm:text-sm tracking-wider uppercase text-slate-500">Properti Aktif</p>
                </div>
                <div>
                    <p class="font-display text-3xl sm:text-4xl text-slate-900">{{ $locationCount }}+</p>
                    <p class="mt-1 text-xs sm:text-sm tracking-wider uppercase text-slate-500">Lokasi Tersebar</p>
                </div>
                <div>
                    <p class="font-display text-3xl sm:text-4xl text-slate-900">{{ $categoryCount }}</p>
                    <p class="mt-1 text-xs sm:text-sm tracking-wider uppercase text-slate-500">Kategori Properti</p>
                </div>
                <div>
                    <p class="font-display text-3xl sm:text-4xl text-slate-900">100<span class="text-gold">%</span></p>
                    <p class="mt-1 text-xs sm:text-sm tracking-wider uppercase text-slate-500">Listing Diverifikasi</p>
                </div>
            </div>
        </div>
    </section>

    {{-- =========================== PROPERTY PILIHAN =========================== --}}
    @if($propertyPilihan->count() > 0)
    <section class="bg-white py-16 sm:py-20 lg:py-24">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-10 sm:mb-14">
                <div>
                    <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Property Pilihan</span>
                    <h2 class="font-display mt-3 text-3xl sm:text-4xl lg:text-5xl text-slate-900 leading-tight">
                        Rekomendasi unggulan dari tim
                    </h2>
                    <div class="divider-gold mt-5"></div>
                </div>
                <a href="/properties?sort=rekomendasi"
                   class="hidden sm:inline-flex items-center text-sm font-semibold tracking-wide text-slate-900 hover:text-gold transition-colors">
                    Lihat semua rekomendasi
                    <svg class="ml-2 w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
            </div>

            <div class="grid gap-6 sm:gap-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($propertyPilihan as $property)
                    @include('partials.home-property-card', ['property' => $property, 'categoryLabel' => 'Pilihan'])
                @endforeach
            </div>

            <div class="mt-10 sm:hidden">
                <a href="/properties?sort=rekomendasi"
                   class="block w-full text-center py-4 border border-slate-900 text-sm font-semibold tracking-wide hover:bg-slate-900 hover:text-white transition-colors">
                    Lihat semua rekomendasi
                </a>
            </div>
        </div>
    </section>
    @endif

    {{-- =========================== RUMAH PILIHAN =========================== --}}
    @if($rumahMurah->count() > 0)
    <section class="bg-cream py-16 sm:py-20 lg:py-24">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-10 sm:mb-14">
                <div>
                    <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Rumah Pilihan</span>
                    <h2 class="font-display mt-3 text-3xl sm:text-4xl lg:text-5xl text-slate-900 leading-tight">
                        Rumah dengan harga terbaik
                    </h2>
                    <div class="divider-gold mt-5"></div>
                </div>
                <a href="/properties?category_id=4&sort=price_low_high"
                   class="hidden sm:inline-flex items-center text-sm font-semibold tracking-wide text-slate-900 hover:text-gold transition-colors">
                    Lihat semua rumah
                    <svg class="ml-2 w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
            </div>

            <div class="grid gap-6 sm:gap-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($rumahMurah as $property)
                    @include('partials.home-property-card', ['property' => $property, 'categoryLabel' => 'Rumah'])
                @endforeach
            </div>

            <div class="mt-10 sm:hidden">
                <a href="/properties?category_id=4&sort=price_low_high"
                   class="block w-full text-center py-4 border border-slate-900 text-sm font-semibold tracking-wide hover:bg-slate-900 hover:text-white transition-colors">
                    Lihat semua rumah
                </a>
            </div>
        </div>
    </section>
    @endif

    {{-- =========================== KENAPA MEMILIH KAMI =========================== --}}
    <section class="bg-slate-900 text-white py-16 sm:py-20 lg:py-24">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12">
            <div class="max-w-2xl">
                <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Kenapa Memilih Kami</span>
                <h2 class="font-display mt-3 text-3xl sm:text-4xl lg:text-5xl leading-tight">
                    Pengalaman properti yang
                    <span class="italic text-gold">tidak tergesa-gesa</span>.
                </h2>
                <div class="divider-gold mt-5"></div>
            </div>

            <div class="mt-12 sm:mt-16 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-y-10 gap-x-8">
                <div>
                    <div class="w-12 h-12 flex items-center justify-center border border-gold text-gold">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 12l2 2 4-4M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <h3 class="font-display mt-5 text-xl">Listing Terverifikasi</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">Setiap properti dicek langsung di lapangan oleh tim — termasuk dokumen SHM dan zona tata ruang.</p>
                </div>
                <div>
                    <div class="w-12 h-12 flex items-center justify-center border border-gold text-gold">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 1 1 18 0z" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="10" r="3"/></svg>
                    </div>
                    <h3 class="font-display mt-5 text-xl">Spesialis Gianyar</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">Fokus mendalam di Gianyar dan sekitarnya — kami tahu jalan, tetangga, dan harga pasar tiap desa.</p>
                </div>
                <div>
                    <div class="w-12 h-12 flex items-center justify-center border border-gold text-gold">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <h3 class="font-display mt-5 text-xl">Respon Cepat</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">Pertanyaan via WhatsApp dijawab dalam hitungan menit di jam kerja, tidak menunggu seharian.</p>
                </div>
                <div>
                    <div class="w-12 h-12 flex items-center justify-center border border-gold text-gold">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.27 5.82 22 7 14.14 2 9.27l6.91-1.01L12 2z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <h3 class="font-display mt-5 text-xl">Pendampingan Penuh</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-300">Dari survey lokasi, negosiasi, hingga akad di notaris — Anda tidak sendiri.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- =========================== TANAH PILIHAN =========================== --}}
    @if($tanahMurah->count() > 0)
    <section class="bg-cream py-16 sm:py-20 lg:py-24">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-10 sm:mb-14">
                <div>
                    <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Investasi Tanah</span>
                    <h2 class="font-display mt-3 text-3xl sm:text-4xl lg:text-5xl text-slate-900 leading-tight">
                        Tanah dengan potensi terbaik
                    </h2>
                    <div class="divider-gold mt-5"></div>
                </div>
                <a href="/properties?category_id=1&sort=price_low_high"
                   class="hidden sm:inline-flex items-center text-sm font-semibold tracking-wide text-slate-900 hover:text-gold transition-colors">
                    Lihat semua tanah
                    <svg class="ml-2 w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
            </div>

            <div class="grid gap-6 sm:gap-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($tanahMurah as $property)
                    @include('partials.home-property-card', ['property' => $property, 'categoryLabel' => 'Tanah'])
                @endforeach
            </div>

            <div class="mt-10 sm:hidden">
                <a href="/properties?category_id=1&sort=price_low_high"
                   class="block w-full text-center py-4 border border-slate-900 text-sm font-semibold tracking-wide hover:bg-slate-900 hover:text-white transition-colors">
                    Lihat semua tanah
                </a>
            </div>
        </div>
    </section>
    @endif

    {{-- =========================== CTA =========================== --}}
    <section class="relative overflow-hidden bg-slate-900 text-white">
        <div class="absolute inset-0 opacity-30">
            <img class="w-full h-full object-cover"
                 src="{{ asset(\App\Support\CatalogueProfile::FALLBACK_ASSET) }}"
                 alt=""
                 width="1800" height="1000"
                 loading="lazy" decoding="async">
            <div class="absolute inset-0 bg-gradient-to-r from-slate-900 via-slate-900/85 to-slate-900/60"></div>
        </div>
        <div class="relative max-w-5xl mx-auto px-5 sm:px-8 lg:px-12 py-20 sm:py-24 lg:py-28 text-center">
            <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Mari Mulai</span>
            <h2 class="font-display mt-4 text-3xl sm:text-4xl lg:text-5xl leading-tight">
                Ceritakan properti
                <span class="italic text-gold">impian Anda</span> —
                kami carikan yang paling tepat.
            </h2>
            <p class="mt-5 max-w-xl mx-auto text-base text-slate-300">
                Konsultasi gratis tanpa komitmen. Tim kami siap membantu dari pencarian sampai akad.
            </p>
            <div class="mt-9 flex flex-col sm:flex-row justify-center gap-3">
                @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp())
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center px-8 py-4 bg-gold text-slate-900 text-sm font-semibold tracking-[0.15em] uppercase hover:bg-white transition-colors">
                    <i class="fab fa-whatsapp mr-2 text-lg"></i> Chat WhatsApp
                </a>
@endif
                <a href="/properties"
                   class="inline-flex items-center justify-center px-8 py-4 border border-white/40 text-sm font-semibold tracking-[0.15em] uppercase hover:bg-white hover:text-slate-900 transition-colors">
                    Browse Properti
                </a>
            </div>
        </div>
    </section>
@endsection
