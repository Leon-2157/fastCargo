#!/usr/bin/env bash
# Example cron entry: 30 2 * * * cd /path/to/FastCargo && ./scripts/release/backup-db.sh
set -euo pipefail
umask 077

project_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd)"
backup_dir="${FASTCARGO_BACKUP_DIR:-$project_dir/storage/backups}"
container="${FASTCARGO_MYSQL_CONTAINER:-fastcargo_mysql_1}"
engine="${FASTCARGO_CONTAINER_ENGINE:-podman}"
mkdir -p -- "$backup_dir"
backup_dir="$(cd -- "$backup_dir" && pwd)"

stamp="$(date -u +%Y%m%dT%H%M%SZ)"
temporary="$(mktemp "$backup_dir/.FastCargo-$stamp-XXXXXX")"
trap 'rm -f -- "$temporary"' EXIT
filename="${temporary##*/}"
backup="$backup_dir/${filename#.}.sql.gz"

"$engine" exec "$container" sh -eu -c '
    export MYSQL_PWD="${MYSQL_PASSWORD:?}"
    exec mysqldump --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF         --host=127.0.0.1 --user="${MYSQL_USER:?}" --databases "${MYSQL_DATABASE:?}"
' | gzip -c > "$temporary"

gzip -t -- "$temporary"
gzip -dc -- "$temporary" | awk '/^-- Dump completed on / { complete = 1 } END { exit !complete }'
mv -- "$temporary" "$backup"
find "$backup_dir" -maxdepth 1 -type f -name 'FastCargo-*.sql.gz' -mtime +13 -delete
printf '%s\n' "$backup"
