/**
 * CryptoInvestment: SPA de una sola página (RNF-01).
 *
 * Orquesta el buscador (F1), la lista (F2), el tablero (F3), la actualización
 * automática (F4), la gráfica (F5) y los avisos de error (F7). Todos los datos
 * vienen de la API propia, que nunca expone la clave de CoinMarketCap.
 */

import { api } from './modules/api';
import { onBoardAction, renderBoard, renderBoardUnavailable } from './modules/board';
import { installLogoFallback } from './modules/coin-logo';
import { formatDateTime, formatTime } from './modules/format';
import { initHistoryChart } from './modules/history-chart';
import { setBanner, toast } from './modules/notify';
import { initSearch } from './modules/search';

const STORAGE_KEY = 'cryptoinvestment:refresh-seconds';
const CREDITS_REFRESH_MS = 10 * 60_000;

const ui = {
    lastUpdated: document.getElementById('last-updated'),
    interval: document.getElementById('refresh-interval'),
    refreshNow: document.getElementById('refresh-now'),
    status: document.getElementById('status-indicator'),
    credits: document.getElementById('credits-info'),
};

const statusStyles = {
    ok: { dot: 'bg-emerald-500', pill: 'bg-emerald-50 text-emerald-800', text: 'En línea' },
    stale: { dot: 'bg-amber-500', pill: 'bg-amber-50 text-amber-900', text: 'Datos desactualizados' },
    degraded: { dot: 'bg-amber-500', pill: 'bg-amber-50 text-amber-900', text: 'Proveedor sin respuesta' },
    rate_limited: { dot: 'bg-amber-500', pill: 'bg-amber-50 text-amber-900', text: 'Límite de consultas' },
    offline: { dot: 'bg-red-600', pill: 'bg-red-50 text-red-800', text: 'Sin conexión' },
};

let refreshSeconds = Number(localStorage.getItem(STORAGE_KEY)) || 60;
let pollTimer;
let pollController;
let lastSnapshotAt = null;
let items = [];

installLogoFallback();
const history = initHistoryChart();

function setStatus(key) {
    const style = statusStyles[key];
    ui.status.className = `inline-flex items-center gap-2 rounded-full px-3 py-1 font-medium ${style.pill}`;
    ui.status.querySelector('[data-dot]').className = `size-2.5 rounded-full ${style.dot}`;
    ui.status.querySelector('[data-text]').textContent = style.text;
}

/**
 * Traduce el estado que reporta el backend en indicador y banner (F7, RF-14).
 * @param {object} meta
 */
function applyMeta(meta) {
    const provider = meta.provider;
    // Las horas formateadas terminan en "p. m.", así que estas frases no agregan punto final.
    const dataFrom = meta.last_quote_at ? `Se muestran los datos del ${formatDateTime(meta.last_quote_at)}` : '';

    if (provider.status === 'rate_limited') {
        setStatus('rate_limited');
        setBanner({
            type: 'warning',
            title: 'Se alcanzó el límite de consultas a CoinMarketCap',
            detail: [provider.cooldown_until ? `Las actualizaciones se reanudarán a las ${formatTime(provider.cooldown_until)}` : '', dataFrom].filter(Boolean).join(' · '),
        });
    } else if (provider.status === 'degraded') {
        setStatus('degraded');
        setBanner({ type: 'warning', title: 'El proveedor de datos no responde', detail: [provider.message, dataFrom].filter(Boolean).join(' ') });
    } else if (meta.stale && items.length > 0) {
        setStatus('stale');
        setBanner({
            type: 'warning',
            title: 'Los datos pueden estar desactualizados',
            detail: ['No se ha guardado un snapshot reciente.', dataFrom, '· Verifica que la tarea programada esté en ejecución.'].filter(Boolean).join(' '),
        });
    } else {
        setStatus('ok');
        setBanner(null);
    }

    // Cuando entra un snapshot nuevo, la gráfica también se actualiza.
    if (lastSnapshotAt && meta.last_snapshot_at && meta.last_snapshot_at !== lastSnapshotAt) {
        history.reload();
    }

    lastSnapshotAt = meta.last_snapshot_at;
}

