<?php

use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapRateLimitException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapUnavailableException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Formato de error uniforme de la API: { "error": { "code", "message", ...extra } }.
 *
 * @param  array<string, mixed>  $extra
 */
$apiError = fn (int $status, string $code, string $message, array $extra = []): JsonResponse => response()->json([
    'error' => ['code' => $code, 'message' => $message] + $extra,
], $status);

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás de un proxy con HTTPS (por ejemplo Caddy en el despliegue de AWS) se confía en sus
        // cabeceras X-Forwarded-* para generar URLs https. Sin TRUSTED_PROXIES no se confía en nadie.
        if ($trustedProxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $trustedProxies);
        }
    })
    ->withExceptions(function (Exceptions $exceptions) use ($apiError): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $exception, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError(422, 'VALIDATION_ERROR', $exception->getMessage(), ['fields' => $exception->errors()]);
            }
        });

        $exceptions->render(function (NotFoundHttpException $exception, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError(404, 'NOT_FOUND', 'El recurso solicitado no existe.');
            }
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError(429, 'TOO_MANY_REQUESTS', 'Demasiadas peticiones. Espera un momento e inténtalo de nuevo.')
                    ->withHeaders($exception->getHeaders());
            }
        });

        // Cualquier otro error HTTP (405, 403, ...) con el mismo formato.
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                return $apiError($exception->getStatusCode(), 'HTTP_'.$exception->getStatusCode(), $exception->getMessage() ?: 'La petición no se pudo procesar.')
                    ->withHeaders($exception->getHeaders());
            }
        });

        // Errores de CoinMarketCap que no se manejaron en el flujo normal.
        $exceptions->render(function (CoinMarketCapException $exception, Request $request) use ($apiError) {
            if ($request->is('api/*')) {
                $status = match (true) {
                    $exception instanceof CoinMarketCapRateLimitException => 429,
                    $exception instanceof CoinMarketCapUnavailableException => 503,
                    default => 502,
                };

                return $apiError($status, $exception->errorCode(), $exception->userMessage());
            }
        });
    })->create();
