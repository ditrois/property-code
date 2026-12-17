@php
    use Illuminate\Support\Facades\Storage;
    use Illuminate\Support\Str;
    
    $mediaItems = $getState();
    $processedItems = [];
    
    // Ensure we have an array of items
    if (is_string($mediaItems)) {
        $mediaItems = [$mediaItems];
    } elseif (!is_array($mediaItems)) {
        $mediaItems = [];
    }
    
    // Determine media type based on component name
    $mediaType = strtolower(str_replace(' ', '-', $getLabel()));
    $isVideo = str_contains($mediaType, 'video');
    $isShm = str_contains($mediaType, 'shm');
    $isDenah = str_contains($mediaType, 'denah');
    
    // Process each media item
    foreach ($mediaItems as $item) {
        if (empty($item)) continue;

        // Preserve the raw S3 object key so we can later mint a signed
        // download URL with Content-Disposition: attachment (iPhone Safari
        // ignores the HTML download attribute on cross-origin URLs, so the
        // only way to force a download is via the response header from S3).
        $isAbsolute = is_string($item) && preg_match('#^https?://#i', $item);
        $originalPath = \App\Support\MediaStorage::ownedKey($item);
        $url = media_url($item);

        $processedItems[] = [
            'url' => $url,
            'originalPath' => $originalPath,
            'isVideo' => $isVideo,
            'isYoutube' => $isVideo && (str_contains($url, 'youtube.com') || str_contains($url, 'youtu.be')),
            'fileExtension' => function($u) {
                $path = parse_url($u, PHP_URL_PATH);
                return $path ? strtoupper(pathinfo($path, PATHINFO_EXTENSION)) : 'FILE';
            }
        ];
    }
    
    // Define icon and color based on media type
    $icon = $isVideo ? '🎥' : ($isShm ? '📜' : ($isDenah ? '📐' : '🖼️'));
    $bgColor = $isVideo ? 'bg-blue-50' : ($isShm ? 'bg-amber-50' : ($isDenah ? 'bg-green-50' : 'bg-gray-50'));
    $borderColor = $isVideo ? 'border-blue-200' : ($isShm ? 'border-amber-200' : ($isDenah ? 'border-green-200' : 'border-gray-200'));
    
    // Get file extension helper
    function getFileExtension($url) {
        $path = parse_url($url, PHP_URL_PATH);
        return $path ? strtoupper(pathinfo($path, PATHINFO_EXTENSION)) : 'FILE';
    }
@endphp

