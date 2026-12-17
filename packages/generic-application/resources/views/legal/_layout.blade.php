{{-- Shared structural shell for legal pages: hero band + sticky language switcher + prose body. --}}
@extends('layouts.app')

@section('content')
    <section class="bg-slate-900 text-white pt-32 pb-16 sm:pt-40 sm:pb-20">
        <div class="max-w-3xl mx-auto px-5 sm:px-8">
            <p class="text-[11px] font-semibold tracking-[0.25em] uppercase text-gold">{{ $eyebrow ?? 'Legal' }}</p>
            <h1 class="font-display text-3xl sm:text-4xl mt-4">{{ $heading ?? 'Legal' }}</h1>
            <p class="mt-3 text-sm text-slate-300">
                Berlaku sejak / Effective: <strong>{{ $effective ?? '2026-05-16' }}</strong>
            </p>

            <div class="mt-8 inline-flex items-center border border-white/15 text-xs tracking-[0.15em] uppercase">
                <a href="#en" class="px-4 py-2 hover:bg-gold hover:text-slate-900 transition-colors border-r border-white/15">English</a>
                <a href="#id" class="px-4 py-2 hover:bg-gold hover:text-slate-900 transition-colors">Bahasa Indonesia</a>
            </div>
        </div>
    </section>

    <section class="bg-white">
        <div class="max-w-3xl mx-auto px-5 sm:px-8 py-12 sm:py-16">
            @yield('legal-content')

            <hr class="my-12 border-slate-200">

            <div class="text-sm text-slate-600">
                <p>
                    Other documents: <a href="{{ route('legal.privacy') }}" class="underline hover:text-slate-900">Privacy Policy</a>,
                    <a href="{{ route('legal.terms') }}" class="underline hover:text-slate-900">Terms of Service</a>,
                    <a href="{{ route('legal.data-deletion') }}" class="underline hover:text-slate-900">Data Deletion Instructions</a>.
                </p>
            </div>
        </div>
    </section>
@endsection

@push('styles')
<style>
    .legal-prose h2 { font-family: 'Fraunces', Georgia, serif; font-size: 1.5rem; margin-top: 2.5rem; margin-bottom: .75rem; color: #0f172a; }
    .legal-prose h3 { font-weight: 600; font-size: 1rem; margin-top: 1.75rem; margin-bottom: .5rem; color: #0f172a; }
    .legal-prose p, .legal-prose li { color: #334155; font-size: .9375rem; line-height: 1.7; }
    .legal-prose p { margin-bottom: 1rem; }
    .legal-prose ul { list-style: disc; padding-left: 1.25rem; margin-bottom: 1rem; }
    .legal-prose li { margin-bottom: .375rem; }
    .legal-prose a { color: #c9a36a; text-decoration: underline; }
    .legal-prose a:hover { color: #0f172a; }
    .legal-prose strong { color: #0f172a; }
    .legal-prose .lang-anchor { scroll-margin-top: 6rem; }
    .legal-prose .lang-divider {
        border: 0; border-top: 1px solid #e2e8f0;
        margin: 3rem 0;
    }
</style>
@endpush
