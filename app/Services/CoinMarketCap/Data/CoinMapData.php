<?php

namespace App\Services\CoinMarketCap\Data;

/**
 * Moneda del catálogo de /v1/cryptocurrency/map.
 */
final readonly class CoinMapData
{
    public function __construct(
        public int $cmcId,
        public string $name,
        public string $symbol,
        public string $slug,
        public ?int $rank,
        public bool $isActive,
    ) {}

    /**
     * @param  array{id: int, name: string, symbol: string, slug: string, rank?: int|null, is_active?: int|bool}  $item
     */
    public static function fromApi(array $item): self
    {
        return new self(
            cmcId: (int) $item['id'],
            name: (string) $item['name'],
            symbol: (string) $item['symbol'],
            slug: (string) $item['slug'],
            rank: isset($item['rank']) ? (int) $item['rank'] : null,
            isActive: (bool) ($item['is_active'] ?? true),
        );
    }
}