@if(count($processedItems) > 0)
    <div style="margin-bottom: 2.5rem;" class="media-section">
        <div style="display: flex; align-items: center; margin-bottom: 1rem; gap: 0.75rem;">
            <span style="font-size: 1.5rem; line-height: 1;">{{ $icon }}</span>
            <h3 style="font-size: 1.125rem; font-weight: 500; color: #1f2937; margin: 0;">{{ $getLabel() }}</h3>
            <span style="margin-left: auto; font-size: 0.875rem; color: #6b7280; background: #f3f4f6; padding: 0.25rem 0.75rem; border-radius: 9999px;">
                {{ count($processedItems) }} {{ Str::plural('item', count($processedItems)) }}
            </span>
            @php
                $downloadableCount = collect($processedItems)->filter(fn ($i) => ! empty($i['originalPath']))->count();
            @endphp
            @if($isVideo && $downloadableCount > 0)
                <a href="{{ route('properties.media.download', ['property' => $getRecord(), 'category' => 'video']) }}"
                   style="display: inline-flex; align-items: center; gap: 0.375rem; background: #2563eb; color: white; padding: 0.375rem 0.75rem; border-radius: 0.375rem; text-decoration: none; font-size: 0.8125rem; white-space: nowrap;"
                   title="Download semua video">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                        <polyline points="7 10 12 15 17 10"></polyline>
                        <line x1="12" y1="15" x2="12" y2="3"></line>
                    </svg>
                    Download semua ({{ $downloadableCount }})
                </a>
            @endif
        </div>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.5rem;">
            @foreach($processedItems as $index => $mediaItem)
                @php
                    $mediaUrl = $mediaItem['url'];
                    $isYoutube = $mediaItem['isYoutube'];
                    $isVideoFile = $mediaItem['isVideo'] && !$isYoutube;
                    $fileExtension = is_callable($mediaItem['fileExtension']) ? $mediaItem['fileExtension']($mediaUrl) : 'FILE';
                    $videoId = '';
                    
                    if ($isYoutube) {
                        preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $mediaUrl, $matches);
                        $videoId = $matches[1] ?? '';
                    }
                    
                    // Additional check for video files by extension and path
                    $videoExtensions = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'wmv', 'flv', 'mkv', 'mpg', 'mpeg', '3gp'];
                    $urlPath = parse_url($mediaUrl, PHP_URL_PATH);
                    $extension = $urlPath ? strtolower(pathinfo($urlPath, PATHINFO_EXTENSION)) : '';
                    
                    // Check if URL contains video-related paths or extensions
                    $urlLower = strtolower($mediaUrl);
                    $isVideoPath = str_contains($urlLower, '/video/') || 
                                 str_contains($urlLower, '/videos/') ||
                                 in_array($extension, $videoExtensions);
                    
                    // If it's a video section or has video extension/path, treat as video
                    if (($isVideo || $isVideoPath) && !$isYoutube) {
                        $isVideoFile = true;
                        $isVideoByExtension = true;
                    }
                @endphp
                
                <div style="border-radius: 0.75rem; overflow: hidden; box-shadow: 0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06); border: 1px solid #e5e7eb; transition: transform 0.2s ease, box-shadow 0.2s ease; background: white;" 
                     onmouseover="this.style.transform='translateY(-4px)'; this.style.boxShadow='0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -2px rgba(0,0,0,0.05)';" 
                     onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06)';">
                    
                    @if($isYoutube && $videoId)
                        <!-- YouTube Video -->
                        <div style="position: relative; padding-bottom: 56.25%; background: #000;">
                            <iframe 
                                src="https://www.youtube.com/embed/{{ $videoId }}?rel=0&modestbranding=1" 
                                style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border: 0;" 
                                title="{{ $getLabel() }} {{ $index + 1 }}" 
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" 
                                allowfullscreen>
                            </iframe>
                        </div>
                    @elseif($isVideoFile || $isVideoByExtension)
                        <!-- Video File -->
                        <div style="position: relative; padding-bottom: 56.25%; background: #000;">
                            <video 
                                controls 
                                style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: contain;"
                                preload="metadata"
                                onerror="handleVideoError(this, '{{ $mediaUrl }}')"
                                onloadedmetadata="console.log('Video metadata loaded:', this.videoWidth, 'x', this.videoHeight)"
                                onerror="console.error('Video error:', this.error)"
                            >
                                @php
                                    // Map file extensions to MIME types
                                    $mimeTypes = [
                                        'mp4' => 'video/mp4',
                                        'webm' => 'video/webm',
                                        'ogg' => 'video/ogg',
                                        'mov' => 'video/quicktime',
                                        'avi' => 'video/x-msvideo',
                                        'wmv' => 'video/x-ms-wmv',
                                        'flv' => 'video/x-flv',
                                        'mkv' => 'video/x-matroska',
                                        'mpg' => 'video/mpeg',
                                        'mpeg' => 'video/mpeg',
                                        '3gp' => 'video/3gpp'
                                    ];
                                    
                                    // Try to get MIME type from extension first, then fall back to file info
                                    $mimeType = $mimeTypes[strtolower($extension)] ?? 
                                              (function_exists('mime_content_type') ? @mime_content_type($mediaUrl) : 'video/mp4');
                                              
                                    // Fallback to a default MIME type if we couldn't determine it
                                    $mimeType = $mimeType ?: 'video/mp4';
                                    
                                    // Force video type for known video paths
                                    if (str_contains(strtolower($mediaUrl), '/video/')) {
                                        $mimeType = 'video/mp4';
                                    }
                                @endphp
                                <source src="{{ $mediaUrl }}" type="{{ $mimeType }}" data-original-src="{{ $mediaUrl }}">
                                Your browser does not support the video tag. <a href="{{ $mediaUrl }}" target="_blank" style="color: #3b82f6;">Open video</a>
                            </video>
                            @php
                                // Build a signed download URL when we still have the raw S3 key.
                                // iOS Safari ignores the HTML `download` attribute on cross-origin
                                // URLs and just plays the video inline — the only reliable forcing
                                // mechanism is Content-Disposition: attachment served BY S3, which
                                // is what `ResponseContentDisposition` sets on the pre-signed URL.
                                $downloadFilename = 'property-video-' . ($index + 1) . '.' . (strtolower($extension) ?: 'mp4');
                                $downloadHref = $mediaUrl;
                                if (! empty($mediaItem['originalPath'])) {
                                    try {
                                        $downloadHref = media_disk()->temporaryUrl(
                                            $mediaItem['originalPath'],
                                            now()->addMinutes(15),
                                            [
                                                'ResponseContentDisposition' => 'attachment; filename="' . $downloadFilename . '"',
                                                'ResponseContentType' => $mimeType ?: 'video/mp4',
                                            ],
                                        );
                                    } catch (\Throwable $e) {
                                        $downloadHref = $mediaUrl; // fall back to direct URL
                                    }
                                }
                            @endphp
                            {{-- IMPORTANT: NO target="_blank" — on iOS that opens the video inline
                                 instead of downloading. Plain same-tab navigation honours the
                                 attachment disposition. --}}
                            <a href="{{ $downloadHref }}"
                               download="{{ $downloadFilename }}"
                               rel="noopener"
                               style="position: absolute; bottom: 1rem; right: 1rem; background: rgba(0,0,0,0.7);
                                      color: white; padding: 0.5rem 1rem; border-radius: 0.375rem;
                                      text-decoration: none; font-size: 0.875rem; display: flex;
                                      align-items: center; gap: 0.5rem; z-index: 10;"
                               title="Download video">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                    <polyline points="7 10 12 15 17 10"></polyline>
                                    <line x1="12" y1="15" x2="12" y2="3"></line>
                                </svg>
                                Download
                            </a>
                            <div style="position: absolute; top: 0.75rem; right: 0.75rem; background: rgba(0,0,0,0.7); 
                                        color: white; padding: 0.25rem 0.5rem; border-radius: 0.25rem; 
                                        font-size: 0.75rem; display: flex; align-items: center; 
                                        gap: 0.25rem; z-index: 10;"
                                 title="File type">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14.5 10.5L21 3"></path>
                                    <path d="M18 3h3v3"></path>
                                    <path d="M21 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h6"></path>
                                </svg>
                                {{ strtoupper($extension) }}
                            </div>
                        </div>
                    @else
                        <!-- Image (for SHM, Denah, etc.) -->
                        <div style="position: relative; padding-bottom: 75%; background: #f9fafb;">
                            <a href="{{ $mediaUrl }}" target="_blank" data-fancybox="gallery-{{ $mediaType }}" style="display: block; position: absolute; top: 0; left: 0; width: 100%; height: 100%;">
                                <img 
                                    src="{{ $mediaUrl }}" 
                                    alt="{{ $getLabel() }} {{ $index + 1 }}"
                                    style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: contain; transition: transform 0.3s ease;"
                                    loading="lazy"
                                    onerror="this.onerror=null; this.parentElement.innerHTML='<div style=\'position:absolute;top:0;left:0;right:0;bottom:0;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:1rem;text-align:center;color:#ef4444;background:#f9fafb;\'><svg xmlns=\'http://www.w3.org/2000/svg\' width=\'24\' height=\'24\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'currentColor\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\' class=\'w-8 h-8 mb-2\'><circle cx=\'12\' cy=\'12\' r=\'10\'/><line x1=\'12\' y1=\'8\' x2=\'12\' y2=\'12\'/><line x1=\'12\' y1=\'16\' x2=\'12.01\' y2=\'16\'/></svg><span>Failed to load image</span><a href=\'{{ $mediaUrl }}\' target=\'_blank\' style=\'color:#3b82f6;text-decoration:none;font-size:0.875rem;margin-top:0.5rem;display:inline-flex;align-items:center;gap:0.25rem;\'><svg xmlns=\'http://www.w3.org/2000/svg\' width=\'16\' height=\'16\' viewBox=\'0 0 24 24\' fill=\'none\' stroke=\'currentColor\' stroke-width=\'2\' stroke-linecap=\'round\' stroke-linejoin=\'round\'><path d=\'M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6\'/><polyline points=\'15 3 21 3 21 9\'/><line x1=\'10\' y1=\'14\' x2=\'21\' y2=\'3\'/></svg>Open in new tab</a></div>';"
                                >
                                <div style="position: absolute; top: 0.75rem; right: 0.75rem; background: rgba(0,0,0,0.7); color: white; padding: 0.25rem 0.5rem; border-radius: 0.25rem; font-size: 0.75rem; display: flex; align-items: center; gap: 0.25rem; z-index: 10;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M14.5 10.5L21 3"></path>
                                        <path d="M18 3h3v3"></path>
                                        <path d="M21 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h6"></path>
                                    </svg>
                                    {{ $fileExtension }}
                                </div>
                            </a>
                        </div>
                    @endif
                    
                    <div style="padding: 1rem; border-top: 1px solid #e5e7eb; font-size: 0.875rem; color: #4b5563; display: flex; justify-content: space-between; align-items: center;">
                        <span>{{ $getLabel() }} #{{ $index + 1 }}</span>
                        <a href="{{ $mediaUrl }}" target="_blank" style="color: #3b82f6; text-decoration: none; display: inline-flex; align-items: center; gap: 0.25rem; font-size: 0.75rem;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                                <polyline points="15 3 21 3 21 9"></polyline>
                                <line x1="10" y1="14" x2="21" y2="3"></line>
                            </svg>
                            Open
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@else
    <div style="color: #6b7280; font-style: italic; padding: 1rem; background: #f9fafb; border-radius: 0.5rem; margin-bottom: 2rem; display: flex; align-items: center; gap: 0.75rem;">
        <span style="font-size: 1.25rem;">{{ $icon }}</span>
        <div>
            <div style="font-weight: 500; color: #1f2937;">{{ $getLabel() }}</div>
            <div>No items available</div>
        </div>
    </div>
