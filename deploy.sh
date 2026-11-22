#!/usr/bin/env bash
set -euo pipefail

cd /opt/fastcargo

ENV_FILE="/opt/fastcargo/.env"
ENV_EXAMPLE="/opt/fastcargo/.env.example"
BACKUP_DIR="/opt/fastcargo/backups"

echo "==> [1/6] Running .env preflight checks..."
if [ ! -f "$ENV_FILE" ]; then
    echo "ERROR: Production environment file $ENV_FILE does not exist!" >&2
    exit 1
fi

# Validate all keys from .env.example are defined in .env
missing_keys=()
while IFS='=' read -r key _; do
    # Skip empty lines and comments
    [[ -z "$key" || "$key" =~ ^[[:space:]]*# ]] && continue
    # Trim whitespace
    key="$(echo "$key" | tr -d '[:space:]')"
    [[ -z "$key" ]] && continue
    if ! grep -q "^${key}=" "$ENV_FILE"; then
        missing_keys+=("$key")
    fi
done < "$ENV_EXAMPLE"

if [ ${#missing_keys[@]} -gt 0 ]; then
    echo "ERROR: The following keys from .env.example are missing in $ENV_FILE:" >&2
    printf '  - %s\n' "${missing_keys[@]}" >&2
    exit 1
fi

# Verify critical production security flags
get_env_val() {
    local k="$1"
    grep "^${k}=" "$ENV_FILE" | cut -d '=' -f2- | tr -d '"' | tr -d "'" | tr -d '[:space:]'
}

val_env="$(get_env_val "APP_ENV")"
val_debug="$(get_env_val "APP_DEBUG")"
val_secure="$(get_env_val "SESSION_SECURE_COOKIE")"
val_domain="$(get_env_val "SESSION_DOMAIN")"
val_on_pwd="$(get_env_val "ON_SEEDER_DEFAULT_PASSWORD")"

if [ "$val_env" != "production" ]; then
    echo "ERROR: APP_ENV must be 'production' in production .env (found '$val_env')" >&2
    exit 1
fi

if [ "$val_debug" != "false" ]; then
    echo "ERROR: APP_DEBUG must be 'false' in production .env (found '$val_debug')" >&2
    exit 1
fi

if [ "$val_secure" != "true" ]; then
    echo "ERROR: SESSION_SECURE_COOKIE must be 'true' in production .env (found '$val_secure')" >&2
    exit 1
fi

if [ "$val_domain" != "null" ]; then
    echo "ERROR: SESSION_DOMAIN must be 'null' in production .env (found '$val_domain')" >&2
    exit 1
fi

if [ "$val_on_pwd" = "password" ]; then
    echo "ERROR: ON_SEEDER_DEFAULT_PASSWORD cannot be 'password' in production!" >&2
    exit 1
fi

echo "==> [2/6] Syncing latest code from origin/main..."
git fetch origin main
git reset --hard origin/main

echo "==> Building frontend assets with Vite..."
npm install --no-save && npm run build

echo "==> [3/6] Rebuilding and starting Docker Compose stack (with Cloudflare Tunnel)..."
docker compose -f compose.yaml --profile tunnel up -d --build --remove-orphans

echo "==> [4/6] Creating pre-deploy database backup..."
mkdir -p "$BACKUP_DIR"
TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_FILE="${BACKUP_DIR}/pre-deploy-${TIMESTAMP}.sql.gz"

# Fetch MySQL credentials from .env
DB_PASS="$(get_env_val "DB_PASSWORD")"
DB_NAME="$(get_env_val "DB_DATABASE")"
DB_NAME="${DB_NAME:-FastCargo}"

docker compose -f compose.yaml exec -T mysql mysqldump -u root -p"${DB_PASS}" "${DB_NAME}" | gzip > "$BACKUP_FILE"

if [ ! -s "$BACKUP_FILE" ]; then
    echo "ERROR: Pre-deploy database dump failed or created an empty file: $BACKUP_FILE" >&2
    rm -f "$BACKUP_FILE"
    exit 1
fi

echo "Backup created successfully: $BACKUP_FILE"

# Prune older backups keeping the 10 most recent
ls -1t "${BACKUP_DIR}"/pre-deploy-*.sql.gz 2>/dev/null | tail -n +11 | xargs -r rm -f

echo "==> [5/6] Running database migrations & production seeders..."
docker compose -f compose.yaml exec -T php composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
docker compose -f compose.yaml exec -T php php artisan migrate --force
docker compose -f compose.yaml exec -T php php artisan db:seed --class=ProductionMasterSeeder --force

echo "==> [6/6] Refreshing Laravel caches & restarting queue workers..."
docker compose -f compose.yaml exec -T php php artisan optimize:clear
docker compose -f compose.yaml exec -T php php artisan optimize
docker compose -f compose.yaml exec -T php php artisan queue:restart

echo "==> Deploy completed successfully!"
