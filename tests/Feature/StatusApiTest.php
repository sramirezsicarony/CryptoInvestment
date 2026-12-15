<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesCoinMarketCap;
use Tests\TestCase;

class StatusApiTest extends TestCase
{
    use FakesCoinMarketCap;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCoinMarketCap();
    }

    public function test_status_includes_credit_usage_cached_for_ten_minutes(): void
    {
        Http::fake(['cmc.test/v1/key/info' => Http::response([
            'status' => ['error_code' => 0],
            'data' => [
                'plan' => ['credit_limit_monthly' => 15000, 'rate_limit_minute' => 50],
                'usage' => ['current_day' => ['credits_used' => 12], 'current_month' => ['credits_used' => 48, 'credits_left' => 14952]],
            ],
        ])]);

        $this->getJson('/api/status')
            ->assertOk()
            ->assertJsonPath('data.credits.monthly_limit', 15000)
            ->assertJsonPath('data.credits.left_this_month', 14952)
            ->assertJsonPath('data.watchlist_count', 0);

        $this->getJson('/api/status')->assertOk();

        Http::assertSentCount(1);
    }

    public function test_status_still_answers_when_coinmarketcap_is_down(): void
    {
        Http::fake(['cmc.test/*' => Http::response([], 503)]);

        $this->getJson('/api/status')
            ->assertOk()
            ->assertJsonPath('data.credits', null)
            ->assertJsonPath('data.provider.status', 'degraded');
    }

    public function test_api_is_rate_limited_per_ip(): void
    {
        Http::fake();

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/watchlist')->assertOk();
        }

        $this->getJson('/api/watchlist')
            ->assertTooManyRequests()
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS');
    }

    public function test_unsupported_methods_use_the_uniform_error_format(): void
    {
        $this->deleteJson('/api/watchlist')
            ->assertMethodNotAllowed()
            ->assertJsonPath('error.code', 'HTTP_405');
    }
}
