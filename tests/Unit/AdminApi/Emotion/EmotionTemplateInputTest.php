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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use Nuevo5\AdminApi\Emotion\EmotionTemplates;
use Nuevo5\AdminApi\Http\ProblemException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Input of the templates of the shopping worlds.
 */
class EmotionTemplateInputTest extends TestCase
{
    public function testValidInput(): void
    {
        static::assertSame(['name' => 'Start', 'file' => 'start_2-b.tpl'], EmotionTemplates::check(['name' => ' Start ', 'file' => 'start_2-b.tpl'], null));
        // A file with a path from before the check does not block another name
        $stored = ['id' => 5, 'name' => 'Old', 'file' => 'sub/old.tpl'];
        static::assertSame(['name' => 'New', 'file' => 'sub/old.tpl'], EmotionTemplates::check(['name' => 'New'], $stored));
        static::assertSame(['name' => 'Old', 'file' => 'sub/old.tpl'], EmotionTemplates::check(['file' => 'sub/old.tpl'], $stored));
        static::assertSame(['name' => 'New', 'file' => ''], EmotionTemplates::check(['name' => 'New', 'file' => ''], ['id' => 5, 'name' => 'Old', 'file' => '']));
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalid')]
    public function testInvalidInput(array $body, string $field, string $code): void
    {
        try {
            EmotionTemplates::check($body, ['id' => 5, 'name' => 'Old', 'file' => 'sub/old.tpl']);
            static::fail('No error');
        } catch (ProblemException $problem) {
            static::assertSame([['field' => $field, 'code' => $code]], $problem->toArray()['errors'] ?? null);
        }
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown field' => [['protected' => true], 'protected', 'unknown'];
        yield 'empty name' => [['name' => ' '], 'name', 'required'];
        yield 'long name' => [['name' => str_repeat('ä', 256)], 'name', 'length'];
        yield 'emoji' => [['name' => "\u{1F600}"], 'name', 'characters'];
        yield 'path' => [['file' => 'sub/new.tpl'], 'file', 'format'];
        yield 'other directory' => [['file' => '../index.tpl'], 'file', 'format'];
        yield 'other file' => [['file' => 'index.php'], 'file', 'format'];
        yield 'line break' => [['file' => "a\n.tpl"], 'file', 'format'];
        yield 'long file' => [['file' => str_repeat('a', 101) . '.tpl'], 'file', 'format'];
    }
}
