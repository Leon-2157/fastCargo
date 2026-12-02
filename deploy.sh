#!/usr/bin/env bash
set -euo pipefail
umask 077

cd "${FASTCARGO_DEPLOY_ROOT:-/opt/fastcargo}"
root="$PWD"
revision="${1:-}"
env_file="$root/.env"
backup_dir="$root/backups"

if [[ ! "$revision" =~ ^[0-9a-f]{40}$ ]] || [[ "$(git rev-parse --verify "$revision^{commit}")" != "$revision" ]]; then
    echo "Deploy requires the complete revision verified by CI." >&2
    exit 1
fi
if [[ ! -r "$env_file" || -n "$(git status --porcelain --untracked-files=no)" ]] || git cat-file -e "$revision:.env" 2>/dev/null; then
    echo "Deploy requires a clean tracked checkout and a private, untracked .env." >&2
    exit 1
fi

mkdir -p "$backup_dir"
exec 9>"$backup_dir/.deploy.lock"
flock -n 9
previous="$(git rev-parse HEAD)"
stage="$(mktemp -d "$backup_dir/.release-XXXXXX")"
stage_suffix="${stage##*-}"
stage_project="fastcargo-candidate-${stage_suffix,,}"
current_compose_file=""
for candidate in "$root/compose.yaml" "$root/compose.yml" "$root/docker-compose.yaml" "$root/docker-compose.yml" "$root/podman-compose.yml"; do
    if [[ -f "$candidate" ]]; then
        current_compose_file="$candidate"
        break
    fi
done
[[ -n "$current_compose_file" ]] || { echo "No compose file found in $root." >&2; exit 1; }
current_compose=(docker compose --env-file "$env_file" -f "$current_compose_file" --profile tunnel)
stage_compose=(docker compose --env-file "$env_file" -p "$stage_project" -f "$stage/compose.yaml")
mutating=false
cleanup() {
    result=$?
    if (( result != 0 )) && [[ "$mutating" == true ]]; then
        "${current_compose[@]}" stop -t 30 cloudflared nginx >/dev/null 2>&1 || true
        printf 'Release %s failed after draining traffic. Previous revision was %s. Use docs/operations/RELEASE.md before reopening ingress.\n' "$revision" "$previous" >&2
    fi
    if [[ -f "$stage/compose.yaml" ]]; then
        "${stage_compose[@]}" down --volumes --rmi local >/dev/null 2>&1 || true
    fi
    rm -rf -- "$stage"
}
trap cleanup EXIT

printf 'Staging tested revision %s from previous revision %s.\n' "$revision" "$previous"
git archive "$revision" | tar -x -C "$stage"
for file in docs/ARCHITECTURE.md docs/API.md docs/SHIPMENT-LIFECYCLE.md docs/VERIFICATION.md docs/operations/RELEASE.md docs/operations/CONFIGURATION.md postman/FastCargo.postman_collection.json; do
    [[ -s "$stage/$file" ]] || { printf 'Missing candidate artifact %s\n' "$file" >&2; exit 1; }
done

"${stage_compose[@]}" run --rm --no-deps --build --user "$(id -u):$(id -g)" \
    -e COMPOSER_HOME=/tmp/fastcargo-composer php \
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
(
    cd "$stage"
    npm ci
    npm run build
    node scripts/ci/verify-vite-build.mjs
)

compose=(docker compose --env-file "$env_file")
options=()
if [[ "${FASTCARGO_TUNNEL:-false}" == true ]]; then
    options+=(--tunnel)
    compose+=(--profile tunnel)
fi
service_names="$("${stage_compose[@]}" run -T --rm --no-deps --user "$(id -u):$(id -g)" \
    -v "$env_file:/tmp/fastcargo-release.env:ro" php \
    php /var/www/html/scripts/release/release-preflight.php production /tmp/fastcargo-release.env "${options[@]}" --services)"
mapfile -t selected_services <<< "$service_names"
services=()
for service in "${selected_services[@]}"; do
    if [[ "$service" != cloudflared ]]; then services+=("$service"); fi
done

mysql_container="$("${current_compose[@]}" ps -q mysql)"
[[ -n "$mysql_container" ]] || { echo "Start and verify the existing MySQL service before release." >&2; exit 1; }
recovery_dir="$(mktemp -d "$backup_dir/release-${revision:0:12}-XXXXXX")"
"${current_compose[@]}" images --format json > "$recovery_dir/images-before.json"
printf '%s\n' "$previous" > "$recovery_dir/previous-sha"
backup() {
    FASTCARGO_BACKUP_DIR="$recovery_dir" FASTCARGO_MYSQL_CONTAINER="$mysql_container" \
        FASTCARGO_CONTAINER_ENGINE=docker bash "$stage/scripts/release/backup-db.sh"
}
backup > "$recovery_dir/before-drain"
printf 'Validated online backup: %s\n' "$(cat "$recovery_dir/before-drain")"

current_services="$("${current_compose[@]}" config --services)"
drain=()
for service in cloudflared nginx worker worker_telemetry scheduler wag payg php; do
    if grep -qx "$service" <<< "$current_services"; then drain+=("$service"); fi
done
[[ "${#drain[@]}" -gt 0 ]]
mutating=true
"${current_compose[@]}" stop -t 120 "${drain[@]}"
backup > "$recovery_dir/before-migrate"
printf 'Validated quiescent backup: %s\n' "$(cat "$recovery_dir/before-migrate")"

git checkout --detach "$revision"
[[ "$(git rev-parse HEAD)" == "$revision" ]]
if [[ -d vendor ]]; then mv vendor "$recovery_dir/vendor"; fi
if [[ -d public/build ]]; then mv public/build "$recovery_dir/build"; fi
if [[ -f public/hot ]]; then mv public/hot "$recovery_dir/hot"; fi
mkdir -p public
mv "$stage/vendor" vendor
mv "$stage/public/build" public/build
# umask 077 keeps backups private, but the www-data containers must read the code.
chmod -R go+rX -- public/build vendor
git ls-files -z -- . ':(exclude)storage/**' | xargs -0 -r chmod go+r --
git ls-files -z | xargs -0 -r dirname -z | sort -zu | grep -zEv '^storage(/|$)' | xargs -0 -r chmod go+rx --

rm -f bootstrap/cache/{config.php,events.php,packages.php,services.php,routes-v*.php}
"${compose[@]}" up -d --no-deps --build php
"${compose[@]}" exec -T php php artisan optimize:clear
"${compose[@]}" exec -T php php artisan package:discover
"${compose[@]}" exec -T php php artisan migrate --force
"${compose[@]}" exec -T php php artisan db:seed --class=ProductionMasterSeeder --force
"${compose[@]}" exec -T php php artisan optimize
"${compose[@]}" exec -T --user www-data php sh -ec '
    dir=storage/app/private/epod_signatures
    mkdir -p "$dir"
    probe=$(mktemp -d "$dir/.deploy-check.XXXXXX")
    trap '\''rm -f "$probe/signature"; rmdir "$probe"'\'' EXIT
    printf "ok" > "$probe/signature"
    [ "$(cat "$probe/signature")" = ok ]
'

# Keep the public tunnel closed until application services and healthchecks pass.
"${compose[@]}" up -d --build --wait --wait-timeout 180 "${services[@]}"
if [[ "${FASTCARGO_TUNNEL:-false}" == true ]]; then
    "${compose[@]}" up -d --wait --wait-timeout 180 cloudflared
fi
printf 'Release %s is ready for owner smoke checks. Recovery files: %s\n' "$revision" "$recovery_dir"
