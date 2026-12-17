@php
    $locationParts = explode(' → ', $property['location'] ?? '');
    $locationDisplay = count($locationParts) > 1
        ? $locationParts[count($locationParts) - 1] . ', ' . $locationParts[count($locationParts) - 2]
        : ($property['location'] ?? 'Bali');
    $type = $property['type'] ?? null;
    $categoryLabel = $categoryLabel ?? ($type ?? 'Properti');
@endphp

<a href="{{ route('properties.show', $property['slug'] ?? $property['id']) }}"
   data-property-id="{{ $property['id'] }}"
   class="group flex flex-col bg-white card-shadow card-shadow-hover transition-shadow duration-300">
    <div class="relative overflow-hidden aspect-[4/3]">
        <img class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105"
             src="{{ property_thumbnail_url($property['image'], 800) }}"
             alt="{{ $property['title'] }}"
             width="800" height="600"
             loading="lazy"
             decoding="async">

        <div class="absolute top-4 left-4 flex gap-2">
            <span class="px-3 py-1.5 bg-white/95 backdrop-blur text-[10px] font-semibold tracking-[0.18em] uppercase text-slate-900">
                {{ $categoryLabel }}
            </span>
            @if($type)
                <span class="px-3 py-1.5 bg-slate-900/85 backdrop-blur text-[10px] font-semibold tracking-[0.18em] uppercase text-white">
                    {{ $type }}
                </span>
            @endif
        </div>
    </div>

    <div class="p-5 sm:p-6 flex-1 flex flex-col">
        <div class="flex items-center text-[11px] tracking-[0.18em] uppercase text-slate-500">
            <svg class="w-3.5 h-3.5 mr-1.5 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 10c0 7-9 13-9 13S3 17 3 10a9 9 0 1 1 18 0z" stroke-linecap="round" stroke-linejoin="round"/><circle cx="12" cy="10" r="3"/></svg>
            <span class="truncate">{{ $locationDisplay }}</span>
        </div>

        <h3 class="font-display mt-3 text-xl sm:text-2xl leading-snug text-slate-900 line-clamp-2 group-hover:text-gold transition-colors">
            {{ $property['title'] }}
        </h3>

        @if(!empty($property['description']))
            <p class="mt-2 text-sm leading-relaxed text-slate-600 line-clamp-2">
                {{ Str::limit($property['description'], 90) }}
            </p>
        @endif

        @php
            $hasSpecs = !empty($property['bedrooms']) || !empty($property['bathrooms']) || !empty($property['area']);
        @endphp
        @if($hasSpecs)
            <div class="mt-4 flex items-center gap-5 text-xs text-slate-600">
                @if(!empty($property['bedrooms']))
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 17v-3a4 4 0 0 1 4-4h12a4 4 0 0 1 4 4v3M2 17h20M6 10V7a3 3 0 0 1 3-3h6a3 3 0 0 1 3 3v3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        {{ $property['bedrooms'] }}
                    </span>
                @endif
                @if(!empty($property['bathrooms']))
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M4 12V6a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v1M2 12h20v3a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5v-3zM6 20l-1 2M18 20l1 2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        {{ $property['bathrooms'] }}
                    </span>
                @endif
                @if(!empty($property['area']))
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="1"/><path d="M3 9h18M9 3v18" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        {{ rtrim(rtrim(number_format($property['area'], 2, '.', ','), '0'), '.') }} m²
                    </span>
                @endif
            </div>
        @endif

        <div class="mt-5 pt-5 border-t border-slate-100 flex items-end justify-between gap-3">
            <div>
                @if($property['hide_price'] ?? false)
                    <p class="font-display text-xl text-slate-900">Hubungi kami untuk harga</p>
                @elseif(($property['price_per'] ?? null) === 'are')
                    <p class="font-display text-xl sm:text-2xl text-slate-900 leading-tight">
                        Rp {{ $property['price_formatted'] }}
                        <span class="text-sm font-sans text-slate-500 font-normal">/ are</span>
                    </p>
                    @if(!empty($property['total_price']))
                        <p class="mt-1 text-xs text-slate-500">Total: Rp {{ $property['total_price_formatted'] }}</p>
                    @endif
                @else
                    <p class="font-display text-xl sm:text-2xl text-slate-900 leading-tight">
                        Rp {{ $property['price_formatted'] }}
                    </p>
                @endif
            </div>
            <span class="shrink-0 inline-flex items-center text-[11px] font-semibold tracking-[0.18em] uppercase text-gold group-hover:text-slate-900 transition-colors">
                Detail
                <svg class="ml-1.5 w-3.5 h-3.5 transition-transform group-hover:translate-x-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
        </div>
    </div>
</a>
