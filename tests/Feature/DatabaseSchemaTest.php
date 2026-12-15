<?php

namespace Tests\Feature;

use App\Enums\SnapshotSource;
use App\Models\Cryptocurrency;
use App\Models\PriceSnapshot;
use App\Models\WatchlistItem;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_load_catalog_and_default_watchlist(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(10, Cryptocurrency::query()->count());
        $this->assertSame(
            ['BTC', 'ETH', 'SOL'],
            WatchlistItem::query()->orderBy('position')->with('cryptocurrency')->get()
                ->pluck('cryptocurrency.symbol')->all(),
        );
    }

    public function test_seeders_are_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(10, Cryptocurrency::query()->count());
        $this->assertSame(3, WatchlistItem::query()->count());
    }

    public function test_cmc_id_is_unique(): void
    {
        Cryptocurrency::factory()->create(['cmc_id' => 1]);

        $this->expectException(UniqueConstraintViolationException::class);

        Cryptocurrency::factory()->create(['cmc_id' => 1]);
    }

    public function test_a_coin_can_only_be_once_in_the_watchlist(): void
    {
        $cryptocurrency = Cryptocurrency::factory()->create();
        WatchlistItem::factory()->for($cryptocurrency)->create();

        $this->expectException(UniqueConstraintViolationException::class);

        WatchlistItem::factory()->for($cryptocurrency)->create();
    }

    public function test_snapshots_are_unique_per_coin_and_quote_time(): void
    {
        $cryptocurrency = Cryptocurrency::factory()->create();
        $quotedAt = now('UTC')->startOfMinute();
        PriceSnapshot::factory()->for($cryptocurrency)->create(['quoted_at' => $quotedAt]);

        $this->expectException(UniqueConstraintViolationException::class);

        PriceSnapshot::factory()->for($cryptocurrency)->create(['quoted_at' => $quotedAt]);
    }

    public function test_latest_snapshot_is_the_most_recent_quote(): void
    {
        $cryptocurrency = Cryptocurrency::factory()->create();
        PriceSnapshot::factory()->for($cryptocurrency)->create(['quoted_at' => now('UTC')->subHour(), 'price_usd' => '100']);
        PriceSnapshot::factory()->for($cryptocurrency)->create(['quoted_at' => now('UTC'), 'price_usd' => '200']);
        PriceSnapshot::factory()->for($cryptocurrency)->create(['quoted_at' => now('UTC')->subDay(), 'price_usd' => '50']);

        $this->assertSame('200.000000000000', $cryptocurrency->latestSnapshot->price_usd);
    }

    public function test_prices_keep_decimal_precision(): void
    {
        $snapshot = PriceSnapshot::factory()->create(['price_usd' => '0.000012345678']);

        $this->assertSame('0.000012345678', $snapshot->fresh()->price_usd);
    }

    public function test_snapshot_source_is_cast_to_enum(): void
    {
        $snapshot = PriceSnapshot::factory()->backfill()->create();

        $this->assertSame(SnapshotSource::Backfill, $snapshot->fresh()->source);
    }

    public function test_deleting_a_coin_removes_its_watchlist_item_and_history(): void
    {
        $cryptocurrency = Cryptocurrency::factory()->create();
        WatchlistItem::factory()->for($cryptocurrency)->create();
        PriceSnapshot::factory()->count(3)->for($cryptocurrency)->create();

        $cryptocurrency->delete();

        $this->assertDatabaseCount('watchlist_items', 0);
        $this->assertDatabaseCount('price_snapshots', 0);
    }

    public function test_removing_a_coin_from_the_watchlist_keeps_its_history(): void
    {
        $cryptocurrency = Cryptocurrency::factory()->create();
        $item = WatchlistItem::factory()->for($cryptocurrency)->create();
        PriceSnapshot::factory()->count(3)->for($cryptocurrency)->create();

        $item->delete();

        $this->assertSame(3, $cryptocurrency->priceSnapshots()->count());
    }
}
