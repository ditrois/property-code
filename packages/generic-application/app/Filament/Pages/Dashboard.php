<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Promotor\EarningsStatsWidget as PromotorEarningsStatsWidget;
use App\Filament\Widgets\Promotor\MyPropertiesTableWidget as PromotorMyPropertiesTableWidget;
use App\Filament\Widgets\Promotor\TasksStatsWidget as PromotorTasksStatsWidget;
use App\Filament\Widgets\PropertyLister\ActiveAuctionDealsTableWidget as PropertyListerActiveAuctionDealsTableWidget;
use App\Filament\Widgets\PropertyLister\AuctionPipelineStatsWidget as PropertyListerAuctionPipelineStatsWidget;
use App\Filament\Widgets\PropertyLister\InventoryStatsWidget as PropertyListerInventoryStatsWidget;
use App\Filament\Widgets\PropertyStatsWidget;
use App\Filament\Widgets\SocialMediaManager\PipelineStatsWidget as SmmPipelineStatsWidget;
use App\Filament\Widgets\SocialMediaManager\PostingStatsWidget as SmmPostingStatsWidget;
use App\Filament\Widgets\SocialMediaManager\RecentPostsTableWidget as SmmRecentPostsTableWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\AccountWidget;

class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        // Role-specific widgets already render in the header. Auto-discovery
        // here mounted them a second time, duplicating queries and polling.
        return [AccountWidget::class];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            // Admin
            PropertyStatsWidget::class,

            // Promotor
            PromotorEarningsStatsWidget::class,
            PromotorTasksStatsWidget::class,
            PromotorMyPropertiesTableWidget::class,

            // Social Media Manager
            SmmPostingStatsWidget::class,
            SmmPipelineStatsWidget::class,
            SmmRecentPostsTableWidget::class,

            // Property Lister
            PropertyListerInventoryStatsWidget::class,
            PropertyListerAuctionPipelineStatsWidget::class,
            PropertyListerActiveAuctionDealsTableWidget::class,
        ];
    }

    public function getColumns(): array|int
    {
        return 1;
    }
}
