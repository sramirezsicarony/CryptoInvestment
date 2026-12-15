# Documento de análisis — CryptoInvestment

> Aplicación web de una sola página (SPA) para que el grupo de inversores **CryptoInvestment** siga un conjunto personalizado de criptomonedas en tiempo real y consulte su historial de precios.
>
> Documentos relacionados: [Investigación de la API de CoinMarketCap](API_COINMARKETCAP.md) · [Plan de trabajo](PLAN.md)

## 1. Contexto y necesidad del cliente

| Situación actual | Necesidad | Restricción del cliente |
|---|---|---|
| Hojas de cálculo y sitios web dispersos | Una vista consolidada de sus monedas, con precio, variación y volumen en tiempo real | **Simplicidad**: una sola página con cambios dinámicos y sin recargas |
| No hay historial de precios | Persistir los datos en el tiempo y consultar líneas de tiempo por rango de fechas | El plan gratuito de la API limita créditos y peticiones |
| Cada socio consulta por su lado | Ver la misma información desde cualquier dispositivo | La API key no puede quedar expuesta |

## 2. Supuestos

Ante ambigüedades del enunciado se asumió lo siguiente. Cada supuesto se puede revisar con el cliente sin rediseñar el sistema.

| # | Supuesto | Justificación | Impacto si cambia |
|---|---|---|---|
| S-01 | **Hay una sola lista de seguimiento, compartida por todo el grupo, y no hay inicio de sesión.** | El reto habla de "un grupo" que necesita algo simple, y pide que la selección "se vea igual desde cualquier dispositivo". Una lista global en la base de datos cumple ambas cosas sin el costo de autenticación. | Para tener listas por usuario se agrega la tabla `users` (ya existe) y una columna `user_id` en `watchlist_items`. |
| S-02 | La moneda de referencia es el **USD**. | Es la referencia estándar del mercado cripto, y el plan Basic permite 1 conversión por llamada sin costo extra. | Cambiar `COINMARKETCAP_CONVERT`. Mostrar varias monedas cuesta 1 crédito extra por conversión. |
| S-03 | Las fechas se muestran en **America/Bogota**, con la hora local de cada navegador como alternativa. | El cliente es colombiano. La base de datos guarda todo en UTC. | Configurable con `APP_DISPLAY_TIMEZONE`. |
| S-04 | "Tiempo real" significa **actualización periódica** (polling), con un intervalo configurable entre 15 s y 5 min. | El enunciado lo pide así. Los datos de origen se actualizan cada 5 a 15 s y el plan limita créditos. | Se podría usar WebSockets sin cambiar el backend de datos. |
| S-05 | La lista admite **hasta 50 monedas**. | Es un límite de usabilidad para el tablero. Una sola llamada a CMC cubre hasta 250 monedas por 1 crédito, así que el costo no cambia. | Se ajusta en la validación. |
| S-06 | Quitar una moneda de la lista **no borra su historial**. | El historial tiene valor para el cliente. Si la vuelve a agregar, recupera sus datos. | — |
| S-07 | El historial de 30 días se precarga **una vez al agregar la moneda**, con datos horarios de CMC. | Así la gráfica (F5) tiene datos desde el primer uso. Cuesta 8 créditos y fue verificado con la clave real. | Si CMC retira el endpoint del plan gratuito, solo se pierde la precarga; los snapshots siguen funcionando. |

## 3. Requerimientos funcionales

Prioridad: **M** = obligatorio (mínimo del enunciado), **D** = deseable (mejora propuesta).

