#!/usr/bin/env bash
# Lints every tracked PHP file outside vendor/ with the current PHP binary.
# Parse/fatal errors always fail the run. Compile-time deprecations fail the run on the PHP versions
# listed in strict_versions; on all other versions (e.g. the experimental next version) they are
# counted and reported only.
# Files listed in .github/lint-known-failures.txt are skipped (documented, tracked issues).
set -euo pipefail

# PHP versions (major.minor) on which compile-time deprecations are errors.
strict_versions=(8.3 8.4 8.5)

known_file=".github/lint-known-failures.txt"
work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
report="$work/deprecations"
: >"$report"

known=()
while IFS= read -r line; do
    known+=("$line")
done < <(grep -v -E '^[[:space:]]*(#|$)' "$known_file" 2>/dev/null || true)

is_known() {
    local f="$1" k
    # ${array[@]+...}: an empty list also works under "set -u" with bash < 4.4
    for k in ${known[@]+"${known[@]}"}; do
        [[ "$f" == "$k" ]] && return 0
    done
    return 1
}

while IFS= read -r -d '' file; do
    if is_known "$file"; then
        echo "::notice file=${file}::Skipped (listed in ${known_file})"
        continue
    fi
    printf '%s\0' "$file" >>"$work/files"
done < <(git ls-files -z -- '*.php' ':!vendor')
files="$(tr -cd '\0' <"$work/files" | wc -c | tr -d ' ')"

# PHP 8.3 and later check many files per call, each as a request of its own; one call per file takes about 50 times
# as long. Every process writes to its own file, so messages of different files are not mixed.
# shellcheck disable=SC2016 # expanded by the inner shell
xargs -0 -n 100 -P "$(nproc 2>/dev/null || echo 4)" bash -c \
    'php -d error_reporting=-1 -d display_errors=stdout -d log_errors=0 -l "$@" >"$0/out.$$" 2>&1 || true' "$work" <"$work/files"
cat "$work"/out.* >"$work/lint"

errors=0
while IFS= read -r line; do
    errors=$((errors + 1))
    file="$(sed -E 's/^.* in (.+) on line [0-9]+$/\1/' <<<"$line")"
    echo "::error file=${file}::${line}"
done < <(grep -E '^(PHP )?(Parse|Fatal) error' "$work/lint" || true)
# "Deprecated: <message> in <file> on line <n>"
sed -n -E 's/^((PHP )?Deprecated: .* in (.+) on line [0-9]+)$/\3: \1/p' "$work/lint" >"$report"
deprecations="$(wc -l <"$report" | tr -d ' ')"

# Every file needs a result of its own; otherwise a PHP process ended early.
failed="$(grep -c '^Errors parsing ' "$work/lint" || true)"
checked=$(($(grep -c '^No syntax errors detected in ' "$work/lint" || true) + failed))
if [[ "$checked" -ne "$files" ]]; then
    errors=$((errors + 1))
    echo "::error::Only ${checked} of ${files} files have a result"
elif [[ "$errors" -lt "$failed" ]]; then
    errors="$failed"
    grep '^Errors parsing ' "$work/lint" | sed 's/^/::error::/'
fi

php_minor="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
strict=0
for v in "${strict_versions[@]}"; do
    [[ "$php_minor" == "$v" ]] && strict=1
done

if [[ -s "$report" ]]; then
    level=warning
    [[ "$strict" -eq 1 ]] && level=error
    while IFS= read -r line; do
        echo "::${level} file=${line%%: *}::${line#*: }"
    done <"$report"
fi

mode="Bericht"
[[ "$strict" -eq 1 ]] && mode="Fehler"
echo "PHP $(php -r 'echo PHP_VERSION;'): ${files} files, ${errors} errors, ${deprecations} compile-time deprecations (deprecations: $([[ "$strict" -eq 1 ]] && echo error || echo report only))"

if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    {
        echo "### PHP $(php -r 'echo PHP_VERSION;')"
        echo "${files} Dateien, ${errors} Fehler, ${deprecations} Deprecations (Kompilierzeit; Deprecations: ${mode})"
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

[[ "$errors" -eq 0 ]] || exit 1
if [[ "$strict" -eq 1 && "$deprecations" -gt 0 ]]; then
    echo "::error::${deprecations} compile-time deprecation(s) on PHP ${php_minor} (strict: ${strict_versions[*]})"
    exit 1
fi
