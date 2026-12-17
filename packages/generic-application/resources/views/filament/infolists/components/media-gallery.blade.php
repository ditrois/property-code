@php
    use Illuminate\Support\Facades\Storage;
    
    $photos = is_string($getState()) ? json_decode($getState(), true) : $getState();
    $photos = is_array($photos) ? $photos : [];
@endphp

@if(count($photos) > 0)
    @php
        $downloadCategory = $downloadCategory ?? $getName();
        $downloadUrl = route('properties.media.download', ['property' => $getRecord(), 'category' => $downloadCategory]);
    @endphp
    <div style="margin-bottom: 2rem;">
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 1rem;">
            <h3 style="font-size: 1.125rem; font-weight: 500; margin: 0; color: #1f2937;">{{ $getLabel() }}</h3>
            <a href="{{ $downloadUrl }}"
               style="display: inline-flex; align-items: center; gap: 0.375rem; background: #2563eb; color: white; padding: 0.375rem 0.75rem; border-radius: 0.375rem; text-decoration: none; font-size: 0.8125rem; white-space: nowrap;"
               title="Download semua {{ $getLabel() }}">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="7 10 12 15 17 10"></polyline>
                    <line x1="12" y1="15" x2="12" y2="3"></line>
                </svg>
                Download semua ({{ count($photos) }})
            </a>
        </div>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1rem; margin: 0 -0.5rem;">
            @foreach($photos as $photoIndex => $photo)
                @php
                    $imageUrl = isset(\App\Http\Controllers\PropertyMediaDownloadController::PRIVATE_PREFIXES[$downloadCategory])
                        ? route('properties.media.private', ['property' => $getRecord(), 'category' => $downloadCategory, 'photo' => $photoIndex])
                        : media_url($photo);
                @endphp
                
                <div style="position: relative; border-radius: 0.5rem; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1); transition: all 0.2s ease; background: #f8fafc;">
                    <a href="{{ $imageUrl }}" data-fancybox="gallery" style="display: block; position: relative; padding-top: 75%;">
                        <img 
                            src="{{ $imageUrl }}" 
                            alt="Property photo"
                            style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: cover;"
                            loading="lazy"
                            onerror="this.onerror=null; this.parentElement.innerHTML='<div style=\'position:absolute;top:0;left:0;right:0;bottom:0;display:flex;flex-direction:column;align-items:center;justify-content:center;background:#f8fafc;color:#ef4444;padding:1rem;text-align:center;\'><svg xmlns=\'http://www.w3.org/2000/svg\' width=\'24\' height=\'24\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'currentColor\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\' class=\'w-8 h-8 mb-2\'><circle cx=\'12\' cy=\'12\' r=\'10\'/><line x1=\'12\' y1=\'8\' x2=\'12\' y2=\'12\'/><line x1=\'12\' y1=\'16\' x2=\'12.01\' y2=\'16\'/></svg>Image failed to load<br><a href=\'{{ $imageUrl }}\' target=\'_blank\' style=\'color:#3b82f6;text-decoration:none;font-size:0.875rem;margin-top:0.5rem;display:inline-flex;align-items:center;gap:0.25rem;\'><svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'currentColor\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'><path d=\'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6\'/><polyline points=\'15 3 21 3 21 9\'/><line x1=\'10\' y1=\'14\' x2=\'21\' y2=\'3\'/></svg>Open in new tab</a></div>';"
                        >
                    </a>
                </div>
            @endforeach
        </div>
    </div>
@else
    <div style="color: #6b7280; font-style: italic; padding: 1rem; background: #f8fafc; border-radius: 0.375rem; text-align: center;">
        No media available
    </div>
@endif

@push('styles')
<style>
    @media (hover: hover) {
        .fancybox__container {
            --fancybox-bg: rgba(0, 0, 0, 0.85);
            --fancybox-thumbs-bg: rgba(0, 0, 0, 0.2);
        }
        .fancybox__thumbs .carousel__slide {
            padding: 8px;
        }
        .fancybox__thumbs .carousel__slide .fancybox__thumb::after {
            border: 2px solid #3b82f6;
        }
    }
</style>
@endpush
