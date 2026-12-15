<?php

namespace App\Models;

use App\Enums\SnapshotSource;
use Carbon\CarbonImmutable;
use Database\Factories\PriceSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cotización de una moneda en un instante (historial propio).
 *
 * Los montos se castean a string decimal para no perder precisión.
 *
 * @property int $id
 * @property int $cryptocurrency_id
 * @property string $price_usd
 * @property string|null $percent_change_1h
 * @property string|null $percent_change_24h
 * @property string|null $percent_change_7d
 * @property string|null $volume_24h
 * @property string|null $market_cap
 * @property CarbonImmutable $quoted_at
 * @property SnapshotSource $source
 */
#[Fillable([
    'cryptocurrency_id',
    'price_usd',
    'percent_change_1h',
    'percent_change_24h',
    'percent_change_7d',
    'volume_24h',
    'market_cap',
    'quoted_at',
    'source',
])]
class PriceSnapshot extends Model
{
    /** @use HasFactory<PriceSnapshotFactory> */
    use HasFactory;

    /**
     * Solo se registra la fecha de creación: un snapshot nunca se edita.
     */
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_usd' => 'decimal:12',
            'percent_change_1h' => 'decimal:6',
            'percent_change_24h' => 'decimal:6',
            'percent_change_7d' => 'decimal:6',
            'volume_24h' => 'decimal:2',
            'market_cap' => 'decimal:2',
            'quoted_at' => 'immutable_datetime',
            'source' => SnapshotSource::class,
        ];
    }

    /**
     * @return BelongsTo<Cryptocurrency, $this>
     */
    public function cryptocurrency(): BelongsTo
    {
        return $this->belongsTo(Cryptocurrency::class);
    }
}
