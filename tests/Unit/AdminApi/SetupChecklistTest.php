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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Setup\SetupChecklist;
use Nuevo5\AdminApi\Setup\SetupItems;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Setup checklist: what works without a database.
 */
class SetupChecklistTest extends TestCase
{
    /**
     * @param list<string> $names
     * @param list<string> $missing
     */
    #[DataProvider('pages')]
    public function testPagesAreFoundByTheirName(array $names, array $missing): void
    {
        static::assertSame($missing, SetupItems::missingPages($names));
    }

    /**
     * @return iterable<string, array{0: list<string>, 1: list<string>}>
     */
    public static function pages(): iterable
    {
        yield 'as installed' => [['Impressum', 'AGB', 'Datenschutz', 'Widerrufsrecht', 'Kontakt'], []];
        yield 'English' => [['Legal notice', 'Privacy policy', 'Terms and conditions', 'Right of withdrawal'], []];
        yield 'longer names' => [['Unser Impressum', 'Datenschutzerklärung', 'Allgemeine GESCHÄFTSBEDINGUNGEN', 'Widerruf & Rückgabe'], []];
        yield 'none' => [[], ['no_imprint', 'no_privacy', 'no_terms', 'no_withdrawal']];
        yield 'letters inside of a word' => [['Tragbares', 'Versand und Zahlung', 'Impressum'], ['no_privacy', 'no_terms', 'no_withdrawal']];
    }

    public function testPagesInSwitchedOffGroupsAreDrafts(): void
    {
        $groups = ['left' => 1, 'bottom' => '1', 'disabled' => '0'];
        foreach (['left', 'disabled|bottom', '', 'of-a-theme'] as $grouping) {
            static::assertTrue(SetupItems::isInMenu($grouping, $groups), $grouping);
        }
        static::assertFalse(SetupItems::isInMenu('disabled', $groups));
        static::assertFalse(SetupItems::isInMenu('|disabled|', $groups));
    }

    public function testExampleAddresses(): void
    {
        foreach (['info@example.com', 'a@shop.example.org', 'a@shop.test', ' INFO@EXAMPLE.COM '] as $address) {
            static::assertTrue(SetupItems::isExampleAddress($address), $address);
        }
        foreach (['info@myexample.com', 'example.com@shop.de', 'info@test.de', ''] as $address) {
            static::assertFalse(SetupItems::isExampleAddress($address), $address);
        }
    }

    public function testLogoOfTheThemeComesBeforeThatOfItsParents(): void
    {
        $parents = [1 => null, 2 => 1, 3 => 2];
        static::assertSame('own.png', SetupItems::logo(3, $parents, [3 => ['default' => 'a.png', 'value' => 'own.png'], 1 => ['default' => 'b.png']]));
        static::assertSame('a.png', SetupItems::logo(3, $parents, [3 => ['default' => 'a.png'], 1 => ['default' => 'b.png', 'value' => 'own.png']]));
        static::assertSame('own.png', SetupItems::logo(3, $parents, [1 => ['default' => 'b.png', 'value' => 'own.png']]));
        static::assertSame('', SetupItems::logo(1, $parents, [1 => ['default' => 'b.png', 'value' => '']]));
        static::assertNull(SetupItems::logo(3, $parents, []));
        static::assertNull(SetupItems::logo(1, [1 => 2, 2 => 1], []), 'themes that extend each other');
    }

    public function testLogoOfADocument(): void
    {
        foreach (['<p><img src="{media path=\'media/image/logo.png\'}" alt=""></p>', '<svg></svg>', '<b>My shop</b>', '{$logo}'] as $value) {
            static::assertTrue(SetupItems::showsLogo($value, ''), $value);
        }
        foreach (['', ' ', '<p>&nbsp;</p>', "<p><br>\n</p>"] as $value) {
            static::assertFalse(SetupItems::showsLogo($value, 'height: 20mm;'), $value);
        }
        static::assertTrue(SetupItems::showsLogo('', 'background: URL(media/image/logo.png)'));
    }

    public function testStatus(): void
    {
        static::assertSame(SetupChecklist::DONE, SetupChecklist::status(found: false, failed: false, skipped: true));
        static::assertSame(SetupChecklist::SKIPPED, SetupChecklist::status(found: true, failed: false, skipped: true));
        static::assertSame(SetupChecklist::OPEN, SetupChecklist::status(found: true, failed: true, skipped: false));
        static::assertSame(SetupChecklist::UNKNOWN, SetupChecklist::status(found: false, failed: true, skipped: false));
    }
}
