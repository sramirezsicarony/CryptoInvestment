/**
 * Logo de la moneda con respaldo: si la imagen no carga, se muestran las iniciales.
 */

import { escapeHtml } from './format';

/**
 * @param {{ logo_url: string|null, symbol: string }} coin
 * @param {string} [size] Clases de tamaño de Tailwind.
 */
export function coinLogo(coin, size = 'size-8') {
    const initials = `<span class="${size} grid shrink-0 place-items-center rounded-full bg-slate-200 text-[10px] font-bold text-slate-600" aria-hidden="true">${escapeHtml(coin.symbol.slice(0, 3))}</span>`;

    if (!coin.logo_url) {
        return initials;
    }

    return `<img src="${escapeHtml(coin.logo_url)}" alt="" loading="lazy" width="32" height="32" class="${size} shrink-0 rounded-full" data-logo-fallback="${escapeHtml(initials)}">`;
}

/**
 * Reemplaza los logos que fallen por sus iniciales (delegación global).
 */
export function installLogoFallback() {
    document.addEventListener('error', (event) => {
        const image = event.target;

        if (image instanceof HTMLImageElement && image.dataset.logoFallback) {
            image.outerHTML = image.dataset.logoFallback;
        }
    }, true);
}
