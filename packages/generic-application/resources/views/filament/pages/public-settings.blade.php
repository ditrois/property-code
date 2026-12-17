<x-filament-panels::page>
    <form wire:submit="save" style="max-width: 64rem;">
        {{ $this->form }}

        <div style="margin-top: 1.5rem;">
            <x-filament::button type="submit">
                Simpan Public Settings
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
