/**
 * Gráfica del historial (F5) con Chart.js.
 *
 * El eje X es numérico (milisegundos) y las etiquetas se formatean con Intl en la zona
 * de visualización, así la gráfica y el resto de la página muestran la misma hora sin
 * depender de un adaptador de fechas.
 */

import { CategoryScale, Chart, Filler, LinearScale, LineController, LineElement, PointElement, Tooltip } from 'chart.js';
import { api } from './api';
import { displayTimezone, escapeHtml, formatAxisLabel, formatAxisPrice, formatDateTime, formatPrice, isoDateInDisplayZone } from './format';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip);

const COLORS = {
    up: { line: '#047857', fill: 'rgba(4, 120, 87, 0.08)' },
    down: { line: '#b91c1c', fill: 'rgba(185, 28, 28, 0.08)' },
};

/** Ancho aproximado que necesita cada etiqueta del eje X ("24 de nov", "09:00 p. m.") más su separación. */
const PIXELS_PER_TIME_TICK = 90;

/**
 * Reparte las fechas del eje X de forma uniforme entre el inicio y el fin del rango, con tantas
 * como quepan en el ancho de la gráfica (de 3 a 7). Así no se superponen en el celular.
 * @param {import('chart.js').Scale} scale
 */
function spreadTimeTicks(scale) {
    const { min, max, width } = scale;

    if (!Number.isFinite(min) || !Number.isFinite(max) || max <= min) {
        return;
    }

    const count = Math.min(7, Math.max(3, Math.floor(width / PIXELS_PER_TIME_TICK)));
    const step = (max - min) / (count - 1);

    scale.ticks = Array.from({ length: count }, (_, index) => ({ value: min + step * index }));
}

