<?php

namespace App\Services\CoinMarketCap\Data;

use Carbon\CarbonImmutable;

/**
 * Cotización normalizada, independiente de la versión de la API (v2/v3, latest/historical).
 *
 * Los montos se guardan como string decimal para no arrastrar notación científica
 * de los float de PHP a la base de datos.
 */
final readonly class QuoteData
{
    public function __construct(
        public int $cmcId,
        public string $price,
        public ?string $percentChange1h,
        public ?string $percentChange24h,
        public ?string $percentChange7d,
        public ?string $volume24h,
        public ?string $marketCap,
        public CarbonImmutable $quotedAt,
    ) {}

    /**
     * Crea la cotización a partir del bloque de precios en USD de CMC.
     *
     * @param  array<string, mixed>  $usd
     */
    public static function fromApi(int $cmcId, array $usd, string $timestamp): self
    {
        return new self(
            cmcId: $cmcId,
            price: self::decimal($usd['price'] ?? 0, 12) ?? '0',
            percentChange1h: self::decimal($usd['percent_change_1h'] ?? null, 6),
            percentChange24h: self::decimal($usd['percent_change_24h'] ?? null, 6),
            percentChange7d: self::decimal($usd['percent_change_7d'] ?? null, 6),
            volume24h: self::decimal($usd['volume_24h'] ?? null, 2),
            marketCap: self::decimal($usd['market_cap'] ?? null, 2),
            quotedAt: CarbonImmutable::parse($timestamp)->utc()->startOfSecond(),
        );
    }

    /**
     * Convierte un número de la API a string decimal con escala fija.
     */
    private static function decimal(mixed $value, int $scale): ?string
    {
        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, $scale, '.', '');
    }
}
