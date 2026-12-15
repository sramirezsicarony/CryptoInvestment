<?php

namespace Tests\Feature;

use App\Services\CoinMarketCap\CoinMarketCapClient;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapAuthException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapRateLimitException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapRequestException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesCoinMarketCap;
use Tests\TestCase;

class CoinMarketCapClientTest extends TestCase
{
    use FakesCoinMarketCap;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCoinMarketCap();
    }

    private function client(): CoinMarketCapClient
    {
        return $this->app->make(CoinMarketCapClient::class);
    }

    public function test_latest_quotes_parses_v3_response_in_a_single_call(): void
    {
        Http::fake(['cmc.test/v3/cryptocurrency/quotes/latest*' => Http::response($this->cmcLatestQuotesPayload([1 => 44853.670161851354, 1027 => 0.000012345678]))]);

        $quotes = $this->client()->latestQuotes([1, 1027]);

        $this->assertSame([1, 1027], array_keys($quotes));
        $this->assertSame('44853.670161851354', $quotes[1]->price);
        $this->assertSame('0.000012345678', $quotes[1027]->price);
        $this->assertSame('-0.601175', $quotes[1]->percentChange1h);
        $this->assertSame('902452479631.19', $quotes[1]->marketCap);
        $this->assertTrue($quotes[1]->quotedAt->equalTo(CarbonImmutable::parse('2026-12-15 17:23:04', 'UTC')));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-CMC_PRO_API_KEY', 'test-key')
            && $request['id'] === '1,1027'
            && $request['convert'] === 'USD'
            && $request['skip_invalid'] === 'true');
    }

    public function test_latest_quotes_does_not_call_the_api_without_ids(): void
    {
        Http::fake();

        $this->assertSame([], $this->client()->latestQuotes([]));
        Http::assertNothingSent();
    }

    public function test_historical_quotes_parses_object_quote_format(): void
    {
        Http::fake(['cmc.test/v3/cryptocurrency/quotes/historical*' => Http::response($this->cmcHistoricalPayload(1, [
            ['timestamp' => '2026-12-14T00:00:00.000Z', 'price' => 100.5],
            ['timestamp' => '2026-12-14T01:00:00.000Z', 'price' => 101.25],
        ]))]);

        $quotes = $this->client()->historicalQuotes(1, now()->subDay(), now());

        $this->assertCount(2, $quotes);
        $this->assertSame('101.250000000000', $quotes[1]->price);
        $this->assertSame('2026-12-14 01:00:00', $quotes[1]->quotedAt->toDateTimeString());
        Http::assertSent(fn (Request $request): bool => $request['interval'] === '1h' && $request['id'] === 1);
    }

    public function test_map_requests_only_needed_fields(): void
    {
        Http::fake(['cmc.test/v1/cryptocurrency/map*' => Http::response([
            'status' => ['error_code' => 0],
            'data' => [['id' => 1, 'name' => 'Bitcoin', 'symbol' => 'BTC', 'slug' => 'bitcoin', 'rank' => 1, 'is_active' => 1]],
        ])]);

        $coins = $this->client()->map();

        $this->assertCount(1, $coins);
        $this->assertSame('Bitcoin', $coins[0]->name);
        Http::assertSent(fn (Request $request): bool => $request['aux'] === 'is_active' && $request['listing_status'] === 'active');
    }

    public function test_invalid_key_throws_auth_exception_and_records_the_error(): void
    {
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload(1001, 'This API Key is invalid.'), 401)]);

        try {
            $this->client()->keyInfo();
            $this->fail('Se esperaba CoinMarketCapAuthException');
        } catch (CoinMarketCapAuthException $exception) {
            $this->assertSame(401, $exception->httpStatus);
            $this->assertSame(1001, $exception->providerErrorCode);
            $this->assertSame('PROVIDER_AUTH', $exception->errorCode());
        }

        $this->assertSame('PROVIDER_AUTH', Cache::get(CoinMarketCapClient::LAST_ERROR_CACHE_KEY)['code']);
    }

    public function test_error_code_sent_as_string_is_understood(): void
    {
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload('1002', 'API key missing.'), 401)]);

        try {
            $this->client()->keyInfo();
            $this->fail('Se esperaba CoinMarketCapAuthException');
        } catch (CoinMarketCapAuthException $exception) {
            $this->assertSame(1002, $exception->providerErrorCode);
        }
    }

    public function test_missing_api_key_fails_without_calling_the_api(): void
    {
        $this->configureCoinMarketCap(apiKey: null);
        $this->app->forgetInstance(CoinMarketCapClient::class);
        Http::fake();

        $this->expectException(CoinMarketCapAuthException::class);

        try {
            $this->client()->latestQuotes([1]);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_minute_rate_limit_starts_a_cooldown_that_blocks_further_calls(): void
    {
        $this->freezeTime();
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload(1008, "You've exceeded your API Key's HTTP request rate limit."), 429)]);

        try {
            $this->client()->latestQuotes([1]);
            $this->fail('Se esperaba CoinMarketCapRateLimitException');
        } catch (CoinMarketCapRateLimitException $exception) {
            $this->assertTrue($exception->retryAt->equalTo(now()->addMinute()));
        }

        $this->expectException(CoinMarketCapRateLimitException::class);

        try {
            $this->client()->latestQuotes([1]);
        } finally {
            // El segundo intento no llegó a CMC: la pausa lo bloqueó.
            Http::assertSentCount(1);
        }
    }

    public function test_cooldown_expires_after_one_minute(): void
    {
        $this->freezeTime();
        Http::fakeSequence('cmc.test/*')
            ->push($this->cmcErrorPayload(1008, 'rate limit'), 429)
            ->push($this->cmcLatestQuotesPayload([1 => 10.0]));

        try {
            $this->client()->latestQuotes([1]);
        } catch (CoinMarketCapRateLimitException) {
        }

        $this->travel(61)->seconds();

        $this->assertCount(1, $this->client()->latestQuotes([1]));
    }

    public function test_monthly_limit_pauses_until_next_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'UTC'));
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload(1010, 'monthly limit'), 429)]);

        try {
            $this->client()->latestQuotes([1]);
            $this->fail('Se esperaba CoinMarketCapRateLimitException');
        } catch (CoinMarketCapRateLimitException $exception) {
            $this->assertSame('2027-01-01 00:00:00', $exception->retryAt->toDateTimeString());
        }
    }

    public function test_server_errors_are_retried_three_times_then_reported_as_unavailable(): void
    {
        Http::fake(['cmc.test/*' => Http::response(['status' => ['error_code' => 500]], 503)]);

        try {
            $this->client()->latestQuotes([1]);
            $this->fail('Se esperaba CoinMarketCapUnavailableException');
        } catch (CoinMarketCapUnavailableException $exception) {
            $this->assertSame('PROVIDER_UNAVAILABLE', $exception->errorCode());
        }

        Http::assertSentCount(3);
    }

    public function test_a_transient_server_error_is_recovered_by_retrying(): void
    {
        Http::fakeSequence('cmc.test/*')
            ->push(['status' => ['error_code' => 500]], 502)
            ->push($this->cmcLatestQuotesPayload([1 => 10.0]));

        $this->assertCount(1, $this->client()->latestQuotes([1]));
        Http::assertSentCount(2);
        $this->assertNotNull(Cache::get(CoinMarketCapClient::LAST_SUCCESS_CACHE_KEY));
    }

    public function test_connection_timeout_is_reported_as_unavailable(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->expectException(CoinMarketCapUnavailableException::class);

        $this->client()->latestQuotes([1]);
    }

    public function test_bad_request_is_not_retried(): void
    {
        Http::fake(['cmc.test/*' => Http::response($this->cmcErrorPayload('400', "No data found for 'id': '999999999'"), 400)]);

        $this->expectException(CoinMarketCapRequestException::class);

        try {
            $this->client()->latestQuotes([999999999]);
        } finally {
            Http::assertSentCount(1);
        }
    }
}
