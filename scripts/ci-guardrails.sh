#!/usr/bin/env bash
set -euo pipefail

base="${1:-HEAD^}"
target="${2:-HEAD}"
git rev-parse --verify "$base^{commit}" > /dev/null
git rev-parse --verify "$target^{commit}" > /dev/null
violations=0
checked=0
largest=0

while IFS= read -r -d '' file; do
    case "$file" in
        app/*|resources/*|config/*|routes/*|services/payG/internal/*|tests/*.php) ;;
        *) continue ;;
    esac
    if [[ "$file" == tests/* ]] && git cat-file -e "$base:$file" 2>/dev/null; then
        original_lines="$(git show "$base:$file" | wc -l)"
        if ((original_lines > 300)); then continue; fi
    fi
    lines="$(git show "$target:$file" | wc -l)"
    checked=$((checked + 1))
    if ((lines > largest)); then largest="$lines"; fi
    if ((lines > 300)); then
        printf 'Line limit exceeded in %s (%s > 300)\n' "$file" "$lines" >&2
        violations=1
    fi
done < <(git diff --name-only --diff-filter=AMR -z "$base" "$target")

patch="$(git diff --no-color --unified=0 "$base" "$target" -- services/payG/internal)"
if grep -Ei '^\+[^+]+' <<< "$patch" | grep -Ei '\bsgpay\b|sgpay_' > /dev/null; then
    printf 'New vendor-specific identifier in PayG internal code.\n' >&2
    violations=1
fi

printf 'Checked %s changed files, largest %s lines.\n' "$checked" "$largest"
exit "$violations"