| ID | Requerimiento | Origen | Prioridad | Criterios de aceptación |
|---|---|---|---|---|
| **RF-01** | Buscar criptomonedas por nombre o símbolo. | F1 | M | 1. Al escribir "bitcoin", "BTC" o "btc" aparece Bitcoin entre los resultados. 2. Los resultados salen en menos de 1 s y sin recargar la página. 3. Se muestran nombre, símbolo y ranking, ordenados por coincidencia exacta del símbolo y luego por ranking. 4. Con menos de 1 carácter no se busca; si no hay coincidencias se muestra "Sin resultados". |
| **RF-02** | Agregar una moneda de los resultados a la lista de seguimiento. | F1, F2 | M | 1. Al pulsar "Agregar", la moneda aparece en el tablero con sus datos en menos de 3 s. 2. Si la moneda ya está en la lista, se avisa y no se duplica. 3. La acción queda guardada en la base de datos. |
| **RF-03** | Quitar una moneda de la lista. | F2 | M | 1. Al pulsar "Quitar", la moneda desaparece del tablero sin recargar. 2. Su historial se conserva (S-06). |
| **RF-04** | La lista de seguimiento persiste y es la misma en todos los dispositivos. | F2 | M | 1. Una moneda agregada desde el navegador A aparece en el navegador B en su siguiente actualización, sin recargar. 2. La lista sobrevive al reinicio del servidor. |
| **RF-05** | Tablero con precio actual, variación % (1 h, 24 h y 7 d), volumen 24 h y capitalización de mercado. | F3 | M | 1. Cada moneda de la lista muestra los 6 datos. 2. Los precios usan formato de moneda USD, con más decimales para valores menores a 1 USD. 3. Volumen y capitalización usan notación compacta (por ejemplo, "$1,23 B") y el valor exacto aparece en un tooltip. |
| **RF-06** | Indicar visualmente alzas y bajas. | F3 | M | 1. Las variaciones positivas se muestran en verde con ▲ y las negativas en rojo con ▼. 2. Si el valor cambia en una actualización, la celda destaca un instante. |
| **RF-07** | Actualizar los datos automáticamente a un intervalo configurable, sin recargar la página, mostrando la hora de la última actualización. | F4 | M | 1. Hay un selector de intervalo (15 s, 30 s, 60 s, 5 min) y el elegido se recuerda en el navegador. 2. Se muestra "Última actualización: hh:mm:ss". 3. La actualización se pausa con la pestaña oculta y se reanuda al volver. |
| **RF-08** | Guardar periódicamente instantáneas (snapshots) de las cotizaciones de la lista. | Persistencia | M | 1. Una tarea programada guarda una fila por moneda cada 5 min (configurable). 2. Si CMC no actualizó el dato, no se duplica. 3. Un fallo de la API no detiene la tarea siguiente. |
| **RF-09** | Precargar 30 días de historial al agregar una moneda. | F5, S-07 | D | 1. Tras agregar una moneda, la gráfica de 30 d muestra datos. 2. Si la precarga falla, la moneda se agrega igual y se avisa. 3. La precarga va en una petición aparte para que agregar responda en menos de 3 s (RF-02). |
| **RF-10** | Gráfica (Chart.js) del historial de precios por moneda, con rangos rápidos de 24 h, 7 d y 30 d. | F5 | M | 1. Al elegir una moneda y un rango, la gráfica se dibuja con datos de nuestra base de datos. 2. El eje de tiempo se muestra en la zona horaria de visualización. |
| **RF-11** | Filtrar la gráfica por rango de fechas (desde y hasta). | F5 | M | 1. Con "desde" posterior a "hasta" se muestra un error de validación. 2. Un rango sin datos muestra "No hay datos para el rango seleccionado". |
| **RF-12** | Mostrar mensajes de error claros. | F7 | M | 1. API caída: "El proveedor de datos no responde. Mostrando datos de hh:mm". 2. Límite excedido: "Se alcanzó el límite de consultas a CoinMarketCap". 3. Rango sin datos: mensaje en la gráfica. 4. La aplicación nunca queda en blanco ni muestra errores técnicos al usuario. |
| **RF-13** | Sincronizar a diario el catálogo de monedas de CMC. | F1 | M | 1. Un comando programado actualiza la tabla `cryptocurrencies` sin borrar monedas en uso. 2. No consume créditos. |
| **RF-14** | Indicador del estado del sistema: última sincronización, datos desactualizados y créditos usados. | F7 | D | 1. El encabezado muestra un indicador verde, ámbar o rojo. 2. Los datos se marcan como desactualizados si el último snapshot tiene más de 2 intervalos. |

## 4. Requerimientos no funcionales

