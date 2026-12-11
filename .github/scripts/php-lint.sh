#!/usr/bin/env bash
# Lints every tracked PHP file outside vendor/ with the current PHP binary.
# Parse/fatal errors fail the run; deprecations are counted and reported only.
# Files listed in .github/lint-known-failures.txt are skipped (documented, tracked issues).
set -euo pipefail

known_file=".github/lint-known-failures.txt"
report="$(mktemp)"

known=()
while IFS= read -r line; do
    known+=("$line")
done < <(grep -v -E '^[[:space:]]*(#|$)' "$known_file" 2>/dev/null || true)

is_known() {
    local f="$1" k
    for k in "${known[@]}"; do
        [[ "$f" == "$k" ]] && return 0
    done
    return 1
}

errors=0
deprecations=0
files=0

while IFS= read -r -d '' file; do
    if is_known "$file"; then
        echo "::notice file=${file}::Skipped (listed in ${known_file})"
        continue
    fi
    files=$((files + 1))
    out="$(php -d error_reporting=-1 -d display_errors=stdout -d log_errors=0 -l "$file" 2>&1 || true)"
    if grep -q -E 'Parse error|Fatal error|Errors parsing' <<<"$out"; then
        errors=$((errors + 1))
        echo "::error file=${file}::$(grep -m1 -E 'Parse error|Fatal error' <<<"$out")"
    fi
    if grep -q 'Deprecated:' <<<"$out"; then
        n="$(grep -c 'Deprecated:' <<<"$out")"
        deprecations=$((deprecations + n))
        grep 'Deprecated:' <<<"$out" | sed "s|^|${file}: |" >>"$report"
    fi
done < <(git ls-files -z -- '*.php' ':!vendor')

echo "PHP $(php -r 'echo PHP_VERSION;'): ${files} files, ${errors} errors, ${deprecations} compile-time deprecations"

if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    {
        echo "### PHP $(php -r 'echo PHP_VERSION;')"
        echo "${files} Dateien, ${errors} Fehler, ${deprecations} Deprecations (Kompilierzeit)"
        if [[ -s "$report" ]]; then
            echo '<details><summary>Deprecations</summary>'
            echo
            echo '```'
            cat "$report"
            echo '```'
            echo '</details>'
        fi
    } >>"$GITHUB_STEP_SUMMARY"
fi

[[ "$errors" -eq 0 ]]
