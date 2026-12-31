#!/usr/bin/env bash
# nuevo5 – Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Tests .htaccess.dist and the .htaccess files of the directories: starts Apache with them on a small test tree
# (webserver-testtree.sh) and checks the answer for each path, in the root of a domain and in a subdirectory. Then the
# compression with the modules a server can have: Brotli and gzip, gzip only, none. MIME types also with a server that
# knows none itself.
# The same for nginx: check-nginx-config.sh.
# Needs Apache 2.4 and php-cgi (Ubuntu: apt-get install apache2 php-cgi). Runs without root privileges.
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
APACHE="$(command -v apache2 || ls /usr/sbin/apache2 2>/dev/null || true)"
[ -n "$APACHE" ] || { echo "apache2 is missing" >&2; exit 1; }
modules="${APACHE_MODULES:-/usr/lib/apache2/modules}"

work="$(mktemp -d)"
docroot="$work/docroot"
root="$docroot"
port=18090
fcgi=19124
cleanup() {
    [ -f "$work/apache.pid" ] && kill "$(cat "$work/apache.pid")" 2>/dev/null || true
    [ -n "${cgi_pid:-}" ] && kill "$cgi_pid" 2>/dev/null || true
    # Apache removes its files on exit
    sleep 1
    rm -rf "$work"
}
trap cleanup EXIT

# shellcheck source=.github/scripts/webserver-testtree.sh
source .github/scripts/webserver-testtree.sh

# The rules under test, as in an installed shop
cp .htaccess.dist "$root/.htaccess"
git ls-files | grep '/\.htaccess$' | while IFS= read -r rules; do
    mkdir -p "$root/$(dirname "$rules")"
    cp "$rules" "$root/$rules"
done
# The same shop in a subdirectory
cp -R "$root" "$work/sub"
mv "$work/sub" "$docroot/sub"

{
    # libapache2-mod-php and other handlers of the machine are not used
    for module in mpm_event authz_core authz_host mime dir alias rewrite headers expires autoindex negotiation setenvif env proxy proxy_fcgi; do
        # Some modules are part of the binary
        [ ! -f "$modules/mod_$module.so" ] || echo "LoadModule ${module}_module $modules/mod_$module.so"
    done
    # Switched on by the start of Apache: -D gzip, -D brotli, -D server
    cat <<EOF1
<IfDefine gzip>
    LoadModule filter_module $modules/mod_filter.so
    LoadModule deflate_module $modules/mod_deflate.so
</IfDefine>
<IfDefine brotli>
    LoadModule brotli_module $modules/mod_brotli.so
</IfDefine>
# As the packages of Debian and Ubuntu switch gzip on for all sites
<IfDefine server>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css text/javascript application/javascript
</IfDefine>
EOF1
    cat <<EOF2
ServerRoot $work
PidFile $work/apache.pid
DefaultRuntimeDir $work
ErrorLog $work/error.log
LogLevel warn
Listen 127.0.0.1:$port
ServerName localhost
<IfDefine notypes>
    TypesConfig /dev/null
</IfDefine>
<IfDefine !notypes>
    TypesConfig /etc/mime.types
</IfDefine>
DocumentRoot $docroot
<Directory />
    AllowOverride None
    Require all denied
</Directory>
<Directory $docroot>
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
<FilesMatch "^\.ht">
    Require all denied
</FilesMatch>
# php-cgi gets the path of the script as a plain path; only PHP-FPM understands the default "proxy:fcgi://…"
ProxyFCGIBackendType GENERIC
<FilesMatch "(?i)\.(php|phtml)$">
    SetHandler "proxy:fcgi://127.0.0.1:$fcgi"
</FilesMatch>
EOF2
} > "$work/apache.conf"
chmod -R a+rX "$work"

# start_apache <name> …: with these parts of the configuration
start_apache() {
    local name defines=()
    for name in "$@"; do defines+=(-D "$name"); done
    if [ -f "$work/apache.pid" ]; then
        kill "$(cat "$work/apache.pid")"
        for _ in $(seq 100); do [ -f "$work/apache.pid" ] || break; sleep 0.1; done
    fi
    "$APACHE" -f "$work/apache.conf" "${defines[@]}" -k start
}
"$APACHE" -f "$work/apache.conf" -D gzip -t 2>&1 | grep -v '^Syntax OK$' || true
start_apache gzip
start_php
wait_for "php:$fcgi" "apache:$port"

