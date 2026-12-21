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

namespace Shopware\Tests\Unit\Components\Acl;

use Nuevo5\Components\Acl\ActionRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ActionRulesTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function spellings(): array
    {
        return [
            'camel case' => ['saveArticle'],
            'first letter' => ['SaveArticle'],
            'lower case' => ['savearticle'],
            'upper case' => ['SAVEARTICLE'],
            'underscore' => ['save_article'],
            'hyphen' => ['save-article'],
            'dot' => ['save.article'],
            'mixed' => ['_Save-_Article'],
        ];
    }

    #[DataProvider('spellings')]
    public function testSpellingDoesNotMatter(string $name): void
    {
        static::assertSame('savearticle', ActionRules::normalizeName($name));
        static::assertSame(['privilege' => 'save'], ActionRules::find(['saveArticle' => ['privilege' => 'save']], $name));
        static::assertSame(['privilege' => 'save'], ActionRules::find([$name => ['privilege' => 'save']], 'saveArticle'));
    }

    public function testMissingNameIsIndex(): void
    {
        $rules = ['index' => ['privilege' => 'read'], 'list' => ['privilege' => 'list']];

        static::assertSame(['privilege' => 'read'], ActionRules::find($rules, null));
        static::assertSame(['privilege' => 'read'], ActionRules::find($rules, ''));
        static::assertNull(ActionRules::find($rules, 'delete'));
    }

    public function testLastRuleOfAnActionApplies(): void
    {
        $rules = ['deleteItem' => ['privilege' => 'read'], 'delete_item' => ['privilege' => 'delete']];

        static::assertSame(['privilege' => 'delete'], ActionRules::find($rules, 'deleteItem'));
    }

    public function testGranting(): void
    {
        $isAllowed = static fn (array $rule): bool => ($rule['resource'] ?? null) === 'config' && $rule['privilege'] === 'update';
        $nothing = static fn (array $rule): bool => false;

        static::assertTrue(ActionRules::isGranted(['resource' => 'config', 'privilege' => 'update'], $isAllowed));
        static::assertFalse(ActionRules::isGranted(['resource' => 'config', 'privilege' => 'read'], $isAllowed));
        static::assertTrue(ActionRules::isGranted(['anyOf' => [['config', 'read'], ['config', 'update']]], $isAllowed));
        static::assertFalse(ActionRules::isGranted(['anyOf' => [['config', 'read'], ['order', 'update']]], $isAllowed));
        static::assertFalse(ActionRules::isGranted(['anyOf' => []], $isAllowed));
        static::assertTrue(ActionRules::isGranted(['signedIn' => true, 'privilege' => null], $nothing));
        static::assertFalse(ActionRules::isGranted(['signedIn' => false, 'privilege' => null], $nothing));
    }
}
