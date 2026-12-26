#!/bin/sh
# Runtime entrypoint for the FrankenPHP/Octane container.
#
# Config/view/route caches MUST be (re)built here — not at image build time —
# because the production environment variables (APP_KEY, DB_*, GOOGLE_*,
# N8N_API_TOKEN, etc.) are injected by Coolify only at container start. Building
# the config cache during `docker build` (when no .env is present) would bake
# empty/null values into bootstrap/cache/config.php and silently break the app
# at runtime even though the real env vars are present.
set -e

# Ensure the storage symlink exists (idempotent; safe to re-run).
php artisan storage:link --force || true

# A routine restart must never opt in to schema changes.
if [ "${RUN_MIGRATIONS:-false}" = "true" ] && [ "${SKIP_MIGRATIONS:-false}" = "false" ]; then
    php artisan migrate --force
fi

# Cache config/routes/views/events using the REAL runtime env.
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Restart only the child that exited. A worker may exit normally after a
# memory check, --max-jobs, --max-time or queue:restart.
supervise() {
    child=''
    trap 'if [ -n "$child" ]; then kill -TERM "$child" 2>/dev/null || :; wait "$child" || :; fi; exit 0' TERM INT QUIT
    while :; do
        "$@" &
        child=$!
        status=0
        wait "$child" || status=$?
        child=''
        echo "artisan $3 exited ($status), restarting" >&2
        delay=1
        if [ "$status" -ne 0 ]; then delay=5; fi
        sleep "$delay" &
        child=$!
        wait "$child" || :
        child=''
    done
}

web=''
queue=''
scheduler=''
shutdown() {
    trap '' TERM INT QUIT
    for pid in $web $queue $scheduler; do
        kill -TERM "$pid" 2>/dev/null || :
    done
    for pid in $web $queue $scheduler; do
        wait "$pid" || :
    done
}
trap 'shutdown; exit 0' TERM INT QUIT

# The sync driver runs jobs inline. Keep one consumer for asynchronous queues.
if [ "${QUEUE_CONNECTION:-database}" != sync ]; then
    supervise php artisan queue:work --tries=2 --timeout=120 --sleep=3 \
        --memory=128 --max-jobs=50 --max-time=3600 &
    queue=$!
fi
supervise php artisan schedule:work &
scheduler=$!

# --admin-port is explicit (not auto-calculated). Octane's default admin port
# formula is `2019 + (app_port - 8000)`, which goes NEGATIVE when the app port
# is below 5981 (e.g. Coolify injecting PORT=80/3000). A negative value throws
# "Unable to determine admin port" and crashes the container on every start.
# Pinning admin port to 2019 (the FrankenPHP default) avoids that entirely.
workers="${OCTANE_WORKERS:-auto}"
case "$workers" in
    auto) ;;
    0*|*[!0-9]*) workers=auto ;;
esac
php artisan octane:start --server=frankenphp --host=0.0.0.0 --port="${PORT:-8000}" --admin-port=2019 --workers="$workers" &
web=$!
exit_code=0
wait "$web" || exit_code=$?
web=''
shutdown
exit "$exit_code"
