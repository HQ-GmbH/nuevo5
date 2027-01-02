<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Unit\Components;

use Nuevo5\Components\Dbal\SerializedText;
use PHPUnit\Framework\TestCase;
use stdClass;

class SerializedTextTest extends TestCase
{
    public function testPackedValuesAreComplete(): void
    {
        foreach ([['a' => 'x😀y', '🎉' => ['b' => "\0ä"]], 'base64:abc', "no UTF-8 \xFF", false, null] as $value) {
            $stored = SerializedText::pack($value);
            static::assertSame(1, preg_match('/^[\x{0}-\x{FFFF}]*$/Du', $stored), 'The column can store it.');
            static::assertSame($value, SerializedText::unpack($stored));
        }
    }

    public function testValuesWithoutEmojisStayAsTheyWere(): void
    {
        $value = ['a' => 'Ärmel €', 'b' => 1];
        static::assertSame(serialize($value), SerializedText::pack($value));
        static::assertSame(serialize($value), SerializedText::encode($value));
        static::assertSame($value, SerializedText::unpack(serialize($value)));
    }

    public function testOnlyTheEmojisAreMissing(): void
    {
        static::assertSame(['a' => 'x y', 'b' => ['ä', 2, true]], unserialize(SerializedText::encode(['a' => 'x😀 y🎉', 'b' => ['ä', 2, true]])));
    }

    public function testKeysOfArrays(): void
    {
        $value = ['😀' => 1, 'a😀' => ['b🎉' => 2], 'a' => 3, 'a🎉' => 4, '7😀' => 5, 8 => 6];
        static::assertSame(['' => 1, 'a_' => ['b' => 2], 'a' => 3, 'a__' => 4, 7 => 5, 8 => 6], unserialize(SerializedText::encode($value)));
    }

    public function testBytesThatAreNoUtf8(): void
    {
        $value = unserialize(SerializedText::encode(['a' => "x\xFF😀y", "k\xFF🎉" => 1]));
        static::assertSame(['a' => 'x?y', 'k?' => 1], $value);
    }

    public function testDamagedValuesAndObjects(): void
    {
        foreach (['', 'base64:', 'base64:%', 'a:1:{s:1:"a";s:6:"x?y";}'] as $stored) {
            static::assertFalse(SerializedText::unpack($stored), $stored);
        }
        foreach ([serialize(new stdClass()), 'base64:' . base64_encode(serialize(new stdClass()))] as $stored) {
            static::assertNotInstanceOf(stdClass::class, SerializedText::unpack($stored));
        }
    }
}
