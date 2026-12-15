<?php

namespace Database\Seeders;

use App\Models\Cryptocurrency;
use App\Models\WatchlistItem;
use Illuminate\Database\Seeder;

/**
 * Lista de seguimiento inicial (BTC, ETH, SOL) para que el tablero no arranque vacío.
 *
 * Los precios aparecen tras el primer `php artisan cmc:snapshot`.
 */
class WatchlistSeeder extends Seeder
{
    /**
     * @var list<int>
     */
    private const DEFAULT_CMC_IDS = [1, 1027, 5426];

    public function run(): void
    {
        foreach (self::DEFAULT_CMC_IDS as $position => $cmcId) {
            $cryptocurrency = Cryptocurrency::query()->where('cmc_id', $cmcId)->first();

            if ($cryptocurrency === null) {
                continue;
            }

            WatchlistItem::query()->firstOrCreate(
                ['cryptocurrency_id' => $cryptocurrency->id],
                ['position' => $position],
            );
        }
    }
}
