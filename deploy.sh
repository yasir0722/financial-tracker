#!/usr/bin/env bash
# Deploy the code already in this folder:
#   1. back up the database (stops here if the backup fails)
#   2. run new migrations, after showing them and asking
#   3. clear old caches
#   4. ask for your KWSP balance and save it
#
#   ./deploy.sh
#
# Get the new code first (git pull). Amounts are typed in, never stored in this file.
# Uses the Docker containers if they exist here, otherwise PHP on this machine.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")"

PREFIX="${FINTRACK_PREFIX:-financial-tracker}"
export DB_CONTAINER="$PREFIX-db"
STEP="starting"
trap 'code=$?; if [ "$code" -ne 0 ]; then echo "DEPLOY STOPPED while: $STEP" >&2; fi' EXIT

ask() {
    local answer=""
    read -r -p "$1 [y/N] " answer || true
    case "$answer" in [yY]|[yY][eE][sS]) return 0 ;; *) return 1 ;; esac
}

DOCKER=0
if command -v docker >/dev/null 2>&1 && docker inspect "$PREFIX-app" >/dev/null 2>&1; then
    DOCKER=1
fi

artisan() {
    if [ "$DOCKER" = 1 ]; then
        docker exec "$PREFIX-app" php artisan "$@"
    else
        php artisan "$@" </dev/null
    fi
}

artisan_interactive() {
    if [ "$DOCKER" = 1 ]; then
        local flags="-i"
        if [ -t 0 ] && [ -t 1 ]; then flags="-it"; fi
        docker exec "$flags" "$PREFIX-app" php artisan "$@"
    else
        php artisan "$@"
    fi
}

echo "== 1/4 Backup"
STEP="backing up (nothing was changed)"
./backup-db.sh

echo "== 2/4 Migrate"
STEP="preparing migrations (nothing was changed)"
if [ "$DOCKER" = 1 ]; then
    docker start "$PREFIX-db" "$PREFIX-app" >/dev/null
    ready=0
    for _ in $(seq 1 60); do
        if docker exec "$PREFIX-db" sh -c \
            'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot -e "SELECT 1"' >/dev/null 2>&1; then
            ready=1
            break
        fi
        sleep 1
    done
    [ "$ready" = 1 ] || { echo "The database did not start." >&2; exit 1; }
fi

STATUS="$(artisan migrate:status --no-ansi)"
if PENDING="$(printf '%s\n' "$STATUS" | grep -E 'Pending *$')"; then
    echo "New migrations:"
    echo "$PENDING"
    ask "Run them?" || { echo "Cancelled."; exit 1; }
    STEP="migrating (restore from the backup above if data looks wrong)"
    artisan migrate --force
else
    echo "No new migrations."
fi

echo "== 3/4 Clear caches"
STEP="clearing caches (migrations are done)"
artisan config:clear
artisan route:clear
artisan view:clear

if [ "$DOCKER" = 1 ]; then
    STEP="starting the website (migrations are done)"
    docker start "$PREFIX-redis" "$PREFIX-webserver" >/dev/null
fi

echo "== 4/4 KWSP balance"
STEP="adding the KWSP balance (migrations are done, run ./deploy.sh again to retry)"
if ask "Add a KWSP balance now?"; then
    artisan_interactive kwsp:add
else
    echo "Skipped. You can add it later under Investments > Update KWSP."
fi

echo "Deploy finished."
