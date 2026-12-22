#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Smoke test of the new backend (docs/backend/README.md, "So testet ein Modul"): starts the PHP built-in web server
# on a freshly installed shop with demo data ("make init") and runs tests/accessibility/backend-axe.mjs, which opens
# every page of every module in a headless Chrome and checks it with axe-core (WCAG 2.1 A/AA).
# Report: $A11Y_REPORT_DIR/report.md and report.json, also in $GITHUB_STEP_SUMMARY.
#
# Expects SW_HOST and SW_BASE_PATH of the CI job, "npm ci" in tests/accessibility and the built backend (npm ci in
# admin-app, vite build; web/admin/index.html). Uses only the demo data, sends nothing outside the runner.
set -euo pipefail

if [[ ! -s web/admin/index.html ]]; then
    echo "::error::web/admin/index.html fehlt, zuerst das neue Backend bauen (make admin-build)"
    exit 1
fi

work="$(mktemp -d)"
export A11Y_BASE_URL="http://${SW_HOST}${SW_BASE_PATH}"
export A11Y_REPORT_DIR="${A11Y_REPORT_DIR:-$PWD/var/accessibility-report-backend}"
# Administrator created by "make init" (test values)
export A11Y_ADMIN_USER='demo'
export A11Y_ADMIN_PASSWORD='demo'

echo "=== Webserver starten"
# Several workers: the browser loads assets and API requests in parallel
# shellcheck source=.github/scripts/php-server-diagnosis.sh
source .github/scripts/php-server-diagnosis.sh
workers=4
export A11Y_REQUEST_LOG="$work/requests.log"
# opcache.jit=off: setup-php switches the function JIT (1235) on, which is off by default in PHP. It crashes when the
# proxy classes in var/cache are rebuilt while the compiled code stays in shared memory (as in reference-smoke.sh;
# SIGSEGV in LazyGhostTrait::createLazyGhost, run-time cache is a null pointer).
PHP_CLI_SERVER_WORKERS=$workers php -d opcache.jit=off -d opcache.jit_buffer_size=0 -d error_reporting=-1 -d log_errors=On -d "error_log=$work/php-errors.log" \
    -S "$SW_HOST" tests/accessibility/router.php > "$work/server.log" 2>&1 &
server_pid=$!
on_exit() {
    local status=$?
    # A crash also fails the run if the browser did not notice it (another worker answered).
    if [[ "$status" -eq 0 ]] && php_server_crashed "$server_pid" "$workers"; then
        status=1
    fi
    if [[ "$status" -ne 0 ]]; then
        php_server_report "$server_pid" "$workers" "$A11Y_REQUEST_LOG"
        echo "--- letzte 50 Zeilen von server.log"
        grep -vE ' (Accepted|Closing|Failed to poll event)$' "$work/server.log" 2> /dev/null | tail -n 50 || true
        echo "--- letzte 50 Zeilen des PHP-Fehlerlogs"
        tail -n 50 "$work/php-errors.log" 2> /dev/null || true
    fi
    kill "$server_pid" 2> /dev/null || true
    rm -rf "$work"
    exit "$status"
}
trap on_exit EXIT
ready=''
for _ in $(seq 1 30); do
    if curl -sf -o /dev/null "$A11Y_BASE_URL/admin/"; then
        ready=1
        break
    fi
    sleep 1
done
if [[ -z "$ready" ]]; then
    echo "::error::$A11Y_BASE_URL/admin/ antwortet nicht"
    exit 1
fi

echo "=== Alle Seiten des neuen Backends (Browser, axe-core)"
node tests/accessibility/backend-axe.mjs