for base in '' /sub; do
    # Front controller, new backend, installer
    expect $base/ 200 "FRONT $base/" 'X-Frame-Options: SAMEORIGIN'
    expect "$base/kategorie/artikel?sAction=1" 200 "FRONT $base/kategorie/artikel?sAction=1"
    expect $base/admin/ 200 "FRONT $base/admin/"
    expect $base/admin/articles/new 200 "FRONT $base/admin/articles/new"
    expect $base/admin-api/v1/me 200 "FRONT $base/admin-api/v1/me"
    expect $base/admin-api/v1/plugins/Foo/icon 200 "FRONT $base/admin-api/v1/plugins/Foo/icon"
    expect $base/backend/ 200 "FRONT $base/backend/"
    expect $base/sitemap.xml 200 "FRONT $base/sitemap.xml"
    expect $base/shopware.php 200 'FRONT'
    expect $base/web/admin/assets/index-abc.js 200 'PUBLIC' 'Expires'
    expect $base/web/cache/1429684458_t22_s1.css 200 'PUBLIC' 'Cache-Control: max-age=31536000'
    expect $base/recovery/install/ 200 'INSTALL'
    expect $base/recovery/install/language-selection 200 'INSTALL'
    expect $base/recovery/install/ping.php 200 'PING'
    expect $base/recovery/install/check.php 200 'CHECK'
    expect $base/recovery/install/index.php/database-import/ 200 'INSTALL'
    expect $base/recovery/install/assets/app.css 200 'PUBLIC'
    expect $base/recovery/update/ 200 'UPDATE'
    expect $base/media/image/a.png 200 'PUBLIC'
    expect $base/media/image/b.svg 200 '<svg' "Content-Security-Policy: script-src 'none'"
    expect $base/media/image/missing.jpg 200 "FRONT $base/media/image/missing.jpg"
    expect $base/custom/plugins/Foo/plugin.png 200 'PUBLIC'
    # User interface of plugins: modules need a JavaScript type, otherwise the browser refuses them
    expect $base/custom/plugins/Foo/Resources/admin/index.js?v=1a2b 200 'PUBLIC' 'Content-Type: \(text\|application\)/javascript'
    expect $base/custom/plugins/Foo/Resources/admin/main-Ab12.js 200 'PUBLIC' 'Content-Type: \(text\|application\)/javascript'
    expect $base/custom/project/Bar/Resources/admin/pages/page.js 200 'PUBLIC' 'Content-Type: \(text\|application\)/javascript'
    expect $base/custom/plugins/Foo/Resources/admin/style.css?v=1a2b 200 'PUBLIC' 'Content-Type: text/css'
    expect $base/custom/plugins/Foo/Resources/admin/extension.json 200 'PUBLIC' 'Content-Type: application/json'
    expect $base/engine/Shopware/Plugins/Default/Core/Foo/plugin.png 200 'PUBLIC'
    expect $base/themes/Frontend/Foo/frontend/_public/src/js/a.js 200 'PUBLIC'
    expect $base/files/downloads/manual.zip 200 'PUBLIC'
    expect $base/license.txt 200 'PUBLIC'
    expect $base/.well-known/security.txt 200 'PUBLIC'
    # The classic backend loads these two libraries in the browser
    expect $base/engine/Library/ExtJs/ext-all.js 200 'PUBLIC'
    expect $base/engine/Library/TinyMce/tiny_mce.js 200 'PUBLIC'
    # Only existing files are blocked, a category may have the name of a directory
    expect $base/tools/hammer 200 "FRONT $base/tools/hammer"
    expect $base/docs/index 200 "FRONT $base/docs/index"
    # Old addresses: the shop answers
    expect $base/page.shtml 200 "FRONT $base/page.shtml"
    for path in /build/ /docs/ /plugin-sdk/ /snippets/ /tests/ /tools/; do
        expect "$base$path" 200 "FRONT $base$path"
    done

    # Never delivered. PHP files of plugins (custom/) are not in the list: Apache runs them, some plugins need that.
    for path in /admin-app /admin-app/ /admin-app/package.json /admin-app/src/main.ts \
        /web/admin/assets/index-abc.js.map /web/cache/css.source.map /themes/Frontend/Foo/frontend/_public/src/js/a.js.map \
        /custom/plugins/Foo/Resources/admin/main-Ab12.js.map /plugin-sdk/admin/index.d.ts /plugin-sdk/x.txt \
        /web/cache/config_1.json /web/cache/all.less \
        /var/cache/production/container.php /var/log/production.log /var/plugin-migration/jobs/1/upload.zip \
        /files/backup/dump.sql /files/update/files/shopware.php /files/update/update.json /media/temp/upload.png /media/image/evil.php /media/image/evil.phtml /media/image/evil2.PHP /media/image/evil.pht /media/image/evil.shtml /files/evil.php /files/evil.phtml /files/evil.pht /files/evil.shtml /web/evil.php /web/evil.shtml \
        /vendor/autoload.php /vendor/lib/README.md /vendor-bin/cs/composer.json /bin/console \
        /engine/Library/Zend/Db.php /engine/Library/Zend/Locale/Data/de.xml /engine/Library/TinyMce/evil.php \
        /engine/Shopware/Kernel.php /engine/Shopware/Plugins/Default/Core/Foo/Bootstrap.php /themes/Frontend/Responsive/Theme.php \
        /config.php /CONFIG.php /update-assets/cleanup.txt /update-assets/code.php /custom/plugins/Foo/README.md /custom/project/Bar/docs/notes.MD \
        /recovery/install/src/Foo.php /recovery/install/templates/finish.php /recovery/update/src/Utils.php /recovery/update/config/config.php \
        /recovery/common/autoload.php /recovery/common/src/IOHelper.php /recovery/tests/bootstrap.php \
        /engine/Shopware/Plugins/Default/Core/Foo/plugin.xml \
        /custom/plugins/Foo/Foo.php.orig /themes/Frontend/Foo/package.json /themes/Frontend/Foo/Gruntfile.js \
        /themes/Frontend/Foo/frontend/index/index.tpl \
        /.env /.git/HEAD /.htaccess /config.php.dist /config.php.bak /config.php~ /composer.json /composer.lock /README.md \
        /CHANGELOG.md /UPGRADE-5.7.md /nginx.conf.dist /autoload.php /shop.sql /backup.tar.gz /shop.zip \
        /docs/BACKEND-ARCHITEKTUR.md /tests/x.txt /build/x.txt /tools/x.txt /snippets/frontend.ini /_sql/migrations/1.sql \
        /sbom/composer.cdx.json /recovery/common/vendor/composer/installed.json \
        /recovery/install/data/install.lock /recovery/update/data/state.json; do
        expect "$base$path" '403|404'
    done
    # Answered by the shop ("page not found") instead of the file
    for path in /files/documents/invoice.pdf /custom/plugins/Foo/plugin.xml /custom/plugins/Foo/Resources/config.xml /custom/plugins/Foo/Resources/acl.xml; do
        expect "$base$path" '200|403|404'
    done
    expect $base/autodiscover/autodiscover.xml 403
    expect_headers "$base"
