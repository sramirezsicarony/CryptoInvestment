/**
 * Avisos al usuario (F7): toasts efímeros y un banner persistente para el estado del sistema.
 */

import { escapeHtml } from './format';

const toastStyles = {
    success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    info: 'border-slate-200 bg-white text-slate-900',
    warning: 'border-amber-200 bg-amber-50 text-amber-900',
    error: 'border-red-200 bg-red-50 text-red-900',
};

/**
 * @param {string} message
 * @param {'success'|'info'|'warning'|'error'} [type]
 * @param {number} [durationMs]
 */
export function toast(message, type = 'info', durationMs = 5000) {
    const container = document.getElementById('toasts');
    const element = document.createElement('div');

    element.className = `pointer-events-auto w-full max-w-sm rounded-lg border px-4 py-3 text-sm shadow-lg ${toastStyles[type]}`;
    element.setAttribute('role', type === 'error' ? 'alert' : 'status');
    element.textContent = message;
    container.append(element);

    setTimeout(() => element.remove(), durationMs);
}

const bannerStyles = {
    warning: 'border-amber-300 bg-amber-50 text-amber-900',
    error: 'border-red-300 bg-red-50 text-red-900',
};

/**
 * Muestra u oculta el banner de estado.
 * @param {{ type: 'warning'|'error', title: string, detail?: string }|null} banner
 */
export function setBanner(banner) {
    const element = document.getElementById('banner');

    if (!banner) {
        element.className = 'hidden';
        element.innerHTML = '';

        return;
    }

    element.className = `rounded-lg border px-4 py-3 text-sm ${bannerStyles[banner.type]}`;
    element.innerHTML = `<p class="font-semibold">${escapeHtml(banner.title)}</p>`
        + (banner.detail ? `<p class="mt-0.5">${escapeHtml(banner.detail)}</p>` : '');
}
