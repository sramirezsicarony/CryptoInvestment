<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Tareas programadas
|--------------------------------------------------------------------------
| Ejecutar en local:   php artisan schedule:work
| Ejecutar en servidor (cron, cada minuto):
|   * * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
*/

// Snapshot de precios: cada 5 min por defecto (~8.640 créditos/mes, ver docs/API_COINMARKETCAP.md).
$snapshotMinutes = max(1, min(59, (int) config('services.coinmarketcap.snapshot_minutes', 5)));

Schedule::command('cmc:snapshot')
    ->cron("*/{$snapshotMinutes} * * * *")
    ->withoutOverlapping(10)
    ->description('Snapshot de precios de la lista de seguimiento');

// Catálogo para la búsqueda (0 créditos).
Schedule::command('cmc:sync-coins')
    ->dailyAt('03:00')
    ->timezone('UTC')
    ->withoutOverlapping(30)
    ->description('Sincronización diaria del catálogo de monedas');
