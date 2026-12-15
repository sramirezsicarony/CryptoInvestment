# CryptoInvestment

Aplicación web de una sola página (SPA) para seguir criptomonedas en tiempo real. Permite buscar monedas, mantener una lista de seguimiento persistente, ver precio y variaciones que se actualizan solas, y consultar el historial de precios en una gráfica construida con los datos que guarda el propio sistema.

Datos de [CoinMarketCap](https://coinmarketcap.com/api/) (plan gratuito Basic). Desarrollado como prueba técnica para IGNIWEB S.A.S.

![Tablero en escritorio (1366 px)](docs/evidencias/01-escritorio-1366-completo.png)

> **¿Solo quieres probarla?** Con Docker basta un comando: [Inicio rápido con Docker](#inicio-rápido-con-docker).

## Contenido

- [Funcionalidades](#funcionalidades)
- [Tecnologías](#tecnologías)
- [Arquitectura](#arquitectura)
- [Requisitos](#requisitos)
- [Inicio rápido con Docker](#inicio-rápido-con-docker)
- [Instalación](#instalación)
- [Ejecución](#ejecución)
- [Comandos de Artisan](#comandos-de-artisan)
- [API propia](#api-propia)
- [Pruebas](#pruebas)
- [Colección de Postman](#colección-de-postman)
- [Evidencias](#evidencias)
- [Documentación](#documentación)
- [Despliegue](#despliegue)
- [Flujo de trabajo con Git](#flujo-de-trabajo-con-git)
- [Seguridad de la clave de API](#seguridad-de-la-clave-de-api)
- [Limitaciones conocidas](#limitaciones-conocidas)

## Funcionalidades

| # | Requisito | Cómo se cumple |
|---|---|---|
| F1 | Búsqueda por nombre o símbolo | Buscador con autocompletado sobre un catálogo local de unas 7.700 monedas: responde al instante y no gasta créditos. Se maneja con el teclado (↑ ↓ Enter Esc). |
| F2 | Lista de seguimiento persistente | Se guarda en MySQL. Es la misma en cualquier dispositivo o navegador. |
| F3 | Tablero | Precio, variación de 1 h, 24 h y 7 d, volumen de 24 h y capitalización. Las alzas van en verde con ▲ y las bajas en rojo con ▼. Tabla en escritorio y tarjetas en el celular. |
| F4 | Actualización automática | Intervalo configurable (15 s, 30 s, 60 s o 5 min) sin recargar la página. Muestra la hora de la última actualización y se pausa cuando la pestaña está oculta. |
| F5 | Historial con Chart.js | Rangos rápidos de 24 h, 7 d y 30 d, o fechas desde/hasta, con datos propios guardados cada 5 minutos. Al agregar una moneda se precargan sus últimos 30 días. |
| F6 | Diseño responsive | Probado a 360, 768 y 1366 px. |
| F7 | Mensajes de error | Indicador de estado y avisos para el límite de consultas, el proveedor caído, los datos desactualizados, la falta de conexión y los rangos sin datos. Siempre se conservan en pantalla los últimos datos. |

## Tecnologías

| Capa | Tecnología |
|---|---|
| Backend | PHP 8.4+ (probado con 8.4 en Docker y 8.5 en local), **Laravel 13** |
| Base de datos | MySQL 8 / MariaDB 10.11 |
| Frontend | Blade + JavaScript (módulos ES, `fetch`), **Chart.js 4**, Tailwind CSS 4, Vite |
| Pruebas | PHPUnit (67 pruebas) con `Http::fake()`: ninguna prueba gasta créditos |
| Proveedor de datos | CoinMarketCap API, plan Basic |

**¿Por qué Laravel y no CodeIgniter?** Laravel trae de fábrica lo que el reto exige: Scheduler para los snapshots periódicos, cliente HTTP con `timeout` y `retry`, caché, migraciones y seeders, validación con Form Requests, API Resources y `Http::fake()` para probar la integración sin llamar a la API real. En CodeIgniter el scheduler y la caché habría que armarlos a mano. Las demás decisiones están en el [documento de análisis §7](docs/ANALISIS.md#7-decisiones-técnicas).

## Arquitectura

```mermaid
flowchart LR
    B[Navegador<br/>SPA] -- "fetch /api/* (polling)" --> A[API Laravel]
    A -- lee --> DB[(MySQL)]
    S[Scheduler<br/>cada 5 min] -- "cmc:snapshot" --> C[CoinMarketCapClient]
    A -- "alta / precarga" --> C
    C -- "HTTPS + X-CMC_PRO_API_KEY" --> CMC[CoinMarketCap]
    C -- guarda --> DB
```

- **El navegador nunca llama a CoinMarketCap:** solo consulta la API propia. La clave se queda en el servidor.
- **Snapshots programados:** cada 5 minutos el Scheduler consulta en **una sola llamada** los precios de toda la lista y los guarda en `price_snapshots`. Así se arma el historial propio que usa la gráfica.
- **El polling del navegador cuesta 0 créditos:** lee el último snapshot de la base de datos.
- **Consumo estimado:** unos 9.500 créditos al mes, el 64 % del plan gratuito de 15.000.

Modelo de datos (3 tablas: `cryptocurrencies`, `watchlist_items`, `price_snapshots`), diagramas y diccionario de datos: [docs/ANALISIS.md §5](docs/ANALISIS.md#5-modelo-de-datos).

## Inicio rápido con Docker

Es la forma más sencilla de probar la aplicación: solo hace falta [Docker Desktop](https://www.docker.com/products/docker-desktop/) (o Docker Engine con Compose v2). No necesitas PHP, Composer, Node ni MySQL.

```bash
git clone https://github.com/sramirezsicarony/CryptoInvestment.git
cd CryptoInvestment

cp .env.example .env      # en PowerShell: Copy-Item .env.example .env
# Edita .env y escribe tu clave en COINMARKETCAP_API_KEY=

docker compose up -d --build
```

Cuando termine, abre **<http://localhost:8080>**. La primera vez tarda unos minutos en construir la imagen. Al arrancar, la aplicación:
1. crea las tablas y carga los datos iniciales (lista con BTC, ETH y SOL);
2. sincroniza el catálogo de monedas (0 créditos);
3. toma el primer snapshot y precarga 30 días de historial (~25 créditos).

Se levantan tres contenedores:

| Contenedor | Qué hace |
|---|---|
| `app` | Servidor web en el puerto 8080: la SPA y la API |
| `scheduler` | Programador de tareas: un snapshot cada 5 min y el catálogo a diario |
| `db` | MySQL 8.4, con los datos en un volumen persistente |

Comandos útiles:

```bash
docker compose logs -f app                         # ver el arranque y los avisos
docker compose exec app php artisan cmc:snapshot   # forzar un snapshot
docker compose down                                # detener (los datos se conservan)
docker compose down -v                             # detener y borrar los datos
```

- **Otro puerto:** si el 8080 está ocupado, agrega `APP_PORT=8090` al `.env`.
- **Sin clave:** la aplicación abre igual, pero no podrá traer precios. El indicador y los avisos lo explican.
- **Créditos:** si ya tienes la aplicación corriendo fuera de Docker con la misma clave, detén su `schedule:work`. Dos programadores con una clave duplican el consumo.

## Requisitos

_Para la instalación manual, sin Docker._

- PHP 8.4.1 o superior con las extensiones `pdo_mysql`, `mbstring`, `openssl`, `curl` y `fileinfo`
- Composer 2
- Node.js 20 o superior y npm (el `package-lock.json` es de npm 11: `npm ci` necesita npm 11 o superior; `npm install` funciona con cualquiera)
- MySQL 8 o MariaDB 10.6 o superior (en Windows sirve el de XAMPP)
- Una clave gratuita de CoinMarketCap: <https://pro.coinmarketcap.com/signup>

## Instalación

```bash
# 1. Clonar el repositorio
git clone https://github.com/sramirezsicarony/CryptoInvestment.git
cd CryptoInvestment

# 2. Dependencias
composer install
npm install

# 3. Variables de entorno
cp .env.example .env          # en PowerShell: Copy-Item .env.example .env
php artisan key:generate
```

Edita `.env` y completa:

```dotenv
DB_DATABASE=crypto_investment
DB_USERNAME=root
DB_PASSWORD=

COINMARKETCAP_API_KEY=tu_clave_aquí     # nunca la subas al repositorio
```

Otras variables opcionales:

| Variable | Por defecto | Uso |
|---|---|---|
| `COINMARKETCAP_SNAPSHOT_MINUTES` | `5` | Cada cuántos minutos se guarda un snapshot (1 a 59) |
| `COINMARKETCAP_TIMEOUT` | `10` | Tiempo máximo de espera por petición, en segundos |
| `COINMARKETCAP_CONVERT` | `USD` | Moneda de conversión |
| `APP_DISPLAY_TIMEZONE` | `America/Bogota` | Zona horaria en la que se muestran las horas (en la base de datos se guarda UTC) |

```bash
# 4. Crear la base de datos (una sola vez)
mysql -u root -e "CREATE DATABASE crypto_investment CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 5. Tablas y datos iniciales: 10 monedas y una lista con BTC, ETH y SOL
php artisan migrate --seed

# 6. Catálogo completo de monedas para el buscador (0 créditos)
php artisan cmc:sync-coins

# 7. Primer snapshot y 30 días de historial para la lista inicial (~25 créditos)
php artisan cmc:snapshot
php artisan cmc:backfill

# 8. Compilar el frontend
npm run build
```

> Los pasos 6 y 7 son opcionales: sin ellos la aplicación funciona, pero el buscador solo tendrá las 10 monedas del seeder y la gráfica empezará vacía.

## Ejecución

Hacen falta **dos procesos**: el servidor web y el programador de tareas, que guarda los snapshots.

```bash
# Terminal 1: servidor web → http://127.0.0.1:8000
php artisan serve

# Terminal 2: snapshots cada 5 min y catálogo diario a las 03:00 UTC
php artisan schedule:work
```

Para desarrollar el frontend con recarga en caliente, ejecuta además `npm run dev`.

**En producción**, en lugar de `schedule:work` se agrega una sola entrada de cron:

```cron
* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
```

En Windows, el equivalente es una tarea del Programador de tareas que ejecute `php artisan schedule:run` cada minuto.

Para revisar las tareas programadas:

```bash
php artisan schedule:list
```

## Comandos de Artisan

| Comando | Créditos | Qué hace |
|---|---|---|
| `php artisan cmc:sync-coins` | 0 | Sincroniza el catálogo local de monedas (`/v1/cryptocurrency/map`). Programado a diario. |
| `php artisan cmc:snapshot` | 1 por cada 250 monedas | Guarda el precio actual de las monedas en seguimiento. Programado cada 5 min. Si se repite en el mismo minuto, no duplica filas. |
| `php artisan cmc:backfill [--days=30] [--force]` | ~8 por moneda | Precarga el historial horario de las monedas que aún no lo tienen. |

## API propia

Base: `/api`. Todas las respuestas son JSON. Los errores tienen siempre la forma `{"error": {"code": "...", "message": "..."}}`. Límite: 60 peticiones por minuto por IP.

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/api/coins/search?q=btc` | Busca en el catálogo local (máx. 10 resultados) |
| GET | `/api/watchlist` | Lista de seguimiento con la última cotización |
| POST | `/api/watchlist` | Agrega una moneda: `{"cmc_id": 1}`. Responde 201, 409 si ya existe o 422 si no es válida |
| POST | `/api/watchlist/{id}/history` | Precarga 30 días de historial de esa moneda |
| DELETE | `/api/watchlist/{id}` | Quita una moneda (204). Su historial se conserva |
| GET | `/api/quotes` | Cotizaciones del tablero + `meta` con el estado del sistema (0 créditos) |
| GET | `/api/coins/{cmc_id}/history?range=7d` | Historial: `range=24h\|7d\|30d` o `from=AAAA-MM-DD&to=AAAA-MM-DD` (máx. 500 puntos) |
| GET | `/api/status` | Estado del proveedor, último snapshot y créditos usados en el mes |

Códigos de error: `VALIDATION_ERROR` (422), `NOT_FOUND` (404), `ALREADY_IN_WATCHLIST` (409), `WATCHLIST_FULL` (422, máximo 50 monedas), `TOO_MANY_REQUESTS` (429), `RATE_LIMIT` (429, límite de CoinMarketCap), `PROVIDER_UNAVAILABLE` (503), `PROVIDER_AUTH` / `PROVIDER_BAD_REQUEST` (502). Un rango sin datos responde 200 con `meta.code = "NO_DATA"`.

Ejemplos de respuesta y detalle de cada endpoint: [docs/ANALISIS.md §6.1](docs/ANALISIS.md#61-endpoints-propios).

## Pruebas

```bash
php artisan test
```

- **67 pruebas, 290 aserciones.** Usan SQLite en memoria y `Http::fake()`, así que no necesitan MySQL ni la clave de CoinMarketCap.
- Cubren:
  - el esquema de la base de datos;
  - el cliente de CoinMarketCap: respuestas, cada código de error, reintentos y pausa por límite;
  - la sincronización del catálogo, los snapshots y la precarga;
  - todos los endpoints, con sus validaciones y errores;
  - el límite de peticiones;
  - la página principal.

## Colección de Postman

En [`postman/`](postman) hay una colección y un entorno:

- **App:** todos los endpoints propios. Basta con definir `app_url` (por defecto `http://127.0.0.1:8000`).
- **CoinMarketCap:** las llamadas a la API externa que se usaron para validar el diseño, incluidos los casos de error. Escribe tu clave en la variable secreta `cmc_api_key` del entorno. El archivo se entrega **sin la clave**.

## Evidencias

Capturas de la aplicación funcionando con datos reales, en [`docs/evidencias/`](docs/evidencias):

| Celular (360 px) | Tablet (768 px) |
|---|---|
| <img src="docs/evidencias/08-celular-360-completo.png" width="260" alt="Tablero en celular"> | <img src="docs/evidencias/07-tablet-768-completo.png" width="420" alt="Tablero en tablet"> |

| Archivo | Qué muestra |
|---|---|
| `01-escritorio-1366-completo` | Tablero completo en escritorio |
| `02-escritorio-1366-buscador` | Buscador con resultados ("En tu lista" / "Agregar") |
| `03-escritorio-1366-grafica-30d` | Historial de 30 días (muestreado a 365 puntos) |
| `04-escritorio-1366-grafica-24h-eth` | Historial de 24 h de Ethereum |
| `05-escritorio-1366-rango-sin-datos` | Mensaje de rango sin datos (`NO_DATA`) |
| `06-escritorio-1366-fechas-invertidas` | Validación de fechas invertidas |
| `07-tablet-768-completo` | Tablero en tablet |
| `08-celular-360-completo` | Tablero en celular (tarjetas) |
| `09-celular-360-buscador` | Buscador en celular |
| `10-error-limite-consultas-simulado` | Aviso de límite de consultas a CoinMarketCap* |
| `11-error-sin-conexion-simulado` | Aviso sin conexión, conservando los datos en pantalla* |
| `12-celular-360-sin-conexion-simulado` | Primera carga sin conexión en celular* |

\* Los errores se simularon interceptando la respuesta de `/api/quotes` en el navegador, para no agotar a propósito el límite real del plan. El backend que los genera está cubierto por las pruebas automáticas.

## Documentación

| Documento | Contenido |
|---|---|
| [docs/ANALISIS.md](docs/ANALISIS.md) | Supuestos, requerimientos funcionales y no funcionales con criterios de aceptación, modelo entidad-relación, arquitectura, endpoints, decisiones técnicas y matriz de trazabilidad |
| [docs/API_COINMARKETCAP.md](docs/API_COINMARKETCAP.md) | Investigación del plan Basic: límites, endpoints, consumo de créditos, errores y pruebas reales |
| [docs/PLAN.md](docs/PLAN.md) | Plan de trabajo de 12 horas |
| [docs/entrega/](docs/entrega) | Documentación técnica de entrega en Word |

## Despliegue

**La aplicación no se desplegó en esta entrega.** El enunciado marca el despliegue como opcional, y se decidió no hacerlo por dos motivos:

1. **No hay presupuesto para el hosting.** La aplicación necesita, a la vez:
   - PHP 8.4 o superior;
   - una base de datos MySQL persistente;
   - un proceso programado cada minuto (`schedule:run`). Sin él no se guardan los snapshots y la gráfica deja de crecer.

   Un servicio que ofrezca las tres cosas de forma estable es de pago. Las opciones gratuitas o de prueba suelen tener alguna limitación: no permiten cron, suspenden el servicio por inactividad (lo que detiene el scheduler), limitan la base de datos o piden una tarjeta de crédito.
2. **Cuidar los créditos de la API.** Hay una sola clave del plan gratuito, con 15.000 créditos al mes. Los snapshots cada 5 minutos consumen unos 8.640 créditos al mes por entorno. Si el entorno local y uno desplegado tomaran snapshots con la misma clave, el consumo llegaría a unos 17.280 créditos al mes, el 115 % del plan. CoinMarketCap cortaría el servicio con el error de límite mensual hasta el mes siguiente. Desplegar exige una segunda clave o apagar el entorno local.

Para compensar, la aplicación se puede levantar con **un solo comando** usando [Docker](#inicio-rápido-con-docker), sin instalar PHP ni MySQL. También hay una [instalación manual](#instalación) verificada desde cero. Las [evidencias](#evidencias) y el video muestran la aplicación funcionando con datos reales.

### Guía para desplegar cuando haya presupuesto

La aplicación está lista para producción; desplegarla toma unas 1 a 1,5 horas:

1. Un servidor con PHP 8.4+ (extensiones `pdo_mysql`, `mbstring`, `openssl`, `curl`, `fileinfo`), Composer, MySQL 8 o MariaDB 10.6+, y Node 20+ solo para compilar.
2. Instalar las dependencias y compilar el frontend:

   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   ```

3. Definir las variables de entorno en el panel del hosting, nunca en el repositorio:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`
   - `APP_KEY` (se genera con `php artisan key:generate --show`)
   - `DB_*`
   - `COINMARKETCAP_API_KEY`: idealmente una clave propia de ese entorno.
4. Preparar la base de datos y los datos iniciales, y optimizar:

   ```bash
   php artisan migrate --force --seed
   php artisan cmc:sync-coins
   php artisan cmc:backfill
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```

5. Programar el cron: `* * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1`.
6. Servir con HTTPS, con la raíz del sitio apuntando a `public/`.

## Flujo de trabajo con Git

- `main`: versiones entregables, con etiqueta (`v1.0.0`).
- `develop`: integración.
- `feature/*`: una rama por funcionalidad. Cada una entra a `develop` mediante un pull request.
- Commits pequeños con [Conventional Commits](https://www.conventionalcommits.org/es/) en español (`feat`, `fix`, `test`, `docs`, `chore`).

## Seguridad de la clave de API

- La clave solo vive en `.env`, que está en `.gitignore`. El archivo `.env.example` se entrega con `COINMARKETCAP_API_KEY=` vacío.
- Solo el servidor llama a CoinMarketCap, con el header `X-CMC_PRO_API_KEY`. La clave nunca llega al navegador ni aparece en las respuestas, los logs o los mensajes de error.
- Se verificó que la clave no está en ningún commit del historial.

## Limitaciones conocidas

- **Sin autenticación:** hay una sola lista de seguimiento compartida (supuesto S-01). El modelo de datos permite agregar usuarios más adelante.
- **Resolución del historial:**
  - los primeros 30 días precargados tienen un punto por hora;
  - desde que la moneda se agrega, hay un punto cada 5 minutos;
  - en rangos largos la API devuelve como máximo 500 puntos, muestreados de forma uniforme.
- **Frecuencia de los precios:** el plan gratuito limita qué tan seguido conviene consultar. Por eso los precios del tablero se renuevan cada 5 minutos, aunque el navegador consulte con más frecuencia.
