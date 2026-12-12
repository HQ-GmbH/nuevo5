#!/usr/bin/env bash
# Checks that the cleanup list for updates (.github/deleted_files.php, update-assets/cleanup.txt)
# contains every file deleted since the upstream import, so updates remove them from installations.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

list="$(mktemp)"
trap 'rm -f "$list"' EXIT
php .github/deleted_files.php --input="$PWD" > "$list"

base="${CLEANUP_CHECK_BASE:-$(git rev-list --max-parents=0 HEAD | tail -n 1)}"
# Same prefixes as the whitelist in .github/deleted_files.php (paths that are never deleted)
skip='^(update|config_|_sql/migrations|\.htaccess|engine/Shopware/Plugins/(Community|Local))'

missing=0
while IFS= read -r path; do
    [ -z "$path" ] && continue
    [ -e "$path" ] && continue
    if [[ "$path" =~ $skip ]]; then
        continue
    fi
    covered=0
    candidate="$path"
    while [ "$candidate" != "." ] && [ -n "$candidate" ]; do
        if grep -qxF -- "$candidate" "$list"; then
            covered=1
            break
        fi
        candidate="$(dirname "$candidate")"
    done
    if [ "$covered" -eq 0 ]; then
        echo "Missing in cleanup list: $path"
        missing=1
    fi
done < <(git log --diff-filter=D --name-only --format= "$base"..HEAD | LC_ALL=C sort -u)

if [ "$missing" -ne 0 ]; then
    exit 1
fi
echo "Cleanup list for updates covers all files deleted since $base ($(wc -l < "$list") entries)."