@endif

@push('scripts')
<script>
    function handleVideoError(videoElement, mediaUrl) {
        console.error('Error loading video:', mediaUrl, videoElement.error);
        videoElement.outerHTML = `
            <div style="position:absolute;top:0;left:0;right:0;bottom:0;display:flex;flex-direction:column;
                        align-items:center;justify-content:center;padding:1rem;text-align:center;
                        color:#ef4444;background:#000;">
                <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" 
                     fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" 
                     stroke-linejoin="round" class="w-12 h-12 mb-2">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <div style="margin-bottom: 1rem;">Failed to load video</div>
                <a href="${mediaUrl}" target="_blank" 
                   style="color:#3b82f6;text-decoration:none;font-size:0.875rem;display:inline-flex;
                          align-items:center;gap:0.5rem;padding:0.5rem 1rem;background:rgba(255,255,255,0.1);
                          border-radius:0.375rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" 
                         fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" 
                         stroke-linejoin="round">
                        <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                        <polyline points="15 3 21 3 21 9"></polyline>
                        <line x1="10" y1="14" x2="21" y2="3"></line>
                    </svg>
                    Open in new tab
                </a>
            </div>`;
    }

    // Debug video loading
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('video').forEach(video => {
            video.addEventListener('error', function() {
                console.error('Video error event:', this.error, 'for src:', this.currentSrc);
            });
            
            video.addEventListener('loadedmetadata', function() {
                console.log('Video metadata loaded:', this.videoWidth, 'x', this.videoHeight, 'for src:', this.currentSrc);
            });
        });
    });
</script>
@endpush

@if(!$isVideo)
@push('styles')
<style>
    @media (hover: hover) {
        .fancybox__container {
            --fancybox-bg: rgba(0, 0, 0, 0.9);
            --fancybox-thumbs-bg: rgba(0, 0, 0, 0.2);
        }
        .fancybox__thumbs .carousel__slide {
            padding: 8px;
        }
        .fancybox__thumbs .carousel__slide .fancybox__thumb::after {
            border: 2px solid #3b82f6;
        }
        .fancybox__toolbar {
            background: rgba(0, 0, 0, 0.3);
        }
        .fancybox__thumbs {
            background: rgba(0, 0, 0, 0.3);
        }
    }
</style>
@endpush
@endif
