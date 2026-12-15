<?php

use Illuminate\Support\Facades\Route;

// La SPA: única vista web (RNF-01). Todo lo demás son peticiones a /api.
Route::view('/', 'dashboard', [
    'displayTimezone' => config('app.display_timezone'),
    'snapshotMinutes' => max(1, (int) config('services.coinmarketcap.snapshot_minutes', 5)),
])->name('dashboard');