| ID | Categoría | Requerimiento | Criterio de aceptación / métrica |
|---|---|---|---|
| **RNF-01** | Usabilidad | Una sola página (SPA): todas las acciones ocurren sin recargar. | Hay una única ruta web `/`. Todo lo demás son peticiones `fetch` a `/api/*`. |
| **RNF-02** | Adaptabilidad | Diseño responsive para celular, tablet y escritorio. | Se usa sin scroll horizontal a 360 px, 768 px y 1366 px o más. En móvil el tablero pasa de tabla a tarjetas. |
| **RNF-03** | Seguridad | La API key nunca se expone. | 1. Solo existe en `.env`, que no se versiona. 2. El navegador nunca llama a CMC. 3. La clave no aparece en el repo, en el historial de Git ni en las respuestas de la API. |
| **RNF-04** | Costo | El consumo de créditos debe quedar dentro del plan gratuito, con margen. | Consumo estimado de 64 % o menos de 15 000 créditos al mes. El número de usuarios conectados no aumenta el consumo. |
| **RNF-05** | Rendimiento | Respuestas rápidas de la API propia. | Búsqueda en menos de 200 ms y cotizaciones e historial en menos de 300 ms en local. El historial devuelve como máximo unos 500 puntos por consulta. |
| **RNF-06** | Disponibilidad y resiliencia | El sistema tolera fallos del proveedor. | Timeout de 10 s y 2 reintentos con espera creciente ante 5xx. Tras un 429, pausa (cooldown) sin llamar a CMC. La interfaz sigue mostrando los últimos datos guardados. |
| **RNF-07** | Integridad de datos | Precisión numérica en precios y montos. | Se usa `DECIMAL`, no `FLOAT`. Índice único `(cryptocurrency_id, quoted_at)` para no duplicar snapshots. |
| **RNF-08** | Tiempo | Manejo consistente de zonas horarias. | La aplicación y la base de datos trabajan en UTC. La interfaz muestra la hora local (S-03). |
| **RNF-09** | Mantenibilidad | Código organizado y probado. | Capa de servicio para CMC, Form Requests para validar y API Resources para las respuestas. Tests automáticos con `Http::fake()` y estilo verificado con Laravel Pint. |
| **RNF-10** | Seguridad | Validación de entradas y protección contra abuso. | Todas las entradas pasan por Form Requests. Límite de 60 peticiones por minuto por IP en `/api/*`. Consultas con Eloquent o parámetros enlazados, sin SQL concatenado. |
| **RNF-11** | Trazabilidad | Historial de cambios legible. | Ramas `main`, `develop` y `feature/*`, integradas con pull requests. Commits pequeños con Conventional Commits. |
| **RNF-12** | Accesibilidad | La información no depende solo del color. | Las alzas y bajas usan color y flecha (▲/▼). Contraste AA. Los controles son operables con teclado. |
| **RNF-13** | Compatibilidad | Funciona en navegadores modernos. | Últimas versiones de Chrome, Edge, Firefox y Safari, en escritorio y móvil. |

## 5. Modelo de datos

### 5.1 Diagrama entidad-relación

```mermaid
erDiagram
    CRYPTOCURRENCIES ||--o| WATCHLIST_ITEMS : "se sigue en"
    CRYPTOCURRENCIES ||--o{ PRICE_SNAPSHOTS : "tiene historial"

    CRYPTOCURRENCIES {
        bigint id PK
        int cmc_id UK "id de CoinMarketCap"
        varchar name "INDEX"
        varchar symbol "INDEX"
        varchar slug
        int cmc_rank "NULL, INDEX"
        varchar logo_url "NULL"
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    WATCHLIST_ITEMS {
        bigint id PK
        bigint cryptocurrency_id FK, UK
        smallint position
        timestamp created_at
        timestamp updated_at
    }
    PRICE_SNAPSHOTS {
        bigint id PK
        bigint cryptocurrency_id FK
        decimal price_usd "30,12"
        decimal percent_change_1h "16,6 NULL"
        decimal percent_change_24h "16,6 NULL"
        decimal percent_change_7d "16,6 NULL"
        decimal volume_24h "32,2 NULL"
        decimal market_cap "32,2 NULL"
        datetime quoted_at "UTC"
        varchar source "snapshot | backfill"
        timestamp created_at
    }
```

### 5.2 Diccionario de datos

