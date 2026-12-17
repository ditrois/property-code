<?php

namespace App\Filament\Widgets;

use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\Transaction;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PropertyStatsWidget extends BaseWidget
{
    public static function canView(): bool
    {
        return auth()->user()?->role === 'Admin';
    }

    protected function getIndonesianMonthName($monthNumber)
    {
        $months = [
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
            12 => 'Desember'
        ];
        
        return $months[$monthNumber] ?? '';
    }

    function getAllDescendantCategoryIds($categoryId)
    {
        $ids = [$categoryId];
        $children = PropertyCategory::where('parent_id', $categoryId)->pluck('id');

        foreach ($children as $childId) {
            $ids = array_merge($ids, $this->getAllDescendantCategoryIds($childId));
        }

        return $ids;
    }

    function format_price_idr($price)
    {
        if ($price >= 1000000000) {
            $value = $price / 1000000000;
            $formatted = number_format($value, 2, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Miliar';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000000) {
            $value = $price / 1000000;
            $formatted = number_format($value, 2, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Juta';
            return str_replace(',00', '', $formatted);
        } elseif ($price >= 1000) {
            $value = $price / 1000;
            $formatted = number_format($value, 2, ',', '.');
            $formatted = rtrim(rtrim($formatted, '0'), ',') . ' Ribu';
            return str_replace(',00', '', $formatted);
        }
        
        return number_format($price, 0, ',', '.');
    }

    protected function getStats(): array
    {
        return [
            // Statistik Properti
            Stat::make('Jumlah Properti Dijual', Property::where('status', 'Published')->count())
                ->color('primary'),

            // Tipe Properti
            Stat::make('Jumlah Rumah', Property::whereIn('category_id', $this->getAllDescendantCategoryIds(4))->where('status', 'Published')->count())
                ->color('blue'),

            Stat::make('Jumlah Tanah', Property::whereIn('category_id', $this->getAllDescendantCategoryIds(1))->where('status', 'Published')->count())
                ->color('green'),

            // Statistik Transaksi
            Stat::make('Total Transaksi', 'Rp ' . $this->format_price_idr(Transaction::sum('harga_deal_global')))
                ->description('Total nilai transaksi lifetime'),

            Stat::make('Transaksi Tahun Ini', 'Rp ' . $this->format_price_idr(
                Transaction::whereYear('created_at', now()->year)->sum('harga_deal_global')
            ))
                ->description('Total nilai transaksi tahun ' . now()->year),

            Stat::make('Transaksi Bulan Ini', 'Rp ' . $this->format_price_idr(
                Transaction::whereYear('created_at', now()->year)
                    ->whereMonth('created_at', now()->month)
                    ->sum('harga_deal_global')
            ))
                ->description('Total nilai transaksi ' . $this->getIndonesianMonthName(now()->month) . ' ' . now()->year),
        ];
    }
}
