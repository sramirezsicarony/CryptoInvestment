<?php

namespace Tests\Feature;

use App\Models\Cryptocurrency;
use App\Models\WatchlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\FakesCoinMarketCap;
use Tests\TestCase;

class SyncCoinsCommandTest extends TestCase
{
    use FakesCoinMarketCap;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureCoinMarketCap();
    }

    public function test_it_inserts_new_coins_and_updates_existing_ones(): void
    {
        $bitcoin = Cryptocurrency::factory()->create(['cmc_id' => 1, 'name' => 'Old name', 'symbol' => 'BTC', 'cmc_rank' => 5]);
        WatchlistItem::factory()->for($bitcoin)->create();

        Http::fake(['cmc.test/v1/cryptocurrency/map*' => Http::response([
            'status' => ['error_code' => 0, 'credit_count' => 0],
            'data' => [
                ['id' => 1, 'name' => 'Bitcoin', 'symbol' => 'BTC', 'slug' => 'bitcoin', 'rank' => 1, 'is_active' => 1],
                ['id' => 1027, 'name' => 'Ethereum', 'symbol' => 'ETH', 'slug' => 'ethereum', 'rank' => 2, 'is_active' => 1],
            ],
        ])]);

        $this->artisan('cmc:sync-coins')
            ->expectsOutput('Catálogo sincronizado: 2 monedas.')
            ->assertSuccessful();

        $this->assertSame(2, Cryptocurrency::query()->count());
        $this->assertSame('Bitcoin', $bitcoin->fresh()->name);
        $this->assertSame(1, $bitcoin->fresh()->cmc_rank);
        // La moneda seguida conserva su id interno y su lugar en la lista.
        $this->assertTrue($bitcoin->fresh()->watchlistItem()->exists());
    }

    public function test_it_fails_with_a_clear_message_when_the_api_is_down(): void
    {
        Http::fake(['cmc.test/*' => Http::response(['status' => ['error_code' => 500]], 500)]);

        $this->artisan('cmc:sync-coins')
            ->expectsOutputToContain('no responde')
            ->assertFailed();
    }
}