export function initHistoryChart() {
    const els = {
        coin: document.getElementById('history-coin'),
        form: document.getElementById('history-form'),
        from: document.getElementById('history-from'),
        to: document.getElementById('history-to'),
        rangeButtons: [...document.querySelectorAll('[data-range]')],
        error: document.getElementById('history-error'),
        empty: document.getElementById('history-empty'),
        meta: document.getElementById('history-meta'),
        subtitle: document.getElementById('history-subtitle'),
        canvas: document.getElementById('history-chart'),
    };

    /** @type {{ cmcId: number|null, period: { range?: string, from?: string, to?: string } }} */
    const state = { cmcId: null, period: { range: '7d' } };
    let controller;
    let spanMs = 7 * 86_400_000;

    els.to.max = isoDateInDisplayZone(0);
    els.from.max = isoDateInDisplayZone(0);

    const chart = new Chart(els.canvas, {
        type: 'line',
        data: { datasets: [{ data: [], borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, tension: 0.2, fill: true }] },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 300 },
            interaction: { mode: 'index', intersect: false },
            parsing: false,
            normalized: true,
            scales: {
                x: {
                    type: 'linear',
                    grid: { display: false },
                    ticks: { autoSkip: false, maxRotation: 0, callback: (value) => formatAxisLabel(value, spanMs) },
                    afterBuildTicks: spreadTimeTicks,
                },
                y: {
                    grid: { color: '#f1f5f9' },
                    ticks: { maxTicksLimit: 6, callback: (value) => formatAxisPrice(value) },
                },
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        title: (items) => formatDateTime(items[0].parsed.x),
                        label: (item) => ` ${formatPrice(item.parsed.y)}`,
                    },
                },
            },
        },
    });

    const showError = (message) => {
        els.error.textContent = message;
        els.error.classList.toggle('hidden', !message);
    };

    const showEmpty = (title, detail) => {
        els.empty.querySelector('[data-title]').textContent = title;
        els.empty.querySelector('[data-detail]').textContent = detail;
        els.empty.classList.remove('hidden');
        els.empty.classList.add('grid');
    };

    const hideEmpty = () => {
        els.empty.classList.add('hidden');
        els.empty.classList.remove('grid');
    };

    const markRange = (range) => {
        els.rangeButtons.forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.range === range)));
    };

    const load = async () => {
        if (!state.cmcId) {
            chart.data.datasets[0].data = [];
            chart.update();
            els.meta.textContent = '';
            showEmpty('Agrega una moneda para ver su historial', 'La gráfica usa los precios guardados por el sistema.');

            return;
        }

        controller?.abort();
        controller = new AbortController();
        showError('');

        try {
            const { data, meta } = await api.history(state.cmcId, state.period, controller.signal);
            const points = data.map((point) => ({ x: Date.parse(point.t), y: point.price }));

            spanMs = Date.parse(meta.to) - Date.parse(meta.from);
            const rising = points.length < 2 || points.at(-1).y >= points[0].y;
            const palette = rising ? COLORS.up : COLORS.down;

            Object.assign(chart.data.datasets[0], { data: points, borderColor: palette.line, backgroundColor: palette.fill, label: meta.coin.symbol });
            chart.options.scales.x.min = Date.parse(meta.from);
            chart.options.scales.x.max = Date.parse(meta.to);
            chart.update();

            els.subtitle.textContent = `${meta.coin.name} (${meta.coin.symbol}) · datos almacenados por el sistema.`;

            if (points.length === 0) {
                showEmpty(meta.message ?? 'No hay datos para el rango seleccionado', 'Prueba con un rango más amplio o espera al próximo snapshot.');
                els.meta.textContent = '';

                return;
            }

            hideEmpty();
            const change = points.length > 1 ? ((points.at(-1).y - points[0].y) / points[0].y) * 100 : 0;
            els.meta.innerHTML = `${escapeHtml(meta.points)} puntos${meta.sampled ? ` (muestreo de ${escapeHtml(meta.total_points)})` : ''}`
                + ` · ${escapeHtml(formatDateTime(meta.from))} – ${escapeHtml(formatDateTime(meta.to))}`
                + ` · variación en el rango: <span class="${rising ? 'text-emerald-700' : 'text-red-700'} font-medium">${rising ? '▲' : '▼'} ${change.toFixed(2)} %</span>`
                + ` · hora de ${escapeHtml(displayTimezone)}`;
        } catch (error) {
            if (error.name === 'AbortError') {
                return;
            }

            const fieldMessage = Object.values(error.fields ?? {}).flat()[0];
            showError(fieldMessage ?? error.message);
        }
    };

    els.rangeButtons.forEach((button) => button.addEventListener('click', () => {
        state.period = { range: button.dataset.range };
        els.from.value = '';
        els.to.value = '';
        markRange(button.dataset.range);
        load();
    }));

    els.form.addEventListener('submit', (event) => {
        event.preventDefault();
        const from = els.from.value;
        const to = els.to.value;

        if (!from || !to) {
            showError('Indica las fechas "desde" y "hasta", o elige un rango rápido.');

            return;
        }

        if (from > to) {
            showError('La fecha "hasta" no puede ser anterior a "desde".');

            return;
        }

        state.period = { from, to };
        markRange(null);
        load();
    });

    els.coin.addEventListener('change', () => {
        state.cmcId = Number(els.coin.value) || null;
        load();
    });

    markRange('7d');

    return {
        /**
         * Sincroniza el selector con la lista de seguimiento.
         * @param {Array<{coin: {cmc_id: number, name: string, symbol: string}}>} items
         */
        setCoins(items) {
            const current = state.cmcId;
            els.coin.innerHTML = items
                .map(({ coin }) => `<option value="${coin.cmc_id}">${escapeHtml(coin.name)} (${escapeHtml(coin.symbol)})</option>`)
                .join('');

            const stillThere = items.some(({ coin }) => coin.cmc_id === current);
            state.cmcId = stillThere ? current : (items[0]?.coin.cmc_id ?? null);
            els.coin.value = state.cmcId ?? '';

            if (!stillThere) {
                load();
            }
        },

        /** @param {number} cmcId */
        show(cmcId) {
            state.cmcId = cmcId;
            els.coin.value = String(cmcId);
            load();
            els.canvas.closest('section').scrollIntoView({ behavior: 'smooth', block: 'start' });
        },

        /** Recarga si la moneda indicada (o cualquiera) es la que se está viendo. */
        reload(cmcId = null) {
            if (cmcId === null || cmcId === state.cmcId) {
                load();
            }
        },
    };
}
