<?php

namespace App\Services\CoinMarketCap\Exceptions;

/**
 * Petición rechazada por CoinMarketCap (400), por ejemplo un id inexistente.
 */
class CoinMarketCapRequestException extends CoinMarketCapException
{
    public function errorCode(): string
    {
        return 'PROVIDER_BAD_REQUEST';
    }

    public function userMessage(): string
    {
        return 'CoinMarketCap no tiene datos para la moneda solicitada.';
    }
}
