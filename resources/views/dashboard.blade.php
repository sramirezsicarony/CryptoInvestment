<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Seguimiento de criptomonedas en tiempo real para el grupo CryptoInvestment.">
    <meta name="display-timezone" content="{{ $displayTimezone }}">
    <meta name="snapshot-minutes" content="{{ $snapshotMinutes }}">
    <title>{{ config('app.name') }} · Seguimiento de criptomonedas</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%234338ca'/><path d='M9 21l5-6 4 3 5-8' stroke='white' stroke-width='3' fill='none' stroke-linecap='round' stroke-linejoin='round'/></svg>">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <a href="#tablero" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:shadow">Ir al tablero</a>

    {{-- Encabezado: marca, estado del sistema y control de actualización (F4) --}}
    <header class="border-b border-slate-200 bg-white">
        <div class="mx-auto flex max-w-7xl flex-col gap-3 px-4 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex items-center gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-indigo-700 text-white" aria-hidden="true">
                    <svg viewBox="0 0 24 24" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 17l6-7 4 4 6-9"/></svg>
                </span>
                <div>
                    <h1 class="text-lg font-semibold leading-tight">CryptoInvestment</h1>
                    <p class="text-sm text-slate-600">Seguimiento de criptomonedas en tiempo real</p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                <span id="status-indicator" class="inline-flex items-center gap-2 rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-700" role="status">
                    <span class="size-2.5 rounded-full bg-slate-400" data-dot></span>
                    <span data-text>Conectando…</span>
                </span>
                <span class="text-slate-600">
                    Última actualización:
                    <time id="last-updated" class="font-medium tabular-nums text-slate-900">—</time>
                </span>
                <label class="flex items-center gap-2 text-slate-600">
                    <span>Actualizar cada</span>
                    <select id="refresh-interval" class="rounded-md border border-slate-300 bg-white px-2 py-1 text-slate-900 focus:border-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-200">
                        <option value="15">15 s</option>
                        <option value="30">30 s</option>
                        <option value="60" selected>60 s</option>
                        <option value="300">5 min</option>
                    </select>
                </label>
                <button id="refresh-now" type="button" class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1 font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-200" title="Actualizar ahora">
                    <svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36M21 3v6h-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Actualizar
                </button>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6">
        {{-- Avisos persistentes del sistema (F7) --}}
        <div id="banner" class="hidden" role="alert" aria-live="assertive"></div>

        {{-- F1: búsqueda y selección --}}
        <section aria-labelledby="search-title" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <h2 id="search-title" class="text-base font-semibold">Agregar criptomonedas</h2>
            <p class="mt-1 text-sm text-slate-600">Busca por nombre o símbolo, por ejemplo “bitcoin” o “BTC”.</p>

            <div class="relative mt-3">
                <label for="search-input" class="sr-only">Buscar criptomoneda</label>
                <svg viewBox="0 0 24 24" class="pointer-events-none absolute left-3 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                <input id="search-input" type="search" autocomplete="off" spellcheck="false" maxlength="50"
                       placeholder="Buscar criptomoneda…"
                       class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-10 pr-3 text-base focus:border-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-200"
                       role="combobox" aria-expanded="false" aria-controls="search-results" aria-autocomplete="list">
                <ul id="search-results" role="listbox" aria-label="Resultados de búsqueda"
                    class="absolute z-20 mt-1 hidden max-h-80 w-full overflow-auto rounded-lg border border-slate-200 bg-white py-1 shadow-lg"></ul>
            </div>
        </section>

        {{-- F3: tablero de monedas seleccionadas --}}
        <section id="tablero" aria-labelledby="board-title" class="rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200 px-4 py-3 sm:px-5">
                <h2 id="board-title" class="text-base font-semibold">Lista de seguimiento <span id="board-count" class="font-normal text-slate-500"></span></h2>
                <p class="text-xs text-slate-500">Precios en USD · datos de CoinMarketCap</p>
            </div>

            <div id="board-loading" class="space-y-3 p-4 sm:p-5" aria-hidden="true">
                <div class="h-10 animate-pulse rounded bg-slate-100"></div>
                <div class="h-10 animate-pulse rounded bg-slate-100"></div>
                <div class="h-10 animate-pulse rounded bg-slate-100"></div>
            </div>

            <div id="board-empty" class="hidden px-4 py-10 text-center sm:px-5">
                <p class="font-medium" data-title>Tu lista está vacía</p>
                <p class="mt-1 text-sm text-slate-600" data-detail>Usa el buscador para agregar tu primera criptomoneda.</p>
            </div>

            {{-- Escritorio y tablet: tabla --}}
            <div class="hidden overflow-x-auto md:block">
                <table id="board-table" class="hidden w-full text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-600">
                        <tr>
                            <th scope="col" class="px-4 py-2.5 sm:px-5">Moneda</th>
                            <th scope="col" class="px-3 py-2.5 text-right">Precio</th>
                            <th scope="col" class="px-3 py-2.5 text-right">1 h</th>
                            <th scope="col" class="px-3 py-2.5 text-right">24 h</th>
                            <th scope="col" class="px-3 py-2.5 text-right">7 d</th>
                            <th scope="col" class="hidden px-3 py-2.5 text-right lg:table-cell">Volumen 24 h</th>
                            <th scope="col" class="hidden px-3 py-2.5 text-right lg:table-cell">Cap. de mercado</th>
                            <th scope="col" class="px-4 py-2.5 text-right sm:px-5"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody id="board-rows" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>

            {{-- Celular: tarjetas --}}
            <ul id="board-cards" class="divide-y divide-slate-100 md:hidden"></ul>
        </section>

        {{-- F5: historial de precios --}}
        <section aria-labelledby="history-title" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h2 id="history-title" class="text-base font-semibold">Historial de precios</h2>
                    <p id="history-subtitle" class="mt-1 text-sm text-slate-600">Datos almacenados por el sistema.</p>
                </div>

                <form id="history-form" class="flex flex-wrap items-end gap-3" novalidate>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                        Moneda
                        <select id="history-coin" class="min-w-36 rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 focus:border-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-200"></select>
                    </label>

                    <div class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                        <span id="quick-range-label">Rango rápido</span>
                        <div class="inline-flex overflow-hidden rounded-md border border-slate-300" role="group" aria-labelledby="quick-range-label">
                            <button type="button" data-range="24h" class="range-btn px-3 py-1.5 text-sm">24 h</button>
                            <button type="button" data-range="7d" class="range-btn border-l border-slate-300 px-3 py-1.5 text-sm">7 d</button>
                            <button type="button" data-range="30d" class="range-btn border-l border-slate-300 px-3 py-1.5 text-sm">30 d</button>
                        </div>
                    </div>

                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                        Desde
                        <input id="history-from" type="date" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:border-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-200">
                    </label>
                    <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                        Hasta
                        <input id="history-to" type="date" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-900 focus:border-indigo-600 focus:outline-none focus:ring-2 focus:ring-indigo-200">
                    </label>
                    <button type="submit" class="rounded-md bg-indigo-700 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-800 focus:outline-none focus:ring-2 focus:ring-indigo-300">Aplicar</button>
                </form>
            </div>

            <p id="history-error" class="mt-3 hidden rounded-md bg-red-50 px-3 py-2 text-sm text-red-800" role="alert"></p>

            <div class="relative mt-4 h-72 sm:h-80 lg:h-96">
                <canvas id="history-chart" role="img" aria-label="Gráfica del historial de precios"></canvas>
                <div id="history-empty" class="absolute inset-0 hidden place-items-center rounded-lg bg-white text-center">
                    <div class="px-6">
                        <p class="font-medium" data-title>No hay datos para el rango seleccionado</p>
                        <p class="mt-1 text-sm text-slate-600" data-detail>Prueba con un rango más amplio.</p>
                    </div>
                </div>
            </div>
            <p id="history-meta" class="mt-2 text-xs text-slate-500"></p>
        </section>
    </main>

    <footer class="mx-auto max-w-7xl px-4 pb-8 text-xs text-slate-500 sm:px-6">
        <p>
            Datos de <a href="https://coinmarketcap.com" class="underline hover:text-slate-700" target="_blank" rel="noopener noreferrer">CoinMarketCap</a>.
            El historial se guarda cada {{ $snapshotMinutes }} min. Horas en {{ $displayTimezone }}.
            <span id="credits-info"></span>
        </p>
    </footer>

    <div id="toasts" class="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex flex-col items-center gap-2 px-4 sm:items-end sm:px-6" aria-live="polite"></div>
</body>
</html>
