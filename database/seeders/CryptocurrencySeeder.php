<?php

namespace Database\Seeders;

use App\Models\Cryptocurrency;
use App\Services\CoinCatalogService;
use Illuminate\Database\Seeder;

/**
 * Catálogo mínimo con monedas reales de CoinMarketCap.
 *
 * Permite buscar y agregar monedas apenas se instala el proyecto. El catálogo
 * completo (5 000+ monedas) se carga con `php artisan cmc:sync-coins`.
 */
class CryptocurrencySeeder extends Seeder
{
    /**
     * @var list<array{cmc_id: int, name: string, symbol: string, slug: string, cmc_rank: int}>
     */
    private const COINS = [
        ['cmc_id' => 1, 'name' => 'Bitcoin', 'symbol' => 'BTC', 'slug' => 'bitcoin', 'cmc_rank' => 1],
        ['cmc_id' => 1027, 'name' => 'Ethereum', 'symbol' => 'ETH', 'slug' => 'ethereum', 'cmc_rank' => 2],
        ['cmc_id' => 825, 'name' => 'Tether USDt', 'symbol' => 'USDT', 'slug' => 'tether', 'cmc_rank' => 3],
        ['cmc_id' => 52, 'name' => 'XRP', 'symbol' => 'XRP', 'slug' => 'xrp', 'cmc_rank' => 4],
        ['cmc_id' => 1839, 'name' => 'BNB', 'symbol' => 'BNB', 'slug' => 'bnb', 'cmc_rank' => 5],
        ['cmc_id' => 5426, 'name' => 'Solana', 'symbol' => 'SOL', 'slug' => 'solana', 'cmc_rank' => 6],
        ['cmc_id' => 3408, 'name' => 'USDC', 'symbol' => 'USDC', 'slug' => 'usd-coin', 'cmc_rank' => 7],
        ['cmc_id' => 74, 'name' => 'Dogecoin', 'symbol' => 'DOGE', 'slug' => 'dogecoin', 'cmc_rank' => 8],
        ['cmc_id' => 2010, 'name' => 'Cardano', 'symbol' => 'ADA', 'slug' => 'cardano', 'cmc_rank' => 9],
        ['cmc_id' => 1958, 'name' => 'TRON', 'symbol' => 'TRX', 'slug' => 'tron', 'cmc_rank' => 10],
    ];

    public function run(): void
    {
        foreach (self::COINS as $coin) {
            Cryptocurrency::query()->updateOrCreate(
                ['cmc_id' => $coin['cmc_id']],
                $coin + [
                    'logo_url' => CoinCatalogService::logoUrl($coin['cmc_id']),
                    'is_active' => true,
                ],
            );
        }
    }
}
