<?php

namespace Database\Factories;

use App\Enums\SnapshotSource;
use App\Models\Cryptocurrency;
use App\Models\PriceSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceSnapshot>
 */
class PriceSnapshotFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cryptocurrency_id' => Cryptocurrency::factory(),
            'price_usd' => fake()->randomFloat(8, 0.0001, 100_000),
            'percent_change_1h' => fake()->randomFloat(4, -5, 5),
            'percent_change_24h' => fake()->randomFloat(4, -15, 15),
            'percent_change_7d' => fake()->randomFloat(4, -30, 30),
            'volume_24h' => fake()->randomFloat(2, 1_000, 50_000_000_000),
            'market_cap' => fake()->randomFloat(2, 1_000_000, 1_000_000_000_000),
            'quoted_at' => now('UTC')->subMinutes(fake()->numberBetween(0, 60 * 24 * 30))->startOfMinute(),
            'source' => SnapshotSource::Snapshot,
        ];
    }

    /**
     * Fila proveniente de la precarga histórica.
     */
    public function backfill(): static
    {
        return $this->state(fn (): array => ['source' => SnapshotSource::Backfill]);
    }
}