**`cryptocurrencies`**: catálogo local de monedas, sincronizado desde `/v1/cryptocurrency/map`.

| Campo | Tipo | Nulo | Clave / índice | Descripción |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | PK | Identificador interno |
| cmc_id | INT UNSIGNED | No | UNIQUE | Id de CoinMarketCap. Es único, a diferencia del símbolo (hay 5 "BTC") |
| name | VARCHAR(150) | No | INDEX | Nombre ("Bitcoin") |
| symbol | VARCHAR(30) | No | INDEX | Símbolo ("BTC") |
| slug | VARCHAR(150) | No | — | Identificador URL ("bitcoin") |
| cmc_rank | INT UNSIGNED | Sí | INDEX | Ranking por capitalización. Ordena los resultados de búsqueda |
| logo_url | VARCHAR(255) | Sí | — | Logo de 64×64 px |
| is_active | BOOLEAN | No | — | Activa en CMC |
| created_at / updated_at | TIMESTAMP | Sí | — | Auditoría |

**`watchlist_items`**: la lista de seguimiento compartida (S-01).

| Campo | Tipo | Nulo | Clave / índice | Descripción |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | PK | |
| cryptocurrency_id | BIGINT UNSIGNED | No | FK → cryptocurrencies.id, **UNIQUE** | Una moneda está a lo sumo una vez en la lista |
| position | SMALLINT UNSIGNED | No | — | Orden en el tablero |
| created_at / updated_at | TIMESTAMP | Sí | — | Fecha en que se agregó |

**`price_snapshots`**: el historial que construye el propio sistema.

| Campo | Tipo | Nulo | Clave / índice | Descripción |
|---|---|---|---|---|
| id | BIGINT UNSIGNED | No | PK | |
| cryptocurrency_id | BIGINT UNSIGNED | No | FK → cryptocurrencies.id | |
| price_usd | DECIMAL(30,12) | No | — | Precio. 12 decimales para monedas de fracciones de centavo |
| percent_change_1h / 24h / 7d | DECIMAL(16,6) | Sí | — | Variación %. CMC puede devolver null |
| volume_24h | DECIMAL(32,2) | Sí | — | Volumen 24 h en USD |
| market_cap | DECIMAL(32,2) | Sí | — | Capitalización en USD |
| quoted_at | DATETIME | No | **UNIQUE (cryptocurrency_id, quoted_at)** | Momento del dato según CMC (`last_updated`), en UTC |
| source | VARCHAR(10) | No | — | `snapshot` (tarea programada) o `backfill` (precarga) |
| created_at | TIMESTAMP | Sí | — | Momento en que se guardó la fila |

### 5.3 Decisiones del modelo

- **`DECIMAL` y no `FLOAT`**: los flotantes binarios introducen errores de redondeo en valores monetarios. Por ejemplo, un precio de 0.00001234 USD necesita precisión exacta.
- **`cmc_id` como clave natural**: los símbolos se repiten entre redes, mientras que el id de CMC es estable y único.
- **Índice único compuesto `(cryptocurrency_id, quoted_at)`**: cumple dos funciones a la vez.
  1. *Idempotencia*: si la tarea corre dos veces sobre el mismo dato de CMC, no se duplica la fila (se usa `upsert`).
  2. *Rendimiento*: la consulta del historial (`WHERE cryptocurrency_id = ? AND quoted_at BETWEEN ? AND ?`) usa ese mismo índice por su prefijo izquierdo, así que no hace falta otro índice.
- **`DATETIME` en UTC y no `TIMESTAMP`**: evita conversiones implícitas por la zona horaria de la sesión MySQL y el límite del año 2038.
- **`watchlist_items` separada de `cryptocurrencies`**: el catálogo tiene más de 5 000 monedas y la lista unas pocas. Separarlas deja el modelo listo para tener listas por usuario (S-01).
- **Borrado en cascada**: si se elimina una moneda del catálogo, se eliminan su ítem de lista y sus snapshots. En la operación normal nunca se borran monedas: solo se marcan como inactivas.

### 5.4 Cómo se almacena el historial

