/**
 * Tablero de monedas seguidas (F3): tabla en escritorio y tarjetas en celular.
 */

import { coinLogo } from './coin-logo';
import { escapeHtml, formatCompactUsd, formatDateTime, formatFullUsd, formatPercent, formatPrice, trend } from './format';

const elements = {
    loading: document.getElementById('board-loading'),
    empty: document.getElementById('board-empty'),
    table: document.getElementById('board-table'),
    rows: document.getElementById('board-rows'),
    cards: document.getElementById('board-cards'),
    count: document.getElementById('board-count'),
};

/** Último precio mostrado por moneda, para destacar los cambios (RF-06). */
const previousPrices = new Map();

/** @param {number|null} value */
function change(value) {
    const { className, arrow, label } = trend(value);

    return `<span class="${className} inline-flex items-center gap-0.5 font-medium tabular-nums" title="${label}">`
        + `${arrow ? `<span aria-hidden="true" class="text-[10px]">${arrow}</span>` : ''}${formatPercent(value)}</span>`;
}

function flashClass(cmcId, price) {
    const previous = previousPrices.get(cmcId);

    if (previous === undefined || price === null || previous === price) {
        return '';
    }

    return price > previous ? 'flash-up' : 'flash-down';
}

function actions(item, compact = false) {
    const coin = item.coin;
    const base = 'rounded-md px-2.5 py-1 text-xs font-medium focus:outline-none focus:ring-2';

    return `
        <button type="button" data-action="chart" data-cmc-id="${coin.cmc_id}"
                class="${base} border border-slate-300 text-slate-700 hover:bg-slate-100 focus:ring-indigo-200"
                aria-label="Ver gráfica de ${escapeHtml(coin.name)}">Gráfica</button>
        <button type="button" data-action="remove" data-item-id="${item.id}" data-name="${escapeHtml(coin.name)}"
                class="${base} ${compact ? '' : 'ml-1'} border border-red-200 text-red-700 hover:bg-red-50 focus:ring-red-200"
                aria-label="Quitar ${escapeHtml(coin.name)} de la lista">Quitar</button>`;
}

function coinCell(coin) {
    return `<div class="flex items-center gap-3">
        ${coinLogo(coin)}
        <div class="min-w-0">
            <p class="truncate font-medium text-slate-900">${escapeHtml(coin.name)}</p>
            <p class="text-xs text-slate-500">${escapeHtml(coin.symbol)}${coin.rank ? ` · #${coin.rank}` : ''}</p>
        </div>
    </div>`;
}

function tableRow(item) {
    const { coin, quote } = item;
    const price = quote?.price ?? null;
    const quotedAt = quote ? `Dato de CoinMarketCap: ${formatDateTime(quote.quoted_at)}` : 'Aún sin cotización';

    return `<tr class="hover:bg-slate-50" data-cmc-id="${coin.cmc_id}">
        <td class="px-4 py-3 sm:px-5">${coinCell(coin)}</td>
        <td class="px-3 py-3 text-right font-semibold tabular-nums ${flashClass(coin.cmc_id, price)}" title="${quotedAt}">${formatPrice(price)}</td>
        <td class="px-3 py-3 text-right">${change(quote?.percent_change_1h ?? null)}</td>
        <td class="px-3 py-3 text-right">${change(quote?.percent_change_24h ?? null)}</td>
        <td class="px-3 py-3 text-right">${change(quote?.percent_change_7d ?? null)}</td>
        <td class="hidden px-3 py-3 text-right tabular-nums text-slate-700 lg:table-cell" title="${formatFullUsd(quote?.volume_24h)}">${formatCompactUsd(quote?.volume_24h ?? null)}</td>
        <td class="hidden px-3 py-3 text-right tabular-nums text-slate-700 lg:table-cell" title="${formatFullUsd(quote?.market_cap)}">${formatCompactUsd(quote?.market_cap ?? null)}</td>
        <td class="whitespace-nowrap px-4 py-3 text-right sm:px-5">${actions(item)}</td>
    </tr>`;
}

function card(item) {
    const { coin, quote } = item;
    const price = quote?.price ?? null;

    return `<li class="space-y-3 px-4 py-4" data-cmc-id="${coin.cmc_id}">
        <div class="flex items-start justify-between gap-3">
            ${coinCell(coin)}
            <p class="text-right text-base font-semibold tabular-nums ${flashClass(coin.cmc_id, price)}">${formatPrice(price)}</p>
        </div>
        <dl class="grid grid-cols-3 gap-2 text-center text-xs">
            <div class="rounded-md bg-slate-50 py-1.5"><dt class="text-slate-500">1 h</dt><dd>${change(quote?.percent_change_1h ?? null)}</dd></div>
            <div class="rounded-md bg-slate-50 py-1.5"><dt class="text-slate-500">24 h</dt><dd>${change(quote?.percent_change_24h ?? null)}</dd></div>
            <div class="rounded-md bg-slate-50 py-1.5"><dt class="text-slate-500">7 d</dt><dd>${change(quote?.percent_change_7d ?? null)}</dd></div>
        </dl>
        <dl class="grid grid-cols-2 gap-2 text-xs">
            <div><dt class="text-slate-500">Volumen 24 h</dt><dd class="font-medium tabular-nums">${formatCompactUsd(quote?.volume_24h ?? null)}</dd></div>
            <div><dt class="text-slate-500">Cap. de mercado</dt><dd class="font-medium tabular-nums">${formatCompactUsd(quote?.market_cap ?? null)}</dd></div>
        </dl>
        <div class="flex justify-end gap-2">${actions(item, true)}</div>
    </li>`;
}

/**
 * @param {Array<{id: number, coin: object, quote: object|null}>} items
 */
export function renderBoard(items) {
    setEmptyMessage('Tu lista está vacía', 'Usa el buscador para agregar tu primera criptomoneda.');
    elements.loading.classList.add('hidden');
    elements.empty.classList.toggle('hidden', items.length > 0);
    elements.table.classList.toggle('hidden', items.length === 0);
    elements.count.textContent = items.length ? `(${items.length})` : '';

    elements.rows.innerHTML = items.map(tableRow).join('');
    elements.cards.innerHTML = items.map(card).join('');

    previousPrices.clear();
    items.forEach((item) => previousPrices.set(item.coin.cmc_id, item.quote?.price ?? null));
}

/**
 * Primera carga fallida: no hay datos que mostrar, pero tampoco se debe decir que la lista está vacía.
 * @param {string} detail
 */
export function renderBoardUnavailable(detail) {
    elements.loading.classList.add('hidden');
    elements.table.classList.add('hidden');
    elements.rows.innerHTML = '';
    elements.cards.innerHTML = '';
    elements.count.textContent = '';
    setEmptyMessage('No se pudo cargar la lista de seguimiento', detail);
    elements.empty.classList.remove('hidden');
}

function setEmptyMessage(title, detail) {
    elements.empty.querySelector('[data-title]').textContent = title;
    elements.empty.querySelector('[data-detail]').textContent = detail;
}

/**
 * @param {(action: 'chart'|'remove', dataset: DOMStringMap) => void} handler
 */
export function onBoardAction(handler) {
    document.getElementById('tablero').addEventListener('click', (event) => {
        const button = event.target.closest('button[data-action]');

        if (button) {
            handler(button.dataset.action, button.dataset);
        }
    });
}
