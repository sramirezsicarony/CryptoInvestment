<?php

namespace Tests\Feature;

use App\Models\Cryptocurrency;
use App\Models\PriceSnapshot;
use App\Services\PriceHistoryService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CoinHistoryApiTest extends TestCase
{
    use RefreshDatabase;

    private Cryptocurrency $bitcoin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC'));
        config(['app.display_timezone' => 'America/Bogota']);
        $this->bitcoin = Cryptocurrency::factory()->create(['cmc_id' => 1]);
    }

    private function snapshotAt(string $utc, string $price = '100'): void
    {
        PriceSnapshot::factory()->for($this->bitcoin)->create(['quoted_at' => $utc, 'price_usd' => $price]);
    }

    public function test_quick_range_returns_points_inside_the_range_in_order(): void
    {
        $this->snapshotAt('2026-12-15 11:00:00', '200');
        $this->snapshotAt('2026-12-15 06:00:00', '150');
        $this->snapshotAt('2026-12-13 12:00:00', '50'); // fuera de 24 h

        $this->getJson('/api/coins/1/history?range=24h')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', ['t' => '2026-12-15T06:00:00Z', 'price' => 150])
            ->assertJsonPath('data.1.price', 200)
            ->assertJsonPath('meta.range', '24h')
            ->assertJsonPath('meta.from', '2026-12-14T12:00:00Z')
            ->assertJsonPath('meta.sampled', false);
    }

    public function test_custom_dates_cover_full_days_in_the_display_timezone(): void
    {
        // 14/12 en Bogotá (UTC-5) = 14/12 05:00 UTC a 15/12 04:59:59 UTC.
        $this->snapshotAt('2026-12-14 04:59:00'); // 13/12 23:59 en Bogotá: fuera
        $this->snapshotAt('2026-12-14 05:00:00'); // dentro
        $this->snapshotAt('2026-12-15 04:59:00'); // dentro
        $this->snapshotAt('2026-12-15 05:00:00'); // 15/12 00:00 en Bogotá: fuera

        $this->getJson('/api/coins/1/history?from=2026-12-14&to=2026-12-14')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.from', '2026-12-14T05:00:00Z')
            ->assertJsonPath('meta.timezone', 'America/Bogota');
    }

    public function test_an_empty_range_explains_there_is_no_data(): void
    {
        $this->getJson('/api/coins/1/history?from=2020-01-01&to=2020-01-31')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.code', 'NO_DATA')
            ->assertJsonPath('meta.message', 'No hay datos almacenados para el rango seleccionado.');
    }

    public function test_long_series_are_sampled_and_keep_the_latest_point(): void
    {
        $start = CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC');
        $rows = [];

        for ($i = 0; $i < 1001; $i++) {
            $rows[] = ['cryptocurrency_id' => $this->bitcoin->id, 'price_usd' => $i, 'quoted_at' => $start->addMinutes($i)->format('Y-m-d H:i:s'), 'source' => 'snapshot'];
        }

        PriceSnapshot::query()->insert($rows);

        $response = $this->getJson('/api/coins/1/history?range=24h')->assertOk();

        $this->assertLessThanOrEqual(PriceHistoryService::MAX_POINTS + 1, count($response->json('data')));
        $this->assertSame(1001, $response->json('meta.total_points'));
        $this->assertTrue($response->json('meta.sampled'));
        $this->assertEquals(1000, $response->json('data')[count($response->json('data')) - 1]['price']);
    }

    public function test_invalid_ranges_are_rejected_with_clear_messages(): void
    {
        $this->getJson('/api/coins/1/history?from=2026-12-10&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonPath('error.fields.to.0', 'La fecha "hasta" no puede ser anterior a "desde".');

        $this->getJson('/api/coins/1/history?range=1y')->assertUnprocessable()->assertJsonPath('error.fields.range.0', 'El rango debe ser 24h, 7d o 30d.');
        $this->getJson('/api/coins/1/history')->assertUnprocessable();
        $this->getJson('/api/coins/1/history?range=7d&from=2026-12-01&to=2026-12-02')->assertUnprocessable();
        $this->getJson('/api/coins/1/history?from=2024-01-01&to=2026-12-01')
            ->assertUnprocessable()
            ->assertJsonPath('error.fields.to.0', 'El rango máximo es de un año.');
    }

    public function test_unknown_coin_returns_not_found(): void
    {
        $this->getJson('/api/coins/999/history?range=24h')->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
    }
}
