#!/bin/sh
# Arranque de los contenedores de CryptoInvestment.
#
# CONTAINER_ROLE=app        prepara la base de datos la primera vez y luego sirve la web.
# CONTAINER_ROLE=scheduler  ejecuta el programador de tareas (snapshots cada 5 min).
set -e

log() {
    echo "[cryptoinvestment:${CONTAINER_ROLE:-app}] $*"
}

# APP_KEY: si no se define, se genera una vez y se guarda en el volumen compartido de storage,
# para que el servidor web y el programador usen la misma.
if [ -z "$APP_KEY" ]; then
    KEY_FILE=storage/app/.docker-app-key

    if [ ! -s "$KEY_FILE" ]; then
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"
    fi

    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

log "Esperando a la base de datos ${DB_HOST}:${DB_PORT}..."
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }'; do
    sleep 2
done

if [ "${CONTAINER_ROLE:-app}" = "app" ]; then
    php artisan migrate --force

    # Datos iniciales solo la primera vez, para no volver a agregar monedas que el usuario quitó.
    if [ ! -f storage/app/.docker-seeded ]; then
        log "Primera ejecución: cargando datos iniciales (10 monedas, lista con BTC, ETH y SOL)."
        php artisan db:seed --force
        touch storage/app/.docker-seeded
    fi

    if [ -z "$COINMARKETCAP_API_KEY" ]; then
        log "AVISO: COINMARKETCAP_API_KEY está vacía. La aplicación abre, pero no podrá traer precios."
        log "Define la clave en el archivo .env junto a docker-compose.yml y ejecuta: docker compose up -d"
    elif [ ! -f storage/app/.docker-bootstrapped ]; then
        log "Sincronizando el catálogo de monedas (0 créditos)..."
        php artisan cmc:sync-coins || log "No se pudo sincronizar el catálogo; se reintentará a las 03:00 UTC."

        log "Primer snapshot y 30 días de historial de la lista inicial (~25 créditos)..."
        php artisan cmc:snapshot || log "El primer snapshot falló; el programador lo reintentará en 5 minutos."
        php artisan cmc:backfill || log "La precarga del historial falló; se puede repetir con: docker compose exec app php artisan cmc:backfill"

        touch storage/app/.docker-bootstrapped
    fi

    log "Listo. Abre ${APP_URL:-http://localhost:${APP_PORT:-8080}}"
fi

exec "$@"
