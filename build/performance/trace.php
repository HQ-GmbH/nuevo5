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

// For a test shop: adds the calling place as a comment to every query, shown by "measure.py queries … --callers".
// Load it after prepend.php and set 'factory' => 'Nuevo5MeasurePdo' in the section "db" of config.php.
class Nuevo5MeasurePdo extends PDO
{
    public static function createPDO(array $config)
    {
        $pdo = new self(
            "mysql:host={$config['host']};port={$config['port']};dbname={$config['dbname']};charset={$config['charset']}",
            $config['username'],
            $config['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => true]
        );
        $pdo->exec('SET @@session.sql_mode = ""');

        return $pdo;
    }

    #[ReturnTypeWillChange]
    public function prepare($query, $options = [])
    {
        return parent::prepare($query . self::caller(), $options);
    }

    #[ReturnTypeWillChange]
    public function query($query, ...$arguments)
    {
        return parent::query($query . self::caller(), ...$arguments);
    }

    private static function caller(): string
    {
        $places = [];
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = str_replace('\\', '/', $frame['file'] ?? '');
            if ($file === '' || $file === __FILE__ || preg_match('#/vendor/|/engine/Library/(Zend|Enlight)/|Proxies?/|/Components/Dbal/#i', $file)) {
                continue;
            }
            $places[] = preg_replace('#[^\w/.-]#', '', basename(dirname($file)) . '/' . basename($file)) . '@' . ($frame['line'] ?? 0);
            if (count($places) === 5) {
                break;
            }
        }

        return ' /*@ ' . implode(' < ', $places) . ' */';
    }
}
