<?php

namespace App\Filament\Resources\Kas\Widgets;

use App\Models\Kas;
use App\Models\KasUnit;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class KasStatsWidget extends BaseWidget
{
    /**
     * Selected month and year drive the three "Bulan Ini" stats — pendapatan,
     * pengeluaran, keuntungan. Defaults to the current month so the widget
     * still shows the current period on first load (matching the prior
     * behaviour before the filter was added).
     */
    public ?int $selectedMonth = null;

    public ?int $selectedYear = null;

    public ?int $selectedKasUnitId = null;

    protected string $view = 'filament.resources.kas.widgets.kas-stats-widget';

    public function mount(): void
    {
        $this->selectedMonth ??= now()->month;
        $this->selectedYear ??= now()->year;
    }

    protected function getStats(): array
    {
        $totalIncome = $this->kasQuery()->where('type', Kas::TYPE_INCOME)->sum('amount');
        $totalExpense = $this->kasQuery()->where('type', Kas::TYPE_EXPENSE)->sum('amount');
        $balance = $totalIncome - $totalExpense;

        $currentYear = now()->year;
        $yearlyIncome = $this->kasQuery()
            ->where('type', Kas::TYPE_INCOME)
            ->whereYear('transaction_date', $currentYear)
            ->sum('amount');
        $yearlyExpense = $this->kasQuery()
            ->where('type', Kas::TYPE_EXPENSE)
            ->whereYear('transaction_date', $currentYear)
            ->sum('amount');
        $yearlyBalance = $yearlyIncome - $yearlyExpense;

        $month = $this->selectedMonth ?? now()->month;
        $year = $this->selectedYear ?? now()->year;
        $monthlyIncome = $this->kasQuery()
            ->where('type', Kas::TYPE_INCOME)
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
        $monthlyExpense = $this->kasQuery()
            ->where('type', Kas::TYPE_EXPENSE)
            ->whereYear('transaction_date', $year)
            ->whereMonth('transaction_date', $month)
            ->sum('amount');
        $monthlyBalance = $monthlyIncome - $monthlyExpense;

        $periodLabel = $this->getMonthName($month).' '.$year;

        return [
            Stat::make('Saldo Kas', 'Rp '.number_format($balance, 0, ',', '.'))
                ->description('Total saldo saat ini')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($balance >= 0 ? 'success' : 'danger'),

            Stat::make('Total Pendapatan', 'Rp '.number_format($totalIncome, 0, ',', '.'))
                ->description('Semua waktu')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Total Pengeluaran', 'Rp '.number_format($totalExpense, 0, ',', '.'))
                ->description('Semua waktu')
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('danger'),

            Stat::make('Pendapatan Tahun Ini', 'Rp '.number_format($yearlyIncome, 0, ',', '.'))
                ->description((string) $currentYear)
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),

            Stat::make('Pengeluaran Tahun Ini', 'Rp '.number_format($yearlyExpense, 0, ',', '.'))
                ->description((string) $currentYear)
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('danger'),

            Stat::make('Keuntungan Tahun Ini', 'Rp '.number_format($yearlyBalance, 0, ',', '.'))
                ->description('Pendapatan - Pengeluaran')
                ->descriptionIcon('heroicon-m-calculator')
                ->color($yearlyBalance >= 0 ? 'success' : 'danger'),

            Stat::make('Pendapatan '.$periodLabel, 'Rp '.number_format($monthlyIncome, 0, ',', '.'))
                ->description($periodLabel)
                ->descriptionIcon('heroicon-m-calendar')
                ->color('info'),

            Stat::make('Pengeluaran '.$periodLabel, 'Rp '.number_format($monthlyExpense, 0, ',', '.'))
                ->description($periodLabel)
                ->descriptionIcon('heroicon-m-calendar')
                ->color('warning'),

            Stat::make('Keuntungan '.$periodLabel, 'Rp '.number_format($monthlyBalance, 0, ',', '.'))
                ->description('Pendapatan - Pengeluaran')
                ->descriptionIcon('heroicon-m-calculator')
                ->color($monthlyBalance >= 0 ? 'success' : 'danger'),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function getMonthOptions(): array
    {
        return [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
    }

    /**
     * @return array<int, string>
     */
    public function getKasUnitOptions(): array
    {
        return KasUnit::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Year range spans 5 years back through 1 year forward — enough to cover
     * historical bookkeeping and any forward-dated entries without exploding
     * the dropdown.
     *
     * @return array<int, int>
     */
    public function getYearOptions(): array
    {
        $currentYear = now()->year;
        $years = [];
        for ($i = $currentYear - 5; $i <= $currentYear + 1; $i++) {
            $years[$i] = $i;
        }

        return $years;
    }

    protected function getMonthName(int $month): string
    {
        return $this->getMonthOptions()[$month] ?? '';
    }

    private function kasQuery(): Builder
    {
        return Kas::query()
            ->when(
                $this->selectedKasUnitId,
                fn (Builder $query, int $kasUnitId): Builder => $query->where('kas_unit_id', $kasUnitId),
            );
    }
}
