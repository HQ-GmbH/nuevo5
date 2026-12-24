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

namespace Shopware\Tests\Unit\Components\HttpCache;

use PHPUnit\Framework\TestCase;

/**
 * varnish.vcl.dist repeats two lists of the shop, see docs/handbuch/varnish.md
 */
class VarnishConfigurationTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../../';

    public function testIgnoredParametersAreThoseOfTheShop(): void
    {
        static::assertSame(1, preg_match('/regsuball\(req\.url, "\(\[\?&\]\)\(([^)]+)\)/', $this->read('varnish.vcl.dist'), $found));

        static::assertSame($this->defaults('ignored_url_parameters'), $this->sorted(explode('|', $found[1])));
    }

    public function testCookiesAreThoseOfTheShop(): void
    {
        static::assertGreaterThan(0, preg_match_all('/^\s*set req\.http\.X-Nuevo5-Context = .*\\\\s\*([a-z-]+)=\(/m', $this->read('varnish.vcl.dist'), $found));

        static::assertSame($this->defaults('cache_cookies'), $this->sorted($found[1]));
    }

    /**
     * @return list<string>
     */
    private function defaults(string $name): array
    {
        static::assertSame(1, preg_match('/^\s*\'' . $name . '\' => \[(.*?)\]/ms', $this->read('engine/Shopware/Configs/Default.php'), $found));
        preg_match_all('/\'([^\']+)\'/', $found[1], $values);

        return $this->sorted($values[1]);
    }

    /**
     * @param array<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        sort($values);

        return $values;
    }

    private function read(string $file): string
    {
        return (string) file_get_contents(self::ROOT . $file);
    }
}
