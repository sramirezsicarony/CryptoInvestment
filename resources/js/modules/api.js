/**
 * Cliente de la API propia. El navegador nunca habla con CoinMarketCap (RNF-03).
 *
 * Todas las respuestas de error del backend tienen la forma { error: { code, message } };
 * aquí se convierten en ApiError para que la interfaz muestre mensajes claros (F7).
 */

const REQUEST_TIMEOUT_MS = 20_000;

export class ApiError extends Error {
    /**
     * @param {string} message Mensaje para el usuario.
     * @param {string} code Código estable (RATE_LIMIT, VALIDATION_ERROR, NETWORK_ERROR…).
     * @param {number} status Estado HTTP (0 si no hubo respuesta).
     * @param {Record<string, string[]>} [fields] Errores de validación por campo.
     */
    constructor(message, code, status, fields = {}) {
        super(message);
        this.name = 'ApiError';
        this.code = code;
        this.status = status;
        this.fields = fields;
    }
}

/**
 * @param {string} path Ruta relativa a /api.
 * @param {{ method?: string, body?: unknown, signal?: AbortSignal }} [options]
 */
async function request(path, { method = 'GET', body, signal } = {}) {
    const timeout = AbortSignal.timeout(REQUEST_TIMEOUT_MS);
    const combined = signal ? AbortSignal.any([signal, timeout]) : timeout;

    let response;

    try {
        response = await fetch(`/api/${path}`, {
            method,
            headers: {
                Accept: 'application/json',
                ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body !== undefined ? JSON.stringify(body) : undefined,
            signal: combined,
        });
    } catch (error) {
        if (signal?.aborted) {
            throw error; // Cancelada a propósito: no es un error para el usuario.
        }

        const message = timeout.aborted
            ? 'El servidor tardó demasiado en responder. Se reintentará en la próxima actualización.'
            : 'No hay conexión con el servidor. Revisa tu conexión a internet.';

        throw new ApiError(message, timeout.aborted ? 'TIMEOUT' : 'NETWORK_ERROR', 0);
    }

    if (response.status === 204) {
        return null;
    }

    const payload = await response.json().catch(() => null);

    if (!response.ok) {
        const error = payload?.error ?? {};

        throw new ApiError(
            error.message ?? `Error inesperado del servidor (${response.status}).`,
            error.code ?? `HTTP_${response.status}`,
            response.status,
            error.fields ?? {},
        );
    }

    return payload;
}

export const api = {
    searchCoins: (query, signal) => request(`coins/search?q=${encodeURIComponent(query)}`, { signal }),
    quotes: (signal) => request('quotes', { signal }),
    status: () => request('status'),
    addToWatchlist: (cmcId) => request('watchlist', { method: 'POST', body: { cmc_id: cmcId } }),
    backfillHistory: (itemId) => request(`watchlist/${itemId}/history`, { method: 'POST' }),
    removeFromWatchlist: (itemId) => request(`watchlist/${itemId}`, { method: 'DELETE' }),

    /**
     * @param {number} cmcId
     * @param {{ range?: string, from?: string, to?: string }} period
     * @param {AbortSignal} [signal]
     */
    history: (cmcId, period, signal) => {
        const params = new URLSearchParams(Object.entries(period).filter(([, value]) => value));

        return request(`coins/${cmcId}/history?${params}`, { signal });
    },
};
