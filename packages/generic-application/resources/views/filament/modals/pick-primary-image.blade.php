@php
    /** @var \App\Models\Property $record */
    $images = \App\Support\PropertyPrimaryImage::gridItems($record);
    $current = $record->primary_image;
@endphp

{{--
    Scoped CSS rather than Tailwind utilities: the Filament panel ships a
    pre-built stylesheet whose JIT scanner never sees this view, so utility
    classes used here would not exist in the final bundle.
--}}
<style>
    .pgu-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: 1rem;
    }

    .pgu-item {
        display: block;
        width: 100%;
        padding: 0;
        border: 2px solid rgb(229 231 235);
        border-radius: 12px;
        background: #fff;
        cursor: pointer;
        text-align: left;
        overflow: hidden;
        transition: border-color 120ms ease;
    }
    .dark .pgu-item { background: rgb(17 24 39); border-color: rgb(55 65 81); }
    .pgu-item:hover { border-color: rgb(37 99 235); }
    .pgu-item.is-current { border-color: rgb(37 99 235); }

    /* contain, not cover: the whole picture, never a crop. */
    .pgu-item img {
        display: block;
        width: 100%;
        height: 220px;
        object-fit: contain;
        background: rgb(243 244 246);
    }
    .dark .pgu-item img { background: rgb(31 41 55); }

    .pgu-meta { padding: 0.625rem 0.75rem; }
    .pgu-meta strong { display: block; font-size: 0.875rem; color: rgb(15 23 42); }
    .dark .pgu-meta strong { color: #fff; }
    .pgu-meta small { display: block; font-size: 0.75rem; color: rgb(107 114 128); word-break: break-all; }

    .pgu-badge {
        display: inline-block; margin-top: 0.375rem;
        padding: 0.125rem 0.5rem; border-radius: 9999px;
        font-size: 0.6875rem; font-weight: 600;
        background: rgb(219 234 254); color: rgb(30 64 175);
    }
    .dark .pgu-badge { background: rgb(30 58 138); color: rgb(191 219 254); }

    .pgu-empty { font-size: 0.875rem; color: rgb(107 114 128); }
</style>

@if (empty($images))
    <p class="pgu-empty">Properti ini belum punya foto atau denah, jadi belum ada yang bisa dipilih.</p>
@else
    <div class="pgu-grid">
        @foreach ($images as $image)
            <button
                type="button"
                class="pgu-item {{ $current === $image['path'] ? 'is-current' : '' }}"
                wire:click="setPrimaryImage({{ $record->getKey() }}, @js($image['path']))"
                wire:loading.attr="disabled"
            >
                <img src="{{ $image['url'] }}" alt="{{ $image['label'] }}">
                <span class="pgu-meta">
                    <strong>{{ $image['label'] }}</strong>
                    <small>{{ $image['filename'] }}</small>
                    @if ($current === $image['path'])
                        <span class="pgu-badge">Gambar utama saat ini</span>
                    @endif
                </span>
            </button>
        @endforeach
    </div>
@endif
