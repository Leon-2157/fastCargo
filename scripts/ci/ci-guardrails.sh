#!/usr/bin/env bash
set -euo pipefail

base="${1:-HEAD^}"
target="${2:-HEAD}"
git rev-parse --verify "$base^{commit}" > /dev/null
git rev-parse --verify "$target^{commit}" > /dev/null
violations=0
checked=0
largest=0
policy_dir="$(dirname "${BASH_SOURCE[0]}")/../../.github/ci"
declare -A line_limits=()
while IFS=$'\t' read -r path limit; do
    line_limits["$path"]="$limit"
done < "$policy_dir/line-limits.tsv"

while IFS= read -r -d '' file; do
    case "$file" in
        app/*|resources/*|config/*|routes/*|services/payG/internal/*|tests/*.php) ;;
        *) continue ;;
    esac
    lines="$(git show "$target:$file" | wc -l)"
    checked=$((checked + 1))
    if ((lines > largest)); then largest="$lines"; fi
    limit="${line_limits[$file]:-300}"
    if ((lines > limit)); then
        printf 'Line limit exceeded in %s (%s > %s)\n' "$file" "$lines" "$limit" >&2
        violations=1
    fi
done < <(git diff --name-only --diff-filter=AMR -z "$base" "$target")

vendor_lines="$(git grep -I -i -E -e '\bsgpay\b|sgpay_' "$target" -- services/payG/internal || {
    status=$?
    if ((status != 1)); then exit "$status"; fi
})"
new_vendor_lines="$(LC_ALL=C comm -13 \
    <(LC_ALL=C sort "$policy_dir/payg-legacy.txt") \
    <(printf '%s\n' "$vendor_lines" | sed -e '/^$/d' -e 's/^[^:]*://' | LC_ALL=C sort))"
if [[ -n "$new_vendor_lines" ]]; then
    printf 'New vendor-specific identifier in PayG internal code.\n' >&2
    violations=1
fi

printf 'Checked %s changed files, largest %s lines.\n' "$checked" "$largest"
exit "$violations"
