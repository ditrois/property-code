@php
    $record = $getRecord();
    $photoCount = is_array($record->photos) ? count(array_filter($record->photos)) : 0;
    $videoCount = is_array($record->video)
        ? collect($record->video)->filter(fn ($v) => ! empty($v) && ! preg_match('#^https?://#i', (string) $v))->count()
        : 0;
    $total = $photoCount + $videoCount;
@endphp

@if($total > 0)
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap; padding: 0.75rem 1rem; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.5rem; margin-bottom: 1.5rem;">
        <div style="display: flex; align-items: center; gap: 0.5rem; color: #1e3a8a; font-size: 0.875rem;">
            <span style="font-size: 1.25rem;">📦</span>
            <span style="font-weight: 500;">Download semua media (Foto &amp; Video)</span>
            <span style="color: #3b82f6;">— {{ $photoCount }} foto, {{ $videoCount }} video</span>
        </div>
        <a href="{{ route('properties.media.download', ['property' => $record, 'category' => 'all-media']) }}"
           style="display: inline-flex; align-items: center; gap: 0.375rem; background: #2563eb; color: white; padding: 0.5rem 1rem; border-radius: 0.375rem; text-decoration: none; font-size: 0.875rem; white-space: nowrap;"
           title="Download semua foto dan video">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                <polyline points="7 10 12 15 17 10"></polyline>
                <line x1="12" y1="15" x2="12" y2="3"></line>
            </svg>
            Download semua ({{ $total }})
        </a>
    </div>
@endif
