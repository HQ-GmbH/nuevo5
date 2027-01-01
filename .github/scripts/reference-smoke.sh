#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Reference test set, part 1 (docs/REFERENZ-TESTSET.md): smoke test of a freshly
# installed shop with demo data ("make init").
#  1. All default plugins (engine/Shopware/Plugins/Default) can be installed and activated.
#  2. The theme of the default shop ("nuevo5", extends "Responsive") compiles; the generated JavaScript is syntactically valid.
#  3. Storefront pages respond, and a customer can log in and place an order over HTTP.
# Third-party plugins and customer themes are not part of the repository; they are added later
# as part 2 (see docs/REFERENZ-TESTSET.md).
# Additionally (report only, never an error): deprecations of the PHP processes started here are
# collected in an own error log and reported with .github/scripts/deprecation-report.sh.
#
# Expects the variables of the CI job: DB_HOST, DB_PORT, DB_USER, DB_PASSWORD, DB_NAME, SW_HOST,
# SW_BASE_PATH. Uses only the demo customer of the demo data, no real data.
set -euo pipefail

sql=(mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "-p$DB_PASSWORD" "$DB_NAME" -N -B)
base="http://${SW_HOST}${SW_BASE_PATH}"
work="$(mktemp -d)"
# Own PHP error log of this run (console and built-in web server): deprecation report and fatal errors.
php_log="$work/php-errors.log"
# opcache.jit=off: the tracing JIT, which setup-php enables by default, crashes sporadically in PHP 8.3
# (SIGSEGV in zend_check_user_type_slow, called from opcache.so); the built-in web server then closes the
# connection without a reply (curl exit 52). The reference test set therefore runs without JIT.
php_ini=(-d error_reporting=-1 -d log_errors=On -d "error_log=$php_log" -d opcache.jit=off -d opcache.jit_buffer_size=0)
console=(php "${php_ini[@]}" bin/console)
errors=0

fail() {
    echo "::error::$*"
    errors=$((errors + 1))
}

section() {
    echo
    echo "=== $*"
}

# ---------------------------------------------------------------------------------------------
section "1. Default-Plugins installieren und aktivieren"
"${console[@]}" sw:plugin:refresh

count=0
for dir in engine/Shopware/Plugins/Default/*/*/; do
    name="$(basename "$dir")"
    namespace="$(basename "$(dirname "$dir")")"
    count=$((count + 1))

    state="$("${sql[@]}" -e "SELECT IF(installation_date IS NULL, 0, 1), active, capability_enable FROM s_core_plugins WHERE namespace = '$namespace' AND name = '$name' AND source = 'Default'" 2>/dev/null)"
    if [[ -z "$state" ]]; then
        fail "Default-Plugin $namespace/$name fehlt in s_core_plugins"
        continue
    fi
    read -r installed active can_enable <<< "$state"
    echo "$namespace/$name: installiert=$installed aktiv=$active aktivierbar=$can_enable"

    # Plugins without the capability "enable" (e.g. HttpCache) are switched elsewhere
    # (HttpCache: backend module "Performance"); the plugin manager deliberately does not find them.
    if [[ "$can_enable" == 0 ]]; then
        [[ "$installed" == 1 ]] || fail "$namespace/$name ist nicht installiert"
        echo "  per Plugin-Manager nicht schaltbar (capability_enable = 0), nur Installation geprüft"
        continue
    fi

    if [[ "$installed" == 0 ]] && ! "${console[@]}" sw:plugin:install "$name"; then
        fail "Installation von $namespace/$name fehlgeschlagen"
        continue
    fi
    if [[ "$active" == 0 ]] && ! "${console[@]}" sw:plugin:activate "$name"; then
        fail "Aktivierung von $namespace/$name fehlgeschlagen"
        continue
    fi

    state="$("${sql[@]}" -e "SELECT IF(installation_date IS NULL, 0, 1), active, capability_enable FROM s_core_plugins WHERE namespace = '$namespace' AND name = '$name' AND source = 'Default'" 2>/dev/null)"
    [[ "$state" == $'1\t1\t1' ]] || fail "$namespace/$name ist danach nicht installiert und aktiv ($state)"
