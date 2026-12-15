<?php

namespace App\Console\Commands;

use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use App\Services\QuoteService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cmc:snapshot')]
#[Description('Guarda un snapshot de precios de las monedas en seguimiento (1 crédito por cada 250 monedas)')]
class SnapshotQuotesCommand extends Command
{
    public function handle(QuoteService $quotes): int
    {
        try {
            $saved = $quotes->snapshotWatchlist();
        } catch (CoinMarketCapException $exception) {
            $this->error($exception->userMessage());
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        if ($saved === 0) {
            $this->info('La lista de seguimiento está vacía o CMC no devolvió datos: no se guardó nada.');

            return self::SUCCESS;
        }

        $this->info("Snapshot guardado: {$saved} monedas.");

        return self::SUCCESS;
    }
}
