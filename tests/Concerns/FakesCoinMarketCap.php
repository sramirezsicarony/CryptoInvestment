<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Utilidades para simular CoinMarketCap sin consumir créditos.
 */
trait FakesCoinMarketCap
{
    protected function configureCoinMarketCap(?string $apiKey = 'test-key'): void
    {
        config([
            'services.coinmarketcap.key' => $apiKey,
            'services.coinmarketcap.base_url' => 'https://cmc.test',
            'services.coinmarketcap.timeout' => 10,
            'services.coinmarketcap.convert' => 'USD',
        ]);

        // Evita esperar de verdad entre reintentos.
        Sleep::fake();
        Http::preventStrayRequests();
    }

    /**
     * Respuesta de /v3/cryptocurrency/quotes/latest (data y quote como arreglos).
     *
     * @param  array<int, float>  $pricesByCmcId
     * @return array<string, mixed>
     */
    protected function cmcLatestQuotesPayload(array $pricesByCmcId, string $lastUpdated = '2026-12-15T17:23:04.000Z'): array
    {
        $data = [];

        foreach ($pricesByCmcId as $cmcId => $price) {
            $data[] = [
                'id' => $cmcId,
                'name' => "Coin {$cmcId}",
                'symbol' => "C{$cmcId}",
                'last_updated' => $lastUpdated,
                'quote' => [[
                    'id' => 2781,
                    'symbol' => 'USD',
                    'price' => $price,
                    'volume_24h' => 35640833453.338,
                    'percent_change_1h' => -0.601174565517,
                    'percent_change_24h' => -3.964997868628,
                    'percent_change_7d' => 2.5,
                    'market_cap' => 902452479631.187,
                    'last_updated' => $lastUpdated,
                ]],
            ];
        }

        return ['status' => $this->cmcStatus(), 'data' => $data];
    }

    /**
     * Respuesta de /v3/cryptocurrency/quotes/historical (quote como objeto {USD: ...}).
     *
     * @param  list<array{timestamp: string, price: float}>  $points
     * @return array<string, mixed>
     */
    protected function cmcHistoricalPayload(int $cmcId, array $points): array
    {
        return [
            'status' => $this->cmcStatus(),
            'data' => [
                (string) $cmcId => [
                    'id' => $cmcId,
                    'quotes' => array_map(fn (array $point): array => [
                        'timestamp' => $point['timestamp'],
                        'quote' => ['USD' => [
                            'price' => $point['price'],
                            'volume_24h' => 1000.5,
                            'percent_change_1h' => 0.1,
                            'percent_change_24h' => 1.2,
                            'percent_change_7d' => -3.4,
                            'market_cap' => 99999.99,
                            'timestamp' => $point['timestamp'],
                        ]],
                    ], $points),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function cmcErrorPayload(int|string $errorCode, string $message): array
    {
        return ['status' => $this->cmcStatus($errorCode, $message)];
    }

    /**
     * @return array<string, mixed>
     */
    private function cmcStatus(int|string $errorCode = 0, ?string $message = null): array
    {
        return [
            'timestamp' => '2026-12-15T17:24:00.000Z',
            'error_code' => $errorCode,
            'error_message' => $message,
            'credit_count' => 1,
        ];
    }
}
