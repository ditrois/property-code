@php
    $items = \App\Models\RiwayatCekLokasi::where('buyer_id', $getRecord()->id)
        ->with('property')
        ->latest('cek_at')
        ->get();
@endphp

@if ($items->isEmpty())
    <div class="text-sm text-gray-500">-</div>
@else
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Tanggal</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Property</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Catatan</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($items as $item)
                    <tr>
                        <td class="px-3 py-2">{{ $item->cek_at?->format('d M Y H:i') }}</td>
                        <td class="px-3 py-2">
                            @if ($item->property)
                                <a class="text-indigo-600 hover:underline"
                                   href="{{ route('filament.dashboard.resources.properties.view', ['record' => $item->property]) }}">
                                    {{ $item->property->title }}
                                </a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $item->note ?: '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
