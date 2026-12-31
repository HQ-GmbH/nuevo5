#!/usr/bin/env bash
# nuevo5 – Copyright (c) 2026 HQ GmbH and contributors
# SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
#
# Shared part of check-nginx-config.sh and check-apache-config.sh, to be sourced: the test tree (stand-ins for
# shopware.php, the installer and files that must never be delivered), PHP as FastCGI server and the comparison of
# the answers. Expects $work (temporary directory), $root (document root in it), $port (web server) and $fcgi (PHP).

# Test tree: PHP files print who answered, all other files a marker that must not reach the client
file() { mkdir -p "$(dirname "$root/$1")"; printf '%s' "${2:-SECRET $1}" > "$root/$1"; }
file shopware.php '<?php if (isset($_GET["own-headers"])) { header("X-Frame-Options: DENY"); header("X-Content-Type-Options: nosniff"); header("Referrer-Policy: no-referrer"); } echo "FRONT ", $_SERVER["REQUEST_URI"];'
file recovery/install/index.php '<?php echo "INSTALL";'
file recovery/install/ping.php '<?php echo "PING";'
file recovery/install/check.php '<?php echo "CHECK";'
file recovery/install/src/Foo.php '<?php echo "EXECUTED";'
file recovery/install/data/install.lock
file recovery/install/assets/app.css 'PUBLIC'
file recovery/update/index.php '<?php echo "UPDATE";'
file recovery/install/templates/finish.php '<?php echo "EXECUTED";'
file recovery/update/data/state.json
file recovery/update/src/Utils.php '<?php echo "EXECUTED";'
file recovery/update/config/config.php '<?php echo "EXECUTED";'
file recovery/common/autoload.php '<?php echo "EXECUTED";'
file recovery/common/src/IOHelper.php '<?php echo "EXECUTED";'
file recovery/tests/bootstrap.php '<?php echo "EXECUTED";'
file update-assets/cleanup.txt
file update-assets/code.php '<?php echo "EXECUTED";'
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
file files/update/files/shopware.php '<?php echo "EXECUTED";'
file files/update/update.json
file media/image/a.png 'PUBLIC'
file media/image/b.svg '<svg xmlns="http://www.w3.org/2000/svg"/>'
file media/image/evil.php '<?php echo "EXECUTED";'
file media/image/evil.phtml '<?php echo "EXECUTED";'
file media/image/evil2.PHP '<?php echo "EXECUTED";'
file media/image/evil.pht '<?php echo "EXECUTED";'
file media/image/evil.shtml
file media/temp/upload.png
file vendor/autoload.php '<?php echo "EXECUTED";'
file vendor/lib/README.md
file vendor-bin/cs/composer.json
file bin/console
file engine/Library/Zend/Db.php '<?php echo "EXECUTED";'
file engine/Library/Zend/Locale/Data/de.xml
file engine/Library/ExtJs/ext-all.js 'PUBLIC'
file engine/Library/TinyMce/tiny_mce.js 'PUBLIC'
file engine/Library/TinyMce/themes/advanced/link.htm 'PUBLIC'
file engine/Library/TinyMce/evil.php '<?php echo "EXECUTED";'
file engine/Shopware/Kernel.php '<?php echo "EXECUTED";'
file engine/Shopware/Plugins/Default/Core/Foo/Bootstrap.php '<?php echo "EXECUTED";'
file engine/Shopware/Plugins/Default/Core/Foo/plugin.xml
file engine/Shopware/Plugins/Default/Core/Foo/plugin.png 'PUBLIC'
file custom/plugins/Foo/plugin.xml
file custom/plugins/Foo/Resources/config.xml
file custom/plugins/Foo/plugin.png 'PUBLIC'
file custom/plugins/Foo/Resources/acl.xml
file custom/plugins/Foo/Resources/admin/extension.json 'PUBLIC'
file custom/plugins/Foo/Resources/admin/index.js 'PUBLIC'
file custom/plugins/Foo/Resources/admin/main-Ab12.js 'PUBLIC'
file custom/plugins/Foo/Resources/admin/main-Ab12.js.map
file custom/plugins/Foo/Resources/admin/style.css 'PUBLIC'
file custom/project/Bar/Resources/admin/pages/page.js 'PUBLIC'
for extension in js mjs css json svg webp avif woff2; do
    file "custom/plugins/Foo/Resources/types/file.$extension" 'PUBLIC'
done
file custom/plugins/Foo/Resources/types/file.min.js 'PUBLIC'
file custom/plugins/Foo/README.md
file custom/project/Bar/docs/notes.MD
file custom/plugins/Foo/Foo.php '<?php echo "EXECUTED";'
file themes/Frontend/Responsive/Theme.php '<?php echo "EXECUTED";'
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
file CHANGELOG.md
file shop.sql
file backup.tar.gz
file shop.zip
file config.php.bak
file config.php~
file files/downloads/manual.zip 'PUBLIC'
file files/evil.php '<?php echo "EXECUTED";'
file files/evil.phtml '<?php echo "EXECUTED";'
file files/evil.pht '<?php echo "EXECUTED";'
file files/evil.shtml
file web/evil.php '<?php echo "EXECUTED";'
file web/evil.shtml
file custom/plugins/Foo/Foo.php.orig
file recovery/common/vendor/composer/installed.json
file sbom/composer.cdx.json
file docs/BACKEND-ARCHITEKTUR.md
file tools/x.txt
file plugin-sdk/admin/index.d.ts
file plugin-sdk/x.txt
file tests/x.txt
file build/x.txt
file snippets/frontend.ini
file _sql/migrations/1.sql
# Large enough for every server to compress it
text="$(printf 'PUBLIC %.0s' $(seq 500))"
file web/cache/1429684458_t22_text.css "$text"
file web/cache/1429684458_t22_text.js "$text"
file files/downloads/text.woff2 "$text"
file themes/Frontend/Foo/frontend/_public/src/img/text.svg "$text"
file custom/plugins/Foo/Resources/admin/text.json "$text"

