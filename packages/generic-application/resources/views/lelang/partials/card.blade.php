{{-- One lot in the /lelang grid. Takes a LelangPublicLot, never an Auction. --}}
<a href="{{ route('lelang.show', $lot->slug) }}"
   class="group flex flex-col rounded-xl border border-slate-200 overflow-hidden bg-white hover:border-slate-400 hover:shadow-lg transition-all">
    @if ($lot->coverPhoto())
        <img src="{{ property_image_url($lot->coverPhoto(), 600, 75) }}"
             alt="{{ $lot->title }}"
             loading="lazy"
             decoding="async"
             width="600" height="384"
             class="w-full h-48 object-cover bg-slate-100">
    @else
        <div class="w-full h-48 bg-slate-100 flex items-center justify-center text-slate-400 text-sm">
            Foto belum tersedia
        </div>
    @endif

    <div class="flex flex-col flex-1 p-5">
        <h2 class="font-semibold leading-snug text-slate-900 group-hover:text-slate-700">
            {{ $lot->title }}
        </h2>

        @if ($lot->locationLabel)
            <p class="mt-1.5 text-sm text-slate-500">{{ $lot->locationLabel }}</p>
        @endif

        <div class="mt-4 flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="font-semibold text-slate-900">{{ $lot->hargaLimitLabel() }}</span>
            @if ($lot->hargaLimitPerAreLabel())
                <span class="text-sm text-slate-500">{{ $lot->hargaLimitPerAreLabel() }}</span>
            @endif
        </div>

        <div class="mt-auto pt-4 flex items-center justify-between text-sm text-slate-500">
            <span>{{ $lot->luasAreLabel() ?? '—' }}</span>
            @if ($lot->publishedDeadline)
                <span>s/d {{ $lot->publishedDeadline->translatedFormat('j M Y') }}</span>
            @endif
        </div>
    </div>
</a>
