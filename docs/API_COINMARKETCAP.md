# Investigación de la API de CoinMarketCap

> Fuentes consultadas el 15/12/2026: [Pricing](https://coinmarketcap.com/api/pricing/), [Errores y límites](https://coinmarketcap.com/api/documentation/guides/errors-and-rate-limits), [Referencia de endpoints](https://coinmarketcap.com/api/documentation/pro-api-reference/endpoint-overview).
> Los valores marcados con ✅ se verificaron con llamadas reales usando la clave del proyecto (ver sección 6).

## 1. Límites del plan Basic (gratuito)

| Concepto | Valor documentado |
|---|---|
| Créditos mensuales | **15 000** |
| Límite por minuto | **50 solicitudes/min** (se reinicia cada 60 s) |
| Conversiones por llamada | 1 (usamos `convert=USD`) |
| Frecuencia de actualización | 15 s (top 500: cada 5 s) |
| Uso comercial | Permitido |

> **Nota sobre el enunciado:** la prueba indica que el plan gratuito no ofrece históricos. La página de precios actual lista algunos históricos para Basic, pero sin detalle por endpoint. **Decisión:** el sistema no depende de ellos y construye su propio historial con snapshots, como pide el cliente ("construida con los datos almacenados por el propio sistema"). Así no hay dependencia de cambios en los planes del proveedor.

## 2. Endpoints seleccionados

| Endpoint | Para qué lo usamos | Costo | Frecuencia en el sistema |
|---|---|---|---|
| `GET /v1/cryptocurrency/map` | Catálogo de monedas (id, nombre, símbolo, slug, rank) para la búsqueda local (F1) | **0 créditos** | 1 vez al día (`cmc:sync-coins`) |
| `GET /v3/cryptocurrency/quotes/latest?id=…` | Precio, % 1h/24h/7d, volumen 24h, market cap y `last_updated` de **todas** las monedas seguidas en una sola llamada (F3, F5) | 1 crédito por cada 250 monedas | Cada 5 min (`cmc:snapshot`) + 1 llamada al agregar una moneda |
| `GET /v2/cryptocurrency/info?id=…&aux=logo` | Logo de la moneda (mejora visual) | 1 crédito por cada 250 monedas | Una vez por moneda, al agregarla |
| `GET /v1/key/info` | Panel de estado: créditos usados y restantes | **0 créditos** (cuenta para el límite/min) | Cacheado 10 min |

**Descartados:**
- `listings/latest`: trae el top N completo; nosotros solo necesitamos las monedas seguidas, así que `quotes/latest` con `id=` es más preciso y barato.
- Endpoints históricos: ver la nota anterior.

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
- Altas de monedas (1 cotización + 1 info cada una): ~2 créditos × 100 altas = 200.
- Catálogo diario (`map`): 0.
- Estado (`key/info`): 0.

**Total ≈ 8 840 créditos/mes, el 59 % del plan.** Queda un margen del 41 % para reintentos, pruebas y crecimiento.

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

_Pendiente: se completa al probar los endpoints con la clave del proyecto._

## 7. Colección de Postman

- `postman/CryptoInvestment.postman_collection.json`: carpeta **CoinMarketCap** (llamadas directas, con tests automáticos) y carpeta **API CryptoInvestment** (endpoints propios).
- `postman/CryptoInvestment.postman_environment.json`: variables `app_url`, `cmc_base_url`, `cmc_ids` y `cmc_api_key` (vacía).
