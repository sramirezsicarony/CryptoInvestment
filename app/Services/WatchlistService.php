<?php

namespace App\Services;

use App\Enums\SnapshotSource;
use App\Exceptions\WatchlistException;
use App\Models\Cryptocurrency;
use App\Models\WatchlistItem;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Altas y bajas de la lista de seguimiento compartida.
 */
class WatchlistService
{
    /** Supuesto S-05: límite de usabilidad del tablero. */
    public const MAX_ITEMS = 50;

    public function __construct(private readonly QuoteService $quotes) {}

    /**
     * Agrega una moneda y trae de inmediato su cotización (1 crédito).
     *
     * La moneda queda agregada aunque CoinMarketCap falle: en ese caso se devuelve
     * una advertencia y el siguiente snapshot completa los datos.
     *
     * @return array{item: WatchlistItem, warnings: list<array{code: string, message: string}>}
     *
     * @throws WatchlistException
     */
    public function add(Cryptocurrency $cryptocurrency): array
    {
        if ($cryptocurrency->watchlistItem()->exists()) {
            throw WatchlistException::alreadyFollowing($cryptocurrency->symbol);
        }

        if (WatchlistItem::query()->count() >= self::MAX_ITEMS) {
            throw WatchlistException::full(self::MAX_ITEMS);
        }

        try {
            $item = WatchlistItem::query()->create([
                'cryptocurrency_id' => $cryptocurrency->id,
                'position' => (int) WatchlistItem::query()->max('position') + 1,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Otro dispositivo la agregó al mismo tiempo.
            throw WatchlistException::alreadyFollowing($cryptocurrency->symbol);
        }

        $warnings = [];

        try {
            $this->quotes->refresh($cryptocurrency);
        } catch (CoinMarketCapException $exception) {
            $warnings[] = [
                'code' => $exception->errorCode(),
                'message' => 'La moneda se agregó, pero no se pudo obtener su precio actual: aparecerá en la próxima actualización. '.$exception->userMessage(),
            ];
        }

        return ['item' => $item, 'warnings' => $warnings];
    }

    /**
     * Precarga 30 días de historial horario si la moneda aún no lo tiene (~8 créditos).
     *
     * Se expone como paso aparte para que agregar una moneda responda rápido; la
     * interfaz lo invoca justo después del alta.
     *
     * @return array{saved: int, already_loaded: bool}
     *
     * @throws CoinMarketCapException
     */
    public function backfill(WatchlistItem $item): array
    {
        $cryptocurrency = $item->cryptocurrency;

        if ($cryptocurrency->priceSnapshots()->where('source', SnapshotSource::Backfill)->exists()) {
            return ['saved' => 0, 'already_loaded' => true];
        }

        return ['saved' => $this->quotes->backfill($cryptocurrency), 'already_loaded' => false];
    }

    public function remove(WatchlistItem $item): void
    {
        // El historial de la moneda se conserva (supuesto S-06).
        $item->delete();
    }
}