done
echo "Geprüfte Default-Plugins: $count"
[[ "$count" -gt 0 ]] || fail "Keine Default-Plugins gefunden"

"${console[@]}" sw:cache:clear

# ---------------------------------------------------------------------------------------------
section "2. Theme nuevo5 (Standard-Shop, erbt von Responsive) kompilieren"
rm -f web/cache/*.css web/cache/*.js
touch "$work/before-theme"
if ! "${console[@]}" sw:theme:cache:generate; then
    fail "sw:theme:cache:generate fehlgeschlagen"
fi

shopt -s nullglob
css=(web/cache/*.css)
js=(web/cache/*.js)
shopt -u nullglob
echo "Erzeugt: ${#css[@]} CSS-Datei(en), ${#js[@]} JavaScript-Datei(en)"
if [[ ${#css[@]} -eq 0 || ${#js[@]} -eq 0 ]]; then
    echo "--- Inhalt von web/cache"
    ls -la web/cache || true
    echo "--- seit dem Kompilieren geänderte Dateien"
    find . -path ./vendor -prune -o -path ./.git -prune -o -type f -newer "$work/before-theme" -print 2> /dev/null | head -40 || true
fi
[[ ${#css[@]} -gt 0 ]] || fail "Kein kompiliertes CSS in web/cache"
[[ ${#js[@]} -gt 0 ]] || fail "Kein kompiliertes JavaScript in web/cache"
# ${array[@]+...}: empty arrays under "set -u" also work with bash < 4.4
for file in ${css[@]+"${css[@]}"} ${js[@]+"${js[@]}"}; do
    [[ -s "$file" ]] || fail "$file ist leer"
done
for file in ${js[@]+"${js[@]}"}; do
    node --check "$file" || fail "$file ist kein gültiges JavaScript"
done

# ---------------------------------------------------------------------------------------------
section "3. Storefront und Bestellprozess über HTTP"
php "${php_ini[@]}" -S "$SW_HOST" shopware.php > "$work/server.log" 2>&1 &
server_pid=$!

# On failure (also when "set -e" aborts, e.g. curl exit 52 "Empty reply from server"), show the logs of
# the built-in web server and of PHP before the work directory is removed.
on_exit() {
    local status=$?
    if [[ "$status" -ne 0 ]]; then
        echo
        echo "=== Abbruch mit Exit-Code $status: Diagnose"
        # "kill -0" also succeeds for a terminated child that has not been reaped yet (zombie, state Z),
        # e.g. after a segmentation fault; so the process state is checked, too.
        sleep 1 # a crashing process is still listed as running for a moment
        server_state="$(ps -o stat= -p "$server_pid" 2> /dev/null | tr -d ' ' || true)"
        if [[ -n "$server_state" && "$server_state" != Z* ]]; then
            echo "Eingebauter Webserver (PID $server_pid) läuft noch (Status $server_state)."
        else
            wait "$server_pid" 2> /dev/null && server_status=0 || server_status=$?
            echo "Eingebauter Webserver (PID $server_pid) läuft nicht mehr, Exit-Code ${server_status} (ab 128: Signal = Exit-Code minus 128, 139 = SIGSEGV)."
            echo "--- Kernel-Meldungen zu PHP (Absturz)"
            { sudo -n dmesg 2> /dev/null || dmesg 2> /dev/null; } | grep -iE 'segfault|php|oom|killed process' | tail -n 10 || true
        fi
        echo "--- letzte 100 Zeilen von server.log"
        tail -n 100 "$work/server.log" 2> /dev/null || true
        echo "--- letzte 100 Zeilen des PHP-Fehlerlogs"
        tail -n 100 "$php_log" 2> /dev/null || true
    fi
    kill "$server_pid" 2> /dev/null || true
    rm -rf "$work"
    exit "$status"
}
trap on_exit EXIT

for _ in $(seq 1 30); do
    curl -s -o /dev/null "$base/" && break
    sleep 1
done

# The storefront sets the CSRF cookie via JavaScript (/csrftoken); without a browser the test
# sets cookie and form field to the same random value, as the validator only compares both.
token="smoke$(date +%s)$RANDOM"
host="${SW_HOST%%:*}"
# The login clears the CSRF cookie (CSRFTokenValidator::clearExistingCookie), so it is set again
# before every request, as the storefront JavaScript would do.
set_csrf_cookie() {
    touch "$work/cookies.txt"
    grep -v '__csrf_token-1' "$work/cookies.txt" > "$work/cookies.tmp" || true
    printf '%s\tFALSE\t/\tFALSE\t0\t__csrf_token-1\t%s\n' "$host" "$token" >> "$work/cookies.tmp"
    mv "$work/cookies.tmp" "$work/cookies.txt"
}
set_csrf_cookie
http=(curl -sS -b "$work/cookies.txt" -c "$work/cookies.txt" -o "$work/body.html" -w '%{http_code}')

expect_page() {
    local label="$1" path="$2" code
    code="$("${http[@]}" "$base$path")"
    if [[ "$code" != 200 ]] || ! grep -q '</html>' "$work/body.html"; then
        fail "$label ($path): HTTP $code oder keine vollständige Seite"
        return
    fi
    echo "$label ($path): HTTP 200"
}

expect_page "Startseite" "/"
expect_page "Suche" "/search?sSearch=Sommer"
expect_page "Warenkorb" "/checkout/cart"

customer_email='test@example.com'
orders_before="$("${sql[@]}" -e "SELECT COUNT(*) FROM s_order o JOIN s_user u ON u.id = o.userID WHERE u.email = '$customer_email' AND o.ordernumber <> '0'")"

set_csrf_cookie
code="$("${http[@]}" -X POST --data-urlencode "email=$customer_email" --data-urlencode 'password=nuevo5demo' --data-urlencode "__csrf_token=$token" "$base/account/login")"
echo "Anmeldung: HTTP $code"
set_csrf_cookie
code="$("${http[@]}" -X POST --data-urlencode 'sAdd=SW10239' --data-urlencode 'sQuantity=1' --data-urlencode "__csrf_token=$token" "$base/checkout/addArticle")"
echo "In den Warenkorb: HTTP $code"
expect_page "Bestellung prüfen" "/checkout/confirm"
set_csrf_cookie
code="$("${http[@]}" -X POST --data-urlencode 'sAGB=on' --data-urlencode "__csrf_token=$token" "$base/checkout/finish")"
echo "Bestellung absenden: HTTP $code"

orders_after="$("${sql[@]}" -e "SELECT COUNT(*) FROM s_order o JOIN s_user u ON u.id = o.userID WHERE u.email = '$customer_email' AND o.ordernumber <> '0'")"
echo "Bestellungen des Demo-Kunden: vorher $orders_before, nachher $orders_after"
if [[ "$orders_after" -le "$orders_before" ]]; then
    fail "Über HTTP wurde keine Bestellung angelegt"
    echo "--- letzte Antwort (gekürzt)"
    sed -e 's/<[^>]*>//g' "$work/body.html" | grep -v '^\s*$' | head -40 || true
fi

touch "$php_log"
if grep -qiE 'Fatal error|Uncaught' "$work/server.log" "$php_log"; then
    fail "PHP-Fehler im Server-Log"
    grep -iE -m 20 'Fatal error|Uncaught' "$work/server.log" "$php_log" || true
fi

section "Caching-Header öffentlicher Seiten (Bericht)"
# Report only (docs/ROADMAP.md, "SEO und Performance vor dem Release"): headers of public pages for a visitor
# without cookies, twice in a row. A page that sets a cookie or is not cacheable cannot be kept by a shared
# HTTP cache (reverse proxy, Varnish). Cookie names only, no values.
category_id="$("${sql[@]}" -e "SELECT c.id FROM s_categories c JOIN s_core_shops s ON s.id = 1 WHERE c.parent = s.category_id AND c.active = 1 ORDER BY c.position, c.id LIMIT 1" || true)"
article_id="$("${sql[@]}" -e "SELECT a.id FROM s_articles a JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.active = 1 AND d.active = 1 ORDER BY a.id LIMIT 1" || true)"
header_report() {
    local label="$1" path="$2" round result code ms cache cookies proxy
    for round in 1 2; do
        result="$(curl -sS -o /dev/null -D "$work/headers.txt" -w '%{http_code} %{time_total}' "$base$path" || echo '000 0')"
        code="${result%% *}"
        ms="$(awk -v t="${result#* }" 'BEGIN { printf "%d", t * 1000 }')"
        cache="$(grep -i '^cache-control:' "$work/headers.txt" | cut -d: -f2- | tr -d '\r' | xargs || true)"
        # Names only; an empty value (e.g. "nocache" without tags) is marked, since it means something else.
        cookies="$(grep -i '^set-cookie:' "$work/headers.txt" | tr -d '\r' | sed -E 's/^[Ss]et-[Cc]ookie: *([^=;]+)=(;.*)?$/\1 (leer)/; s/^[Ss]et-[Cc]ookie: *([^=;]+)=.*/\1/' | sort -u | paste -sd, - || true)"
        proxy="$(grep -iE '^(x-symfony-cache|age):' "$work/headers.txt" | tr -d '\r' | paste -sd' ' - || true)"
        printf '| %s (%s) | %s | %s | %s | %s | %s | %s |\n' "$label" "$path" "$round" "$code" "$ms" "${cache:--}" "${cookies:--}" "${proxy:--}" | tee -a "$work/header-report.md"
    done
}
header_table() {
    {
        echo
        echo "### Caching-Header öffentlicher Seiten (Besucher ohne Cookies, $1)"
        echo
        echo '| Seite | Abruf | HTTP | Zeit (ms) | Cache-Control | Set-Cookie (Namen) | Reverse Proxy |'
        echo '|---|---:|---:|---:|---|---|---|'
    } | tee -a "$work/header-report.md"
    header_report "Startseite" "/"
    [[ -n "$category_id" ]] && header_report "Kategorie" "/cat/index/sCategory/$category_id"
    [[ -n "$article_id" ]] && header_report "Artikel" "/detail/index/sArticle/$article_id"
    header_report "Suche" "/search?sSearch=Sommer"
}
: > "$work/header-report.md"
header_table "HttpCache-Plugin $("${sql[@]}" -e "SELECT IF(active = 1, 'aktiv', 'inaktiv') FROM s_core_plugins WHERE name = 'HttpCache'" || echo '?')"
# The same pages with the HTTP cache of Shopware (plugin HttpCache, reverse proxy in PHP, config "httpcache"),
# which a shop with a reverse proxy uses; activated only here, at the end of the test.
# Like the backend module "Performance" (InstallerService::activatePlugin); the plugin has capability_enable = 0.
if ! "${console[@]}" sw:plugin:activate HttpCache > /dev/null 2>&1; then
    "${sql[@]}" -e "UPDATE s_core_plugins SET active = 1 WHERE name = 'HttpCache' AND installation_date IS NOT NULL" || true
