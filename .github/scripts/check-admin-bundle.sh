#!/usr/bin/env bash
# Measures the JavaScript and CSS the new backend loads before the first page is shown (files referenced by
# web/admin/index.html: entry script, module preloads, stylesheets) and fails above the budget.
# Pages and module texts are loaded later (router, i18n/index.ts) and do not count.
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

# Budget in kB for the initial JavaScript (minified, not compressed); lower it when the bundle shrinks.
budget_js_kb="${ADMIN_BUNDLE_BUDGET_JS_KB:-750}"
dir=web/admin
test -s "$dir/index.html" || { echo "::error::$dir/index.html missing, build the new backend first"; exit 1; }

js=0; js_gzip=0; css=0; css_gzip=0
while read -r file; do
    path="$dir/${file#./}"
    test -f "$path" || { echo "::error::$path referenced by index.html is missing"; exit 1; }
    size=$(wc -c < "$path")
    gz=$(gzip -9 -c "$path" | wc -c)
    case "$path" in
        *.js) js=$((js + size)); js_gzip=$((js_gzip + gz)) ;;
        *.css) css=$((css + size)); css_gzip=$((css_gzip + gz)) ;;
    esac
    printf '%-60s %8d B (gzip %d B)\n' "$path" "$size" "$gz"
done < <(grep -oE '(src|href)="[^"]+\.(js|css)"' "$dir/index.html" | sed -E 's/^(src|href)="//; s/"$//' | sort -u)

summary="Initial JavaScript: $((js / 1024)) kB (gzip $((js_gzip / 1024)) kB), budget ${budget_js_kb} kB; CSS: $((css / 1024)) kB (gzip $((css_gzip / 1024)) kB)"
echo "$summary"
if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    echo "$summary" >> "$GITHUB_STEP_SUMMARY"
fi
if [ $((js / 1024)) -gt "$budget_js_kb" ]; then
    echo "::error::The initial JavaScript of the new backend is larger than ${budget_js_kb} kB; load pages or texts lazily (admin-app/src/router.ts, admin-app/src/i18n/index.ts)"
    exit 1
fi