# Starts PHP on 127.0.0.1:$fcgi: php-cgi, or PHP-FPM where only that is installed; sets $cgi_pid
start_php() {
    local php
    if php="$(command -v php-cgi)"; then
        PHP_FCGI_CHILDREN=2 "$php" -b "127.0.0.1:$fcgi" >/dev/null 2>&1 &
    elif php="$(compgen -c php-fpm | head -n 1)" && [ -n "$php" ]; then
        printf '[global]\nerror_log = %s\n[www]\nlisten = 127.0.0.1:%s\npm = static\npm.max_children = 2\n' "$work/fpm.log" "$fcgi" > "$work/fpm.conf"
        "$php" -n -F -y "$work/fpm.conf" >/dev/null 2>&1 &
    else
        echo "php-cgi is missing" >&2
        exit 1
    fi
    cgi_pid=$!
}

# A busy machine can need longer than a second, wait until all answer: wait_for <name>:<port> …
wait_for() {
    local name
    for name in "$@"; do
        for _ in $(seq 100); do
            (exec 3<>"/dev/tcp/127.0.0.1/${name#*:}") 2>/dev/null && continue 2
            sleep 0.2
        done
        echo "${name%:*} does not answer on port ${name#*:}" >&2
        exit 1
    done
}

failed=0
# expect <path> <status, or several as 403|404> [<body prefix>] [<header>]
expect() {
    local path="$1" status="$2" body="${3:-}" header="${4:-}" out code content
    out="$(curl -s -o "$work/body" -D "$work/head" -w '%{http_code}' "http://127.0.0.1:$port$path")"
    code="$out"
    content="$(cat "$work/body")"
    if [[ "|$status|" != *"|$code|"* ]]; then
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

# expect_header <path> <header> <value>: the header is sent exactly once and with this value
expect_header() {
    local path="$1" header="$2" value="$3" found
    curl -s -o /dev/null -D "$work/head" "http://127.0.0.1:$port$path"
    found="$(tr -d '\r' < "$work/head" | sed -n "s/^$header: *//Ip" | paste -sd'|' -)"
    if [ "$found" != "$value" ]; then
        echo "FAIL $path: $header '$found', expected '$value'"; failed=1; return
    fi
    echo "ok   $path: $header $value"
}

# expect_headers <base path>: the same security headers from both web servers, those of a page of the shop come first
expect_headers() {
    local path
    for path in "$1/" "$1/web/cache/1429684458_t22_s1.css" "$1/media/image/b.svg" "$1/media/image/a.png" "$1/composer.json"; do
        expect_header "$path" X-Frame-Options SAMEORIGIN
        expect_header "$path" X-Content-Type-Options nosniff
        expect_header "$path" Referrer-Policy strict-origin-when-cross-origin
    done
    expect_header "$1/page?own-headers=1" X-Frame-Options DENY
    expect_header "$1/page?own-headers=1" X-Content-Type-Options nosniff
    expect_header "$1/page?own-headers=1" Referrer-Policy no-referrer
}

# expect_encoding <path> <Accept-Encoding of the browser> <expected Content-Encoding, "-" for none>: also checks that
# caches in between are told about it and that the content is complete
expect_encoding() {
    local path="$1" accept="$2" expected="$3" found vary code
    code="$(curl -s -o "$work/body" -D "$work/head" -w '%{http_code}' -H "Accept-Encoding: $accept" "http://127.0.0.1:$port$path")"
    found="$(tr -d '\r' < "$work/head" | sed -n 's/^content-encoding: *//Ip' | paste -sd, -)"
    vary="$(tr -d '\r' < "$work/head" | sed -n 's/^vary: *//Ip' | paste -sd, -)"
    if [ "$code" != 200 ] || [ "${found:--}" != "$expected" ]; then
        echo "FAIL $path [$accept]: status $code, encoding '${found:--}', expected '$expected'"; failed=1; return
    fi
    if [ "$expected" != - ] && [ "$(grep -io 'accept-encoding' <<< "$vary" | wc -l)" -ne 1 ]; then
        echo "FAIL $path [$accept]: header 'Vary: $vary'"; failed=1; return
    fi
    if [ "$expected" = gzip ] && ! gzip -t < "$work/body" 2>/dev/null; then
        echo "FAIL $path [$accept]: no gzip content"; failed=1; return
    fi
    echo "ok   $path [$accept] → ${found:-uncompressed}"
}
