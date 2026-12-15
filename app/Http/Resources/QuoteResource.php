<?php

namespace App\Http\Resources;

use App\Models\PriceSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Cotización de un snapshot. Los montos viajan como número JSON y las fechas en ISO 8601 UTC;
 * el formato de moneda y la zona horaria se aplican en el navegador.
 *
 * @mixin PriceSnapshot
 */
class QuoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'price' => (float) $this->price_usd,
            'percent_change_1h' => $this->nullableFloat($this->percent_change_1h),
            'percent_change_24h' => $this->nullableFloat($this->percent_change_24h),
            'percent_change_7d' => $this->nullableFloat($this->percent_change_7d),
            'volume_24h' => $this->nullableFloat($this->volume_24h),
            'market_cap' => $this->nullableFloat($this->market_cap),
            'quoted_at' => $this->quoted_at->toIso8601ZuluString(),
        ];
    }

    private function nullableFloat(?string $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
