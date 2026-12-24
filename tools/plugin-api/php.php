<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
 *
 * SPDX-License-Identifier: LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception
 *
 * Licensed under the GNU Affero General Public License, version 3, with the
 * nuevo5 plugin exception; see
 * LICENSES/LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception.txt and license.txt.
 * This program is distributed WITHOUT ANY WARRANTY; see license.txt.
 *
 * "Shopware" is a registered trademark of shopware AG. This project is
 * not an official product of shopware AG.
 */

declare(strict_types=1);

/*
 * Snapshot of the public interface of the plugin SDK (plugin-sdk/api/README.md):
 *
 *     php tools/plugin-api/php.php             compare the code with the snapshots, and these with the last release of
 *                                              the SDK
 *     php tools/plugin-api/php.php --write     write php.json, webhooks.json and storefront.json
 *     php tools/plugin-api/php.php --release   keep the snapshots as those of the current SDK version
 *
 * admin.json belongs to the TypeScript part: "npm run plugin-api" in admin-app/. Needs the Composer packages, but
 * neither a shop nor a database. Not part of release archives (.gitattributes).
 */

use Nuevo5\Tools\PluginApi\PluginApiCheck;

if (\PHP_SAPI !== 'cli') {
    exit(1);
}

require_once __DIR__ . '/../../vendor/autoload.php';
foreach (['ApiChanges', 'DocTypeVisitor', 'PhpSnapshot', 'PluginApiCheck', 'ReleaseRules', 'StorefrontSnapshot', 'WebhookSnapshot'] as $class) {
    require_once __DIR__ . '/' . $class . '.php';
}

$arguments = \array_slice($_SERVER['argv'] ?? [], 1);
$mode = $arguments[0] ?? '';
if (\count($arguments) > 1 || !\in_array($mode, ['', '--write', '--release'], true)) {
    fwrite(\STDERR, "Usage: php tools/plugin-api/php.php [--write|--release]\n");
    exit(2);
}

$check = new PluginApiCheck(\dirname(__DIR__, 2));
$problems = match ($mode) {
    '--write' => $check->write(),
    '--release' => $check->release(new DateTimeImmutable()),
    default => $check->check(),
};
if ($problems !== []) {
    fwrite(\STDERR, implode("\n\n", $problems) . "\n");
    if (getenv('GITHUB_ACTIONS') === 'true') {
        echo "::error title=Plugin SDK::The public interface for plugins has changed or is not complete. What to do is in the log of this step.\n";
    }
    exit(1);
}
foreach ($check->notes(new DateTimeImmutable()) as $note) {
    echo (getenv('GITHUB_ACTIONS') === 'true' ? '::warning title=Plugin SDK::' : 'Note: ') . $note . "\n";
}
echo match ($mode) {
    '--write' => "Written: php.json, webhooks.json and storefront.json in plugin-sdk/api/. Do not forget the note in changelog.d/ (plugin-sdk/api/README.md).\n",
    '--release' => "The snapshots are kept in plugin-sdk/api/released/. Commit the folder with the release.\n",
    default => "The snapshots in plugin-sdk/api/ are up to date.\n",
};
