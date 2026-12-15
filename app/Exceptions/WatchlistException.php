<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Regla de negocio de la lista de seguimiento que impide una operación.
 */
class WatchlistException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status,
    ) {
        parent::__construct($message);
    }

    public static function alreadyFollowing(string $symbol): self
    {
        return new self("{$symbol} ya está en la lista de seguimiento.", 'ALREADY_IN_WATCHLIST', 409);
    }

    public static function full(int $limit): self
    {
        return new self("La lista admite como máximo {$limit} monedas. Quita alguna para agregar otra.", 'WATCHLIST_FULL', 422);
    }

    /**
     * Laravel usa este método para responder cuando la excepción no se captura.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'error' => ['code' => $this->errorCode, 'message' => $this->getMessage()],
        ], $this->status);
    }
}
