# Plan de ejecución — Prueba técnica IGNIWEB "CryptoInvestment" (12 h)

## 0. Lectura estratégica de la prueba

| Criterio | Peso | Dónde se gana |
|---|---|---|
| Integración API + backend | **25 %** | Capa de servicio, API key solo en `.env`, caché, manejo de 429/timeout, cálculo de créditos |
| Análisis y documentación | 20 % | `docs/ANALISIS.md` con RF/RNF numerados + criterios de aceptación, ER, decisiones, supuestos |
| Frontend / UX | 20 % | SPA real (un solo Blade + JS), Chart.js, responsive, alzas/bajas en color |
| Persistencia e historial | 15 % | Tabla de snapshots bien indexada, Scheduler, consulta por rango |
| Código y Git | 15 % | main / develop / feature/*, PRs, commits pequeños con Conventional Commits |
| Pruebas y evidencias | 5 % | Capturas 360/768/1366 px + video ≤ 5 min |

Mensaje clave del enunciado: **"simple, bien pensada, funcional y bien explicada"**. Nada de microservicios, React, Docker obligatorio ni login complejo. Todo lo que hagamos debe poder defenderse en la sustentación de 30 min.

## 1. Decisiones técnicas (a justificar en el análisis)

| Tema | Decisión | Justificación |
|---|---|---|
| Backend | **Laravel 13** (PHP 8.3+) | Trae de fábrica lo que el reto pide: Scheduler, cliente HTTP con `timeout()`/`retry()`, Cache, migraciones/seeders, Form Requests, `Http::fake()` para tests. CodeIgniter obligaría a construir scheduler y caché a mano. |
| Frontend | Una vista Blade + **JS vanilla (fetch)** + **Chart.js** + Tailwind (Vite) | Cumple "librerías ligeras" y "una sola página"; sin framework SPA que añada complejidad. |
| BD | **MySQL** (XAMPP en local) | Ya está instalado; DECIMAL para precios, índices compuestos para rangos. |
| Datos en tiempo real | El navegador **nunca** llama a CMC. Hace polling a endpoints propios que leen de BD/caché. | Protege la key y desacopla la frecuencia de la UI del consumo de créditos. |
| Historial | Comando `cmc:snapshot` programado cada **5 min** guarda una fila por moneda seguida. | El plan gratuito no da históricos; construimos el nuestro. |
| Búsqueda | Catálogo local `cryptocurrencies` sincronizado desde `/v1/cryptocurrency/map` 1 vez al día; búsqueda con `LIKE` en BD. | Búsqueda instantánea y gratis en créditos (el map cuesta ~1–2 créditos/día). |
| Usuarios | **Sin login**: una lista de seguimiento compartida por el grupo. | Supuesto: "los socios" son un grupo con una sola cartera; "se ve igual desde cualquier dispositivo" ⇒ la lista vive en BD, no en localStorage. Documentar como supuesto y como mejora futura (auth/multiusuario). |
| Zona horaria | Guardar en **UTC**, mostrar en `America/Bogota` (configurable `APP_DISPLAY_TZ`). | Evita ambigüedad; el front formatea con `Intl.DateTimeFormat`. |
| Moneda | USD, formato con `Intl.NumberFormat`; precios con decimales dinámicos (monedas < 1 USD necesitan 6–8 decimales). | |

## 2. Investigación de la API CoinMarketCap (plan Basic)

> Verificar los números en https://coinmarketcap.com/api/pricing/ y https://coinmarketcap.com/api/documentation/v1/ y con `GET /v1/key/info` (que devuelve el uso real de créditos) — citarlos en el análisis.

Valores verificados en la documentación actual (15/12/2026) del plan Basic: **15 000 créditos/mes**, **50 solicitudes/min**. Detalle completo en `docs/API_COINMARKETCAP.md`.

| Endpoint | Uso en el sistema | Costo aprox. |
|---|---|---|
| `GET /v1/cryptocurrency/map` | Sincronizar catálogo para búsqueda (id, name, symbol, slug, rank) | 0 créditos |
| `GET /v3/cryptocurrency/quotes/latest?id=1,1027,...` | Cotizaciones de **todas** las monedas seguidas en **una sola llamada** | 1 crédito por cada 250 monedas |
| `GET /v1/key/info` | Panel de estado / uso de créditos | 0 créditos |
| `GET /v2/cryptocurrency/info` (opcional) | Logo de la moneda | 1 crédito / 250 monedas — se guarda en BD una sola vez |

### Estimación de créditos (va al análisis)

- Presupuesto: 15 000 / 30 días ≈ **500 créditos/día**.
- Snapshot cada 5 min con ≤ 250 monedas = 12 × 24 = **288 créditos/día ≈ 8 640/mes**.
- Map diario: 0 créditos. Cotización + logo al agregar una moneda ≈ 2 créditos por alta (~200/mes).
- Total ≈ **8 840/mes → 59 % del cupo, 41 % de margen**.
- Cada 1 min serían 43 200/mes (inviable); cada 3 min, 14 400 (96 %, sin margen). **5 min es el mínimo con margen holgado**. Configurable con `COINMARKETCAP_SNAPSHOT_MINUTES`.
- El polling del navegador (por defecto 60 s, configurable 15 s–5 min desde la UI) **consume 0 créditos**: lee la BD/caché. Así se cumple "tiempo real" sin quemar el plan.

### Postman
Colección `postman/CryptoInvestment.postman_collection.json` con dos carpetas:
1. **CoinMarketCap** (map, quotes/latest, key/info) usando `{{cmc_base_url}}` y header `X-CMC_PRO_API_KEY: {{cmc_api_key}}`.
2. **API propia** (search, watchlist CRUD, quotes, history) con `{{app_url}}`.
Exportar también el environment **con `cmc_api_key` vacío**.

## 3. Modelo de datos

```
cryptocurrencies                      watchlist_items
─────────────────                     ─────────────────
id            BIGINT PK               id                 BIGINT PK
cmc_id        INT UNIQUE              cryptocurrency_id  FK UNIQUE → cryptocurrencies.id (cascade)
name          VARCHAR(120) INDEX      position           SMALLINT
symbol        VARCHAR(20)  INDEX      created_at / updated_at
slug          VARCHAR(150)
cmc_rank      INT NULL INDEX
logo_url      VARCHAR NULL
is_active     BOOLEAN
created_at / updated_at

price_snapshots
─────────────────
id                  BIGINT PK
cryptocurrency_id   FK → cryptocurrencies.id (cascade)
price_usd           DECIMAL(30,12)
percent_change_1h   DECIMAL(12,4)
percent_change_24h  DECIMAL(12,4)
percent_change_7d   DECIMAL(12,4)
volume_24h          DECIMAL(30,2)
market_cap          DECIMAL(30,2)
quoted_at           DATETIME (UTC, el last_updated que reporta CMC)
created_at
UNIQUE (cryptocurrency_id, quoted_at)   ← idempotencia: no duplica si CMC no actualizó
INDEX  (cryptocurrency_id, quoted_at)   ← cubre "historial de X entre A y B"
```

- Historial = serie de snapshots. Al quitar una moneda de la lista **no** se borra su historial (si se vuelve a agregar, se recupera).
- Volumen estimado: 20 monedas × 288/día ≈ 5 800 filas/día ≈ 2,1 M/año: trivial para MySQL con ese índice.
- Para rangos largos (30 d = 8 640 puntos) el endpoint de historial **muestrea** (máx. ~500 puntos) para que Chart.js vaya fluido. Mejora futura documentada: comando `snapshots:prune` / agregados horarios.

## 4. Arquitectura del backend

```
app/
  Services/CoinMarketCap/
    CoinMarketCapClient.php      ← única clase que conoce la API key y la URL; timeout 10 s, retry 2 con backoff, solo en 5xx/conexión
    Exceptions/ (CmcUnavailableException, CmcRateLimitException, CmcAuthException)
  Services/QuoteService.php      ← obtiene cotizaciones, guarda snapshots, actualiza caché
  Services/CoinCatalogService.php← sincroniza /map
  Console/Commands/ SyncCoinsCommand (cmc:sync-coins), SnapshotQuotesCommand (cmc:snapshot)
  Http/Controllers/Api/ CoinSearchController, WatchlistController, QuoteController, HistoryController, StatusController
  Http/Requests/ (validaciones: q min 1 max 50; from<=to; range in:24h,7d,30d)
  Http/Resources/ (formato JSON consistente)
routes/console.php → Schedule::command('cmc:snapshot')->everyFiveMinutes()->withoutOverlapping();
                     Schedule::command('cmc:sync-coins')->daily();
```

### Endpoints propios (`routes/api.php`, con `throttle:60,1`)

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/api/coins/search?q=btc` | Busca en catálogo local (símbolo exacto primero, luego nombre, orden por rank, límite 10) |
| GET | `/api/watchlist` | Monedas seguidas + último snapshot |
| POST | `/api/watchlist` `{cmc_id}` | Agrega; pide cotización inmediata (1 crédito) para mostrar datos al instante |
| DELETE | `/api/watchlist/{id}` | Quita de la lista |
| GET | `/api/quotes` | Últimos datos de la lista + `last_updated` + `stale` (si el último snapshot tiene > 2 intervalos) |
| GET | `/api/coins/{id}/history?range=7d` o `?from=&to=` | Serie para Chart.js |
| GET | `/api/status` | Último sync, errores recientes, uso de créditos (cacheado de `/v1/key/info`) |

### Manejo de errores (F7)
- 429 de CMC → `CmcRateLimitException`; se guarda en caché un "cooldown" para no reintentar hasta el siguiente minuto; la UI muestra "Límite de consultas excedido, mostrando últimos datos guardados".
- Timeout / 5xx → `CmcUnavailableException`; UI: "El proveedor no responde; datos de hh:mm".
- 401/402/403 → `CmcAuthException` (key inválida / endpoint fuera del plan) logueado.
- Rango sin datos → `200` con `data: []` y mensaje; la UI muestra estado vacío en la gráfica.
- Respuestas de error JSON uniformes: `{ "error": { "code": "RATE_LIMIT", "message": "..." } }`.

## 5. Frontend (una sola página)

- Header: título, selector de intervalo (15 s / 30 s / 60 s / 5 min, guardado en localStorage), "Última actualización: hh:mm:ss", indicador de estado (verde/ámbar/rojo).
- Buscador con debounce 300 ms y dropdown de resultados (logo, nombre, símbolo, rank) → botón Agregar.
- Tablero: **tabla en escritorio, tarjetas en móvil**. Columnas: moneda, precio, 1h/24h/7d con ▲ verde / ▼ rojo, volumen 24h, market cap, botones "Ver gráfica" y "Quitar". Flash breve en la celda cuando cambia el valor.
- Panel de historial: moneda seleccionada, botones 24h / 7d / 30d, inputs fecha desde/hasta, Chart.js line chart con eje temporal (`chartjs-adapter-date-fns`).
- Toasts/banners para errores; skeletons al cargar; estado vacío ("Agrega tu primera moneda").
- Polling con `setTimeout` encadenado (no `setInterval`), pausa cuando la pestaña está oculta (`visibilitychange`), `AbortController` para evitar respuestas cruzadas.
- Re-sincroniza la watchlist en cada polling ⇒ si otro dispositivo agrega una moneda, aparece sola.

## 6. Git

- `main` (solo releases), `develop` (integración), `feature/*` desde develop, PRs con `gh pr create --base develop`, merge con `--no-ff`; al final PR `develop → main` y tag `v1.0.0`.
- Commits Conventional: `feat(watchlist): add endpoint to add coins`, `fix:`, `docs:`, `test:`, `chore:`.
- Ramas previstas: `feature/project-setup`, `feature/analysis-docs`, `feature/database-schema`, `feature/cmc-service`, `feature/snapshot-scheduler`, `feature/api-endpoints`, `feature/dashboard-ui`, `feature/price-history-chart`, `feature/error-handling`, `feature/deploy`, `docs/readme-evidence`.
- `.env` en `.gitignore` (Laravel ya lo trae); `.env.example` con `COINMARKETCAP_API_KEY=` vacío. Revisar con `git log -p | grep -i key` antes de publicar.

## 7. Cronograma de 12 horas

| Hora | Bloque | Entregable / rama |
|---|---|---|
| 0:00–0:30 | **Preparación**: registrar API key en CMC, instalar Composer, arrancar MySQL de XAMPP, crear repo GitHub, `laravel new`, ramas main/develop | `feature/project-setup` |
| 0:30–1:30 | **Investigación API + Postman**: probar map, quotes/latest, key/info; exportar colección y environment sin key; anotar límites reales | `postman/` |
| 1:30–2:15 | **Análisis** (primer borrador): RF/RNF con criterios de aceptación, supuestos, ER, cálculo de créditos | `feature/analysis-docs` → `docs/ANALISIS.md` |
| 2:15–3:15 | **BD**: migraciones, modelos, relaciones, factories, seeder con un par de monedas | `feature/database-schema` |
| 3:15–4:45 | **Capa de servicio CMC** + excepciones + caché + `cmc:sync-coins` + tests con `Http::fake()` | `feature/cmc-service` |
| 4:45–5:30 | **Snapshots + Scheduler** (`cmc:snapshot`, idempotencia, cooldown 429) + test | `feature/snapshot-scheduler` |
| 5:30–6:30 | **Endpoints REST** + Form Requests + Resources + tests de feature | `feature/api-endpoints` |
| 6:30–6:45 | ☕ Descanso; merge a develop, revisar que todo corre de cero (`migrate:fresh`) | |
| 6:45–8:45 | **Frontend**: layout responsive, buscador, watchlist, tablero, polling, última actualización | `feature/dashboard-ui` |
| 8:45–9:45 | **Gráfica histórica** con rangos rápidos y desde/hasta | `feature/price-history-chart` |
| 9:45–10:15 | **Errores visibles** + pulido UX (estados vacíos, skeletons, colores) | `feature/error-handling` |
| 10:15–11:00 | **Despliegue opcional** (Railway: servicio web + MySQL + worker `php artisan schedule:work`) — solo si todo lo anterior está verde | `feature/deploy` |
| 11:00–11:40 | **Evidencias**: capturas 360/768/1366, video ≤ 5 min (actualización, alta/baja desde 2 navegadores, rango, simulación de error con key inválida), README final | `docs/readme-evidence` |
| 11:40–12:00 | Release: PR develop→main, tag v1.0.0, revisión final de la checklist, guion de sustentación | `main` |

**Truco clave para la demo del historial:** el historial necesita tiempo para acumularse. Arrancar `php artisan schedule:work` **lo antes posible (hora ~5:30)** con 5–8 monedas para tener ~6 h de datos reales al grabar el video. Además, un seeder **opcional y claramente marcado como demo** (`DemoHistorySeeder`) que genera 30 días sintéticos solo para probar la gráfica en local — documentado como tal, nunca mezclado con datos reales en producción.

**Recortes si se atrasa** (en este orden): despliegue → logos de monedas → panel de status/créditos → muestreo del historial → tests de feature (dejar al menos los del servicio CMC).

## 8. Checklist de entrega

- [ ] Repo GitHub con ramas main/develop/feature y PRs mergeados
- [ ] README: descripción, requisitos, instalación, `.env`, migraciones, `schedule:work` / cron, ejecución, capturas
- [ ] `docs/ANALISIS.md`: RF, RNF, ER, endpoints CMC, créditos, decisiones, supuestos
- [ ] `postman/` colección + environment sin key
- [ ] `docs/evidencias/` capturas + enlace al video
- [ ] (Opcional) URL desplegada
- [ ] Verificado que la API key no está en el repo ni en el JS del navegador

## 9. Preparación para la sustentación

Preguntas probables: ¿por qué Laravel? ¿por qué 5 min? ¿qué pasa si CMC cae? ¿por qué DECIMAL y no FLOAT? ¿por qué UTC? ¿cómo escalaría a multiusuario? ¿por qué polling y no WebSockets? (respuesta: simplicidad pedida por el cliente; los datos de origen cambian cada ~1–5 min, WebSockets no aportan). ¿Cómo garantizas que la key no se filtra?
