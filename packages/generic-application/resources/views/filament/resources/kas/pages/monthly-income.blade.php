<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <x-slot name="heading">
                Pilih Periode
            </x-slot>

            <form wire:submit="calculateIncome">
                {{ $this->form }}

                <div class="mt-4">
                    <x-filament::button type="submit" color="primary">
                        Hitung Pendapatan
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        <x-filament::section>
            <x-slot name="heading">
                Ringkasan Pendapatan
            </x-slot>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div class="bg-green-50 dark:bg-green-900/20 p-4 rounded-lg border border-green-200 dark:border-green-800">
                    <div class="text-sm text-green-600 dark:text-green-400 font-medium">Komisi Diterima Property</div>
                    <div class="text-2xl font-bold text-green-700 dark:text-green-300 mt-1">
                        Rp {{ number_format($this->monthlyIncome, 0, ',', '.') }}
                    </div>
                </div>

                <div class="bg-red-50 dark:bg-red-900/20 p-4 rounded-lg border border-red-200 dark:border-red-800">
                    <div class="text-sm text-red-600 dark:text-red-400 font-medium">Bagi Hasil Promotor</div>
                    <div class="text-2xl font-bold text-red-700 dark:text-red-300 mt-1">
                        Rp {{ number_format($this->monthlyExpense, 0, ',', '.') }}
                    </div>
                </div>

                <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-lg border border-blue-200 dark:border-blue-800">
                    <div class="text-sm text-blue-600 dark:text-blue-400 font-medium">Komisi Bersih</div>
                    <div class="text-2xl font-bold text-blue-700 dark:text-blue-300 mt-1">
                        Rp {{ number_format($this->netIncome, 0, ',', '.') }}
                    </div>
                </div>
            </div>
        </x-filament::section>

        @if($this->netIncome > 0)
        <x-filament::section>
            <x-slot name="heading">
                Perhitungan Bagi Hasil
            </x-slot>

            <div class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($this->profitShares as $share)
                    <div class="bg-purple-50 dark:bg-purple-900/20 p-4 rounded-lg border border-purple-200 dark:border-purple-800">
                        <div class="text-sm text-purple-600 dark:text-purple-400 font-medium">Bagian {{ $share['label'] }} ({{ $share['basis'] }})</div>
                        <div class="text-2xl font-bold text-purple-700 dark:text-purple-300 mt-1">
                            Rp {{ number_format($share['amount'], 0, ',', '.') }}
                        </div>
                    </div>
                    @endforeach
                </div>

                <div class="bg-yellow-50 dark:bg-yellow-900/20 p-4 rounded-lg border border-yellow-200 dark:border-yellow-800">
                    <div class="text-sm text-yellow-700 dark:text-yellow-400 font-medium">Catatan</div>
                    <div class="text-sm text-yellow-800 dark:text-yellow-300 mt-1">
                        Klik tombol "Proses Bagi Hasil" di atas untuk menambahkan transaksi pengeluaran bagi hasil ke dalam kas.
                    </div>
                </div>
            </div>
        </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
