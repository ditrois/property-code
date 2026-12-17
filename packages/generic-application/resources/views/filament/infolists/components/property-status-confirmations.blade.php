@php
    $confirmations = $getRecord()->statusConfirmations()
        ->visibleTo(auth()->user())
        ->with('confirmedBy')
        ->latest('confirmed_at')
        ->latest('id')
        ->limit(10)
        ->get();
@endphp

<div class="space-y-6">
    <p class="text-sm text-gray-500">10 konfirmasi terakhir. Bukti hanya dapat dilihat admin, property lister terkait, dan pengunggah.</p>
    @foreach ($confirmations as $confirmation)
        <div class="space-y-2">
            <p class="text-sm font-medium">
                {{ $confirmation->confirmed_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                — {{ $confirmation->confirmedBy?->name ?? 'Pengguna dihapus' }}
            </p>
            <div class="flex flex-wrap gap-3">
                @foreach ($confirmation->photos as $index => $path)
                    <a href="{{ route('property-status-confirmations.photo', [$confirmation, $index]) }}" target="_blank" rel="noopener noreferrer">
                        <img
                            src="{{ route('property-status-confirmations.photo', [$confirmation, $index]) }}"
                            alt="Bukti komunikasi konfirmasi masih dijual, foto {{ $index + 1 }}"
                            class="h-40 w-auto rounded-lg object-contain"
                            loading="lazy"
                        >
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach
</div>
