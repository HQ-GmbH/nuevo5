#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Deprecation report for the CI jobs on PHP 8.4 and 8.5 (probe jobs until Roadmap Phase B, B8).
# Report only: the script always exits with 0, so it never decides a job.
#
#   deprecation-report.sh lint <dir>...        compile-time deprecations (php -l) in the given directories,
#                                              e.g. vendor/ and recovery/common/vendor/
#   deprecation-report.sh log <file> [title]   runtime deprecations from a PHP error log
#                                              (log_errors=On, error_log=<file>)
#
# Groups the findings by engine/, recovery/, vendor/<package> and other, lists the most frequent
# files and messages and writes everything to the log and, if set, to $GITHUB_STEP_SUMMARY.
set -uo pipefail

mode="${1:-}"
shift || true
root="${GITHUB_WORKSPACE:-$(pwd)}"
work="$(mktemp -d)"
tab=$'\t'
trap 'rm -rf "$work"' EXIT

# Reduces a path to the group it belongs to: engine/Library/<library>, engine/<dir>, recovery/<dir>,
# vendor/<vendor>/<package>, generated cache files, other.
group_of() {
    awk -v root="${root%/}/" '{
        f = $0
        if (index(f, root) == 1) { f = substr(f, length(root) + 1) }
        n = split(f, p, "/")
        if (p[1] == "vendor" && n >= 3) { print "vendor/" p[2] "/" p[3] }
        else if (p[1] == "recovery" && p[2] == "common" && p[3] == "vendor" && n >= 5) { print "recovery/common/vendor/" p[4] "/" p[5] }
        else if (p[1] == "engine" && p[2] == "Library" && n >= 4) { print "engine/Library/" p[3] }
        else if ((p[1] == "engine" || p[1] == "recovery") && n >= 2) { print p[1] "/" p[2] }
        else if (p[1] == "var" && p[2] == "cache") { print "var/cache (erzeugte Dateien, z. B. Doctrine-Proxys)" }
        else if (p[1] == "tests" || p[1] == "_sql" || p[1] == "themes" || p[1] == "bin") { print p[1] }
        else { print "andere (" f ")" }
    }'
}

relative() {
    sed "s|${root%/}/||g"
}

# Prints a report from a file with one line per finding: "<file>\t<message>".
report() {
    local title="$1" findings="$2" unit="$3" total unique
    total="$(wc -l < "$findings" | tr -d ' ')"
    sort -u "$findings" > "$work/unique"
    unique="$(wc -l < "$work/unique" | tr -d ' ')"

    {
        echo "### ${title} (PHP $(php -r 'echo PHP_VERSION;'))"
        echo
        if [[ "$total" -eq 0 ]]; then
            echo "Keine Deprecations gefunden."
            echo
            return
        fi
        echo "${total} ${unit}, ${unique} eindeutige Fundstellen (Datei und Meldung)."
        echo
        echo "| Bereich | eindeutige Fundstellen |"
        echo "|---|---|"
        cut -f1 "$work/unique" | group_of | sort | uniq -c | sort -rn 2> /dev/null | head -40 \
            | awk '{ c = $1; $1 = ""; sub(/^ /, ""); printf "| `%s` | %d |\n", $0, c }'
        echo
        echo '<details><summary>Häufigste Dateien (eindeutige Fundstellen)</summary>'
        echo
        echo '```'
        cut -f1 "$work/unique" | relative | sort | uniq -c | sort -rn 2> /dev/null | head -50
        echo '```'
        echo '</details>'
        echo
        echo '<details><summary>Häufigste Meldungen (Anzahl gesamt)</summary>'
        echo
        echo '```'
        cut -f2 "$findings" | sed -E 's/[[:space:]]+/ /g' | cut -c1-220 | sort | uniq -c | sort -rn 2> /dev/null | head -50
        echo '```'
        echo '</details>'
        echo
    } > "$work/summary.md"
    cat "$work/summary.md"
    if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
        cat "$work/summary.md" >> "$GITHUB_STEP_SUMMARY"
    fi
}

