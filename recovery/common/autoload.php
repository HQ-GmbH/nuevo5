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
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    $template = '%s: ';
    if (PHP_SAPI !== 'cli') {
        $template = '<h2>%s</h2>';
        header('Content-type: text/html; charset=utf-8', true, 503);
    }

    echo sprintf($template, 'Error');
    echo 'Run "composer install --working-dir=' . __DIR__ . '" or "composer install" in the directory ' .
        __DIR__ . " from the command line to install the required dependencies for the nuevo5 installer and updater\n";

    echo sprintf($template, 'Fehler');
    echo 'Führe zuerst "composer install --working-dir=' . __DIR__ . '" oder "composer install" im Verzeichnis ' .
        __DIR__ . " aus. Das installiert die Pakete, die Installer und Updater von nuevo5 brauchen.\n";

    exit(1);
}

\define('SW_PATH', realpath(__DIR__ . '/../../'));

/** @var \Composer\Autoload\ClassLoader $autoloader */
$autoloader = require_once __DIR__ . '/vendor/autoload.php';

$autoloader->addPsr4(
    'Shopware\\Components\\Migrations\\',
    SW_PATH . '/engine/Shopware/Components/Migrations/'
);

// The updater gives the database the same time zone as the shop
$autoloader->addPsr4(
    'Nuevo5\\Components\\Dbal\\',
    SW_PATH . '/engine/Nuevo5/Components/Dbal/'
);

// The updater and the backend agree on the configuration file
$autoloader->addPsr4(
    'Nuevo5\\Components\\Update\\',
    SW_PATH . '/engine/Nuevo5/Components/Update/'
);

// config.php may name constants of this class for "trustedheaderset". An older vendor/ of the shop is no problem.
$autoloader->addPsr4(
    'Symfony\\Component\\HttpFoundation\\',
    SW_PATH . '/vendor/symfony/http-foundation/'
);

return $autoloader;
