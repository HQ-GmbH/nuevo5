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

namespace Nuevo5\PluginMigration\Rule;

/**
 * Step of the nuevo5 roadmap (docs/ROADMAP.md, phase D) or other origin of a rule.
 */
enum Step: string
{
    case D1 = 'D1';
    case D2 = 'D2';
    case D3 = 'D3';
    case D4 = 'D4';
    case D5 = 'D5';
    case PHP = 'PHP';
    case NUEVO5 = 'nuevo5';

    public function label(): string
    {
        return match ($this) {
            self::D1 => 'D1 Doctrine ORM 3 / DBAL 4',
            self::D2 => 'D2 Symfony 7.4',
            self::D3 => 'D3 Smarty 4',
            self::D4 => 'D4 Zend Framework 1 (zf1-future)',
            self::D5 => 'D5 Monolog, Flysystem und weitere Bibliotheken',
            self::PHP => 'PHP 8.3 bis 8.5',
            self::NUEVO5 => 'Änderungen von nuevo5',
        };
    }
}
