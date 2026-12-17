@extends('layouts.app')

@php
    $seoTitle = $property['title']
        . (($property['hide_price'] ?? false) ? '' : ' — Rp ' . $property['price_formatted']
        . (($property['price_per'] ?? null) === 'are' ? ' / are' : ''))
        . ' | ' . \App\Support\CatalogueProfile::name();

    $seoBits = [];
    if (!empty($property['type']))     $seoBits[] = $property['type'];
    if (!empty($property['category'])) $seoBits[] = $property['category'];
    if (!empty($property['location'])) $seoBits[] = $property['location'];
    if (!empty($property['area']))     $seoBits[] = format_number($property['area']) . ' m² tanah';
    if (!empty($property['bedrooms'])) $seoBits[] = $property['bedrooms'] . ' kamar tidur';
    $seoSummary = implode(' · ', $seoBits);
    $seoFromPoints = !empty($property['selling_points'])
        ? implode(', ', array_slice(array_filter($property['selling_points'], fn($s) => trim((string) $s) !== ''), 0, 3))
        : '';
    $seoDesc = $seoSummary
        . ($seoFromPoints ? '. ' . $seoFromPoints : '')
        . '. Hubungi ' . \App\Support\CatalogueProfile::name() . ' untuk informasi & survey lokasi.';
    $seoDesc = mb_substr($seoDesc, 0, 300);

    $firstImage = !empty($property['images'][0]) ? property_image_url($property['images'][0], 1200, 80) : asset(\App\Support\CatalogueProfile::FALLBACK_ASSET);

    $structuredImages = collect($property['images'] ?? [])
        ->take(6)
        ->map(fn($img) => property_image_url($img, 1600, 80))
        ->all();

    $hargaForOffer = ($property['price_per'] ?? null) === 'are'
        ? ($property['total_price'] ?? $property['price'])
        : $property['price'];
@endphp

@section('title', $seoTitle)
@section('description', $seoDesc)
@section('canonical', route('properties.show', $property['slug'] ?? $property['id']))
@section('og_image', $firstImage)
@section('og_type', 'product')

