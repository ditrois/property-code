<?php

namespace App\Filament\Resources\Kas\Pages;

use App\Contracts\OwnerProfitPolicy;
use App\Filament\Resources\Kas\KasResource;
use App\Models\Kas;
use App\Models\KasUnit;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

class MonthlyIncome extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = KasResource::class;

    protected string $view = 'filament.resources.kas.pages.monthly-income';

    protected static ?string $title = 'Pendapatan Bulanan';

    public ?array $data = [];

    public $selectedMonth;

    public $selectedYear;

    public $monthlyIncome = 0;

    public $monthlyExpense = 0;

    public $netIncome = 0;

    #[Locked]
    public array $profitShares = [];

    public function mount(): void
    {
        $this->selectedMonth = now()->month;
        $this->selectedYear = now()->year;
        $this->form->fill([
            'month' => $this->selectedMonth,
            'year' => $this->selectedYear,
        ]);
        $this->calculateIncome();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('month')
                    ->label('Bulan')
                    ->options([
                        1 => 'Januari',
                        2 => 'Februari',
                        3 => 'Maret',
                        4 => 'April',
                        5 => 'Mei',
                        6 => 'Juni',
                        7 => 'Juli',
                        8 => 'Agustus',
                        9 => 'September',
                        10 => 'Oktober',
                        11 => 'November',
                        12 => 'Desember',
                    ])
                    ->required()
                    ->native(false)
                    ->reactive(),

                Select::make('year')
                    ->label('Tahun')
                    ->options(function () {
                        $years = [];
                        $currentYear = now()->year;
                        for ($i = $currentYear - 5; $i <= $currentYear + 1; $i++) {
                            $years[$i] = $i;
                        }

                        return $years;
                    })
                    ->required()
                    ->native(false)
                    ->reactive(),
            ])
            ->statePath('data');
    }

    public function calculateIncome(): void
    {
        $this->selectedMonth = $this->data['month'] ?? now()->month;
        $this->selectedYear = $this->data['year'] ?? now()->year;

        $propertyId = KasUnit::propertyId();

        $this->monthlyIncome = Kas::query()
            ->where('type', Kas::TYPE_INCOME)
            ->where('category', Kas::CATEGORY_COMMISSION)
            ->where('kas_unit_id', $propertyId)
            ->whereYear('transaction_date', $this->selectedYear)
            ->whereMonth('transaction_date', $this->selectedMonth)
            ->sum('amount');

        // Only agent/promotor shares tied to a transaction reduce Ditrois'
        // commission. Team-owner distributions also use profit_sharing, but
        // have no transaction_id and must never reduce a future bonus again.
        $this->monthlyExpense = Kas::query()
            ->where('type', Kas::TYPE_EXPENSE)
            ->where('category', Kas::CATEGORY_PROFIT_SHARING)
            ->whereNotNull('transaction_id')
            ->where('kas_unit_id', $propertyId)
            ->whereYear('transaction_date', $this->selectedYear)
            ->whereMonth('transaction_date', $this->selectedMonth)
            ->sum('amount');
        $this->netIncome = $this->monthlyIncome - $this->monthlyExpense;

        $this->profitShares = app(OwnerProfitPolicy::class)->shares((float) $this->netIncome);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('process_profit_sharing')
                ->label('Proses Bagi Hasil')
                ->icon('heroicon-o-currency-dollar')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Konfirmasi Bagi Hasil')
                ->modalDescription(function () {
                    return view('filament.resources.kas.components.profit-sharing-modal', [
                        'month' => $this->getMonthName($this->selectedMonth),
                        'year' => $this->selectedYear,
                        'netIncome' => $this->netIncome,
                        'profitShares' => $this->profitShares,
                    ]);
                })
                ->action(function () {
                    $this->processProfitSharing();
                })
                ->disabled(fn () => $this->netIncome <= 0),
        ];
    }

    protected function processProfitSharing(): void
    {
        // Derive recipients and amounts on the server, not from hydrated UI state.
        $this->calculateIncome();
        $month = $this->selectedMonth;
        $year = $this->selectedYear;
        $monthName = $this->getMonthName($month);

        foreach ($this->profitShares as $share) {
            Kas::create([
                'type' => Kas::TYPE_EXPENSE,
                'amount' => $share['amount'],
                'description' => "Bagi Hasil - {$share['label']} ({$monthName} {$year})",
                'notes' => "Bagi hasil {$share['basis']} dari pendapatan bersih bulan {$monthName} {$year}",
                'transaction_date' => now(),
                'category' => Kas::CATEGORY_PROFIT_SHARING,
                'kas_unit_id' => KasUnit::propertyId(),
                'created_by' => Auth::id(),
            ]);
        }

        Notification::make()
            ->title('Bagi Hasil Berhasil Diproses')
            ->success()
            ->body("Bagi hasil untuk {$monthName} {$year} telah ditambahkan ke kas.")
            ->send();

        // Recalculate to update the display
        $this->calculateIncome();
    }

    protected function getMonthName(int $month): string
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        return $months[$month] ?? '';
    }
}
