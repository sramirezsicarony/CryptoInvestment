<?php

namespace App\Services\CoinMarketCap;

use App\Services\CoinMarketCap\Data\CoinMapData;
use App\Services\CoinMarketCap\Data\QuoteData;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapAuthException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapRateLimitException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapRequestException;
use App\Services\CoinMarketCap\Exceptions\CoinMarketCapUnavailableException;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Única clase del sistema que habla con CoinMarketCap y conoce la API key.
 *
 * Responsabilidades: autenticación, timeout y reintentos, traducir los errores
 * de CMC a excepciones propias, respetar una pausa (cooldown) tras un 429 y
 * normalizar las respuestas a DTOs independientes de la versión de la API.
 */
class CoinMarketCapClient
{
    public const COOLDOWN_CACHE_KEY = 'cmc:cooldown_until';

    public const LAST_ERROR_CACHE_KEY = 'cmc:last_error';

    public const LAST_SUCCESS_CACHE_KEY = 'cmc:last_success_at';

    /** Página máxima de /v1/cryptocurrency/map. */
    private const MAP_PAGE_SIZE = 5000;

    /** Cada página del catálogo pesa ~1 MB: se le da más tiempo que al resto. */
    private const MAP_TIMEOUT_SECONDS = 45;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly CacheRepository $cache,
        private readonly ?string $apiKey,
        private readonly string $baseUrl,
        private readonly int $timeoutSeconds = 10,
        private readonly string $convert = 'USD',
    ) {}

    /**
     * Catálogo completo de monedas activas (0 créditos).
     *
     * @return list<CoinMapData>
     */
    public function map(): array
    {
        $coins = [];
        $start = 1;

        do {
            $page = $this->get('/v1/cryptocurrency/map', [
                'listing_status' => 'active',
                'sort' => 'cmc_rank',
                'start' => $start,
                'limit' => self::MAP_PAGE_SIZE,
                // Solo los campos necesarios: reduce el tamaño de la respuesta.
                'aux' => 'is_active',
            ], self::MAP_TIMEOUT_SECONDS)['data'] ?? [];

            foreach ($page as $item) {
                $coins[] = CoinMapData::fromApi($item);
            }

            $start += self::MAP_PAGE_SIZE;
        } while (count($page) === self::MAP_PAGE_SIZE);

        return $coins;
    }

    /**
     * Cotización actual de varias monedas en una sola llamada (1 crédito por cada 250).
     *
     * @param  list<int>  $cmcIds
     * @return array<int, QuoteData> Indexado por cmc_id; los ids inválidos se omiten.
     */
    public function latestQuotes(array $cmcIds): array
    {
        if ($cmcIds === []) {
            return [];
        }

        $data = $this->get('/v3/cryptocurrency/quotes/latest', [
            'id' => implode(',', array_unique($cmcIds)),
            'convert' => $this->convert,
            'skip_invalid' => 'true',
        ])['data'] ?? [];

        $quotes = [];

        foreach ($data as $coin) {
            $usd = $this->extractConvertedQuote($coin['quote'] ?? []);

            if ($usd === null) {
                continue;
            }

            $cmcId = (int) $coin['id'];
            $quotes[$cmcId] = QuoteData::fromApi($cmcId, $usd, (string) ($usd['last_updated'] ?? $coin['last_updated']));
        }

        return $quotes;
    }

    /**
     * Serie histórica de una moneda (~8 créditos por 30 días a intervalo de 1 h).
     *
     * @return list<QuoteData>
     */
    public function historicalQuotes(int $cmcId, CarbonInterface $from, CarbonInterface $to, string $interval = '1h'): array
    {
        $data = $this->get('/v3/cryptocurrency/quotes/historical', [
            'id' => $cmcId,
            'time_start' => $from->copy()->utc()->toIso8601ZuluString(),
            'time_end' => $to->copy()->utc()->toIso8601ZuluString(),
            'interval' => $interval,
            'count' => 10000,
            'convert' => $this->convert,
        ])['data'] ?? [];

        $points = $data[(string) $cmcId]['quotes'] ?? $data['quotes'] ?? [];
        $quotes = [];

        foreach ($points as $point) {
            $usd = $this->extractConvertedQuote($point['quote'] ?? []);

            if ($usd === null) {
                continue;
            }

            $quotes[] = QuoteData::fromApi($cmcId, $usd, (string) ($usd['timestamp'] ?? $point['timestamp']));
        }

        return $quotes;
    }

    /**
     * URL del logo de varias monedas (1 crédito por cada 250).
     *
     * @param  list<int>  $cmcIds
     * @return array<int, string> Indexado por cmc_id.
     */
    public function logos(array $cmcIds): array
    {
        if ($cmcIds === []) {
            return [];
        }

        $data = $this->get('/v2/cryptocurrency/info', [
            'id' => implode(',', array_unique($cmcIds)),
            'aux' => 'logo',
            'skip_invalid' => 'true',
        ])['data'] ?? [];

        $logos = [];

        foreach ($data as $cmcId => $info) {
            if (! empty($info['logo'])) {
                $logos[(int) $cmcId] = (string) $info['logo'];
            }
        }

        return $logos;
    }

    /**
     * Límites del plan y uso de créditos (0 créditos).
     *
     * @return array{plan: array<string, mixed>, usage: array<string, mixed>}
     */
    public function keyInfo(): array
    {
        $data = $this->get('/v1/key/info')['data'] ?? [];

        return [
            'plan' => $data['plan'] ?? [],
            'usage' => $data['usage'] ?? [],
        ];
    }

    /**
     * Momento hasta el cual no se debe llamar a CMC por un 429 previo.
     */
    public function cooldownUntil(): ?CarbonImmutable
    {
        $until = $this->cache->get(self::COOLDOWN_CACHE_KEY);

        return $until !== null ? CarbonImmutable::parse($until) : null;
    }

    /**
     * Ejecuta un GET con autenticación, timeout, reintentos y traducción de errores.
     *
     * @param  array<string, scalar>  $query
     * @return array<string, mixed>
     *
     * @throws CoinMarketCapException
     */
    private function get(string $path, array $query = [], ?int $timeoutSeconds = null): array
    {
        $this->guardAgainstMissingKey();
        $this->guardAgainstCooldown();

        try {
            $response = $this->request($timeoutSeconds ?? $this->timeoutSeconds)->get($path, $query);
        } catch (ConnectionException $exception) {
            throw $this->recordFailure(new CoinMarketCapUnavailableException(
                "Sin conexión con CoinMarketCap ({$path}): {$exception->getMessage()}",
                previous: $exception,
            ));
        }

        if ($response->successful()) {
            $this->cache->forever(self::LAST_SUCCESS_CACHE_KEY, now('UTC')->toIso8601String());

            return $response->json() ?? [];
        }

        throw $this->recordFailure($this->exceptionFor($response, $path));
    }

    private function request(int $timeoutSeconds): PendingRequest
    {
        return $this->http
            ->baseUrl($this->baseUrl)
            ->withHeaders(['X-CMC_PRO_API_KEY' => (string) $this->apiKey])
            ->acceptJson()
            ->timeout($timeoutSeconds)
            ->connectTimeout(5)
            ->retry(
                times: 3,
                sleepMilliseconds: fn (int $attempt): int => $attempt * 500,
                when: fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            );
    }

    /**
     * Traduce una respuesta de error de CMC a la excepción propia correspondiente.
     */
    private function exceptionFor(Response $response, string $path): CoinMarketCapException
    {
        $status = $response->status();
        // CMC envía error_code a veces como número y a veces como texto.
        $providerCode = is_numeric($response->json('status.error_code')) ? (int) $response->json('status.error_code') : null;
        $message = sprintf('CoinMarketCap %s respondió %d: %s', $path, $status, $response->json('status.error_message') ?? $response->reason());

        return match (true) {
            $status === 429 => $this->startCooldown($message, $providerCode),
            in_array($status, [401, 402, 403], true) => new CoinMarketCapAuthException($message, $status, $providerCode),
            $status === 400 => new CoinMarketCapRequestException($message, $status, $providerCode),
            default => new CoinMarketCapUnavailableException($message, $status, $providerCode),
        };
    }

    /**
     * Calcula y guarda la pausa según el tipo de límite excedido.
     */
    private function startCooldown(string $message, ?int $providerCode): CoinMarketCapRateLimitException
    {
        $now = CarbonImmutable::now('UTC');

        $retryAt = match ($providerCode) {
            1009 => $now->addDay()->startOfDay(),      // límite diario
            1010 => $now->addMonth()->startOfMonth(),  // límite mensual
            default => $now->addMinute(),              // 1008 por minuto, 1011 por IP
        };

        $this->cache->put(self::COOLDOWN_CACHE_KEY, $retryAt->toIso8601String(), $retryAt);

        return new CoinMarketCapRateLimitException($message, $retryAt, 429, $providerCode);
    }

    private function guardAgainstMissingKey(): void
    {
        if (blank($this->apiKey)) {
            throw $this->recordFailure(new CoinMarketCapAuthException('COINMARKETCAP_API_KEY no está configurada en .env'));
        }
    }

    private function guardAgainstCooldown(): void
    {
        $until = $this->cooldownUntil();

        if ($until !== null && $until->isFuture()) {
            throw new CoinMarketCapRateLimitException("Pausa activa por límite de CoinMarketCap hasta {$until->toIso8601String()}", $until);
        }
    }

    /**
     * Registra el error para el log y para el indicador de estado de la interfaz.
     */
    private function recordFailure(CoinMarketCapException $exception): CoinMarketCapException
    {
        Log::warning($exception->getMessage(), ['code' => $exception->errorCode()]);

        $this->cache->put(self::LAST_ERROR_CACHE_KEY, [
            'code' => $exception->errorCode(),
            'message' => $exception->userMessage(),
            'at' => now('UTC')->toIso8601String(),
        ], now()->addDay());

        return $exception;
    }

    /**
     * Obtiene el bloque de precios en la moneda de conversión, sea cual sea el formato.
     *
     * v3 latest devuelve `quote: [{symbol: "USD", ...}]`; v2 e historical devuelven `quote: {USD: {...}}`.
     *
     * @param  array<int|string, mixed>  $quote
     * @return array<string, mixed>|null
     */
    private function extractConvertedQuote(array $quote): ?array
    {
        if (isset($quote[$this->convert]) && is_array($quote[$this->convert])) {
            return $quote[$this->convert];
        }

        foreach ($quote as $entry) {
            if (is_array($entry) && ($entry['symbol'] ?? null) === $this->convert) {
                return $entry;
            }
        }

        return null;
    }
}
