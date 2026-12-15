<?php

namespace App\Services\CoinMarketCap\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Error al comunicarse con CoinMarketCap.
 *
 * Cada subclase define un código estable para la API propia y un mensaje
 * apto para mostrar al usuario (F7); el detalle técnico queda en getMessage().
 */
abstract class CoinMarketCapException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $providerErrorCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Código estable que se expone en las respuestas JSON (p. ej. RATE_LIMIT).
     */
    abstract public function errorCode(): string;

    /**
     * Mensaje en español para mostrar en la interfaz.
     */
    abstract public function userMessage(): string;
}