fi
if "${console[@]}" sw:cache:clear > /dev/null 2>&1 && [[ "$("${sql[@]}" -e "SELECT active FROM s_core_plugins WHERE name = 'HttpCache'" || true)" == 1 ]]; then
    header_table "HttpCache-Plugin aktiv"
    # Entries the reverse proxy stored (directory "html" of the cache, config httpcache.cache_dir).
    echo "Einträge im HTTP-Cache danach: $(find var/cache -path '*/html/*' -type f 2>/dev/null | wc -l)" | tee -a "$work/header-report.md"
else
    echo "HttpCache-Plugin ließ sich nicht aktivieren" | tee -a "$work/header-report.md"
fi
if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    cat "$work/header-report.md" >> "$GITHUB_STEP_SUMMARY"
fi

section "Deprecations (Bericht)"
echo "Deprecation-Meldungen im PHP-Fehlerlog dieses Laufs: $(grep -c 'PHP Deprecated:' "$php_log" || true)"
bash .github/scripts/deprecation-report.sh log "$php_log" "Laufzeit-Deprecations im Referenz-Testset" || true

section "Ergebnis"
if [[ "$errors" -gt 0 ]]; then
    echo "$errors Fehler"
    exit 1
fi
echo "Referenz-Testset (Teil 1) bestanden"