done

# MIME types of files of plugins, together with "nosniff"
expect_types() {
    local base type
    for base in '' /sub; do
        for type in js:text/javascript min.js:text/javascript mjs:text/javascript css:text/css json:application/json svg:image/svg+xml webp:image/webp avif:image/avif woff2:font/woff2; do
            expect_header "$base/custom/plugins/Foo/Resources/types/file.${type%%:*}" Content-Type "${type#*:}"
            expect_header "$base/custom/plugins/Foo/Resources/types/file.${type%%:*}" X-Content-Type-Options nosniff
        done
        expect "$base/custom/plugins/Foo/Resources/admin/main-Ab12.js.map" '403|404'
    done
}
expect_types
echo '-- server without MIME types'
start_apache gzip notypes
wait_for "apache:$port"
expect_types

# Compression
css=/web/cache/1429684458_t22_text.css
texts=("$css" /web/cache/1429684458_t22_text.js /themes/Frontend/Foo/frontend/_public/src/img/text.svg /custom/plugins/Foo/Resources/admin/text.json /kategorie)
[ -f "$modules/mod_brotli.so" ] || { echo "mod_brotli is missing" >&2; exit 1; }
for start in 'gzip brotli' 'gzip brotli server'; do
    echo "-- $start"
    # shellcheck disable=SC2086
    start_apache $start
    wait_for "apache:$port"
    for path in "${texts[@]}" "/sub$css"; do
        expect_encoding "$path" 'gzip, deflate, br, zstd' br
        expect_encoding "$path" 'gzip, br;q=0' gzip
        expect_encoding "$path" gzip gzip
        expect_encoding "$path" identity -
    done
    expect_encoding /files/downloads/text.woff2 'gzip, deflate, br' -
done
echo '-- gzip'
start_apache gzip
wait_for "apache:$port"
for path in "${texts[@]}"; do
    expect_encoding "$path" 'gzip, deflate, br' gzip
done
echo '-- no module'
start_apache
wait_for "apache:$port"
for path in "${texts[@]}"; do
    expect_encoding "$path" 'gzip, deflate, br' -
done

if [ "$failed" -ne 0 ]; then
    echo ".htaccess.dist: at least one check failed" >&2
    tail -n 50 "$work/error.log" >&2 || true
    exit 1
fi
echo ".htaccess.dist: all checks passed"
