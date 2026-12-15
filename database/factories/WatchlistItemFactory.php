<?php

namespace Database\Factories;

use App\Models\Cryptocurrency;
use App\Models\WatchlistItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WatchlistItem>
 */
class WatchlistItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'cryptocurrency_id' => Cryptocurrency::factory(),
            'position' => fake()->numberBetween(0, 49),
        ];
    }
}
