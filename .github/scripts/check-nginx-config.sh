#!/usr/bin/env bash
# nuevo5 – Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Tests nginx.conf.dist: starts nginx with the example configuration on a small test tree (webserver-testtree.sh) and
# checks the answer for each path. The same for Apache: check-apache-config.sh.
# Needs nginx and php-cgi (Ubuntu: apt-get install nginx-light php-cgi).
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
command -v nginx >/dev/null || { echo "nginx is missing" >&2; exit 1; }

work="$(mktemp -d)"
root="$work/root"
port=18089
fcgi=19123
cleanup() {
    [ -f "$work/nginx.pid" ] && kill "$(cat "$work/nginx.pid")" 2>/dev/null || true
    [ -n "${cgi_pid:-}" ] && kill "$cgi_pid" 2>/dev/null || true
    rm -rf "$work"
}
trap cleanup EXIT

# shellcheck source=.github/scripts/webserver-testtree.sh
source .github/scripts/webserver-testtree.sh

sed -e "s|listen 80;|listen 127.0.0.1:$port;|" \
    -e "s|root /var/www/nuevo5;|root $root;|" \
    -e "s|fastcgi_pass unix:/run/php/php8.3-fpm.sock;|fastcgi_pass 127.0.0.1:$fcgi;|" \
    nginx.conf.dist > "$work/server.conf"
cp /etc/nginx/fastcgi_params /etc/nginx/mime.types "$work/"
# nginx workers may run as another user (e.g. nobody when started as root)
chmod -R a+rX "$work"
mkdir -p "$work/tmp"
cat > "$work/nginx.conf" <<EOF
pid $work/nginx.pid;
error_log $work/error.log warn;
events {}
http {
    include mime.types;
    access_log off;
    client_body_temp_path $work/tmp; proxy_temp_path $work/tmp; fastcgi_temp_path $work/tmp;
    uwsgi_temp_path $work/tmp; scgi_temp_path $work/tmp;
    include server.conf;
}
EOF

nginx -t -e "$work/error.log" -p "$work" -c "$work/nginx.conf" 2>&1 | grep -v "^nginx: \[warn\] the \"user\" directive" || true
nginx -e "$work/error.log" -p "$work" -c "$work/nginx.conf"
start_php
wait_for "php:$fcgi" "nginx:$port"

# Front controller, new backend, installer
expect / 200 'FRONT /' 'X-Frame-Options: SAMEORIGIN'
expect /kategorie/artikel?sAction=1 200 'FRONT /kategorie/artikel?sAction=1'
expect /admin/ 200 'FRONT /admin/'
expect /admin-api/v1/me 200 'FRONT /admin-api/v1/me'
expect /backend/ 200 'FRONT /backend/'
expect /sitemap.xml 200 'FRONT /sitemap.xml'
expect /shopware.php 200 'FRONT'
expect /web/admin/assets/index-abc.js 200 'PUBLIC' 'Expires'
expect /web/cache/1429684458_t22_s1.css 200 'PUBLIC' 'Cache-Control: max-age=31536000'
expect /recovery/install/ 200 'INSTALL'
expect /recovery/install/language-selection 200 'INSTALL'
expect /recovery/install/ping.php 200 'PING'
expect /recovery/install/check.php 200 'CHECK'
expect /recovery/install/assets/app.css 200 'PUBLIC'
expect /recovery/update/ 200 'UPDATE'
expect /media/image/a.png 200 'PUBLIC'
expect /media/image/b.svg 200 '<svg' "Content-Security-Policy: script-src 'none'"
expect /media/image/missing.jpg 200 'FRONT /media/image/missing.jpg'
expect /backend/media/image/a.png 200 'PUBLIC'
expect /custom/plugins/Foo/plugin.png 200 'PUBLIC'
# User interface of plugins: modules need a JavaScript type, otherwise the browser refuses them
expect /custom/plugins/Foo/Resources/admin/index.js?v=1a2b 200 'PUBLIC' 'Content-Type: \(text\|application\)/javascript'
expect /custom/plugins/Foo/Resources/admin/main-Ab12.js 200 'PUBLIC' 'Content-Type: \(text\|application\)/javascript'
expect /custom/project/Bar/Resources/admin/pages/page.js 200 'PUBLIC' 'Content-Type: \(text\|application\)/javascript'
expect /custom/plugins/Foo/Resources/admin/style.css?v=1a2b 200 'PUBLIC' 'Content-Type: text/css'
expect /custom/plugins/Foo/Resources/admin/extension.json 200 'PUBLIC' 'Content-Type: application/json'
expect /engine/Shopware/Plugins/Default/Core/Foo/plugin.png 200 'PUBLIC'
expect /themes/Frontend/Foo/frontend/_public/src/js/a.js 200 'PUBLIC'
# The classic backend loads these two libraries in the browser
expect /engine/Library/ExtJs/ext-all.js 200 'PUBLIC'
expect /engine/Library/TinyMce/tiny_mce.js 200 'PUBLIC'
expect /engine/Library/TinyMce/themes/advanced/link.htm 200 'PUBLIC'
expect /files/downloads/manual.zip 200 'PUBLIC'
expect /.well-known/security.txt 200 'PUBLIC'
expect /license.txt 200 'PUBLIC'
# Old addresses: the shop answers
expect /page.shtml 200 'FRONT /page.shtml'
# Directories of the repository: the shop answers, so that a category may have the same name
for path in /docs/BACKEND-ARCHITEKTUR.md /tests/x.txt /build/x.txt /tools/x.txt /snippets/frontend.ini /tools/ /tools/hammer /plugin-sdk/ /plugin-sdk/x.txt /plugin-sdk/admin/index.d.ts; do
    expect "$path" 200 "FRONT $path"