@push('styles')
    @vite('resources/js/property-gallery.js')
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Properti', 'item' => url('/properties')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $property['title'], 'item' => route('properties.show', $property['slug'] ?? $property['id'])],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    <script type="application/ld+json">
    {!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        '@id' => route('properties.show', $property['slug'] ?? $property['id']) . '#listing',
        'name' => $property['title'],
        'description' => trim($seoDesc),
        'sku' => 'PROP-' . $property['id'],
        'image' => !empty($structuredImages) ? $structuredImages : [$firstImage],
        'category' => $property['category'] ?? null,
        'brand' => [
            '@type' => 'RealEstateAgent',
            'name' => \App\Support\CatalogueProfile::name(),
            '@id' => url('/') . '#organization',
        ],
        'offers' => $hargaForOffer ? [
            '@type' => 'Offer',
            'priceCurrency' => 'IDR',
            'price' => (string) $hargaForOffer,
            'availability' => 'https://schema.org/InStock',
            'url' => route('properties.show', $property['slug'] ?? $property['id']),
            'seller' => ['@id' => url('/') . '#organization'],
        ] : null,
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    @if(!empty($property['location']))
        <script type="application/ld+json">
        {!! json_encode(array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Residence',
            'name' => $property['title'],
            'description' => $seoDesc,
            'url' => route('properties.show', $property['slug'] ?? $property['id']),
            'image' => $structuredImages ?: [$firstImage],
            'numberOfRooms' => !empty($property['bedrooms']) ? (int) $property['bedrooms'] : null,
            'numberOfBathroomsTotal' => !empty($property['bathrooms']) ? (int) $property['bathrooms'] : null,
            'floorSize' => !empty($property['luas_bangunan']) ? [
                '@type' => 'QuantitativeValue',
                'value' => (float) $property['luas_bangunan'],
                'unitCode' => 'MTK',
            ] : null,
            'lotSize' => !empty($property['area']) ? [
                '@type' => 'QuantitativeValue',
                'value' => (float) $property['area'],
                'unitCode' => 'MTK',
            ] : null,
            'address' => [
                '@type' => 'PostalAddress',
                'addressLocality' => $property['location'],
                'addressRegion' => 'Bali',
                'addressCountry' => 'ID',
            ],
        ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>
    @endif
@endpush

@section('content')
    @php
        $images = $property['images'] ?? [];
        $heroImage = $images[0] ?? null;
        $thumbImages = array_slice($images, 1, 4);
        $remaining = max(0, count($images) - 5);
        $sellingPoints = array_filter($property['selling_points'] ?? [], fn($v) => trim((string) $v) !== '');
        $benefits = array_filter($property['benefit_tambahan'] ?? [], fn($v) => trim((string) $v) !== '');

        $hasSpec = function ($v) { return $v !== null && $v !== '' && $v !== 0; };

        $waText = 'Halo, saya tertarik dengan properti: ' . $property['title'] . ' (' . url()->current() . ')';
    @endphp

    {{-- =========================== HERO BAND =========================== --}}
    <section class="relative bg-slate-900 text-white">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 pt-28 sm:pt-32 lg:pt-40 pb-10 sm:pb-14">
            <a href="/properties"
               class="inline-flex items-center text-[11px] font-semibold tracking-[0.2em] uppercase text-slate-300 hover:text-gold transition-colors">
                <svg class="w-3.5 h-3.5 mr-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Kembali ke Daftar
            </a>

            <div class="mt-5 grid grid-cols-1 lg:grid-cols-12 gap-6 lg:gap-10 lg:items-end">
                <div class="lg:col-span-8">
                    <div class="flex flex-wrap items-center gap-2 text-[10px] font-semibold tracking-[0.2em] uppercase">
                        @if(!empty($property['category']))
                            <span class="px-2.5 py-1 bg-white/10 border border-white/20">{{ $property['category'] }}</span>
                        @endif
                        @if(!empty($property['type']))
                            <span class="px-2.5 py-1 bg-gold text-slate-900">{{ $property['type'] }}</span>
                        @endif
                    </div>
                    <h1 class="font-display mt-4 text-3xl sm:text-4xl lg:text-5xl font-medium leading-[1.1]">
                        {{ $property['title'] }}
                    </h1>
                    <p class="mt-4 inline-flex items-center text-sm text-slate-300">
                        <svg class="w-4 h-4 mr-2 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 1 1 18 0z" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="10" r="3"/></svg>
                        {{ $property['location'] }}
                    </p>
                </div>
                <div class="lg:col-span-4 lg:text-right">
                    @if($property['hide_price'] ?? false)
                        <p class="font-display text-2xl text-gold">Hubungi kami untuk harga</p>
                    @elseif($property['price_per'] === 'are')
                        <p class="font-display text-3xl sm:text-4xl text-gold leading-tight">
                            Rp {{ $property['price_formatted'] }}
                            <span class="text-lg text-slate-300 font-sans font-normal">/ are</span>
                        </p>
                        @if($property['total_price'])
                            <p class="mt-2 text-sm text-slate-300">Total: Rp {{ $property['total_price_formatted'] }}</p>
                        @endif
                    @else
                        <p class="font-display text-3xl sm:text-4xl text-gold leading-tight">
                            Rp {{ $property['price_formatted'] }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </section>

    {{-- =========================== GALLERY =========================== --}}
    @if(count($images) > 0)
    <section class="bg-slate-900">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 pb-10 sm:pb-14">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2 sm:gap-3">
                <a href="{{ property_image_url($heroImage, 1600, 80) }}" data-gallery="property" data-type="image"
                   class="glightbox group relative block overflow-hidden col-span-1 sm:col-span-2 lg:col-span-2 lg:row-span-2 aspect-[4/3] lg:aspect-auto">
                    <img src="{{ property_thumbnail_url($heroImage, 1200) }}" alt="{{ $property['title'] }}"
                         class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105"
                         width="1200" height="900"
                         fetchpriority="high" decoding="async">
                </a>
                @foreach($thumbImages as $i => $image)
                    @php $isLast = $i === count($thumbImages) - 1 && $remaining > 0; @endphp
                    <a href="{{ property_image_url($image, 1600, 80) }}" data-gallery="property" data-type="image"
                       class="glightbox group relative block overflow-hidden aspect-[4/3]">
                        <img src="{{ property_thumbnail_url($image, 640) }}"
                             alt="{{ $property['title'] }} — foto {{ $i + 2 }}"
                             class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105"
                             width="800" height="600"
                             loading="lazy" decoding="async">
                        @if($isLast)
                            <div class="absolute inset-0 bg-slate-900/60 flex items-center justify-center">
                                <span class="font-display text-2xl text-white">+{{ $remaining }} foto</span>
                            </div>
                        @endif
                    </a>
                @endforeach

                {{-- hidden anchors so the +N overlay still cycles through every photo --}}
                @foreach(array_slice($images, 5) as $i => $image)
                    <a href="{{ property_image_url($image, 1600, 80) }}" data-gallery="property" data-type="image" class="glightbox hidden"></a>
                @endforeach
            </div>
        </div>
    </section>
    @endif

    {{-- =========================== MAIN CONTENT =========================== --}}
    <section class="bg-cream">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 py-12 sm:py-16">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12">

                {{-- ===== Left: Details ===== --}}
                <div class="lg:col-span-8 space-y-10">

                    {{-- Description --}}
                    @if(!empty($sellingPoints) || !empty($property['detail_lainnya']))
                        <div class="bg-white card-shadow p-6 sm:p-10">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Tentang Properti</p>
                            <h2 class="font-display mt-3 text-2xl sm:text-3xl text-slate-900 leading-tight">Mengapa properti ini istimewa</h2>
                            <div class="divider-gold mt-4"></div>

                            @if(!empty($sellingPoints))
                                <ul class="mt-7 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3">
                                    @foreach($sellingPoints as $point)
                                        <li class="flex items-start gap-3 text-sm text-slate-700">
                                            <svg class="w-4 h-4 mt-0.5 text-gold shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            <span>{{ $point }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            @if(!empty($property['detail_lainnya']))
                                <p class="mt-7 text-[15px] leading-relaxed text-slate-700 whitespace-pre-line">{{ $property['detail_lainnya'] }}</p>
                            @endif
                        </div>
                    @endif

                    {{-- Specifications --}}
                    @php
                        $specs = [];
                        if ($hasSpec($property['area'] ?? null))         $specs[] = ['label' => 'Luas Tanah',     'value' => format_number($property['area']) . ' m²'];
                        if ($hasSpec($property['luas_bangunan'] ?? null)) $specs[] = ['label' => 'Luas Bangunan',  'value' => format_number($property['luas_bangunan']) . ' m²'];
                        if ($hasSpec($property['bedrooms'] ?? null))     $specs[] = ['label' => 'Kamar Tidur',    'value' => $property['bedrooms']];
                        if ($hasSpec($property['bathrooms'] ?? null))    $specs[] = ['label' => 'Kamar Mandi',    'value' => $property['bathrooms']];
                        if ($hasSpec($property['floors'] ?? null))       $specs[] = ['label' => 'Jumlah Lantai',  'value' => $property['floors']];
                        if ($hasSpec($property['carport'] ?? null))      $specs[] = ['label' => 'Carport',        'value' => $property['carport']];
                        if ($hasSpec($property['lebar_jalan'] ?? null))  $specs[] = ['label' => 'Lebar Jalan',    'value' => format_number($property['lebar_jalan']) . ' m'];
                        if ($hasSpec($property['lebar_depan'] ?? null))  $specs[] = ['label' => 'Lebar Depan',    'value' => format_number($property['lebar_depan']) . ' m'];
                        if ($hasSpec($property['panjang'] ?? null))      $specs[] = ['label' => 'Panjang',        'value' => format_number($property['panjang']) . ' m'];
                        if ($hasSpec($property['daya_listrik'] ?? null)) $specs[] = ['label' => 'Daya Listrik',   'value' => $property['daya_listrik']];
                        if ($hasSpec($property['air'] ?? null))          $specs[] = ['label' => 'Sumber Air',     'value' => $property['air']];
                        if (!empty($property['hadap_ke']))               $specs[] = ['label' => 'Hadap Ke',       'value' => implode(', ', $property['hadap_ke'])];
                        if ($hasSpec($property['akses_jalan'] ?? null))  $specs[] = ['label' => 'Akses Jalan',    'value' => $property['akses_jalan']];
                        if (!empty($property['hook']))                   $specs[] = ['label' => 'Posisi',         'value' => 'Hook'];
                        if ($hasSpec($property['zona'] ?? null))         $specs[] = ['label' => 'Zona',           'value' => $property['zona']];
                        if ($hasSpec($property['pajak'] ?? null))        $specs[] = ['label' => 'Pajak',          'value' => $property['pajak']];
                    @endphp

                    @if(count($specs) > 0)
                        <div class="bg-white card-shadow p-6 sm:p-10">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Spesifikasi</p>
                            <h2 class="font-display mt-3 text-2xl sm:text-3xl text-slate-900 leading-tight">Detail properti</h2>
                            <div class="divider-gold mt-4"></div>

                            <dl class="mt-7 grid grid-cols-1 sm:grid-cols-2 gap-x-10 gap-y-4">
                                @foreach($specs as $spec)
                                    <div class="flex items-baseline justify-between gap-4 py-2 border-b border-dashed border-slate-200">
                                        <dt class="text-xs sm:text-sm tracking-wider uppercase text-slate-500">{{ $spec['label'] }}</dt>
                                        <dd class="text-sm sm:text-base font-medium text-slate-900 text-right">{{ $spec['value'] }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        </div>
                    @endif

                    {{-- Benefits --}}
                    @if(count($benefits) > 0)
                        <div class="bg-slate-900 text-white p-6 sm:p-10">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Bonus</p>
                            <h2 class="font-display mt-3 text-2xl sm:text-3xl leading-tight">Benefit tambahan</h2>
                            <div class="divider-gold mt-4"></div>
                            <ul class="mt-7 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3">
                                @foreach($benefits as $benefit)
                                    <li class="flex items-start gap-3 text-sm text-slate-200">
                                        <svg class="w-4 h-4 mt-0.5 text-gold shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20 12V8a2 2 0 0 0-2-2h-3.5a2.5 2.5 0 1 0-5 0H6a2 2 0 0 0-2 2v4M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8M4 12h16M12 6v16" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        <span>{{ $benefit }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Floor plans / Denah --}}
                    @if(isset($property['photo_denah']) && count($property['photo_denah']) > 0)
                        <div class="bg-white card-shadow p-6 sm:p-10">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Tata Letak</p>
                            <h2 class="font-display mt-3 text-2xl sm:text-3xl text-slate-900 leading-tight">Denah properti</h2>
                            <div class="divider-gold mt-4"></div>
                            <div class="mt-7 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach($property['photo_denah'] as $i => $denah)
                                    <a href="{{ property_image_url($denah, 1600, 80) }}" data-gallery="denah" data-type="image"
                                       class="glightbox group relative block overflow-hidden aspect-[4/3] bg-slate-50">
                                        <img src="{{ property_thumbnail_url($denah, 800) }}"
                                             alt="Denah {{ $property['title'] }} — {{ $i + 1 }}"
                                             class="w-full h-full object-contain transition-transform duration-500 group-hover:scale-105"
                                             width="800" height="600"
                                             loading="lazy" decoding="async">
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Videos --}}
                    @if(isset($property['videos']) && count($property['videos']) > 0)
                        <div class="bg-white card-shadow p-6 sm:p-10">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Video</p>
                            <h2 class="font-display mt-3 text-2xl sm:text-3xl text-slate-900 leading-tight">Tour properti</h2>
                            <div class="divider-gold mt-4"></div>
                            <div class="mt-7 grid grid-cols-1 sm:grid-cols-2 gap-4">
                                @foreach($property['videos'] as $video)
                                    <video controls muted playsinline preload="none"
                                           class="w-full aspect-video bg-slate-100 object-cover">
                                        <source src="{{ media_url($video) }}" type="video/mp4">
                                        Browser Anda tidak mendukung pemutaran video.
                                    </video>
                                @endforeach
                            </div>
                        </div>
                    @endif

                </div>

                {{-- ===== Right: Sticky Sidebar ===== --}}
                <aside class="lg:col-span-4 space-y-6">
                    <div class="lg:sticky lg:top-28 space-y-6">
                        <div class="bg-slate-900 text-white p-6 sm:p-7">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Tertarik?</p>
                            <p class="font-display mt-3 text-2xl leading-tight">Bicara langsung dengan tim kami.</p>
                            <p class="mt-3 text-sm text-slate-300">Kami siap menjawab pertanyaan Anda dan mengatur survey lokasi.</p>

                            @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp($waText))
<a href="{{ $catalogueContact }}"
                               target="_blank" rel="noopener"
                               class="mt-6 inline-flex items-center justify-center w-full px-5 py-3.5 bg-gold text-slate-900 text-xs font-semibold tracking-[0.2em] uppercase hover:bg-white transition-colors">
                                <i class="fab fa-whatsapp mr-2 text-lg"></i> Chat WhatsApp
                            </a>
@endif
                        </div>

                        <div class="bg-white card-shadow p-6 sm:p-7">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-slate-500">Informasi Properti</p>
                            <ul class="mt-5 space-y-3 text-sm">
                                <li class="flex items-center justify-between border-b border-slate-100 pb-3">
                                    <span class="text-slate-500">ID Properti</span>
                                    <span class="font-medium text-slate-900">#{{ $property['id'] }}</span>
                                </li>
                                @if(!empty($property['type']))
                                    <li class="flex items-center justify-between border-b border-slate-100 pb-3">
                                        <span class="text-slate-500">Tipe</span>
                                        <span class="font-medium text-slate-900">{{ $property['type'] }}</span>
                                    </li>
                                @endif
                                @if(!empty($property['category']))
                                    <li class="flex items-center justify-between border-b border-slate-100 pb-3">
                                        <span class="text-slate-500">Kategori</span>
                                        <span class="font-medium text-slate-900 text-right">{{ $property['category'] }}</span>
                                    </li>
                                @endif
                                @if(isset($property['created_at']))
                                    <li class="flex items-center justify-between">
                                        <span class="text-slate-500">Dipublikasikan</span>
                                        <span class="font-medium text-slate-900">{{ \Illuminate\Support\Carbon::parse($property['created_at'])->format('d M Y') }}</span>
                                    </li>
                                @endif
                            </ul>
                        </div>

                        <div class="bg-white card-shadow p-6 sm:p-7">
                            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-slate-500">Bagikan</p>
                            <div class="mt-4 grid grid-cols-2 gap-2">
                                <a href="https://wa.me/?text={{ urlencode($property['title'] . ' — ' . url()->current()) }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center justify-center gap-2 px-4 py-3 border border-slate-200 text-xs font-semibold tracking-[0.18em] uppercase text-slate-700 hover:border-gold hover:text-gold transition-colors">
                                    <i class="fab fa-whatsapp"></i> WhatsApp
                                </a>
                                <a href="https://www.facebook.com/sharer/sharer.php?u={{ urlencode(url()->current()) }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center justify-center gap-2 px-4 py-3 border border-slate-200 text-xs font-semibold tracking-[0.18em] uppercase text-slate-700 hover:border-gold hover:text-gold transition-colors">
                                    <i class="fab fa-facebook-f"></i> Facebook
                                </a>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </section>

    {{-- =========================== SIMILAR =========================== --}}
    @if(isset($similarProperties) && $similarProperties->count() > 0)
        <section class="bg-white py-16 sm:py-20">
            <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12">
                <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-10 sm:mb-14">
                    <div>
                        <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Anda Mungkin Juga Suka</span>
                        <h2 class="font-display mt-3 text-3xl sm:text-4xl text-slate-900 leading-tight">Properti serupa</h2>
                        <div class="divider-gold mt-5"></div>
                    </div>
                    <a href="/properties" class="hidden sm:inline-flex items-center text-sm font-semibold tracking-wide text-slate-900 hover:text-gold transition-colors">
                        Lihat semua
                        <svg class="ml-2 w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                </div>
                <div class="grid gap-6 sm:gap-8 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach($similarProperties as $similar)
                        @include('partials.home-property-card', [
                            'property' => $similar,
                            'categoryLabel' => $similar['category'] ?? ($similar['type'] ?? 'Properti'),
                        ])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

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
            <span class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">Siap Berkunjung?</span>
            <h2 class="font-display mt-4 text-3xl sm:text-4xl lg:text-5xl leading-tight">
                Atur survey lokasi —
                <span class="italic text-gold">gratis</span>.
            </h2>
            <div class="mt-9 flex flex-col sm:flex-row justify-center gap-3">
                @if ($catalogueContact = \App\Support\CatalogueProfile::whatsapp($waText))
<a href="{{ $catalogueContact }}" target="_blank" rel="noopener"
                   class="inline-flex items-center justify-center px-8 py-4 bg-gold text-slate-900 text-sm font-semibold tracking-[0.15em] uppercase hover:bg-white transition-colors">
                    <i class="fab fa-whatsapp mr-2 text-lg"></i> Chat WhatsApp
                </a>
@endif
                <a href="/properties"
                   class="inline-flex items-center justify-center px-8 py-4 border border-white/40 text-sm font-semibold tracking-[0.15em] uppercase hover:bg-white hover:text-slate-900 transition-colors">
                    Lihat Properti Lainnya
                </a>
            </div>
        </div>
    </section>

@endsection
