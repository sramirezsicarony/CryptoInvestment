/**
 * Buscador de monedas (F1): debounce, cancelación de peticiones viejas y navegación con teclado.
 */

import { api } from './api';
import { coinLogo } from './coin-logo';
import { escapeHtml } from './format';

const DEBOUNCE_MS = 300;

/**
 * @param {{ onSelect: (coin: object) => Promise<void> }} options
 */
export function initSearch({ onSelect }) {
    const input = document.getElementById('search-input');
    const list = document.getElementById('search-results');

    let results = [];
    let activeIndex = -1;
    let debounceTimer;
    let controller;

    const close = () => {
        list.classList.add('hidden');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        activeIndex = -1;
    };

    const showMessage = (message) => {
        list.innerHTML = `<li class="px-4 py-3 text-sm text-slate-600">${escapeHtml(message)}</li>`;
        list.classList.remove('hidden');
        input.setAttribute('aria-expanded', 'true');
    };

    const render = () => {
        if (results.length === 0) {
            showMessage('Sin resultados. Prueba con otro nombre o símbolo.');

            return;
        }

        list.innerHTML = results.map((coin, index) => `
            <li id="search-option-${index}" role="option" aria-selected="${index === activeIndex}" data-index="${index}"
                class="flex cursor-pointer items-center gap-3 px-4 py-2 ${index === activeIndex ? 'bg-indigo-50' : 'hover:bg-slate-50'} ${coin.in_watchlist ? 'opacity-70' : ''}">
                ${coinLogo(coin, 'size-7')}
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-medium">${escapeHtml(coin.name)}</span>
                    <span class="block text-xs text-slate-500">${escapeHtml(coin.symbol)}${coin.rank ? ` · #${coin.rank}` : ''}</span>
                </span>
                ${coin.in_watchlist
                    ? '<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-600">En tu lista</span>'
                    : '<span class="rounded-full bg-indigo-700 px-2.5 py-0.5 text-xs font-medium text-white">Agregar</span>'}
            </li>`).join('');

        list.classList.remove('hidden');
        input.setAttribute('aria-expanded', 'true');

        if (activeIndex >= 0) {
            input.setAttribute('aria-activedescendant', `search-option-${activeIndex}`);
            document.getElementById(`search-option-${activeIndex}`)?.scrollIntoView({ block: 'nearest' });
        }
    };

    const search = async (query) => {
        controller?.abort();
        controller = new AbortController();

        try {
            const response = await api.searchCoins(query, controller.signal);
            results = response.data;
            activeIndex = results.length ? 0 : -1;
            render();
        } catch (error) {
            if (error.name !== 'AbortError') {
                showMessage(error.message);
            }
        }
    };

    const choose = async (index) => {
        const coin = results[index];

        if (!coin) {
            return;
        }

        close();
        input.value = '';
        await onSelect(coin);
    };

    input.addEventListener('input', () => {
        clearTimeout(debounceTimer);
        const query = input.value.trim();

        if (!query) {
            controller?.abort();
            close();

            return;
        }

        debounceTimer = setTimeout(() => search(query), DEBOUNCE_MS);
    });

    input.addEventListener('keydown', (event) => {
        if (list.classList.contains('hidden') || results.length === 0) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            activeIndex = (activeIndex + step + results.length) % results.length;
            render();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            choose(activeIndex);
        } else if (event.key === 'Escape') {
            close();
        }
    });

    list.addEventListener('mousedown', (event) => {
        // mousedown en vez de click: ocurre antes del blur del input.
        const option = event.target.closest('[data-index]');

        if (option) {
            event.preventDefault();
            choose(Number(option.dataset.index));
        }
    });

    input.addEventListener('blur', () => setTimeout(close, 150));
}
