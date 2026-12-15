<?php

namespace App\Services\CoinMarketCap\Exceptions;

/**
 * Clave ausente o inválida, problema de pago o endpoint no incluido en el plan (401/402/403).
 */
class CoinMarketCapAuthException extends CoinMarketCapException
{
    public function errorCode(): string
    {
        return 'PROVIDER_AUTH';
    }

    public function userMessage(): string
    {
        return 'El servicio de datos no está configurado correctamente. Contacta al administrador.';
    }
}