```
                   cada 5 min (Scheduler)                       al agregar una moneda
                  ┌────────────────────────┐                 ┌──────────────────────────┐
                  │ cmc:snapshot           │                 │ precarga (backfill)      │
                  │ 1 llamada quotes/latest│                 │ quotes/historical 1h×30d │
                  │ con TODOS los ids      │                 │ 8 créditos, una sola vez │
                  └───────────┬────────────┘                 └────────────┬─────────────┘
                              │ upsert (cryptocurrency_id, quoted_at)     │
                              ▼                                           ▼
                       ┌─────────────────────────────────────────────────────┐
                       │                  price_snapshots                    │
                       └──────────────────────────┬──────────────────────────┘
                                                  │ SELECT por rango + muestreo (≤ ~500 puntos)
                                                  ▼
                                  GET /api/coins/{id}/history → Chart.js
```

- **Granularidad**: 1 punto cada 5 min por moneda (288 al día), más 720 puntos horarios de la precarga.
- **Volumen estimado**: 20 monedas × 288 al día ≈ 5 760 filas diarias, unas 2,1 millones al año. Con el índice compuesto, MySQL lo maneja sin problema.
- **Muestreo**: para rangos largos, el endpoint reduce los puntos a unos 500 (un punto por intervalo), para que la gráfica sea fluida en celulares.
- **Mejora futura**: pasar a agregados horarios los snapshots de más de 90 días.

## 6. Arquitectura

```
┌──────────── Navegador (SPA) ────────────┐        ┌──────────────── Laravel 13 ────────────────┐       ┌──────────────┐
│ index (Blade) + JS vanilla + Chart.js   │ fetch  │ routes/api.php (throttle 60/min)           │       │ CoinMarket-  │
│ - buscador (debounce 300 ms)            │──────▶ │ Controllers → Form Requests → Resources    │       │ Cap API      │
│ - tablero (polling configurable)        │ JSON   │ Services: QuoteService, CoinCatalogService │ HTTPS │ (plan Basic) │
│ - gráfica por rango                     │◀────── │ CoinMarketCapClient (única clase con key)  │──────▶│              │
│ - mensajes de error y estado            │        │ Cache (cooldown 429, key/info)             │       └──────────────┘
└─────────────────────────────────────────┘        │ Scheduler: cmc:snapshot (5 min),           │
                                                   │            cmc:sync-coins (diario)         │
                                                   │ MySQL: cryptocurrencies, watchlist_items,  │
                                                   │        price_snapshots                     │
                                                   └────────────────────────────────────────────┘
```

**Principio clave**: el polling del navegador **nunca** consume créditos. Solo lee de la base de datos y la caché. El único componente que habla con CMC es el backend, y lo hace a un ritmo fijo y presupuestado.

### 6.1 Endpoints propios

| Método | Ruta | Descripción | Llama a CMC |
|---|---|---|---|
| GET | `/` | La SPA | No |
| GET | `/api/coins/search?q=` | Búsqueda en el catálogo local | No |
| GET | `/api/watchlist` | Lista con el último snapshot de cada moneda | No |
| POST | `/api/watchlist` | Agregar moneda (`cmc_id`) y devolver su cotización | Sí: `quotes/latest` (1 crédito) |
| POST | `/api/watchlist/{id}/history` | Precargar 30 días de historial (lo llama la SPA tras agregar) | Sí, solo la primera vez: `quotes/historical` (8 créditos) |
| DELETE | `/api/watchlist/{id}` | Quitar moneda | No |
| GET | `/api/quotes` | Últimos datos, `last_updated` e indicador de datos desactualizados | No |
| GET | `/api/coins/{id}/history?range=` o `?from=&to=` | Serie histórica | No |
| GET | `/api/status` | Estado del sistema y créditos | `key/info` cacheado (0 créditos) |

Formato de error uniforme: `{ "error": { "code": "RATE_LIMIT", "message": "…" } }`.

## 7. Decisiones técnicas

