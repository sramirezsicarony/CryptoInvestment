<?php

namespace App\Console\Commands;

use App\Services\CoinCatalogService;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cmc:sync-coins')]
#[Description('Sincroniza el catálogo local de monedas con CoinMarketCap (0 créditos)')]
class SyncCoinsCommand extends Command
{
    public function handle(CoinCatalogService $catalog): int
    {
        try {
            $count = $catalog->sync();
        } catch (CoinMarketCapException $exception) {
            $this->error($exception->userMessage());
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Catálogo sincronizado: {$count} monedas.");

        return self::SUCCESS;
    }
}
