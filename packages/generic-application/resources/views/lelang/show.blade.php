@extends('layouts.app')

@php
    $seoTitle = $lot->title . ' — ' . $lot->hargaLimitLabel() . ' | Lelang ' . \App\Support\CatalogueProfile::name();
    $seoDesc = trim(implode(' · ', array_filter([
        $lot->luasAreLabel(),
        $lot->locationLabel,
        $lot->hasPrice() ? $lot->hargaLimitLabel() : null,
    ]))) . '. Pendampingan lelang oleh ' . \App\Support\CatalogueProfile::name() . '.';
@endphp

@section('title', $seoTitle)
@section('description', mb_substr($seoDesc, 0, 300))
@section('og_type', 'article')

@push('styles')
    <script type="application/ld+json">
    {!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => url('/')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Lelang', 'item' => route('lelang.index')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $lot->title, 'item' => route('lelang.show', $lot->slug)],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
    <script type="application/ld+json">
    {!! json_encode(array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        '@id' => route('lelang.show', $lot->slug) . '#lot',
        'name' => $lot->title,
        'description' => mb_substr($seoDesc, 0, 300),
        'url' => route('lelang.show', $lot->slug),
        'image' => array_map(fn ($p) => property_image_url($p, 1600, 80), $lot->photos),
        // No offer when there is no published limit — a price of 0 would be a
        // lie, and Google treats a malformed Offer as a reason to drop the
        // whole item.
        'offers' => $lot->hasPrice() ? array_filter([
            '@type' => 'Offer',
            'price' => $lot->hargaLimit,
            'priceCurrency' => 'IDR',
            'availability' => $lot->isEnded
                ? 'https://schema.org/SoldOut'
                : 'https://schema.org/InStock',
            'priceValidUntil' => $lot->publishedDeadline?->toDateString(),
            'url' => route('lelang.show', $lot->slug),
        ]) : null,
    ])) !!}
    </script>
@endpush
@if ($lot->coverPhoto())
    @section('og_image', property_image_url($lot->coverPhoto(), 1200, 80))
@endif

@section('content')
    <section class="bg-slate-900 text-white">
        <div class="max-w-5xl mx-auto px-5 sm:px-8 pt-28 sm:pt-32 pb-10 sm:pb-14">
            <a href="{{ route('lelang.index') }}"
               class="inline-flex items-center text-[11px] font-semibold tracking-[0.2em] uppercase text-slate-300 hover:text-gold transition-colors">
                <svg class="w-3.5 h-3.5 mr-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 12H5M12 19l-7-7 7-7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Semua Lot Lelang
            </a>

            @if ($lot->isEnded)
                <p class="inline-block rounded-full bg-amber-500/15 text-amber-300 px-4 py-1.5 text-[11px] font-semibold tracking-[0.2em] uppercase">
                    Lelang sudah selesai
                </p>
            @endif

            <h1 class="mt-4 text-2xl sm:text-4xl font-semibold leading-tight">{{ $lot->title }}</h1>

            @if ($lot->locationLabel)
                <p class="mt-3 text-slate-300">{{ implode(', ', $lot->locationChain) }}</p>
            @endif

            <div class="mt-6 flex flex-wrap items-baseline gap-x-6 gap-y-2">
                <span class="text-xl sm:text-2xl font-semibold text-gold">{{ $lot->hargaLimitLabel() }}</span>
                @if ($lot->hargaLimitPerAreLabel())
                    <span class="text-slate-300">{{ $lot->hargaLimitPerAreLabel() }}</span>
                @endif
            </div>
        </div>
    </section>

    <section class="max-w-5xl mx-auto px-5 sm:px-8 py-10 sm:py-14">
        {{-- Photos. These are absolute URLs (S3-mirrored by LelangPhotoMirror),
             not storage keys, so property_image_url()'s resize pipeline does not
             apply — they are served at their original size for now. --}}
        @if ($lot->photos !== [])
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach ($lot->photos as $i => $photo)
                    <img src="{{ property_image_url($photo, $i === 0 ? 1200 : 600, 80) }}"
                         alt="{{ $lot->title }} — foto {{ $i + 1 }}"
                         loading="{{ $i === 0 ? 'eager' : 'lazy' }}"
                         decoding="async"
                         width="{{ $i === 0 ? 1200 : 600 }}" height="{{ $i === 0 ? 900 : 450 }}"
                         class="w-full h-64 object-cover rounded-lg bg-slate-100 {{ $i === 0 ? 'sm:col-span-2 sm:h-96' : '' }}">
                @endforeach
            </div>
        @else
            <div class="rounded-lg bg-slate-100 h-64 flex items-center justify-center text-slate-500">
                Foto belum tersedia
            </div>
        @endif

        <dl class="mt-10 grid grid-cols-1 sm:grid-cols-2 gap-x-10 gap-y-4">
            @if ($lot->luasAreLabel())
                <div class="flex justify-between border-b border-slate-200 pb-3">
                    <dt class="text-slate-500">Luas</dt>
                    <dd class="font-medium">{{ $lot->luasAreLabel() }} ({{ format_number($lot->luasM2) }} m²)</dd>
                </div>
            @endif

            <div class="flex justify-between border-b border-slate-200 pb-3">
                <dt class="text-slate-500">Harga limit</dt>
                <dd class="font-medium">{{ $lot->hargaLimitLabel() }}</dd>
            </div>

            @if ($lot->hargaLimitPerAreLabel())
                <div class="flex justify-between border-b border-slate-200 pb-3">
                    <dt class="text-slate-500">Harga per are</dt>
                    <dd class="font-medium">{{ $lot->hargaLimitPerAreLabel() }}</dd>
                </div>
            @endif

            @if ($lot->publishedDeadline)
                <div class="flex justify-between border-b border-slate-200 pb-3">
                    <dt class="text-slate-500">{{ $lot->isEnded ? 'Batas penawaran (lewat)' : 'Batas penawaran' }}</dt>
                    <dd class="font-medium">{{ $lot->publishedDeadline->translatedFormat('j F Y') }}</dd>
                </div>
            @endif
        </dl>

        @if ($lot->isEnded || $whatsappUrl)
            <div class="mt-10 rounded-xl bg-slate-50 border border-slate-200 p-6 sm:p-8">
                @if ($lot->isEnded)
                    <p class="text-slate-600">Lot ini sudah selesai dilelang.</p>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('lelang.index', array_filter(['kota' => $lot->locationChain[count($lot->locationChain) - 1] ?? null])) }}"
                           class="inline-flex items-center rounded-lg bg-slate-900 text-white px-6 py-3 font-semibold hover:bg-slate-800 transition-colors">
                            Cari lot serupa
                        </a>
                        @if ($whatsappUrl)
                            <a href="{{ $whatsappUrl }}" rel="nofollow"
                               class="inline-flex items-center rounded-lg border border-slate-300 px-6 py-3 font-semibold hover:border-slate-500 transition-colors">
                                Tanya via WhatsApp
                            </a>
                        @endif
                    </div>
                @else
                    <p class="text-slate-600">Butuh pendampingan untuk ikut lelang lot ini?</p>
                    <a href="{{ $whatsappUrl }}" rel="nofollow"
                       class="mt-4 inline-flex items-center rounded-lg bg-slate-900 text-white px-6 py-3 font-semibold hover:bg-slate-800 transition-colors">
                        Tanya lot ini via WhatsApp
                    </a>
                @endif
            </div>
        @endif
    </section>
@endsection
