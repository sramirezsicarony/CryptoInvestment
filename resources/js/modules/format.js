/**
 * Formato de moneda, porcentajes y fechas con Intl (es-CO, USD).
 * Las fechas llegan en UTC desde la API y se muestran en la zona configurada (RNF-08).
 */

const LOCALE = 'es-CO';

export const displayTimezone = document.querySelector('meta[name="display-timezone"]')?.content
    || Intl.DateTimeFormat().resolvedOptions().timeZone;

const twoDecimals = new Intl.NumberFormat(LOCALE, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Escalas en español: "mil M" = 10^9 (millardo), "B" se evita porque en español es 10^12. */
const COMPACT_SCALES = [
    { value: 1e12, suffix: 'B' },
    { value: 1e9, suffix: 'mil M' },
    { value: 1e6, suffix: 'M' },
    { value: 1e3, suffix: 'mil' },
];

const usdFull = new Intl.NumberFormat(LOCALE, { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });

const percent = new Intl.NumberFormat(LOCALE, {
    style: 'percent',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
    signDisplay: 'exceptZero',
});

const timeFormat = new Intl.DateTimeFormat(LOCALE, {
    timeZone: displayTimezone,
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
});

const dateTimeFormat = new Intl.DateTimeFormat(LOCALE, {
    timeZone: displayTimezone,
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

const axisFormats = {
    hours: new Intl.DateTimeFormat(LOCALE, { timeZone: displayTimezone, hour: '2-digit', minute: '2-digit' }),
    days: new Intl.DateTimeFormat(LOCALE, { timeZone: displayTimezone, day: '2-digit', month: 'short' }),
};

/**
 * Precio con decimales según su magnitud: $44.853,67 · $0,5396 · $0,00001234.
 * @param {number|null} value
 */
export function formatPrice(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    const abs = Math.abs(value);
    const digits = abs >= 1 ? 2 : abs >= 0.01 ? 4 : abs >= 0.0001 ? 6 : 8;

    return new Intl.NumberFormat(LOCALE, {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: digits,
        maximumFractionDigits: digits,
    }).format(value);
}

/**
 * Etiqueta corta del eje Y: sin decimales en precios grandes (US$ 52.000), para dar ancho a la gráfica en celular.
 * @param {number} value
 */
export function formatAxisPrice(value) {
    return Math.abs(value) >= 1000
        ? `US$ ${new Intl.NumberFormat(LOCALE, { maximumFractionDigits: 0 }).format(value)}`
        : formatPrice(value);
}

/**
 * Monto grande en notación compacta consistente: US$ 35,64 mil M · US$ 2,75 mil M · US$ 917,19 mil M.
 * (Intl con notation "compact" en es-CO mezcla "2747,1 M" y "36,03 mil M").
 * @param {number|null} value
 */
export function formatCompactUsd(value) {
    if (value === null || value === undefined) {
        return '—';
    }

    const scale = COMPACT_SCALES.find(({ value: threshold }) => Math.abs(value) >= threshold);

    return scale
        ? `US$ ${twoDecimals.format(value / scale.value)} ${scale.suffix}`
        : `US$ ${twoDecimals.format(value)}`;
}

/** @param {number|null} value Monto completo para el tooltip. */
export function formatFullUsd(value) {
    return value === null || value === undefined ? '' : usdFull.format(value);
}

/** @param {number|null} value Variación en puntos porcentuales (p. ej. -3.96). */
export function formatPercent(value) {
    return value === null || value === undefined ? '—' : percent.format(value / 100);
}

/** @param {string|Date|null} value */
export function formatTime(value) {
    return value ? timeFormat.format(new Date(value)) : '—';
}

/** @param {string|Date|number|null} value */
export function formatDateTime(value) {
    return value ? dateTimeFormat.format(new Date(value)) : '—';
}

/**
 * Etiqueta del eje X según el ancho del rango mostrado.
 * @param {number} timestamp
 * @param {number} spanMs
 */
export function formatAxisLabel(timestamp, spanMs) {
    return (spanMs <= HOURS_AXIS_MAX_SPAN_MS ? axisFormats.hours : axisFormats.days).format(new Date(timestamp));
}

const HOURS_AXIS_MAX_SPAN_MS = 2 * 86_400_000;

const groupFormats = {
    day: new Intl.DateTimeFormat(LOCALE, { timeZone: displayTimezone, day: 'numeric', month: 'short', year: 'numeric' }),
    year: new Intl.DateTimeFormat(LOCALE, { timeZone: displayTimezone, year: 'numeric' }),
};

/** Versiones más cortas de la etiqueta de un día, para tramos angostos: "14 de dic" y "14/12". */
const shortDayFormats = [
    new Intl.DateTimeFormat(LOCALE, { timeZone: displayTimezone, day: 'numeric', month: 'short' }),
    new Intl.DateTimeFormat(LOCALE, { timeZone: displayTimezone, day: 'numeric', month: 'numeric' }),
];

/**
 * Agrupación de la segunda fila del eje X: si la primera fila muestra horas, se agrupa por día;
 * si muestra días, por año. Siempre en la zona de visualización.
 * @param {number} spanMs
 * @returns {'day'|'year'}
 */
export function axisGroupUnit(spanMs) {
    return spanMs <= HOURS_AXIS_MAX_SPAN_MS ? 'day' : 'year';
}

/**
 * Etiqueta del grupo ("2026" o "14 de dic de 2026"); también sirve como clave para comparar.
 * @param {number} timestamp
 * @param {'day'|'year'} unit
 */
export function formatAxisGroup(timestamp, unit) {
    return groupFormats[unit].format(new Date(timestamp));
}

/**
 * Etiquetas del grupo de la más completa a la más corta; se usa la primera que quepa en su tramo.
 * @param {number} timestamp
 * @param {'day'|'year'} unit
 * @returns {string[]}
 */
export function axisGroupLabelVariants(timestamp, unit) {
    const date = new Date(timestamp);
    const full = groupFormats[unit].format(date);

    return unit === 'day' ? [full, ...shortDayFormats.map((format) => format.format(date))] : [full];
}

/**
 * Fecha AAAA-MM-DD de "hoy menos N días" en la zona de visualización (para los inputs date).
 * @param {number} daysAgo
 */
export function isoDateInDisplayZone(daysAgo = 0) {
    const date = new Date(Date.now() - daysAgo * 86_400_000);

    return new Intl.DateTimeFormat('en-CA', { timeZone: displayTimezone }).format(date);
}

/**
 * Clase de color y flecha para una variación (RF-06, RNF-12: no depender solo del color).
 * @param {number|null} value
 */
export function trend(value) {
    if (value === null || value === undefined || value === 0) {
        return { className: 'text-slate-600', arrow: '', label: 'sin cambio' };
    }

    return value > 0
        ? { className: 'text-emerald-700', arrow: '▲', label: 'alza' }
        : { className: 'text-red-700', arrow: '▼', label: 'baja' };
}

/**
 * Escapa texto para insertarlo en HTML (los nombres de monedas vienen de un tercero).
 * @param {unknown} value
 */
export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
}
