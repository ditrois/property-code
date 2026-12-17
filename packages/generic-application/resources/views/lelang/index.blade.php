@extends('layouts.app')

@php
    $activeKota = $filters['kota'] ?? null;
    $activeCategory = $filters['category'] ?? null;
    $activeSort = $filters['sort'] ?? 'deadline';
    $seoTitle = trim(implode(' ', array_filter([
        'Lelang',
        $activeCategory,
        $activeKota ? 'di ' . $activeKota : 'Bali',
    ]))) . ' — ' . \App\Support\CatalogueProfile::name();
@endphp

@section('title', $seoTitle)
@section('description', 'Daftar lot lelang aset ' . ($activeKota ?: 'Bali') . ' dari KPKNL. ' . \App\Support\CatalogueProfile::name() . ' mendampingi Anda dari pendaftaran sampai balik nama.')
@section('canonical', url()->current())

@section('content')
    <section class="bg-slate-900 text-white">
        <div class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 pt-28 sm:pt-32 pb-10 sm:pb-14">
            <p class="text-[11px] font-semibold tracking-[0.2em] uppercase text-gold">Joki Lelang</p>
            <h1 class="mt-3 text-2xl sm:text-4xl font-semibold leading-tight">Lot lelang {{ $activeKota ?: 'Bali' }}</h1>
            <p class="mt-3 max-w-2xl text-slate-300">
                Aset sitaan KPKNL yang sedang dilelang. Kami dampingi dari pendaftaran akun,
                penyetoran jaminan, sampai dokumen balik nama.
            </p>
        </div>
    </section>

    <section class="max-w-7xl mx-auto px-5 sm:px-8 lg:px-12 py-8 sm:py-12">
        {{-- Filters. A plain GET form: shareable URLs, works without JS, and the
             paginator carries the query string through with withQueryString(). --}}
        <form method="GET" action="{{ route('lelang.index') }}"
              class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}"
                   placeholder="Cari lokasi atau kata kunci"
                   class="rounded-lg border border-slate-300 px-4 py-2.5 lg:col-span-2">

            <select name="kota" class="rounded-lg border border-slate-300 px-4 py-2.5">
                <option value="">Semua kabupaten</option>
                @foreach ($kotaOptions as $kota)
                    <option value="{{ $kota }}" @selected($activeKota === $kota)>{{ $kota }}</option>
                @endforeach
            </select>

            <select name="category" class="rounded-lg border border-slate-300 px-4 py-2.5">
                <option value="">Semua jenis</option>
                @foreach ($categoryOptions as $category)
                    <option value="{{ $category }}" @selected($activeCategory === $category)>{{ $category }}</option>
                @endforeach
            </select>

            <select name="sort" class="rounded-lg border border-slate-300 px-4 py-2.5">
                <option value="deadline" @selected($activeSort === 'deadline')>Batas terdekat</option>
                <option value="termurah" @selected($activeSort === 'termurah')>Harga terendah</option>
                <option value="termahal" @selected($activeSort === 'termahal')>Harga tertinggi</option>
                <option value="terluas" @selected($activeSort === 'terluas')>Luas terbesar</option>
            </select>

            <input type="hidden" name="max_price" value="{{ $filters['max_price'] ?? '' }}">

            <button type="submit"
                    class="rounded-lg bg-slate-900 text-white px-6 py-2.5 font-semibold hover:bg-slate-800 transition-colors sm:col-span-2 lg:col-span-1">
                Terapkan
            </button>
        </form>

        <p class="mt-6 text-sm text-slate-500">{{ $lots->total() }} lot ditemukan</p>

        @if ($lots->isEmpty())
            <div class="mt-8 rounded-xl border border-slate-200 bg-slate-50 p-10 text-center">
                <p class="font-medium text-slate-700">Belum ada lot yang cocok dengan filter ini.</p>
                <a href="{{ route('lelang.index') }}" class="mt-3 inline-block text-slate-900 underline">
                    Lihat semua lot
                </a>
            </div>
        @else
            <div class="mt-8 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                @foreach ($lots as $lot)
                    @include('lelang.partials.card', ['lot' => $lot])
                @endforeach
            </div>

            <div class="mt-10">
                {{-- An explicit view, not the framework default. Livewire swaps
                     AbstractPaginator::$defaultView to livewire::tailwind while a
                     component renders (SupportPagination.php:52-60) and restores
                     it afterwards — but that view emits wire:click handlers
                     instead of hrefs, and this is a plain Blade page with no
                     component to receive them. Naming the view keeps the links
                     real regardless of what else has run. --}}
                {{ $lots->links('pagination::tailwind') }}
            </div>
        @endif
    </section>
@endsection
