@php
    $pollingInterval = $this->getPollingInterval();
@endphp

<x-filament-widgets::widget
    :attributes="
        (new \Illuminate\View\ComponentAttributeBag)
            ->merge([
                'wire:poll.' . $pollingInterval => $pollingInterval ? true : null,
            ], escape: false)
            ->class([
                'fi-wi-stats-overview',
            ])
    "
>
    <div class="flex flex-col gap-y-4">
        <x-filament::input.wrapper>
            <x-filament::input.select
                wire:model.live="selectedKasUnitId"
                aria-label="{{ __('Unit Kas') }}"
            >
                <option value="">Semua Unit</option>
                @foreach ($this->getKasUnitOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-filament::input.select>
        </x-filament::input.wrapper>

        {{-- Always 2 columns — the responsive `sm:grid-cols-2` variant
             wasn't applying on prod, leaving the Month + Year dropdowns
             stacked at full page width even on wide desktops. Both are
             short single-line selects so 2 columns at any width is fine. --}}
        <div class="grid grid-cols-2 gap-3">
            <x-filament::input.wrapper>
                <x-filament::input.select
                    wire:model.live="selectedMonth"
                    aria-label="{{ __('Bulan') }}"
                >
                    @foreach ($this->getMonthOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>

            <x-filament::input.wrapper>
                <x-filament::input.select
                    wire:model.live="selectedYear"
                    aria-label="{{ __('Tahun') }}"
                >
                    @foreach ($this->getYearOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-filament::input.select>
            </x-filament::input.wrapper>
        </div>

        {{ $this->content }}
    </div>
</x-filament-widgets::widget>
