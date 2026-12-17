<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LelangPublicController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\PropertyImagePreviewController;
use App\Http\Controllers\SitemapController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

return [
    'core' => static function (): void {
        // Home Page
        Route::get('/', [HomeController::class, 'index'])->name('home');

        // Signed, stateless image previews are cacheable; no arbitrary URL fetching.
        Route::get('/media/property-preview/{width}/{quality}.webp', PropertyImagePreviewController::class)
            ->whereNumber('width')->whereNumber('quality')->middleware('signed:relative')
            ->withoutMiddleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                ValidateCsrfToken::class,
            ])->name('property-image-preview');

        // Sitemap (XML for search engines)
        Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

        // Legal / compliance pages — required public URLs for Meta App Review
        // (Threads API: Privacy Policy URL + Terms of Service URL).
        Route::view('/privacy', 'legal.privacy')->name('legal.privacy');
        Route::view('/terms', 'legal.terms')->name('legal.terms');
        Route::view('/data-deletion', 'legal.data-deletion')->name('legal.data-deletion');
    },

    'property-listings' => static function (): void {
        Route::prefix('properties')->group(function () {
            Route::get('/', [PropertyController::class, 'index'])->name('properties.index');
            Route::get('/{property}', [PropertyController::class, 'show'])->name('properties.show');
        });
    },

    'auctions' => static function (): void {
        // Public lelang surface. The daily Buffer reels and Marketplace listings link
        // straight to a lot; the list is where someone who arrived once comes back to.
        Route::get('/lelang', [LelangPublicController::class, 'index'])->name('lelang.index');
        Route::get('/lelang/{auction}', [LelangPublicController::class, 'show'])
            ->name('lelang.show');
    },
];
