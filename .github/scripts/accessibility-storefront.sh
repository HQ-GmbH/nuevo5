#!/usr/bin/env bash
# nuevo5 – modified version of Shopware 5
# Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Automated accessibility test of the storefront (docs/ROADMAP.md, R5; docs/REFERENZ-TESTSET.md):
# compiles the theme of a freshly installed shop with demo data ("make init"), starts the PHP built-in
# web server and runs tests/accessibility/storefront-axe.mjs (axe-core, WCAG 2.1 A/AA) against it.
# Report: $A11Y_REPORT_DIR/report.md and report.json, also in $GITHUB_STEP_SUMMARY.
#
# Expects the variables of the CI job: DB_HOST, DB_PORT, DB_USER, DB_PASSWORD, DB_NAME, SW_HOST,
# SW_BASE_PATH, and "npm ci" in tests/accessibility. Uses only the demo data, sends nothing outside
# the runner.
set -euo pipefail

sql=(mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "-p$DB_PASSWORD" "$DB_NAME" -N -B)
work="$(mktemp -d)"
export A11Y_BASE_URL="http://${SW_HOST}${SW_BASE_PATH}"
export A11Y_REPORT_DIR="${A11Y_REPORT_DIR:-$PWD/var/accessibility-report}"

echo "=== Theme kompilieren"
php bin/console sw:cache:clear
php bin/console sw:theme:cache:generate

echo "=== Testdaten aus den Demodaten"
# Leaf category of the default shop with the most products (listing with filter).
A11Y_CATEGORY_ID="$("${sql[@]}" -e "
    SELECT c.id FROM s_categories c
    JOIN s_articles_categories_ro ro ON ro.categoryID = c.id
    WHERE c.active = 1 AND c.blog = 0 AND c.path LIKE '%|3|%'
      AND NOT EXISTS (SELECT 1 FROM s_categories child WHERE child.parent = c.id)
    GROUP BY c.id ORDER BY COUNT(*) DESC, c.id LIMIT 1")"
# Active article with a standard configurator (variants selectable on the detail page) and stock.
A11Y_VARIANT_ID="$("${sql[@]}" -e "
    SELECT a.id FROM s_articles a
    JOIN s_article_configurator_sets s ON s.id = a.configurator_set_id AND s.type = 0
    WHERE a.active = 1
      AND EXISTS (SELECT 1 FROM s_articles_details d WHERE d.articleID = a.id AND d.active = 1 AND d.instock > 0)
    ORDER BY a.id LIMIT 1")"
# Active article with the configurator type "image" (options as radio buttons, config_variant.tpl); may be empty.
A11Y_VARIANT_RADIO_ID="$("${sql[@]}" -e "
    SELECT a.id FROM s_articles a
    JOIN s_article_configurator_sets s ON s.id = a.configurator_set_id AND s.type = 2
    WHERE a.active = 1
      AND (SELECT COUNT(*) FROM s_articles_details d WHERE d.articleID = a.id AND d.active = 1 AND d.instock > 0) > 1
    ORDER BY a.id LIMIT 1" || true)"
export A11Y_VARIANT_RADIO_ID
# The variant switch (jquery.ajax-variant.js, upstream) requests the path of the page without its query string, so it
# only works with SEO URLs (default of a shop); "/shopware.php?sViewport=detail&sArticle=…" ends in 404. Use the SEO
# URL of that article.
A11Y_VARIANT_RADIO_PATH=""
if [[ -n "$A11Y_VARIANT_RADIO_ID" ]]; then
    php bin/console sw:rebuild:seo:index > /dev/null
    A11Y_VARIANT_RADIO_PATH="$("${sql[@]}" -e "
        SELECT path FROM s_core_rewrite_urls
        WHERE org_path = 'sViewport=detail&sArticle=${A11Y_VARIANT_RADIO_ID}' AND main = 1 AND subshopID = 1
        LIMIT 1" || true)"
fi
export A11Y_VARIANT_RADIO_PATH
# The article of the order test in reference-smoke.sh.
A11Y_CART_ID="$("${sql[@]}" -e "SELECT articleID FROM s_articles_details WHERE ordernumber = 'SW10239' LIMIT 1")"
A11Y_FORM_ID="$("${sql[@]}" -e "SELECT id FROM s_cms_support WHERE name LIKE 'Kontakt%' ORDER BY id LIMIT 1")"
# Shop page "Erklärung zur Barrierefreiheit" (_sql/migrations/3091-accessibility-statement-page.php).
A11Y_STATEMENT_ID="$("${sql[@]}" -e "SELECT id FROM s_cms_static WHERE description = 'Erklärung zur Barrierefreiheit' ORDER BY id LIMIT 1")"
# Active article with several images (image gallery) and a blog article; both optional.
A11Y_GALLERY_ID="$("${sql[@]}" -e "
    SELECT a.id FROM s_articles a JOIN s_articles_img i ON i.articleID = a.id AND i.parent_id IS NULL AND i.article_detail_id IS NULL
    WHERE a.active = 1 AND a.configurator_set_id IS NULL
    GROUP BY a.id HAVING COUNT(*) > 2 ORDER BY a.id LIMIT 1" || true)"
A11Y_BLOG_ID="$("${sql[@]}" -e "SELECT id FROM s_blog WHERE active = 1 ORDER BY id LIMIT 1" || true)"
export A11Y_GALLERY_ID A11Y_BLOG_ID
export A11Y_CATEGORY_ID A11Y_VARIANT_ID A11Y_CART_ID A11Y_FORM_ID A11Y_STATEMENT_ID
export A11Y_SEARCH="${A11Y_SEARCH:-Sommer}"
# Demo customer of the demo data (test values, as in reference-smoke.sh).
export A11Y_CUSTOMER_EMAIL='test@example.com'
export A11Y_CUSTOMER_PASSWORD='nuevo5demo'
echo "Kategorie=$A11Y_CATEGORY_ID Variantenartikel=$A11Y_VARIANT_ID Warenkorbartikel=$A11Y_CART_ID Kontaktformular=$A11Y_FORM_ID Erklärung=$A11Y_STATEMENT_ID"
for name in A11Y_CATEGORY_ID A11Y_VARIANT_ID A11Y_CART_ID A11Y_FORM_ID A11Y_STATEMENT_ID; do
    if [[ -z "${!name}" ]]; then
        echo "::error::$name nicht in den Demodaten gefunden"
        exit 1
    fi
done

echo "=== Webserver starten"
# Router: static files (compiled theme, fonts, images) directly, everything else via shopware.php.
# Several workers: the browser loads pages, assets and XHR requests in parallel.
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
        tail -n 50 "$work/server.log" 2> /dev/null || true
        echo "--- letzte 50 Zeilen des PHP-Fehlerlogs"
        tail -n 50 "$work/php-errors.log" 2> /dev/null || true
    fi
    kill "$server_pid" 2> /dev/null || true
    rm -rf "$work"
    exit "$status"
}
trap on_exit EXIT
for _ in $(seq 1 30); do
    curl -s -o /dev/null "$A11Y_BASE_URL/" && break
    sleep 1
done

echo "=== axe-core (WCAG 2.1 A/AA)"
node tests/accessibility/storefront-axe.mjs
