<?php

namespace App\Services;

use App\Enums\SnapshotSource;
use App\Models\Cryptocurrency;
use App\Models\PriceSnapshot;
use App\Services\CoinMarketCap\CoinMarketCapClient;
use App\Services\CoinMarketCap\Data\QuoteData;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Construye el historial propio de precios a partir de CoinMarketCap.
 */
class QuoteService
{
    public const LAST_SNAPSHOT_CACHE_KEY = 'quotes:last_snapshot_at';

    /** Días de historial horario que se precargan al agregar una moneda (~8 créditos). */
    public const BACKFILL_DAYS = 30;

    public function __construct(private readonly CoinMarketCapClient $client) {}

    /**
     * Guarda un snapshot de todas las monedas en seguimiento con una sola llamada.
     *
     * @return int Cantidad de monedas guardadas.
     *
     * @throws CoinMarketCapException
     */
    public function snapshotWatchlist(): int
    {
        $cryptocurrencies = Cryptocurrency::query()->whereHas('watchlistItem')->get();

        if ($cryptocurrencies->isEmpty()) {
            return 0;
        }

        $quotes = $this->client->latestQuotes($cryptocurrencies->pluck('cmc_id')->all());
        $saved = $this->storeLatest($quotes, $cryptocurrencies);

        Cache::forever(self::LAST_SNAPSHOT_CACHE_KEY, now('UTC')->toIso8601String());

        return $saved;
    }

    /**
     * Obtiene y guarda la cotización actual de una moneda (al agregarla a la lista).
     *
     * @throws CoinMarketCapException
     */
    public function refresh(Cryptocurrency $cryptocurrency): ?PriceSnapshot
    {
        $quotes = $this->client->latestQuotes([$cryptocurrency->cmc_id]);
        $this->storeLatest($quotes, collect([$cryptocurrency]));

        return $cryptocurrency->latestSnapshot()->first();
    }

    /**
     * Precarga el historial horario de los últimos días desde quotes/historical.
     *
     * Los puntos que ya existen (misma hora) se ignoran, así que es seguro repetirla.
     *
     * @return int Puntos nuevos guardados.
     *
     * @throws CoinMarketCapException
     */
    public function backfill(Cryptocurrency $cryptocurrency, int $days = self::BACKFILL_DAYS): int
    {
        $quotes = $this->client->historicalQuotes(
            $cryptocurrency->cmc_id,
            from: now('UTC')->subDays($days),
            to: now('UTC'),
            interval: '1h',
        );

        $rows = array_map(
            fn (QuoteData $quote): array => $this->toRow($cryptocurrency->id, $quote, SnapshotSource::Backfill),
            $quotes,
        );

        return collect($rows)
            ->chunk(500)
            ->sum(fn (Collection $chunk): int => PriceSnapshot::query()->insertOrIgnore($chunk->values()->all()));
    }

    /**
     * @param  array<int, QuoteData>  $quotes  Indexado por cmc_id.
     * @param  Collection<int, Cryptocurrency>  $cryptocurrencies
     */
    private function storeLatest(array $quotes, Collection $cryptocurrencies): int
    {
        $rows = $cryptocurrencies
            ->filter(fn (Cryptocurrency $coin): bool => isset($quotes[$coin->cmc_id]))
            ->map(fn (Cryptocurrency $coin): array => $this->toRow($coin->id, $quotes[$coin->cmc_id], SnapshotSource::Snapshot))
            ->values()
            ->all();

        if ($rows === []) {
            return 0;
        }

        // Si CMC no actualizó el dato desde el último snapshot, la fila se reemplaza en vez de duplicarse.
        PriceSnapshot::query()->upsert(
            $rows,
            uniqueBy: ['cryptocurrency_id', 'quoted_at'],
            update: ['price_usd', 'percent_change_1h', 'percent_change_24h', 'percent_change_7d', 'volume_24h', 'market_cap', 'source'],
        );

        return count($rows);
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(int $cryptocurrencyId, QuoteData $quote, SnapshotSource $source): array
    {
        return [
            'cryptocurrency_id' => $cryptocurrencyId,
            'price_usd' => $quote->price,
            'percent_change_1h' => $quote->percentChange1h,
            'percent_change_24h' => $quote->percentChange24h,
            'percent_change_7d' => $quote->percentChange7d,
            'volume_24h' => $quote->volume24h,
            'market_cap' => $quote->marketCap,
            'quoted_at' => $quote->quotedAt->format('Y-m-d H:i:s'),
            'source' => $source->value,
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
        ];
    }
}
