#!/usr/bin/env bash
# nuevo5 – Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Tests nginx.conf.dist: starts nginx with the example configuration on a small test tree (stand-ins for
# shopware.php, the installer and files that must never be delivered) and checks the answer for each path.
# Needs nginx and php-cgi (Ubuntu: apt-get install nginx-light php-cgi).
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
command -v nginx >/dev/null || { echo "nginx is missing" >&2; exit 1; }
PHP_CGI="$(command -v php-cgi || true)"
[ -n "$PHP_CGI" ] || { echo "php-cgi is missing" >&2; exit 1; }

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

# Test tree: PHP files print who answered, all other files a marker that must not reach the client
file() { mkdir -p "$(dirname "$root/$1")"; printf '%s' "${2:-SECRET $1}" > "$root/$1"; }
file shopware.php '<?php echo "FRONT ", $_SERVER["REQUEST_URI"];'
file recovery/install/index.php '<?php echo "INSTALL";'
file recovery/install/ping.php '<?php echo "PING";'
file recovery/install/check.php '<?php echo "CHECK";'
file recovery/install/src/Foo.php '<?php echo "EXECUTED";'
file recovery/install/data/install.lock
file recovery/install/assets/app.css 'PUBLIC'
file recovery/update/index.php '<?php echo "UPDATE";'
file recovery/update/data/state.json
file admin-app/package.json
file admin-app/src/main.ts
file web/admin/index.html 'PUBLIC'
file web/admin/assets/index-abc.js 'PUBLIC'
file web/admin/assets/index-abc.js.map
file web/cache/config_1.json
file web/cache/all.less
file web/cache/css.source.map
file web/cache/1429684458_t22_s1.css 'PUBLIC'
file var/cache/production/container.php '<?php echo "EXECUTED";'
file var/log/production.log
file var/plugin-migration/jobs/1/upload.zip
file files/documents/invoice.pdf
file files/backup/dump.sql
file files/update/files/shopware.php
file media/image/a.png 'PUBLIC'
file media/image/b.svg '<svg xmlns="http://www.w3.org/2000/svg"/>'
file media/image/evil.php '<?php echo "EXECUTED";'
file media/temp/upload.png
file vendor/autoload.php '<?php echo "EXECUTED";'
file vendor/lib/README.md
file vendor-bin/cs/composer.json
file bin/console
file engine/Library/Zend/Db.php '<?php echo "EXECUTED";'
file engine/Shopware/Kernel.php '<?php echo "EXECUTED";'
file engine/Shopware/Plugins/Default/Core/Foo/plugin.xml
file engine/Shopware/Plugins/Default/Core/Foo/plugin.png 'PUBLIC'
file custom/plugins/Foo/plugin.xml
file custom/plugins/Foo/Resources/config.xml
file custom/plugins/Foo/plugin.png 'PUBLIC'
file custom/plugins/Foo/Foo.php '<?php echo "EXECUTED";'
file themes/Frontend/Foo/package.json
file themes/Frontend/Foo/Gruntfile.js
file themes/Frontend/Foo/frontend/_public/src/js/a.js 'PUBLIC'
file themes/Frontend/Foo/frontend/_public/src/js/a.js.map
file themes/Frontend/Foo/frontend/index/index.tpl
file .env
file .git/HEAD
file .htaccess
file .well-known/security.txt 'PUBLIC'
file config.php '<?php echo "EXECUTED";'
file config.php.dist
file composer.json
file composer.lock
file README.md
file UPGRADE-5.7.md
file nginx.conf.dist
file autoload.php '<?php echo "EXECUTED";'
file license.txt 'PUBLIC'
file docs/BACKEND-ARCHITEKTUR.md
file tests/x.txt
file build/x.txt
file snippets/frontend.ini
file _sql/migrations/1.sql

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
PHP_FCGI_CHILDREN=2 "$PHP_CGI" -b "127.0.0.1:$fcgi" >/dev/null 2>&1 &
cgi_pid=$!
# A busy machine can need longer than a second, wait until both answer
for name in "php-cgi:$fcgi" "nginx:$port"; do
    for _ in $(seq 100); do
        (exec 3<>"/dev/tcp/127.0.0.1/${name#*:}") 2>/dev/null && continue 2
        sleep 0.2
    done
    echo "${name%:*} does not answer on port ${name#*:}" >&2
    exit 1
done

failed=0
# expect <path> <status> [<body prefix>] [<header>]
expect() {
    local path="$1" status="$2" body="${3:-}" header="${4:-}" out code content
    out="$(curl -s -o "$work/body" -D "$work/head" -w '%{http_code}' "http://127.0.0.1:$port$path")"
    code="$out"
    content="$(cat "$work/body")"
    if [ "$code" != "$status" ]; then
        echo "FAIL $path: status $code, expected $status"; failed=1; return
    fi
    if [[ "$content" == *SECRET* || "$content" == *'<?php'* || "$content" == *EXECUTED* ]]; then
        echo "FAIL $path: protected content delivered"; failed=1; return
    fi
    if [ -n "$body" ] && [[ "$content" != "$body"* ]]; then
        echo "FAIL $path: body '${content:0:60}', expected '$body…'"; failed=1; return
    fi
    if [ -n "$header" ] && ! grep -qi "^$header" "$work/head"; then
        echo "FAIL $path: header '$header' missing"; failed=1; return
    fi
    echo "ok   $path → $code"
}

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
expect /engine/Shopware/Plugins/Default/Core/Foo/plugin.png 200 'PUBLIC'
expect /themes/Frontend/Foo/frontend/_public/src/js/a.js 200 'PUBLIC'
expect /.well-known/security.txt 200 'PUBLIC'
expect /license.txt 200 'PUBLIC'

# Never delivered
for path in /admin-app /admin-app/ /admin-app/package.json /admin-app/src/main.ts \
    /web/admin/assets/index-abc.js.map /web/cache/css.source.map /themes/Frontend/Foo/frontend/_public/src/js/a.js.map \
    /web/cache/config_1.json /web/cache/all.less \
    /var/cache/production/container.php /var/log/production.log /var/plugin-migration/jobs/1/upload.zip \
    /files/documents/invoice.pdf /files/backup/dump.sql /files/update/files/shopware.php /media/temp/upload.png /media/image/evil.php \
    /vendor/autoload.php /vendor/lib/README.md /vendor-bin/cs/composer.json /bin/console \
    /engine/Library/Zend/Db.php /engine/Shopware/Kernel.php /engine/Shopware/Plugins/Default/Core/Foo/plugin.xml \
    /custom/plugins/Foo/plugin.xml /custom/plugins/Foo/Resources/config.xml /custom/plugins/Foo/Foo.php \
    /themes/Frontend/Foo/package.json /themes/Frontend/Foo/Gruntfile.js /themes/Frontend/Foo/frontend/index/index.tpl \
    /.env /.git/HEAD /.htaccess /config.php /config.php.dist /composer.json /composer.lock /README.md \
    /UPGRADE-5.7.md /nginx.conf.dist /autoload.php /docs/BACKEND-ARCHITEKTUR.md /tests/x.txt /build/x.txt \
    /snippets/frontend.ini /_sql/migrations/1.sql \
    /recovery/install/src/Foo.php /recovery/install/data/install.lock /recovery/update/data/state.json; do
    expect "$path" 404
done
expect /autodiscover/autodiscover.xml 403

if [ "$failed" -ne 0 ]; then
    echo "nginx.conf.dist: at least one check failed" >&2
    cat "$work/error.log" >&2 || true
    exit 1
fi
echo "nginx.conf.dist: all checks passed"
