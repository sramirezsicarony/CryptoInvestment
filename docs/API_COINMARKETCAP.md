# Investigación de la API de CoinMarketCap

> Fuentes consultadas el 15/12/2026: [Pricing](https://coinmarketcap.com/api/pricing/), [Errores y límites](https://coinmarketcap.com/api/documentation/guides/errors-and-rate-limits), [Referencia de endpoints](https://coinmarketcap.com/api/documentation/pro-api-reference/endpoint-overview).
> Los valores marcados con ✅ se verificaron con llamadas reales usando la clave del proyecto (ver sección 6).

## 1. Límites del plan Basic (gratuito)

| Concepto | Valor |
|---|---|
| Créditos mensuales | **15 000** ✅ (`credit_limit_monthly`) |
| Límite por minuto | **50 solicitudes/min** ✅ (`rate_limit_minute`), se reinicia cada 60 s |
| Reinicio de créditos | Día 1 de cada mes, 00:00 UTC ✅ |
| Conversiones por llamada | 1 (usamos `convert=USD`) |
| Frecuencia de actualización | 15 s (top 500: cada 5 s) |
| Uso comercial | Permitido |

> **Nota sobre el enunciado:** la prueba indica que el plan gratuito no ofrece históricos. Al probarlo con la clave real (sección 6), `quotes/historical` **sí responde** en el plan Basic actual, con datos de hasta 1 mes.
>
> **Decisión:** la fuente del historial sigue siendo **el propio sistema**. La tarea programada guarda un snapshot cada 5 minutos, como pide el cliente. El endpoint histórico se usa solo para **precargar una vez** los últimos 30 días cuando se agrega una moneda, y esos puntos se guardan en la misma tabla. La gráfica siempre se arma desde nuestra base de datos. Si CoinMarketCap retira el endpoint del plan gratuito, solo se pierde la precarga: el sistema sigue funcionando igual.

## 2. Endpoints seleccionados

| Endpoint | Para qué lo usamos | Costo | Frecuencia en el sistema |
|---|---|---|---|
| `GET /v1/cryptocurrency/map` | Catálogo de monedas (id, nombre, símbolo, slug, rank) para la búsqueda local (F1) | **0 créditos** | 1 vez al día (`cmc:sync-coins`) |
| `GET /v3/cryptocurrency/quotes/latest?id=…` | Precio, % 1h/24h/7d, volumen 24h, market cap y `last_updated` de **todas** las monedas seguidas en una sola llamada (F3, F5) | 1 crédito por cada 250 monedas | Cada 5 min (`cmc:snapshot`) + 1 llamada al agregar una moneda |
| ~~`GET /v2/cryptocurrency/info?id=…&aux=logo`~~ | Solo se usó para verificar que el logo sigue el patrón `…/static/img/coins/64x64/{id}.png`. El sistema construye esa URL y **no llama a este endpoint** | 0 en operación | — |
| `GET /v3/cryptocurrency/quotes/historical?id=…&interval=1h` | Precarga de 30 días de historial horario al agregar una moneda | **8 créditos** por moneda (720 puntos) ✅ | Una vez por moneda, al agregarla |
| `GET /v1/key/info` | Panel de estado: créditos usados y restantes | **0 créditos** (cuenta para el límite/min) | Cacheado 10 min |

**Descartados:**
- `listings/latest`: trae el top N completo; nosotros solo necesitamos las monedas seguidas, así que `quotes/latest` con `id=` es más preciso y barato.
- `quotes/historical` a intervalos de 5 min: 3 créditos por cada 24 h. Precargar 30 días así costaría ~90 créditos por moneda, así que la precarga es horaria.

**¿Por qué `id` y no `symbol`?** Los símbolos no son únicos en CMC (hay varias monedas "BTC" en distintas redes). El id numérico de CMC sí lo es, y es lo que guardamos como `cmc_id`.

## 3. Estimación de consumo de créditos

Presupuesto: 15 000 créditos/mes ≈ **500 créditos/día**.

| Intervalo de snapshot | Llamadas/día | Créditos/mes (≤ 250 monedas) | % del plan | ¿Viable? |
|---|---|---|---|---|
| 1 min | 1 440 | 43 200 | 288 % | ❌ |
| 2 min | 720 | 21 600 | 144 % | ❌ |
| 3 min | 480 | 14 400 | 96 % | ❌ sin margen |
| **5 min** | **288** | **8 640** | **58 %** | ✅ **elegido** |
| 10 min | 144 | 4 320 | 29 % | ✅ pero historial menos fino |

Consumo adicional estimado al mes:
- Altas de monedas (1 cotización + 8 de precarga histórica): ~9 créditos × 100 altas = 900.
- Catálogo diario (`map`): 0.
- Estado (`key/info`): 0.

**Total ≈ 9 540 créditos/mes, el 64 % del plan.** Queda un margen del 36 % para reintentos, pruebas y crecimiento.

**Justificación de los 5 minutos:**
1. Es el intervalo más corto que deja un margen holgado. Con 3 min se usaría el 96 % y cualquier reintento agotaría el plan.
2. Da 288 puntos por día y moneda, suficiente para gráficas de 24 h, 7 d y 30 d.
3. El costo no crece con el número de monedas hasta 250, porque todas van en una sola llamada.
4. Es configurable con `COINMARKETCAP_SNAPSHOT_MINUTES`.

**Actualización en pantalla (F4) sin gastar créditos:** el navegador consulta cada 60 s (configurable desde la interfaz) a los endpoints propios, que leen de la base de datos y la caché. El número de usuarios conectados o de pestañas abiertas **no afecta** el consumo de créditos.

## 4. Manejo de errores

| HTTP | `error_code` CMC | Significado | Respuesta del sistema |
|---|---|---|---|
| 401 | 1001 / 1002 | Clave inválida o ausente | Se registra en el log. La UI muestra "Servicio de datos no configurado" y conserva los últimos datos |
| 402 | 1003 / 1004 | Problema de pago o plan | Igual que el anterior |
| 403 | 1005 / 1006 / 1007 | Endpoint no incluido en el plan | Se registra en el log y la funcionalidad se degrada |
| 429 | 1008 | Límite por minuto | Pausa (cooldown) de 60 s en caché sin llamar a CMC. La UI muestra "Límite de consultas alcanzado" |
| 429 | 1009 / 1010 | Límite diario o mensual de créditos | Pausa hasta el día siguiente o el siguiente mes. La UI avisa |
| 429 | 1011 | Límite por IP | Igual que 1008 |
| 5xx / timeout | — | CMC no responde | Hasta 2 reintentos con espera creciente y timeout de 10 s. Luego la UI muestra "Proveedor no disponible, datos de hh:mm" |

En todos los casos la SPA sigue funcionando con los últimos datos guardados y marca los datos como **desactualizados** cuando el último snapshot es más antiguo que 2 intervalos.

## 5. Seguridad de la clave

- La clave vive solo en `.env`, que está en `.gitignore`. `.env.example` se entrega sin la clave.
- El código solo la lee a través de `config('services.coinmarketcap.key')`, y una única clase (`CoinMarketCapClient`) la usa en el header `X-CMC_PRO_API_KEY`.
- El navegador nunca llama a CMC. Toda la información pasa por los endpoints propios.
- La colección de Postman usa la variable de entorno `{{cmc_api_key}}`, de tipo *secret* y vacía en el archivo exportado.

## 6. Verificación con llamadas reales

Pruebas del 15/12/2026 con la clave del proyecto (plan Basic). Las mismas llamadas están en la colección de Postman.

| # | Llamada | Resultado | Créditos | Observación |
|---|---|---|---|---|
| 1 | `GET /v1/key/info` | 200 | 0 | `credit_limit_monthly: 15000`, `rate_limit_minute: 50`, reinicio el 1/ene 00:00 UTC |
| 2 | `GET /v1/cryptocurrency/map?listing_status=active&sort=cmc_rank&limit=5000` | 200 | 0 | 5 000 monedas por página. Hay **5 monedas con símbolo BTC**, lo que confirma el uso de `cmc_id` |
| 3 | `GET /v3/cryptocurrency/quotes/latest?id=1,1027,5426&convert=USD` | 200 | 1 | `data` es un **arreglo** y `quote` es un **arreglo** de conversiones (`[{symbol:"USD", price, …}]`) |
| 4 | `GET /v2/cryptocurrency/quotes/latest?id=1,1027` | 200 | 1 | Formato anterior: `data` es un objeto indexado por id y `quote.USD` es un objeto |
| 5 | `GET /v2/cryptocurrency/info?id=1,1027&aux=logo` | 200 | 1 | Logo en PNG de 64×64 |
| 6 | `GET /v3/cryptocurrency/quotes/historical?id=1&interval=1h` (30 días) | 200 | **8** | 720 puntos horarios |
| 7 | `GET /v3/cryptocurrency/quotes/historical?id=1&interval=5m` (24 h) | 200 | 3 | 288 puntos |
| 8 | `GET /v3/cryptocurrency/quotes/latest?id=1,999999999&skip_invalid=true` | 200 | 1 | Con `skip_invalid=true`, un id inválido **no rompe el lote** |
| 9 | `GET /v3/cryptocurrency/quotes/latest?id=999999999` | **400** | 0 | `"No data found for 'id': '999999999'"` |
| 10 | Clave inválida | **401** | 0 | `error_code: 1001`, `"This API Key is invalid."` |
| 11 | Sin clave | **401** | 0 | `error_code: "1002"`, `"API key missing."` |

### Hallazgos que afectan la implementación

1. **Se usa v3 para cotizaciones**, ya que es la versión vigente en la documentación. El cliente normaliza su formato (arreglo de monedas y arreglo `quote`) a un DTO interno, de modo que el resto del sistema no depende de la versión de la API.
2. **`error_code` llega a veces como número y a veces como texto** (`1001` frente a `"1002"`). El cliente lo convierte siempre a entero antes de compararlo.
3. **Siempre se envía `skip_invalid=true`**. Si una moneda seguida es retirada de CMC, el snapshot del resto de la lista se sigue guardando.
4. **El campo `last_updated` de cada cotización** se guarda como `quoted_at`. Es la hora real del dato, no la hora de nuestra consulta. Así, si CMC no actualizó, el índice único evita filas duplicadas.
5. **Precarga histórica al agregar una moneda** (8 créditos): la gráfica de 30 días funciona desde el primer momento, sin esperar días de snapshots y sin generar datos ficticios.

## 7. Colección de Postman

- `postman/CryptoInvestment.postman_collection.json`: carpeta **CoinMarketCap** (llamadas directas, con tests automáticos) y carpeta **API CryptoInvestment** (endpoints propios).
- `postman/CryptoInvestment.postman_environment.json`: variables `app_url`, `cmc_base_url`, `cmc_ids` y `cmc_api_key` (vacía).
