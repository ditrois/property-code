@php
    use App\Models\SocialMedia;
    use App\Models\SocialMediaPost;

    $platforms = SocialMedia::all()->keyBy('id');

    $posts = SocialMediaPost::with('creator:id,name')
        ->where('property_id', $getRecord()->id)
        ->latest()
        ->get();
@endphp

@if ($posts->isEmpty())
    <div style="font-size: 14px; color: #6b7280;">Belum ada posting untuk properti ini.</div>
@else
    <div style="display: flex; flex-direction: column; gap: 12px;">
        @foreach ($posts as $post)
            @php
                $links = collect($post->social_media_links ?? [])
                    ->filter(fn ($link) => ! empty($link['link']) && isset($link['social_media_id']))
                    ->map(function ($link) use ($platforms) {
                        $platform = $platforms->get($link['social_media_id']);

                        return [
                            'name' => $platform?->name ?? 'Link',
                            'url' => $link['link'],
                        ];
                    })
                    ->values();
            @endphp
            <div style="background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 14px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                    <div style="font-size: 13px; color: #374151;">
                        <span style="font-weight: 600;">{{ $post->creator?->name ?? '-' }}</span>
                        <span style="color: #6b7280;">· {{ $post->created_at?->diffForHumans() }}</span>
                    </div>
                    @if ($post->status)
                        <span style="display: inline-block; padding: 2px 10px; border-radius: 9999px; font-size: 11px; font-weight: 600; background: #ecfdf5; color: #065f46;">
                            {{ ucfirst($post->status) }}
                        </span>
                    @endif
                </div>

                @if ($links->isEmpty())
                    <div style="font-size: 13px; color: #6b7280;">Tidak ada link.</div>
                @else
                    <div style="display: flex; flex-wrap: wrap; gap: 8px;">
                        @foreach ($links as $link)
                            <a href="{{ $link['url'] }}" target="_blank" rel="noopener"
                               style="display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; font-size: 12px; font-weight: 500; color: #1f2937; background: #f3f4f6; border-radius: 9999px; text-decoration: none;">
                                {{ $link['name'] }}
                                <svg style="width: 12px; height: 12px;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                                </svg>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
