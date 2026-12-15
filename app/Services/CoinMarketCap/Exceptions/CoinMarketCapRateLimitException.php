<?php

namespace App\Services\CoinMarketCap\Exceptions;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Se excedió el límite por minuto, diario o mensual del plan (HTTP 429).
 */
class CoinMarketCapRateLimitException extends CoinMarketCapException
{
    public function __construct(
        string $message,
        public readonly CarbonImmutable $retryAt,
        ?int $httpStatus = 429,
        ?int $providerErrorCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $providerErrorCode, $previous);
    }

    public function errorCode(): string
    {
        return 'RATE_LIMIT';
    }

    public function userMessage(): string
    {
        return 'Se alcanzó el límite de consultas a CoinMarketCap. Se reintentará automáticamente; mientras tanto se muestran los últimos datos guardados.';
    }
}
