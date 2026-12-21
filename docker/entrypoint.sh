#!/usr/bin/env bash
# The Community image's entrypoint. One image runs every TekStacks service; the first argument names which:
#
#   prepare    makes the data root's folders, owned by PUID and PGID, and writes whatever .env still lacks: the keys,
#              and the bundled MariaDB's and Redis's settings and passwords when COMPOSE_PROFILES runs them; then exits
#   prepare-reverb  turns broadcasting on, through the reverb service, wherever .env leaves it unset; then exits
#   app        FrankenPHP serving TekStacks. It first sets up the database first boot configured. On an install not
#              sealed yet it then prints the install URL and token; on a sealed one it backs up and migrates when the
#              image is newer, and refuses an older image
#   queue      Horizon, or queue:work when the queue is not on Redis, once the install is sealed
#   scheduler  schedule:work, once the install is sealed
#   reverb     the websocket server, once the install is sealed
#
# Anything else runs as a command, as PUID and PGID. Compose starts prepare as root, to own the data root's folders, and
# every other container as PUID and PGID. Started as root another way (docker run), a service drops to them before it
# runs.
set -euo pipefail

PUID="${PUID:-1000}"
PGID="${PGID:-1000}"
role="${1:-app}"

root() { [ "$(id -u)" = 0 ]; }

drop=()
if root; then
    drop=(setpriv --reuid="$PUID" --regid="$PGID" --clear-groups --)
fi
as_owner() { "${drop[@]}" "$@"; }
exec_as_owner() { exec "${drop[@]}" "$@"; }

# Makes each folder and gives it to PUID and PGID where anything in it is owned otherwise. A share that refuses
# (an NFS or SMB mount squashing root) gets a warning, not a stop: it may already map every file to the right owner.
# Not root, it only makes them: prepare has given them their owner.
own() {
    local path
    for path in "$@"; do
        mkdir -p "$path"
        if root && [ -n "$(find "$path" \( ! -user "$PUID" -o ! -group "$PGID" \) -print -quit)" ]; then
            chown -R "$PUID:$PGID" "$path" || echo "Could not give $path to $PUID:$PGID; check the owner of that folder." >&2
        fi
    done
}

# The folders Laravel writes inside storage, which starts empty on a new data root.
storage_layout() {
    own /app/storage /app/bootstrap/cache
    as_owner mkdir -p /app/storage/app/public /app/storage/app/private /app/storage/framework/cache/data \
        /app/storage/framework/sessions /app/storage/framework/views /app/storage/logs
}

# Waits for the browser installer to finish: until then there is no database or Redis for these services to use. The
# seal must be read from the database, since a configured database that is not up or not set up yet reads as sealed.
wait_for_install() {
    if ! as_owner php artisan tekstacks:sealed --strict; then
        echo "Waiting for the installer to finish before starting the $role."
        until as_owner php artisan tekstacks:sealed --strict; do sleep 10; done
    fi
}

restart_file="${TEKSTACKS_WEB_RESTART:-/tmp/tekstacks/restart-web}"
caddy_dir=$(dirname "$restart_file")
caddyfile="$caddy_dir/Caddyfile"

write_caddyfile() { as_owner php artisan tekstacks:caddyfile "$caddyfile" --data=/data; }

# Caddy finishes the requests it has before it stops, so the page that asked for the restart reaches the browser
# before the old port closes.
serve() {
    local pid served
    trap 'kill -TERM "$pid" 2>/dev/null || true; wait "$pid"; exit' TERM INT
    while :; do
        as_owner frankenphp run --config "$caddyfile" &
        pid=$!
        until [ -e "$restart_file" ]; do
            if ! kill -0 "$pid" 2>/dev/null; then
                wait "$pid"
                exit
            fi
            sleep 1
        done
        sleep 2
        rm -f "$restart_file"
        served=$(write_caddyfile)
        echo "Restarting the web server${served:+ on $served}."
        kill -TERM "$pid" 2>/dev/null || true
        wait "$pid" || true
    done
}

cd /app

case "$role" in
    prepare)
        chown "$PUID:$PGID" /data || echo "Could not give the data root to $PUID:$PGID; check its owner." >&2
        # MariaDB's folder and the backups folder are mounted on their own, so TEKSTACKS_DB and TEKSTACKS_BACKUPS can
        # put them outside the data root without leaving an empty folder in it.
        own /data/config /data/storage /data/caddy /data/redis /prepare/mysql /prepare/backups
        chmod 700 /data/config
        storage_layout
        bundled=()
        case ",${COMPOSE_PROFILES:-}," in *,mariadb,*) bundled+=(--mariadb=/data/config/mariadb/password) ;; esac
        case ",${COMPOSE_PROFILES:-}," in *,redis,*) bundled+=(--redis=/data/config/redis/redis.conf) ;; esac
        as_owner php artisan tekstacks:first-boot "${bundled[@]}"
        ;;
    prepare-reverb)
        as_owner php artisan tekstacks:first-boot --reverb
        ;;
    app)
        storage_layout
        own /data/caddy
        as_owner php artisan tekstacks:connect-database \
            || echo "The database could not be set up: fix what is named above, or connect one in the installer." >&2
        own "$caddy_dir"
        rm -f "$restart_file"
        served=$(write_caddyfile)
        if ! as_owner php artisan tekstacks:sealed; then
            as_owner php artisan tekstacks:install --no-interaction --url="$served" \
                || echo "The installer could not start: fix what is named above, then restart the app container." >&2
        else
            as_owner php artisan tekstacks:boot
        fi
        serve
        ;;
    queue)
        storage_layout
        wait_for_install
        connection=$(as_owner php -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo config("queue.default");')
        if [ "$connection" = redis ]; then
            exec_as_owner php artisan horizon
        fi
        exec_as_owner php artisan queue:work --tries=3
        ;;
    scheduler)
        storage_layout
        wait_for_install
        exec_as_owner php artisan schedule:work
        ;;
    reverb)
        storage_layout
        wait_for_install
        exec_as_owner php artisan reverb:start --host=0.0.0.0 --port=8080
        ;;
    *)
        exec_as_owner "$@"
        ;;
esac
