/**
 * Eje X de tiempo de la gráfica del historial (F5, F6).
 *
 * Primera fila: tantas fechas (u horas) como quepan, medidas con la fuente real, repartidas en
 * partes iguales entre el inicio y el fin del rango y con un espacio mínimo entre ellas.
 *
 * Segunda fila: una línea bajo las fechas que pertenecen al mismo año, con el año al centro. Si el
 * rango cruza de un año a otro, la línea se parte en un tramo por año. Cuando la primera fila
 * muestra horas (rangos de hasta 2 días), la segunda agrupa por día.
 */

import { toFont } from 'chart.js/helpers';
import { axisGroupLabelVariants, axisGroupUnit, formatAxisGroup, formatAxisLabel } from './format';

/** Espacio libre mínimo entre dos etiquetas, en píxeles. */
const TICK_GAP_PX = 16;

/** Límite de etiquetas aunque quepan más, para que el eje no se vuelva ruidoso en pantallas anchas. */
const MAX_TIME_TICKS = 12;

/** Alto reservado bajo el eje para la fila de grupos (línea + texto). */
export const GROUP_ROW_HEIGHT_PX = 30;

const GROUP_LINE_COLOR = '#cbd5e1';
const GROUP_TEXT_COLOR = '#475569';

const HOUR_MS = 3_600_000;
const DAY_MS = 86_400_000;
const BOUNDARY_PRECISION_MS = 60_000;

/**
 * `afterBuildTicks` del eje X: decide cuántas fechas caben y las reparte de forma uniforme.
 * @param {import('chart.js').Scale} scale
 */
export function spreadTimeTicks(scale) {
    const { min, max, width, ctx } = scale;

    if (!Number.isFinite(min) || !Number.isFinite(max) || max <= min || !width) {
        return;
    }

    const span = max - min;
    const font = toFont(scale.options.ticks.font);
    let ticks = [{ value: min }, { value: max }];

    ctx.save();
    ctx.font = font.string;

    for (let count = MAX_TIME_TICKS; count >= 2; count--) {
        const step = span / (count - 1);
        const values = Array.from({ length: count }, (_, index) => min + step * index);
        const labels = values.map((value) => formatAxisLabel(value, span));

        // Dos marcas con el mismo texto parecerían la misma fecha, salvo que la fila de grupos las
        // distinga (por ejemplo, "01:57 p. m." de dos días distintos): en ese caso se usan menos.
        const unit = axisGroupUnit(span);
        const keys = values.map((value, index) => `${formatAxisGroup(value, unit)}|${labels[index]}`);

        if (new Set(keys).size !== keys.length) {
            continue;
        }

        const widest = Math.max(...labels.map((label) => ctx.measureText(label).width));

        if (width / (count - 1) >= widest + TICK_GAP_PX) {
            ticks = values.map((value) => ({ value }));
            break;
        }
    }

    ctx.restore();
    scale.ticks = ticks;
}

/**
 * Divide [min, max] en tramos que comparten el mismo año (o día). Recorre el rango en pasos
 * cortos y, donde cambia el grupo, busca el límite exacto con búsqueda binaria, así respeta la
 * zona horaria de visualización sin depender de librerías de fechas.
 * @param {number} min
 * @param {number} max
 * @returns {Array<{ from: number, to: number, labels: string[] }>}
 */
export function timeGroups(min, max) {
    const unit = axisGroupUnit(max - min);
    const step = unit === 'day' ? HOUR_MS : DAY_MS;
    const groups = [];

    let start = min;
    let label = formatAxisGroup(min, unit);
    let previous = min;

    while (previous < max) {
        const current = Math.min(previous + step, max);
        const currentLabel = formatAxisGroup(current, unit);

        if (currentLabel !== label) {
            let low = previous;
            let high = current;

            while (high - low > BOUNDARY_PRECISION_MS) {
                const middle = (low + high) / 2;

                if (formatAxisGroup(middle, unit) === label) {
                    low = middle;
                } else {
                    high = middle;
                }
            }

            groups.push({ from: start, to: high, labels: axisGroupLabelVariants(start, unit) });
            start = high;
            label = currentLabel;
        }

        previous = current;
    }

    groups.push({ from: start, to: max, labels: axisGroupLabelVariants(start, unit) });

    return groups;
}

/**
 * Plugin de Chart.js que dibuja la segunda fila del eje X en el espacio reservado con
 * `layout.padding.bottom`.
 * @type {import('chart.js').Plugin}
 */
export const timeGroupsPlugin = {
    id: 'timeGroups',

    afterDraw(chart) {
        const scale = chart.scales.x;
        const hasData = chart.data.datasets.some((dataset) => dataset.data.length > 0);

        if (!scale || !hasData || !(scale.max > scale.min)) {
            return;
        }

        const { ctx } = chart;
        const font = toFont(scale.options.ticks.font);
        const lineY = scale.bottom + 6;

        ctx.save();
        ctx.strokeStyle = GROUP_LINE_COLOR;
        ctx.fillStyle = GROUP_TEXT_COLOR;
        ctx.lineWidth = 1;
        ctx.font = toFont({ ...font, weight: '600' }).string;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';

        for (const group of timeGroups(scale.min, scale.max)) {
            const left = scale.getPixelForValue(group.from) + 2;
            const right = scale.getPixelForValue(group.to) - 2;

            if (right - left < 6) {
                continue;
            }

            // Corchete: ┌──────┐ que abarca las fechas del grupo.
            ctx.beginPath();
            ctx.moveTo(left, lineY);
            ctx.lineTo(left, lineY + 5);
            ctx.lineTo(right, lineY + 5);
            ctx.lineTo(right, lineY);
            ctx.stroke();

            const label = group.labels.find((text) => ctx.measureText(text).width + 8 <= right - left);

            if (label) {
                ctx.fillText(label, (left + right) / 2, lineY + 9);
            }
        }

        ctx.restore();
    },
};
