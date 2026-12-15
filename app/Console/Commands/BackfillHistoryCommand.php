<?php

namespace App\Console\Commands;

use App\Enums\SnapshotSource;
use App\Models\Cryptocurrency;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use App\Services\QuoteService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cmc:backfill {--days=30 : Días de historial horario a precargar (máx. 30)} {--force : Precargar aunque la moneda ya tenga historial precargado}')]
#[Description('Precarga historial horario de las monedas en seguimiento que aún no lo tienen (~8 créditos por moneda)')]
class BackfillHistoryCommand extends Command
{
    public function handle(QuoteService $quotes): int
    {
        $days = max(1, min(30, (int) $this->option('days')));

        $cryptocurrencies = Cryptocurrency::query()
            ->whereHas('watchlistItem')
            ->when(! $this->option('force'), fn ($query) => $query->whereDoesntHave(
                'priceSnapshots',
                fn ($snapshots) => $snapshots->where('source', SnapshotSource::Backfill),
            ))
            ->get();

        if ($cryptocurrencies->isEmpty()) {
            $this->info('No hay monedas pendientes de precarga.');

            return self::SUCCESS;
        }

        foreach ($cryptocurrencies as $cryptocurrency) {
            try {
                $saved = $quotes->backfill($cryptocurrency, $days);
                $this->info("{$cryptocurrency->symbol}: {$saved} puntos precargados.");
            } catch (CoinMarketCapException $exception) {
                $this->error("{$cryptocurrency->symbol}: {$exception->userMessage()}");

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
