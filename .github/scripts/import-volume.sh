#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Volume test of the article import (docs/handbuch/STICHPUNKTE.md, "Import und Export von Artikeln"): creates a CSV file
# with ROWS new articles, runs the test run, the import and then an import that changes all of them, through the
# console command nuevo5:article:import of an installed shop. Measures time and database queries per row (MySQL
# status "Questions", the whole server); writes a table to stdout and to the summary of a GitHub Actions run.
#
# Usage: .github/scripts/import-volume.sh ROWS
#   MYSQL      client command with access to the server status (default: mysql -h 127.0.0.1 -uroot -proot)
#   CONSOLE    console of the shop (default: php bin/console)
#   WORK_DIR   directory of the generated files (default: a temporary directory)
set -euo pipefail

rows="${1:-10000}"
if ! [[ "$rows" =~ ^[0-9]+$ ]] || ((rows < 1 || rows > 50000)); then
    echo "ROWS must be between 1 and 50000 (largest import of the basic settings)." >&2
    exit 2
fi
read -r -a mysql <<<"${MYSQL:-mysql -h 127.0.0.1 -uroot -proot}"
read -r -a console <<<"${CONSOLE:-php bin/console}"
work="${WORK_DIR:-$(mktemp -d)}"
marker="vol$(date +%s)"

questions() {
    "${mysql[@]}" -N -s -e "SHOW GLOBAL STATUS LIKE 'Questions'" 2>/dev/null | awk '{print $2}'
}

# Columns named like the fields: the assignment is found by name
write_file() {
    local file="$1" stock="$2"
    {
        printf 'number;name;price.EK;tax;supplier;inStock\r\n'
        for ((i = 1; i <= rows; i++)); do
            printf '%s-%d;Artikel %d %s;%d,%02d;%s;%s Hersteller %d;%d\r\n' \
                "$marker" "$i" "$i" "$marker" $((i % 90 + 9)) $((i % 100)) "$([ $((i % 2)) -eq 0 ] && echo 19 || echo 7)" "$marker" $((i % 5)) "$stock"
        done
    } >"$file"
}

results=()
measure() {
    local label="$1"
    shift
    local before after start end
    before="$(questions)"
    start="$(date +%s.%N)"
    "${console[@]}" "$@" --show 5 >"$work/out.txt" 2>&1 || { cat "$work/out.txt"; echo "$label failed." >&2; exit 1; }
    end="$(date +%s.%N)"
    after="$(questions)"
    grep -E '^(Test run|Import) of run' "$work/out.txt" || true
    results+=("$(awk -v l="$label" -v s="$start" -v e="$end" -v b="$before" -v a="$after" -v r="$rows" \
        'BEGIN { t = e - s; printf "| %s | %d | %.1f s | %.2f ms | %.1f |", l, r, t, t * 1000 / r, (a - b) / r }')")
}

write_file "$work/create.csv" 5
measure 'Testlauf, neue Artikel' nuevo5:article:import "$work/create.csv" --dry-run
measure 'Testlauf und Import, neue Artikel' nuevo5:article:import "$work/create.csv" --no-update
write_file "$work/update.csv" 7
measure 'Testlauf und Import, Bestand ändern' nuevo5:article:import "$work/update.csv" --no-create

{
    echo "### Artikelimport: Mengentest ($rows Zeilen)"
    echo
    echo '| Lauf | Zeilen | Dauer | je Zeile | Abfragen je Zeile |'
    echo '|---|---:|---:|---:|---:|'
    printf '%s\n' "${results[@]}"
    echo
    echo "Abfragen: Zähler „Questions“ des Datenbankservers (alle Verbindungen), Artikel mit dem Präfix \`$marker\`."
} | tee -a "${GITHUB_STEP_SUMMARY:-/dev/null}"
