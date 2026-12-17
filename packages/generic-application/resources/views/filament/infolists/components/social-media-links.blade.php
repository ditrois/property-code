@php
    use App\Models\SocialMedia;

    // Platform color mapping
    $getPlatformColor = function($platformName) {
        return match(strtolower($platformName)) {
            'facebook' => '#1877F2',
            'twitter', 'x' => '#000000',
            'instagram' => '#E1306C',
            'linkedin' => '#0077B5',
            'youtube' => '#FF0000',
            'tiktok' => '#111111',
            'pinterest' => '#E60023',
            default => '#555555',
        };
    };

    $platforms = SocialMedia::all()->keyBy('id');

    $links = collect($socialMediaLinks)
        ->filter(fn($link) => !empty($link['link']) && isset($link['social_media_id']))
        ->map(function($link) use ($platforms, $getPlatformColor) {
            $platform = $platforms->get($link['social_media_id']);
            return $platform ? [
                'name' => $platform->name,
                'icon' => $platform->icon ?? 'heroicon-o-globe',
                'url' => $link['link'],
                'color' => $getPlatformColor($platform->name)
            ] : null;
        })
        ->filter()
        ->values();
@endphp

@if($links->isNotEmpty())
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px;">
        @foreach($links as $link)
            <a href="{{ $link['url'] }}" 
               target="_blank"
               style="
                   display: flex;
                   align-items: center;
                   padding: 12px;
                   background-color: #fff;
                   border: 1px solid #e5e7eb;
                   border-radius: 8px;
                   text-decoration: none;
                   box-shadow: 0 1px 2px rgba(0,0,0,0.05);
                   transition: box-shadow 0.2s ease;
               "
               onmouseover="this.style.boxShadow='0 2px 6px rgba(0,0,0,0.15)'"
               onmouseout="this.style.boxShadow='0 1px 2px rgba(0,0,0,0.05)'"
            >
                <div style="
                    padding: 8px;
                    border-radius: 6px;
                    background-color: {{ $link['color'] }}10;
                    color: {{ $link['color'] }};
                    margin-right: 12px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    width: 36px;
                    height: 36px;
                ">
                    <x-dynamic-component :component="$link['icon']" style="width: 20px; height: 20px;" />
                </div>
                <div style="flex: 1; min-width: 0;">
                    <p style="font-size: 14px; font-weight: 600; color: #111; margin: 0;">
                        {{ $link['name'] }}
                    </p>
                    <p style="font-size: 12px; color: #666; margin: 2px 0 0 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                        {{ parse_url($link['url'], PHP_URL_HOST) }}
                    </p>
                </div>
                <svg style="width: 16px; height: 16px; color: #9ca3af; flex-shrink: 0; margin-left: 8px; transition: color 0.2s ease;" 
                     onmouseover="this.style.color='#4b5563'" 
                     onmouseout="this.style.color='#9ca3af'"
                     fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                </svg>
            </a>
        @endforeach
    </div>
@else
    <p style="font-size: 14px; color: #777;">No social media links available.</p>
@endif
