<?php
/**
 * Router of the web server built into PHP (start_server), only for development. As with the rules of .htaccess.dist it
 * delivers what a browser needs and no internal files.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-31; see CHANGELOG.md and the Git history for details.
 */
$file = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);

if (is_file($_SERVER['DOCUMENT_ROOT'] . $file)) {
    if (preg_match('#^/(shopware|recovery/install/(index|ping|check)|recovery/update/index)\.php$#D', $file) === 1) {
        return false;
    }

    $isPublic = preg_match('#^/((custom|engine/Library/(ExtJs|TinyMce)|engine/Shopware/Plugins|files/downloads|media|recovery/(common|install|update)/assets|templates|themes|web|\.well-known)/|[^/]+\.(html?|ico|png|svg|txt|webmanifest)$)#Di', $file) === 1;
    $isInternal = preg_match('#/\.(?!well-known/)|\.(ph(p\d?|tml|t|ar|ps)|shtml|tpl|ya?ml|ini|dist|neon|lock|md|map|sql|sh|log|bak|old|orig|save|swp)$|~$#Di', $file) === 1
        || preg_match('#^/(custom|engine)/.*\.xml$|^/media/temp/|^/eula[^/]*\.txt$|^/web/cache/(config_\d+\.json|all\.less)$|(/|^)composer\.json$|^/themes/.*(package(-lock)?\.json|Gruntfile\.js|all\.less|/node_modules/.*)$#Di', $file) === 1;
    if ($isPublic && !$isInternal) {
        return false;
    }

    http_response_code(404);
    echo 'Not found';

    return true;
}

$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . DIRECTORY_SEPARATOR . 'shopware.php';

require 'shopware.php';