done

# Never delivered
for path in /admin-app /admin-app/ /admin-app/package.json /admin-app/src/main.ts \
    /web/admin/assets/index-abc.js.map /web/cache/css.source.map /themes/Frontend/Foo/frontend/_public/src/js/a.js.map \
    /custom/plugins/Foo/Resources/admin/main-Ab12.js.map \
    /web/cache/config_1.json /web/cache/all.less \
    /var/cache/production/container.php /var/log/production.log /var/plugin-migration/jobs/1/upload.zip \
    /files/documents/invoice.pdf /files/backup/dump.sql /files/update/files/shopware.php /files/update/update.json /media/temp/upload.png /media/image/evil.php /media/image/evil.phtml /media/image/evil2.PHP /media/image/evil.pht /media/image/evil.shtml \
    /vendor/autoload.php /vendor/lib/README.md /vendor-bin/cs/composer.json /bin/console \
    /engine/Library/Zend/Db.php /engine/Library/Zend/Locale/Data/de.xml /engine/Library/TinyMce/evil.php \
    /engine/Shopware/Kernel.php /engine/Shopware/Plugins/Default/Core/Foo/Bootstrap.php /engine/Shopware/Plugins/Default/Core/Foo/plugin.xml \
    /themes/Frontend/Responsive/Theme.php /update-assets/cleanup.txt /update-assets/code.php /custom/plugins/Foo/README.md /custom/project/Bar/docs/notes.MD \
    /recovery/install/templates/finish.php /recovery/update/src/Utils.php /recovery/update/config/config.php \
    /recovery/common/autoload.php /recovery/common/src/IOHelper.php /recovery/tests/bootstrap.php \
    /custom/plugins/Foo/plugin.xml /custom/plugins/Foo/Resources/config.xml /custom/plugins/Foo/Resources/acl.xml /custom/plugins/Foo/Foo.php \
    /themes/Frontend/Foo/package.json /themes/Frontend/Foo/Gruntfile.js /themes/Frontend/Foo/frontend/index/index.tpl \
    /.env /.git/HEAD /.htaccess /config.php /config.php.dist /composer.json /composer.lock /README.md \
    /UPGRADE-5.7.md /nginx.conf.dist /autoload.php /CHANGELOG.md /_sql/migrations/1.sql /sbom/composer.cdx.json \
    /shop.sql /backup.tar.gz /shop.zip /config.php.bak /config.php~ /custom/plugins/Foo/Foo.php.orig \
    /files/evil.php /files/evil.phtml /files/evil.pht /files/evil.shtml /web/evil.php /web/evil.shtml /recovery/common/vendor/composer/installed.json \
    /recovery/install/src/Foo.php /recovery/install/data/install.lock /recovery/update/data/state.json; do
    expect "$path" 404
done
expect /autodiscover/autodiscover.xml 403
expect_headers ''

# Compression: text files with gzip, nothing twice, fonts not at all. Brotli needs a module that Ubuntu does not load.
for path in /web/cache/1429684458_t22_text.css /web/cache/1429684458_t22_text.js \
    /themes/Frontend/Foo/frontend/_public/src/img/text.svg /custom/plugins/Foo/Resources/admin/text.json '/kategorie?sAction=1'; do
    expect_encoding "$path" 'gzip, deflate, br' gzip
    expect_encoding "$path" identity -
done
expect_encoding /files/downloads/text.woff2 'gzip, deflate, br' -

if [ "$failed" -ne 0 ]; then
    echo "nginx.conf.dist: at least one check failed" >&2
    cat "$work/error.log" >&2 || true
    exit 1
fi
echo "nginx.conf.dist: all checks passed"