# Lists every runtime deprecation in the project's own code (engine/, recovery/ without its vendor/, tests/,
# bin/) with file and line: Roadmap Phase B, B5 accepts no deprecations there (vendor/ is report only).
own_code() {
    local log="$1" count
    grep -E 'PHP Deprecated:' "$log" \
        | sed -E "s/^.*PHP Deprecated:[[:space:]]+(.*) in (.+) on line ([0-9]+)\$/\\2:\\3${tab}\\1/" \
        | grep "$tab" | relative \
        | grep -E '^(engine|recovery|tests|bin)/' | grep -vE '^recovery/common/vendor/' \
        | sort | uniq -c | sort -rn > "$work/own" || true
    count="$(wc -l < "$work/own" | tr -d ' ')"
    {
        if [[ "$count" -eq 0 ]]; then
            echo "Eigener Code (engine/, recovery/, tests/, bin/): keine Laufzeit-Deprecations."
            echo
        else
            echo "Eigener Code (engine/, recovery/, tests/, bin/): ${count} Fundstellen mit Laufzeit-Deprecations."
            echo
            echo '<details><summary>Fundstellen im eigenen Code (Anzahl, Datei:Zeile, Meldung)</summary>'
            echo
            echo '```'
            sed -E 's/[[:space:]]+/ /g' "$work/own" | cut -c1-260 | head -100
            echo '```'
            echo '</details>'
            echo
        fi
    } > "$work/own.md"
    cat "$work/own.md"
    if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
        cat "$work/own.md" >> "$GITHUB_STEP_SUMMARY"
    fi
}

case "$mode" in
    lint)
        [[ $# -gt 0 ]] || { echo "usage: $0 lint <dir>..." >&2; exit 0; }
        jobs="$(nproc 2> /dev/null || echo 2)"
        dirs=()
        for d in "$@"; do
            [[ -d "$d" ]] && dirs+=("$d")
        done
        if [[ ${#dirs[@]} -eq 0 ]]; then
            echo "Keine der Verzeichnisse vorhanden: $*"
            exit 0
        fi
        # PHP 8.3 and later check many files per call, each as a request of its own (one call per file: minutes)
        find "${dirs[@]}" -type f -name '*.php' -print0 \
            | xargs -0 -n 100 -P "$jobs" bash -c 'php -d error_reporting=-1 -d display_errors=stdout -d log_errors=0 -l "$@" > "$0/lint.$$" 2>&1' "$work" || true
        cat "$work"/lint.[0-9]* > "$work/lint.txt"
        files="$(find "${dirs[@]}" -type f -name '*.php' | wc -l | tr -d ' ')"
        errors="$(grep -c -E '^(PHP )?(Parse|Fatal) error' "$work/lint.txt" || true)"
        # "Deprecated: <message> in <file> on line <n>"
        grep -E '^(PHP )?Deprecated:' "$work/lint.txt" \
            | sed -E "s/^(PHP )?Deprecated:[[:space:]]+(.*) in (.+) on line [0-9]+\$/\\3${tab}\\2/" \
            | relative > "$work/findings" || true
        echo "Geprüft: ${files} Dateien in ${dirs[*]}; Parse-/Fatal-Fehler (Bericht, u. a. Testdaten der Pakete): ${errors}"
        if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
            echo "Lint über \`${dirs[*]}\`: ${files} Dateien, ${errors} Parse-/Fatal-Fehler (nur Bericht)." >> "$GITHUB_STEP_SUMMARY"
            echo >> "$GITHUB_STEP_SUMMARY"
        fi
        report "Kompilier-Deprecations in ${dirs[*]}" "$work/findings" "Deprecations"
        ;;
    log)
        file="${1:-}"
        title="${2:-Laufzeit-Deprecations}"
        if [[ -z "$file" || ! -s "$file" ]]; then
            echo "Kein PHP-Fehlerlog vorhanden oder leer: ${file:-(nicht angegeben)}"
            if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
                printf '### %s\n\nKein PHP-Fehlerlog vorhanden oder leer.\n\n' "$title" >> "$GITHUB_STEP_SUMMARY"
            fi
            exit 0
        fi
        # "[date] PHP Deprecated:  <message> in <file> on line <n>"
        grep -E 'PHP Deprecated:' "$file" \
            | sed -E "s/^.*PHP Deprecated:[[:space:]]+(.*) in (.+) on line [0-9]+\$/\\2${tab}\\1/" \
            | grep "$tab" | relative > "$work/findings" || true
        report "$title" "$work/findings" "Meldungen im Log"
        own_code "$file"
        ;;
    *)
        echo "usage: $0 lint <dir>... | log <file> [title]" >&2
        ;;
esac
exit 0
