<?php

namespace App\Services;

use App\Models\Cryptocurrency;
use App\Services\CoinMarketCap\CoinMarketCapClient;
use App\Services\CoinMarketCap\Data\CoinMapData;

/**
 * Mantiene el catálogo local de monedas usado por la búsqueda (F1).
 */
class CoinCatalogService
{
    private const UPSERT_CHUNK = 500;

    public function __construct(private readonly CoinMarketCapClient $client) {}

    /**
     * Sincroniza el catálogo con /v1/cryptocurrency/map (0 créditos).
     *
     * Inserta las monedas nuevas y actualiza nombre, símbolo y ranking de las
     * existentes. Nunca borra: una moneda en seguimiento conserva su historial.
     *
     * @return int Cantidad de monedas recibidas.
     */
    public function sync(): int
    {
        $coins = $this->client->map();
        $now = now();

        collect($coins)
            ->map(fn (CoinMapData $coin): array => [
                'cmc_id' => $coin->cmcId,
                'name' => mb_substr($coin->name, 0, 150),
                'symbol' => mb_substr($coin->symbol, 0, 30),
                'slug' => mb_substr($coin->slug, 0, 150),
                'cmc_rank' => $coin->rank,
                'is_active' => $coin->isActive,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->chunk(self::UPSERT_CHUNK)
            ->each(fn ($chunk) => Cryptocurrency::query()->upsert(
                $chunk->values()->all(),
                uniqueBy: ['cmc_id'],
                update: ['name', 'symbol', 'slug', 'cmc_rank', 'is_active', 'updated_at'],
            ));

        return count($coins);
    }

    /**
     * Guarda el logo de las monedas que aún no lo tienen (1 crédito por cada 250).
     *
     * @param  iterable<Cryptocurrency>  $cryptocurrencies
     */
    public function fillMissingLogos(iterable $cryptocurrencies): void
    {
        $missing = collect($cryptocurrencies)->filter(fn (Cryptocurrency $coin): bool => blank($coin->logo_url));

        if ($missing->isEmpty()) {
            return;
        }

        $logos = $this->client->logos($missing->pluck('cmc_id')->all());

        $missing->each(function (Cryptocurrency $coin) use ($logos): void {
            if (isset($logos[$coin->cmc_id])) {
                $coin->update(['logo_url' => $logos[$coin->cmc_id]]);
            }
        });
    }
}
