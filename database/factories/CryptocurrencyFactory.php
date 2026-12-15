<?php

namespace Database\Factories;

use App\Models\Cryptocurrency;
use App\Services\CoinCatalogService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cryptocurrency>
 */
class CryptocurrencyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' Coin';
        $cmcId = fake()->unique()->numberBetween(10_000, 999_999);

        return [
            'cmc_id' => $cmcId,
            'name' => $name,
            'symbol' => strtoupper(fake()->unique()->lexify('???')),
            'slug' => str($name)->slug()->toString(),
            'cmc_rank' => fake()->numberBetween(1, 5000),
            'logo_url' => CoinCatalogService::logoUrl($cmcId),
            'is_active' => true,
        ];
    }

    /**
     * Moneda retirada o inactiva en CoinMarketCap.
     */
    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
