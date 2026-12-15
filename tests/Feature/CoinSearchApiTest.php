<?php

namespace Tests\Feature;

use App\Models\Cryptocurrency;
use App\Models\WatchlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoinSearchApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake();

        $bitcoin = Cryptocurrency::factory()->create(['cmc_id' => 1, 'name' => 'Bitcoin', 'symbol' => 'BTC', 'cmc_rank' => 1]);
        WatchlistItem::factory()->for($bitcoin)->create();
        Cryptocurrency::factory()->create(['cmc_id' => 2, 'name' => 'Bitcoin Cash', 'symbol' => 'BCH', 'cmc_rank' => 20]);
        Cryptocurrency::factory()->create(['cmc_id' => 3, 'name' => 'HarryPotterObamaSonic10Inu', 'symbol' => 'BITCOIN', 'cmc_rank' => 900]);
        Cryptocurrency::factory()->create(['cmc_id' => 4, 'name' => 'Bitcoin Fork', 'symbol' => 'BTC', 'cmc_rank' => 3000]);
        Cryptocurrency::factory()->create(['cmc_id' => 5, 'name' => 'Ethereum', 'symbol' => 'ETH', 'cmc_rank' => 2]);
        Cryptocurrency::factory()->inactive()->create(['cmc_id' => 6, 'name' => 'Dead Bitcoin', 'symbol' => 'DBTC']);
    }

    public function test_search_by_symbol_puts_the_best_ranked_exact_match_first(): void
    {
        $response = $this->getJson('/api/coins/search?q=btc')->assertOk();

        $this->assertSame([1, 4], array_column($response->json('data'), 'cmc_id'));
        $response->assertJsonPath('data.0.in_watchlist', true)
            ->assertJsonPath('data.1.in_watchlist', false)
            ->assertJsonStructure(['data' => [['cmc_id', 'name', 'symbol', 'slug', 'rank', 'logo_url', 'in_watchlist']]]);
    }

    public function test_search_by_name_ranks_bitcoin_before_a_coin_whose_symbol_is_the_word(): void
    {
        $response = $this->getJson('/api/coins/search?q=bitcoin')->assertOk();

        $this->assertSame(1, $response->json('data.0.cmc_id'));
        $this->assertContains(2, array_column($response->json('data'), 'cmc_id'));
        // Las monedas inactivas no aparecen.
        $this->assertNotContains(6, array_column($response->json('data'), 'cmc_id'));
    }

    public function test_search_does_not_call_coinmarketcap(): void
    {
        $this->getJson('/api/coins/search?q=eth')->assertOk()->assertJsonPath('data.0.symbol', 'ETH');

        Http::assertNothingSent();
    }

    public function test_like_wildcards_are_searched_literally(): void
    {
        $this->getJson('/api/coins/search?q=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_empty_query_returns_a_validation_error(): void
    {
        $this->getJson('/api/coins/search?q=')
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.message', 'Escribe el nombre o el símbolo de una moneda.');
    }

    public function test_results_are_limited_to_ten(): void
    {
        Cryptocurrency::factory()->count(15)->sequence(fn ($sequence) => ['name' => "Token {$sequence->index}"])->create();

        $this->getJson('/api/coins/search?q=token')->assertOk()->assertJsonCount(10, 'data');
    }
}
