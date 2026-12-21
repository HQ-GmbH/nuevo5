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

use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use PHPUnit\Framework\TestCase;

class ChangeGuardTest extends TestCase
{
    public function testFingerprint(): void
    {
        $value = ChangeGuard::fingerprint(['name' => 'Größe', 'shops' => [1, 2], 'options' => ['a' => 1, 'b' => null]]);
        static::assertMatchesRegularExpression('/^h:[0-9a-f]{16}$/D', $value);
        static::assertSame($value, ChangeGuard::fingerprint(['options' => ['b' => null, 'a' => 1], 'shops' => [1, 2], 'name' => 'Größe']), 'order of the keys');
        static::assertNotSame($value, ChangeGuard::fingerprint(['name' => 'Größe', 'shops' => [2, 1], 'options' => ['a' => 1, 'b' => null]]), 'order of a list');
        static::assertStringStartsWith('h:', ChangeGuard::fingerprint(['name' => "\xff"]));
    }

    public function testCheck(): void
    {
        static::assertSame(['name' => 'x'], ChangeGuard::check('h:1', ['changed' => 'h:1', 'name' => 'x']));
        static::assertSame(['name' => 'x'], ChangeGuard::check('h:1', ['changed' => 'h:0', 'force' => true, 'name' => 'x']));
        static::assertSame([], ChangeGuard::check(null, ['changed' => null]));

        $conflict = $this->problem('h:2', ['changed' => 'h:1']);
        static::assertSame([409, 'changed', 'h:2'], [$conflict['status'], $conflict['code'], $conflict['changed']]);
        static::assertSame(409, $this->problem('h:2', ['changed' => null])['status']);
        foreach ([['name' => 'x'], ['changed' => 5], ['changed' => 'h:1', 'force' => 1]] as $body) {
            static::assertSame(400, $this->problem('h:1', $body)['status']);
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed>
     */
    private function problem(?string $stored, array $body): array
    {
        try {
            ChangeGuard::check($stored, $body);
        } catch (ProblemException $exception) {
            return $exception->toArray();
        }
        static::fail('accepted');
    }
}
