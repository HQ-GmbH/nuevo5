<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2027-01-02; see CHANGELOG.md and the Git history for details.
 */

/** @var \Composer\Autoload\ClassLoader $autoloader */
$autoloader = require_once __DIR__ . '/../common/autoload.php';

\define('UPDATE_PATH', __DIR__);
$isManual = is_dir(SW_PATH . '/update-assets');
if ($isManual) {
    \define('UPDATE_IS_MANUAL', true);
    \define('UPDATE_FILES_PATH', '');
    \define('UPDATE_ASSET_PATH', SW_PATH . '/update-assets');
    \define('UPDATE_META_FILE', '');
} else {
    \define('UPDATE_IS_MANUAL', false);
    \define('UPDATE_FILES_PATH', SW_PATH . '/files/update/files');
    \define('UPDATE_ASSET_PATH', SW_PATH . '/files/update/update-assets');
    \define('UPDATE_META_FILE', SW_PATH . '/files/update/update.json');

    // Before and while the files are unpacked, the shop has an older version of these classes or none at all. Each one
    // comes from the package until it is at its place.
    foreach (['Nuevo5/Components/Dbal/', 'Shopware/Components/Migrations/'] as $directory) {
        $autoloader->addPsr4(str_replace('/', '\\', $directory), UPDATE_FILES_PATH . '/engine/' . $directory, true);
    }
}

use Nuevo5\Components\Dbal\SessionTimeZone;
use Shopware\Recovery\Update\Console\Application;
use Shopware\Recovery\Update\Utils;
use Symfony\Component\Console\Input\ArgvInput;

error_reporting(E_ERROR | E_WARNING | E_PARSE | E_NOTICE);
ini_set('display_errors', 1);

// The only place that sets the time zone: the database connection and the kernel of the shop, which starts later, follow PHP
SessionTimeZone::useZoneOfShop(Utils::getConfig(SW_PATH)['phpsettings'] ?? []);

if (PHP_SAPI === 'cli') {
    $input = new ArgvInput();
    $env = $input->getParameterOption(['--env', '-e'], 'production');

    $application = new Application($env);

    return $application->run($input);
}

$app = require __DIR__ . '/src/app.php';
$app->run();
