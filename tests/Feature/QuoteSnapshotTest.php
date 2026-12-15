<?php

namespace Tests\Feature;

use App\Enums\SnapshotSource;
use App\Models\Cryptocurrency;
use App\Models\PriceSnapshot;
use App\Models\WatchlistItem;
use App\Services\QuoteService;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesCoinMarketCap;
use Tests\TestCase;

class QuoteSnapshotTest extends TestCase
{
    use FakesCoinMarketCap;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCoinMarketCap();
    }

    private function followCoin(int $cmcId): Cryptocurrency
    {
        $cryptocurrency = Cryptocurrency::factory()->create(['cmc_id' => $cmcId]);
        WatchlistItem::factory()->for($cryptocurrency)->create();

        return $cryptocurrency;
    }

    public function test_snapshot_stores_one_row_per_followed_coin_with_a_single_api_call(): void
    {
        $bitcoin = $this->followCoin(1);
        $ethereum = $this->followCoin(1027);
        Cryptocurrency::factory()->create(['cmc_id' => 5426]); // en catálogo, pero no seguida

        Http::fake(['cmc.test/v3/cryptocurrency/quotes/latest*' => Http::response($this->cmcLatestQuotesPayload([1 => 44000.5, 1027 => 1380.25]))]);

        $this->artisan('cmc:snapshot')->expectsOutput('Snapshot guardado: 2 monedas.')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['id'] === '1,1027' || $request['id'] === '1027,1');
        $this->assertSame('44000.500000000000', $bitcoin->latestSnapshot->price_usd);
        $this->assertSame('1380.250000000000', $ethereum->latestSnapshot->price_usd);
        $this->assertSame(SnapshotSource::Snapshot, $bitcoin->latestSnapshot->source);
        $this->assertSame('2026-12-15 17:23:04', $bitcoin->latestSnapshot->quoted_at->toDateTimeString());
        $this->assertNotNull(Cache::get(QuoteService::LAST_SNAPSHOT_CACHE_KEY));
    }

    public function test_repeating_a_snapshot_of_the_same_quote_does_not_duplicate_rows(): void
    {
        $this->followCoin(1);
        Http::fake(['cmc.test/*' => Http::response($this->cmcLatestQuotesPayload([1 => 44000.5]))]);

        $this->artisan('cmc:snapshot')->assertSuccessful();
        $this->artisan('cmc:snapshot')->assertSuccessful();

        $this->assertDatabaseCount('price_snapshots', 1);
    }

    public function test_a_new_quote_time_adds_a_new_row(): void
    {
        $this->followCoin(1);
        Http::fakeSequence('cmc.test/*')
            ->push($this->cmcLatestQuotesPayload([1 => 44000.5], '2026-12-15T17:20:00.000Z'))
            ->push($this->cmcLatestQuotesPayload([1 => 44100.0], '2026-12-15T17:25:00.000Z'));

        $this->artisan('cmc:snapshot')->assertSuccessful();
        $this->artisan('cmc:snapshot')->assertSuccessful();

        $this->assertDatabaseCount('price_snapshots', 2);
    }

    public function test_snapshot_with_an_empty_watchlist_does_not_call_the_api(): void
    {
        Http::fake();

        $this->artisan('cmc:snapshot')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_snapshot_reports_a_rate_limit_without_crashing(): void
    {
        $this->followCoin(1);
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload(1008, 'rate limit'), 429)]);

        $this->artisan('cmc:snapshot')
            ->expectsOutputToContain('límite de consultas')
            ->assertFailed();

        $this->assertDatabaseCount('price_snapshots', 0);
    }

    public function test_a_coin_missing_from_the_response_is_skipped(): void
    {
        $this->followCoin(1);
        $this->followCoin(999999); // retirada de CMC: skip_invalid la omite
        Http::fake(['cmc.test/*' => Http::response($this->cmcLatestQuotesPayload([1 => 44000.5]))]);

        $this->artisan('cmc:snapshot')->expectsOutput('Snapshot guardado: 1 monedas.')->assertSuccessful();
    }

    public function test_backfill_stores_hourly_history_and_ignores_existing_points(): void
    {
        $bitcoin = $this->followCoin(1);
        PriceSnapshot::factory()->for($bitcoin)->create(['quoted_at' => '2026-12-14 00:00:00', 'price_usd' => '1']);

        Http::fake(['cmc.test/v3/cryptocurrency/quotes/historical*' => Http::response($this->cmcHistoricalPayload(1, [
            ['timestamp' => '2026-12-14T00:00:00.000Z', 'price' => 100.0],
            ['timestamp' => '2026-12-14T01:00:00.000Z', 'price' => 101.0],
            ['timestamp' => '2026-12-14T02:00:00.000Z', 'price' => 102.0],
        ]))]);

        $saved = $this->app->make(QuoteService::class)->backfill($bitcoin);

        $this->assertSame(2, $saved);
        $this->assertSame(3, $bitcoin->priceSnapshots()->count());
        // El punto que ya existía no se sobrescribe.
        $this->assertSame('1.000000000000', $bitcoin->priceSnapshots()->where('quoted_at', '2026-12-14 00:00:00')->value('price_usd'));
        $this->assertSame(2, $bitcoin->priceSnapshots()->where('source', SnapshotSource::Backfill)->count());
    }

    public function test_backfill_command_only_processes_coins_without_previous_backfill(): void
    {
        $bitcoin = $this->followCoin(1);
        PriceSnapshot::factory()->for($bitcoin)->backfill()->create();
        $this->followCoin(1027);

        Http::fake(['cmc.test/*' => Http::response($this->cmcHistoricalPayload(1027, [
            ['timestamp' => '2026-12-14T00:00:00.000Z', 'price' => 1300.0],
        ]))]);

        $this->artisan('cmc:backfill')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['id'] === 1027);
    }

    public function test_tasks_are_scheduled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events());

        $snapshot = $events->first(fn (Event $event): bool => str_contains($event->command, 'cmc:snapshot'));
        $sync = $events->first(fn (Event $event): bool => str_contains($event->command, 'cmc:sync-coins'));

        $this->assertSame('*/5 * * * *', $snapshot?->expression);
        $this->assertSame('0 3 * * *', $sync?->expression);
    }
}
