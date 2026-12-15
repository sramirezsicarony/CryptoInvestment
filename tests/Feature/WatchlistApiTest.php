<?php

namespace Tests\Feature;

use App\Enums\SnapshotSource;
use App\Models\Cryptocurrency;
use App\Models\PriceSnapshot;
use App\Models\WatchlistItem;
use App\Services\WatchlistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesCoinMarketCap;
use Tests\TestCase;

class WatchlistApiTest extends TestCase
{
    use FakesCoinMarketCap;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCoinMarketCap();
    }

    public function test_index_lists_followed_coins_in_order_with_their_latest_quote(): void
    {
        $ethereum = Cryptocurrency::factory()->create(['symbol' => 'ETH']);
        $bitcoin = Cryptocurrency::factory()->create(['symbol' => 'BTC']);
        WatchlistItem::factory()->for($ethereum)->create(['position' => 2]);
        WatchlistItem::factory()->for($bitcoin)->create(['position' => 1]);
        PriceSnapshot::factory()->for($bitcoin)->create(['quoted_at' => now()->subHour(), 'price_usd' => '1']);
        PriceSnapshot::factory()->for($bitcoin)->create(['quoted_at' => now(), 'price_usd' => '44000.5']);

        $this->getJson('/api/watchlist')
            ->assertOk()
            ->assertJsonPath('data.0.coin.symbol', 'BTC')
            ->assertJsonPath('data.0.quote.price', 44000.5)
            ->assertJsonPath('data.1.coin.symbol', 'ETH')
            ->assertJsonPath('data.1.quote', null)
            ->assertJsonStructure(['data' => [['id', 'position', 'added_at', 'coin' => ['cmc_id', 'symbol'], 'quote']]]);
    }

    public function test_store_adds_the_coin_and_returns_its_current_quote(): void
    {
        Cryptocurrency::factory()->create(['cmc_id' => 74, 'symbol' => 'DOGE']);
        Http::fake(['cmc.test/v3/cryptocurrency/quotes/latest*' => Http::response($this->cmcLatestQuotesPayload([74 => 0.1234]))]);

        $this->postJson('/api/watchlist', ['cmc_id' => 74])
            ->assertCreated()
            ->assertJsonPath('data.coin.symbol', 'DOGE')
            ->assertJsonPath('data.quote.price', 0.1234)
            ->assertJsonPath('warnings', []);

        $this->assertDatabaseCount('watchlist_items', 1);
        Http::assertSentCount(1);
    }

    public function test_store_keeps_the_coin_and_warns_when_coinmarketcap_fails(): void
    {
        Cryptocurrency::factory()->create(['cmc_id' => 74]);
        Http::fake(['cmc.test/*' => Http::response(['status' => ['error_code' => 500]], 503)]);

        $this->postJson('/api/watchlist', ['cmc_id' => 74])
            ->assertCreated()
            ->assertJsonPath('data.quote', null)
            ->assertJsonPath('warnings.0.code', 'PROVIDER_UNAVAILABLE');

        $this->assertDatabaseCount('watchlist_items', 1);
    }

    public function test_store_rejects_a_coin_that_is_already_followed(): void
    {
        $bitcoin = Cryptocurrency::factory()->create(['cmc_id' => 1, 'symbol' => 'BTC']);
        WatchlistItem::factory()->for($bitcoin)->create();
        Http::fake();

        $this->postJson('/api/watchlist', ['cmc_id' => 1])
            ->assertConflict()
            ->assertJsonPath('error.code', 'ALREADY_IN_WATCHLIST');

        Http::assertNothingSent();
    }

    public function test_store_rejects_unknown_or_invalid_coins(): void
    {
        $this->postJson('/api/watchlist', ['cmc_id' => 123456])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.fields.cmc_id.0', 'La moneda no existe en el catálogo.');

        $this->postJson('/api/watchlist', ['cmc_id' => 'abc'])->assertUnprocessable();
        $this->postJson('/api/watchlist', [])->assertUnprocessable();
    }

    public function test_store_rejects_coins_beyond_the_limit(): void
    {
        WatchlistItem::factory()->count(WatchlistService::MAX_ITEMS)->create();
        Cryptocurrency::factory()->create(['cmc_id' => 74]);

        $this->postJson('/api/watchlist', ['cmc_id' => 74])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'WATCHLIST_FULL');
    }

    public function test_backfill_loads_history_once(): void
    {
        $item = WatchlistItem::factory()->for(Cryptocurrency::factory()->state(['cmc_id' => 74]))->create();
        Http::fake(['cmc.test/v3/cryptocurrency/quotes/historical*' => Http::response($this->cmcHistoricalPayload(74, [
            ['timestamp' => '2026-12-14T00:00:00.000Z', 'price' => 0.1],
            ['timestamp' => '2026-12-14T01:00:00.000Z', 'price' => 0.2],
        ]))]);

        $this->postJson("/api/watchlist/{$item->id}/history")
            ->assertOk()
            ->assertJsonPath('data.saved', 2)
            ->assertJsonPath('data.already_loaded', false);

        $this->postJson("/api/watchlist/{$item->id}/history")
            ->assertOk()
            ->assertJsonPath('data.already_loaded', true);

        Http::assertSentCount(1);
        $this->assertSame(2, PriceSnapshot::query()->where('source', SnapshotSource::Backfill)->count());
    }

    public function test_backfill_reports_rate_limit_with_a_clear_error(): void
    {
        $item = WatchlistItem::factory()->create();
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload(1008, 'rate limit'), 429)]);

        $this->postJson("/api/watchlist/{$item->id}/history")
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'RATE_LIMIT');
    }

    public function test_destroy_removes_the_coin_but_keeps_its_history(): void
    {
        $item = WatchlistItem::factory()->create();
        PriceSnapshot::factory()->count(2)->for($item->cryptocurrency)->create();

        $this->deleteJson("/api/watchlist/{$item->id}")->assertNoContent();

        $this->assertDatabaseCount('watchlist_items', 0);
        $this->assertDatabaseCount('price_snapshots', 2);
    }

    public function test_destroy_returns_not_found_for_unknown_items(): void
    {
        $this->deleteJson('/api/watchlist/999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }
}
