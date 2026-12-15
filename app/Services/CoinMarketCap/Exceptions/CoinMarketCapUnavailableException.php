<?php

namespace App\Services\CoinMarketCap\Exceptions;

/**
 * CoinMarketCap no respondió a tiempo o devolvió un error 5xx.
 */
class CoinMarketCapUnavailableException extends CoinMarketCapException
{
    public function errorCode(): string
    {
        return 'PROVIDER_UNAVAILABLE';
    }

    public function userMessage(): string
    {
        return 'El proveedor de datos (CoinMarketCap) no responde en este momento. Se muestran los últimos datos guardados.';
    }
}
