<?php

use App\Http\Controllers\Api\CoinHistoryController;
use App\Http\Controllers\Api\CoinSearchController;
use App\Http\Controllers\Api\QuoteController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\WatchlistController;
use Illuminate\Support\Facades\Route;

/*
| API propia que consume la SPA. Ningún endpoint de lectura llama a
| CoinMarketCap: leen de la base de datos y la caché (0 créditos).
*/

Route::middleware('throttle:api')->name('api.')->group(function (): void {
    Route::get('coins/search', CoinSearchController::class)->name('coins.search');
    Route::get('coins/{cryptocurrency:cmc_id}/history', CoinHistoryController::class)
        ->whereNumber('cryptocurrency')
        ->name('coins.history');

    Route::get('watchlist', [WatchlistController::class, 'index'])->name('watchlist.index');
    Route::post('watchlist', [WatchlistController::class, 'store'])->name('watchlist.store');
    Route::post('watchlist/{watchlistItem}/history', [WatchlistController::class, 'backfill'])
        ->whereNumber('watchlistItem')
        ->name('watchlist.backfill');
    Route::delete('watchlist/{watchlistItem}', [WatchlistController::class, 'destroy'])
        ->whereNumber('watchlistItem')
        ->name('watchlist.destroy');

    Route::get('quotes', QuoteController::class)->name('quotes');
    Route::get('status', StatusController::class)->name('status');
});
