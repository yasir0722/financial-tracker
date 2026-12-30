#!/usr/bin/env bash
# Back up the fintrack database. Read-only: it never changes any data.
#
#   ./backup-db.sh              save to ~/fintrack-backups
#   ./backup-db.sh /some/dir    save somewhere else (keep it outside this repo)
#
# If the Docker database container exists here, that is what gets backed up.
# Otherwise (e.g. on a server) it uses the DB_* settings in .env and mysqldump.
set -euo pipefail
umask 077

cd "$(dirname "${BASH_SOURCE[0]}")"

CONTAINER="${DB_CONTAINER:-financial-tracker-db}"
OUT_DIR="${1:-$HOME/fintrack-backups}"
FILE="$OUT_DIR/fintrack-$(date +%Y-%m-%d_%H%M%S).sql.gz"
PARTIAL="$FILE.partial"
CONFIG=""
STARTED=0

fail() { echo "BACKUP FAILED: $*" >&2; exit 1; }

cleanup() {
    rm -f "$PARTIAL"
    if [ -n "$CONFIG" ]; then rm -f "$CONFIG"; fi
    if [ "$STARTED" = 1 ]; then
        echo "Stopping $CONTAINER again (it was stopped before)..."
        docker stop "$CONTAINER" >/dev/null || true
    fi
}
trap cleanup EXIT

# Read one value from .env, without surrounding quotes.
env_value() {
    sed -n "s/^$1=//p" .env | tail -n 1 | tr -d '\r' | sed -E "s/^\"(.*)\"\$/\\1/; s/^'(.*)'\$/\\1/"
}

mkdir -p "$OUT_DIR"

if command -v docker >/dev/null 2>&1 && docker inspect "$CONTAINER" >/dev/null 2>&1; then
    echo "Source: Docker container $CONTAINER"
    if [ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER")" != "true" ]; then
        echo "Starting $CONTAINER..."
        docker start "$CONTAINER" >/dev/null
        STARTED=1
    fi

    ready=0
    for _ in $(seq 1 60); do
        if docker exec "$CONTAINER" sh -c \
            'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -h127.0.0.1 -uroot -e "SELECT 1" "$MYSQL_DATABASE"' >/dev/null 2>&1; then
            ready=1
            break
        fi
        sleep 1
    done
    [ "$ready" = 1 ] || fail "could not log in to the database after 60 seconds"

    docker exec "$CONTAINER" sh -c \
        'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -h127.0.0.1 -uroot --single-transaction --quick --no-tablespaces "$MYSQL_DATABASE"' \
        | gzip > "$PARTIAL" || fail "mysqldump stopped with an error"
else
    [ -f .env ] || fail "no container $CONTAINER and no .env file"
    command -v mysqldump >/dev/null 2>&1 || fail "no container $CONTAINER, and mysqldump is not installed"

    DB_NAME="$(env_value DB_DATABASE)"
    DB_SERVER="$(env_value DB_HOST)"
    DB_PORT_VALUE="$(env_value DB_PORT)"
    [ -n "$DB_NAME" ] || fail "DB_DATABASE is empty in .env"
    echo "Source: $DB_NAME on ${DB_SERVER:-127.0.0.1} (from .env)"

    # A private file keeps the password out of the process list.
    CONFIG="$(mktemp)"
    PASSWORD="$(env_value DB_PASSWORD | sed 's/\\/\\\\/g; s/"/\\"/g')"
    printf '[client]\nhost="%s"\nport=%s\nuser="%s"\npassword="%s"\n' \
        "${DB_SERVER:-127.0.0.1}" "${DB_PORT_VALUE:-3306}" "$(env_value DB_USERNAME)" "$PASSWORD" > "$CONFIG"

    mysqldump --defaults-extra-file="$CONFIG" --single-transaction --quick --no-tablespaces "$DB_NAME" \
        | gzip > "$PARTIAL" || fail "mysqldump stopped with an error"
fi

# Only keep the file if it is complete and holds the transactions table.
gzip -t "$PARTIAL" || fail "the backup file is damaged"
gzip -dc "$PARTIAL" | tail -n 5 | grep '^-- Dump completed' >/dev/null || fail "the backup is incomplete"
TABLES="$(gzip -dc "$PARTIAL" | grep -c '^CREATE TABLE' || true)"
gzip -dc "$PARTIAL" | grep '^CREATE TABLE `transactions`' >/dev/null || fail "no transactions table found, wrong database?"

mv "$PARTIAL" "$FILE"
echo "Backup OK: $FILE"
echo "$TABLES tables, $(du -h "$FILE" | cut -f1 | tr -d ' ')"
