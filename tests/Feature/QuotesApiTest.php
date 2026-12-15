<?php

namespace Tests\Feature;

use App\Models\PriceSnapshot;
use App\Models\WatchlistItem;
use App\Services\CoinMarketCap\CoinMarketCapClient;
use App\Services\QuoteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QuotesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake();
    }

    public function test_quotes_return_dashboard_data_and_meta_without_calling_coinmarketcap(): void
    {
        $this->freezeTime();
        $item = WatchlistItem::factory()->create();
        PriceSnapshot::factory()->for($item->cryptocurrency)->create([
            'quoted_at' => now()->subMinutes(3),
            'price_usd' => '44000.5',
            'percent_change_1h' => '-0.5',
            'percent_change_24h' => '2.25',
            'percent_change_7d' => '-10',
            'volume_24h' => '35000000000.12',
            'market_cap' => '900000000000.50',
        ]);
        Cache::forever(QuoteService::LAST_SNAPSHOT_CACHE_KEY, now()->subMinutes(2)->toIso8601String());

        $this->getJson('/api/quotes')
            ->assertOk()
            ->assertJsonPath('data.0.quote.price', 44000.5)
            ->assertJsonPath('data.0.quote.percent_change_24h', 2.25)
            ->assertJsonPath('data.0.quote.volume_24h', 35000000000.12)
            ->assertJsonPath('meta.stale', false)
            ->assertJsonPath('meta.snapshot_interval_minutes', 5)
            ->assertJsonPath('meta.provider.status', 'ok')
            ->assertJsonPath('meta.last_quote_at', now()->subMinutes(3)->startOfSecond()->toIso8601ZuluString());

        Http::assertNothingSent();
    }

    public function test_data_is_stale_after_two_intervals_without_a_snapshot(): void
    {
        Cache::forever(QuoteService::LAST_SNAPSHOT_CACHE_KEY, now()->subMinutes(11)->toIso8601String());

        $this->getJson('/api/quotes')->assertOk()->assertJsonPath('meta.stale', true);
    }

    public function test_provider_errors_are_reported_until_a_later_success(): void
    {
        Cache::put(CoinMarketCapClient::LAST_SUCCESS_CACHE_KEY, now()->subMinutes(10)->toIso8601String());
        Cache::put(CoinMarketCapClient::LAST_ERROR_CACHE_KEY, ['code' => 'PROVIDER_UNAVAILABLE', 'message' => 'No responde', 'at' => now()->subMinutes(5)->toIso8601String()]);

        $this->getJson('/api/quotes')
            ->assertJsonPath('meta.provider.status', 'degraded')
            ->assertJsonPath('meta.provider.message', 'No responde');

        Cache::put(CoinMarketCapClient::LAST_SUCCESS_CACHE_KEY, now()->toIso8601String());

        $this->getJson('/api/quotes')->assertJsonPath('meta.provider.status', 'ok');
    }

    public function test_active_cooldown_is_reported_as_rate_limited(): void
    {
        Cache::put(CoinMarketCapClient::COOLDOWN_CACHE_KEY, now()->addMinute()->toIso8601String(), 60);

        $this->getJson('/api/quotes')
            ->assertJsonPath('meta.provider.status', 'rate_limited')
            ->assertJsonPath('meta.provider.cooldown_until', now()->addMinute()->startOfSecond()->toIso8601ZuluString());
    }
}
