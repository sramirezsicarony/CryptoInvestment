<?php

namespace App\Providers;

use App\Services\CoinMarketCap\CoinMarketCapClient;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CoinMarketCapClient::class, fn (Application $app): CoinMarketCapClient => new CoinMarketCapClient(
            http: $app->make(HttpFactory::class),
            cache: $app->make(CacheRepository::class),
            apiKey: config('services.coinmarketcap.key'),
            baseUrl: config('services.coinmarketcap.base_url'),
            timeoutSeconds: config('services.coinmarketcap.timeout'),
            convert: config('services.coinmarketcap.convert'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
