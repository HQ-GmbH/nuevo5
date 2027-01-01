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

use Nuevo5\Components\Acl\EntityAccess;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Vote;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Customer\Group;
use Shopware\Models\Dispatch\Dispatch;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Status;
use Shopware\Models\User\User;

class EntityAccessTest extends TestCase
{
    public function testEntityRightsUseTheLongestMatch(): void
    {
        static::assertNull(EntityAccess::entityRights(Article::class));
        static::assertSame([['vote', 'read'], ['article', 'read']], EntityAccess::entityRights(Vote::class));
        static::assertSame([['usermanager', 'read']], EntityAccess::entityRights(User::class));
        static::assertContains(['customer', 'read'], EntityAccess::entityRights(Customer::class) ?? []);
        static::assertNull(EntityAccess::entityRights(Group::class));
        static::assertContains(['order', 'read'], EntityAccess::entityRights(Order::class) ?? []);
        static::assertNull(EntityAccess::entityRights(Status::class));
    }

    public function testSpellingOfAnEntityDoesNotMatter(): void
    {
        static::assertSame([['usermanager', 'read']], EntityAccess::entityRights('\\shopware\\MODELS\\user\\USER'));
        static::assertTrue(EntityAccess::isProtectedField('\\shopware\\MODELS\\user\\USER', 'user.passWord'));
    }

    public function testUnknownCoreEntitiesNeedTheConfigurationRight(): void
    {
        static::assertSame([['config', 'read']], EntityAccess::entityRights('Shopware\\Models\\Unknown\\Entity'));
    }

    public function testEntitiesOfPluginsAreNotRestricted(): void
    {
        static::assertNull(EntityAccess::entityRights('MyPlugin\\Models\\Item'));
        static::assertFalse(EntityAccess::isProtectedField('MyPlugin\\Models\\Item', 'password'));
        static::assertSame(['password' => 'x'], EntityAccess::removeProtectedFields('MyPlugin\\Models\\Item', ['password' => 'x']));
    }

    public function testEntityNames(): void
    {
        static::assertTrue(EntityAccess::isValidEntityName(User::class));
        static::assertFalse(EntityAccess::isValidEntityName(''));
        static::assertFalse(EntityAccess::isValidEntityName('Shopware\\Models\\User\\User user'));
        static::assertFalse(EntityAccess::isValidEntityName("Shopware\\Models\\User\\User\n"));
    }

    public function testProtectedFieldsAreRemovedAtAllLevels(): void
    {
        $rows = [
            ['id' => 1, 'hashPassword' => 'x', 'name' => 'A', 'paymentData' => [['iban' => 'x', 'bankName' => 'Bank']]],
        ];

        static::assertSame(
            [['id' => 1, 'name' => 'A', 'paymentData' => [['bankName' => 'Bank']]]],
            EntityAccess::removeProtectedFields(Customer::class, $rows)
        );
    }

    public function testTemporaryIdIsProtected(): void
    {
        static::assertTrue(EntityAccess::isProtectedField(Order::class, 'orders.temporaryId'));
        static::assertSame([['id' => 9]], EntityAccess::removeProtectedFields(Order::class, [['id' => 9, 'temporaryId' => 'x']]));
    }

    public function testOwnSqlOfShippingMethodsIsProtected(): void
    {
        static::assertSame([['id' => 9, 'name' => 'A']], EntityAccess::removeProtectedFields(Dispatch::class, [['id' => 9, 'name' => 'A', 'bindSql' => 'x', 'calculationSql' => null]]));
        static::assertTrue(EntityAccess::isProtectedField(Dispatch::class, 'entity.bindSql'));
        $name = ['property' => 'name', 'value' => 'A'];
        static::assertSame([$name], EntityAccess::removeProtectedConditions(Dispatch::class, [['property' => 'dispatches.bindSql', 'value' => 'b%'], $name]));
        static::assertSame(['name' => 'A'], EntityAccess::removeProtectedConditions(Dispatch::class, ['bindSql' => 'b%', 'name' => 'A']));
        static::assertSame([], EntityAccess::removeProtectedConditions(Dispatch::class, 'bindSql'));
    }

    public function testAttributeRights(): void
    {
        static::assertSame([['article', 'read']], EntityAccess::attributeRights('s_articles_attributes', false));
        static::assertSame([['article', 'save']], EntityAccess::attributeRights('S_Articles_Attributes ', true));
        static::assertSame([['customer', 'create'], ['customer', 'update']], EntityAccess::attributeRights('s_user_attributes', true));
        static::assertNull(EntityAccess::attributeRights('s_plugin_example_attributes', true));
    }

    public function testTranslationRights(): void
    {
        static::assertSame([['article', 'save']], EntityAccess::translationRights('article', true));
        static::assertSame([['shipping', 'read']], EntityAccess::translationRights('config_dispatch', false));
        static::assertSame([['article', 'save']], EntityAccess::translationRights('ARTICLE', true));
        static::assertSame([['config', 'update']], EntityAccess::translationRights('ärticle', true));
        static::assertNull(EntityAccess::translationRights('my_plugin_type', true));
    }

    public function testTranslationsOfAttributesNeedTheRightsOfTheAttributes(): void
    {
        $tables = (new ReflectionClassConstant(EntityAccess::class, 'ATTRIBUTE_TABLES'))->getValue();
        static::assertIsArray($tables);
        static::assertNotEmpty($tables);

        foreach (array_keys($tables) as $table) {
            foreach ([true, false] as $write) {
                $rights = EntityAccess::translationRights((string) $table, $write);
                static::assertNotNull($rights, (string) $table);
                static::assertSame(EntityAccess::attributeRights((string) $table, $write), $rights);
            }
        }
        static::assertSame([['article', 'save']], EntityAccess::translationRights('S_Articles_Attributes ', true));
        static::assertNull(EntityAccess::translationRights('s_plugin_example_attributes', true));
    }
}
