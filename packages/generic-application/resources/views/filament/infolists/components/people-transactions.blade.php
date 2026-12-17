@php
    $transactions = $getRecord()->transactions()->with('property')->latest()->get();
@endphp

@if ($transactions->isEmpty())
    <div class="text-sm text-gray-500">-</div>
@else
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Property</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Status</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Harga Deal</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Tanggal</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($transactions as $tx)
                    <tr>
                        <td class="px-3 py-2">
                            @if ($tx->property)
                                <a class="text-indigo-600 hover:underline"
                                   href="{{ route('filament.dashboard.resources.properties.view', ['record' => $tx->property]) }}">
                                    {{ $tx->property->title }}
                                </a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ \App\Models\Transaction::getStatuses()[$tx->status] ?? $tx->status }}</td>
                        <td class="px-3 py-2">
                            @if ($tx->harga_deal_global)
                                Rp {{ number_format($tx->harga_deal_global, 0, ',', '.') }}
                            @else
                                -
                            @endif
                        </td>
                        <td class="px-3 py-2">{{ $tx->created_at?->format('d M Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
