<?php

namespace App\Services;

use App\Models\Cryptocurrency;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Serie histórica para la gráfica (F5), siempre desde la base de datos propia.
 */
class PriceHistoryService
{
    /** Máximo de puntos por respuesta: suficiente para la gráfica y liviano en celulares. */
    public const MAX_POINTS = 500;

    /**
     * @return array{points: list<array{t: string, price: float}>, total: int, sampled: bool}
     */
    public function series(Cryptocurrency $cryptocurrency, CarbonInterface $from, CarbonInterface $to, int $maxPoints = self::MAX_POINTS): array
    {
        $rows = $cryptocurrency->priceSnapshots()
            ->whereBetween('quoted_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')])
            ->orderBy('quoted_at')
            ->toBase()
            ->get(['quoted_at', 'price_usd']);

        $total = $rows->count();
        $sampled = $total > $maxPoints;

        if ($sampled) {
            // Se toma un punto de cada `step` y siempre el último, para que la gráfica termine en el dato más reciente.
            $step = (int) ceil($total / $maxPoints);
            $last = $rows->last();
            $rows = $rows->nth($step);

            if ($rows->last() !== $last) {
                $rows->push($last);
            }
        }

        $points = $rows->map(fn (object $row): array => [
            't' => CarbonImmutable::parse($row->quoted_at, 'UTC')->toIso8601ZuluString(),
            'price' => (float) $row->price_usd,
        ])->values()->all();

        return ['points' => $points, 'total' => $total, 'sampled' => $sampled];
    }
}