| # | Decisión | Alternativas consideradas | Motivo |
|---|---|---|---|
| DT-01 | **Laravel 13** | CodeIgniter 4 | Laravel trae de fábrica lo que el reto exige: Scheduler para los snapshots, cliente HTTP con `timeout`/`retry`, Cache, migraciones y seeders, Form Requests, API Resources y `Http::fake()` para probar la integración sin gastar créditos. En CodeIgniter habría que armar el scheduler y la caché a mano. |
| DT-02 | **JavaScript vanilla + `fetch`** y Chart.js | React, Vue | El cliente pidió simplicidad y el enunciado sugiere librerías ligeras. Una sola vista no justifica un framework SPA ni su proceso de build. |
| DT-03 | **MySQL / MariaDB** | PostgreSQL | Está disponible en el entorno (XAMPP), lo soporta cualquier hosting y tiene DECIMAL e índices compuestos. |
| DT-04 | **Snapshot cada 5 min** | 1, 2, 3 o 10 min | Los snapshots usan el 58 % del plan (64 % sumando la precarga) y dan 288 puntos al día por moneda. Cada 3 min usaría el 96 % del plan. Detalle en [API_COINMARKETCAP.md §3](API_COINMARKETCAP.md). |
| DT-05 | **Polling** del navegador a la API propia | WebSockets / SSE | Es lo que pide el enunciado. Con datos de origen que cambian cada 5 a 15 s y snapshots cada 5 min, WebSockets agregarían infraestructura (servidor de sockets) sin beneficio real. |
| DT-06 | **Búsqueda sobre el catálogo local** | Llamar a CMC en cada búsqueda | Respuesta instantánea y 0 créditos. CMC no ofrece búsqueda por texto en el plan Basic. |
| DT-07 | **`quotes/latest` v3 con `id` y `skip_invalid=true`** | v2, búsqueda por `symbol` | v3 es la versión vigente. El `id` es único, y `skip_invalid` evita que una moneda retirada rompa el lote. |
| DT-08 | **Precarga de 30 días** al agregar | Datos sintéticos, esperar días de snapshots | Da datos reales desde el primer uso por 8 créditos. El historial sigue viviendo en la base de datos propia. |
| DT-09 | **Caché `database`** | Redis, file | No requiere infraestructura extra y funciona igual en cualquier hosting. Se cambia con `CACHE_STORE`. |
| DT-10 | **UTC en la base de datos y zona horaria local en la interfaz** | Guardar en hora de Bogotá | Es el estándar para datos de series de tiempo y evita ambigüedades si el servidor cambia de zona. |
| DT-12 | **Logo construido con el id de CMC** | Llamar a `/v2/cryptocurrency/info` en cada alta | La URL que devuelve `info` sigue el patrón `s2.coinmarketcap.com/static/img/coins/64x64/{id}.png` (verificado). Construirla ahorra 1 crédito y 1–2 s por alta. Si la imagen falla, la interfaz muestra las iniciales. |
| DT-13 | **Precarga en un endpoint aparte** | Hacerla dentro del alta, o con `defer()` o una cola | Medido: el alta con precarga tardaba 9–15 s por la latencia hacia CMC. `defer()` no libera la conexión con `php artisan serve`, y una cola exige otro proceso. Con un endpoint aparte, el alta responde en ~1 s y la SPA lanza la precarga sin bloquear la interfaz. |
| DT-11 | **Sin autenticación** (S-01) | Laravel Breeze / Sanctum | Es lo más simple que cumple el reto. El modelo de datos ya deja preparada la evolución a varios usuarios. |

## 8. Matriz de trazabilidad

| Enunciado | Requerimientos | Verificación (sección 6 del enunciado) |
|---|---|---|
| F1 Búsqueda | RF-01, RF-02, RF-13 | Trabajo en tiempo real con monedas |
| F2 Lista persistente | RF-02, RF-03, RF-04 | Trabajo en tiempo real: persistencia entre navegadores |
| F3 Tablero | RF-05, RF-06 | Actualización dinámica de datos |
| F4 Actualización automática | RF-07, RF-08 | Actualización dinámica de datos |
| F5 Historial | RF-08, RF-09, RF-10, RF-11 | Historial por rango de fechas |
| F6 Responsive | RNF-02 | Adaptabilidad a 360, 768 y 1366 px |
| F7 Errores | RF-12, RF-14, RNF-06 | Manejo de errores |
| Seguridad de la clave | RNF-03 | Revisión del repo y de las respuestas de la API |
| Límites del plan | RNF-04, DT-04 | Estimación de créditos y `/api/status` |