/** Trae los datos del tablero (0 créditos) y programa la siguiente actualización (F4). */
async function refresh() {
    clearTimeout(pollTimer);
    pollController?.abort();
    pollController = new AbortController();

    try {
        const { data, meta } = await api.quotes(pollController.signal);
        items = data;
        renderBoard(items);
        history.setCoins(items);
        applyMeta(meta);
        ui.lastUpdated.textContent = formatTime(new Date());
        ui.lastUpdated.dateTime = new Date().toISOString();
        ui.lastUpdated.title = meta.last_quote_at ? `Último dato de CoinMarketCap: ${formatDateTime(meta.last_quote_at)}` : '';
    } catch (error) {
        if (error.name === 'AbortError') {
            return;
        }

        setStatus('offline');
        setBanner({
            type: 'error',
            title: 'No se pudieron actualizar los datos',
            detail: items.length > 0 ? `${error.message} Se mantienen los últimos datos en pantalla.` : error.message,
        });

        if (items.length === 0) {
            renderBoardUnavailable('Se reintentará automáticamente; también puedes pulsar "Actualizar".');
        }
    } finally {
        schedule();
    }
}

function schedule() {
    clearTimeout(pollTimer);

    if (!document.hidden) {
        pollTimer = setTimeout(refresh, refreshSeconds * 1000);
    }
}

async function refreshCredits() {
    try {
        const { data } = await api.status();
        const credits = data.credits;

        if (credits?.monthly_limit) {
            ui.credits.textContent = `Créditos de la API usados este mes: ${credits.used_this_month.toLocaleString('es-CO')} de ${credits.monthly_limit.toLocaleString('es-CO')}.`;
        }
    } catch {
        // Informativo: si falla no se muestra nada.
    }
}

/** F1/F2: agrega la moneda y precarga su historial en segundo plano. */
async function addCoin(coin) {
    if (coin.in_watchlist) {
        toast(`${coin.name} ya está en tu lista.`, 'info');
        history.show(coin.cmc_id);

        return;
    }

    try {
        const response = await api.addToWatchlist(coin.cmc_id);
        toast(`${coin.name} (${coin.symbol}) se agregó a la lista.`, 'success');
        response.warnings?.forEach((warning) => toast(warning.message, 'warning', 8000));

        await refresh();
        history.show(coin.cmc_id);

        toast(`Cargando el historial de 30 días de ${coin.symbol}…`, 'info', 4000);
        api.backfillHistory(response.data.id)
            .then(() => history.reload(coin.cmc_id))
            .catch((error) => toast(`No se pudo precargar el historial de ${coin.symbol}: ${error.message}`, 'warning', 8000));
    } catch (error) {
        toast(error.message, error.code === 'ALREADY_IN_WATCHLIST' ? 'info' : 'error', 7000);
        refresh();
    }
}

async function removeCoin(itemId, name) {
    try {
        await api.removeFromWatchlist(itemId);
        toast(`${name} se quitó de la lista. Su historial se conserva.`, 'success');
    } catch (error) {
        toast(error.code === 'NOT_FOUND' ? `${name} ya no estaba en la lista.` : error.message, 'error');
    }

    refresh();
}

initSearch({ onSelect: addCoin });

onBoardAction((action, dataset) => {
    if (action === 'chart') {
        history.show(Number(dataset.cmcId));
    } else if (action === 'remove') {
        removeCoin(Number(dataset.itemId), dataset.name);
    }
});

ui.interval.value = String(refreshSeconds);
ui.interval.addEventListener('change', () => {
    refreshSeconds = Number(ui.interval.value);
    localStorage.setItem(STORAGE_KEY, String(refreshSeconds));
    toast(`Los datos se actualizarán cada ${ui.interval.selectedOptions[0].textContent}.`, 'info', 3000);
    schedule();
});

ui.refreshNow.addEventListener('click', refresh);

// Pausa con la pestaña oculta y actualiza al volver (RF-07).
document.addEventListener('visibilitychange', () => {
    if (document.hidden) {
        clearTimeout(pollTimer);
    } else {
        refresh();
    }
});

refresh();
refreshCredits();
setInterval(refreshCredits, CREDITS_REFRESH_MS);
