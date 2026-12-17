@php
    $properties = $getRecord()->properties()->with('location')->latest()->get();
@endphp

@if ($properties->isEmpty())
    <div class="text-sm text-gray-500">-</div>
@else
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Property</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Lokasi</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Tipe</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @foreach ($properties as $property)
                    <tr>
                        <td class="px-3 py-2">
                            <a class="text-indigo-600 hover:underline"
                               href="{{ route('filament.dashboard.resources.properties.view', ['record' => $property]) }}">
                                {{ $property->title }}
                            </a>
                        </td>
                        <td class="px-3 py-2">{{ $property->location?->full_path ?? '-' }}</td>
                        <td class="px-3 py-2">{{ $property->type ?? '-' }}</td>
                        <td class="px-3 py-2">{{ $property->status ?? '-' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
