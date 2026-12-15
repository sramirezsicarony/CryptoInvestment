<?php

namespace App\Services;

use App\Models\PriceSnapshot;
use App\Models\WatchlistItem;
use App\Services\CoinMarketCap\CoinMarketCapClient;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Estado del sistema para el indicador de la interfaz (RF-14) y los mensajes de error (F7).
 */
class SystemStatusService
{
    private const KEY_INFO_CACHE_KEY = 'cmc:key_info';

    private const KEY_INFO_TTL_SECONDS = 600;

    public function __construct(private readonly CoinMarketCapClient $client) {}

    /**
     * Metadatos que acompañan cada actualización del tablero (sin llamar a CMC).
     *
     * @return array<string, mixed>
     */
    public function dashboardMeta(): array
    {
        $intervalMinutes = $this->snapshotIntervalMinutes();
        $lastSnapshotAt = $this->cachedDate(QuoteService::LAST_SNAPSHOT_CACHE_KEY);
        $lastQuoteAt = $this->lastQuoteAt();
        $reference = $lastSnapshotAt ?? $lastQuoteAt;

        return [
            'server_time' => now('UTC')->toIso8601ZuluString(),
            'snapshot_interval_minutes' => $intervalMinutes,
            'last_snapshot_at' => $lastSnapshotAt?->toIso8601ZuluString(),
            'last_quote_at' => $lastQuoteAt?->toIso8601ZuluString(),
            // Desactualizado si pasaron más de 2 intervalos sin un snapshot exitoso.
            'stale' => $reference === null || $reference->lt(now('UTC')->subMinutes($intervalMinutes * 2)),
            'provider' => $this->provider(),
        ];
    }

    /**
     * Estado completo, incluido el uso de créditos (key/info, 0 créditos, cacheado 10 min).
     *
     * @return array<string, mixed>
     */
    public function full(): array
    {
        // Primero los créditos: si esa consulta falla, el estado del proveedor ya lo refleja.
        $credits = $this->credits();

        return $this->dashboardMeta() + [
            'watchlist_count' => WatchlistItem::query()->count(),
            'credits' => $credits,
        ];
    }

    /**
     * @return array{status: string, message: string|null, cooldown_until: string|null, last_success_at: string|null, last_error: array<string, mixed>|null}
     */
    private function provider(): array
    {
        $cooldownUntil = $this->client->cooldownUntil();
        $lastSuccessAt = $this->cachedDate(CoinMarketCapClient::LAST_SUCCESS_CACHE_KEY);
        $lastError = Cache::get(CoinMarketCapClient::LAST_ERROR_CACHE_KEY);
        $lastErrorAt = isset($lastError['at']) ? CarbonImmutable::parse($lastError['at']) : null;

        // El error solo cuenta si ocurrió después del último éxito.
        $hasRecentError = $lastErrorAt !== null && ($lastSuccessAt === null || $lastErrorAt->gt($lastSuccessAt));

        [$status, $message] = match (true) {
            $cooldownUntil !== null && $cooldownUntil->isFuture() => ['rate_limited', 'Se alcanzó el límite de consultas a CoinMarketCap. Las actualizaciones se reanudarán automáticamente.'],
            $hasRecentError => ['degraded', $lastError['message']],
            default => ['ok', null],
        };

        return [
            'status' => $status,
            'message' => $message,
            'cooldown_until' => $cooldownUntil?->isFuture() ? $cooldownUntil->toIso8601ZuluString() : null,
            'last_success_at' => $lastSuccessAt?->toIso8601ZuluString(),
            'last_error' => $hasRecentError ? $lastError : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function credits(): ?array
    {
        try {
            $info = Cache::remember(self::KEY_INFO_CACHE_KEY, self::KEY_INFO_TTL_SECONDS, fn (): array => $this->client->keyInfo());
        } catch (CoinMarketCapException) {
            return null;
        }

        return [
            'monthly_limit' => $info['plan']['credit_limit_monthly'] ?? null,
            'used_this_month' => $info['usage']['current_month']['credits_used'] ?? null,
            'left_this_month' => $info['usage']['current_month']['credits_left'] ?? null,
            'used_today' => $info['usage']['current_day']['credits_used'] ?? null,
            'rate_limit_minute' => $info['plan']['rate_limit_minute'] ?? null,
        ];
    }

    private function lastQuoteAt(): ?CarbonImmutable
    {
        $value = PriceSnapshot::query()
            ->whereIn('cryptocurrency_id', WatchlistItem::query()->select('cryptocurrency_id'))
            ->max('quoted_at');

        return $value !== null ? CarbonImmutable::parse($value, 'UTC') : null;
    }

    private function cachedDate(string $key): ?CarbonImmutable
    {
        $value = Cache::get($key);

        return $value !== null ? CarbonImmutable::parse($value) : null;
    }

    private function snapshotIntervalMinutes(): int
    {
        return max(1, (int) config('services.coinmarketcap.snapshot_minutes', 5));
    }
}
