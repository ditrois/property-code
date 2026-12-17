<div class="space-y-4">
    <div class="text-sm text-gray-600 dark:text-gray-400">
        Anda akan memproses bagi hasil untuk periode <strong>{{ $month }} {{ $year }}</strong>
    </div>

    <div class="bg-blue-50 dark:bg-blue-900/20 p-4 rounded-lg border border-blue-200 dark:border-blue-800">
        <div class="text-sm font-medium text-blue-900 dark:text-blue-100">Pendapatan Bersih</div>
        <div class="text-xl font-bold text-blue-700 dark:text-blue-300 mt-1">
            Rp {{ number_format($netIncome, 0, ',', '.') }}
        </div>
    </div>

    <div class="grid grid-cols-2 gap-4">
        @foreach($profitShares as $share)
        <div class="bg-purple-50 dark:bg-purple-900/20 p-4 rounded-lg border border-purple-200 dark:border-purple-800">
            <div class="text-sm font-medium text-purple-900 dark:text-purple-100">{{ $share['label'] }} ({{ $share['basis'] }})</div>
            <div class="text-lg font-bold text-purple-700 dark:text-purple-300 mt-1">
                Rp {{ number_format($share['amount'], 0, ',', '.') }}
            </div>
        </div>
        @endforeach
    </div>

    <div class="bg-yellow-50 dark:bg-yellow-900/20 p-3 rounded-lg border border-yellow-200 dark:border-yellow-800">
        <div class="text-sm text-yellow-800 dark:text-yellow-200">
            <strong>Perhatian:</strong> {{ count($profitShares) }} transaksi pengeluaran akan ditambahkan ke kas untuk bagi hasil ini.
        </div>
    </div>
</div>
