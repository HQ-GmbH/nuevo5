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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\OpenApi\OpenApiDescription;

/**
 * The test basis itself: what the modules rely on when they use the trait
 */
class AdminApiBehaviourTest extends TestCase
{
    use AdminApiBehaviour;

    private ?OpenApiDescription $description = null;

    /**
     * Modules with endpoints for every signed-in user and with placeholders that are no numbers
     */
    #[DataProvider('modules')]
    public function testRoutesNeedPrivileges(string $module): void
    {
        $this->assertRoutesNeedPrivileges($module);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function modules(): iterable
    {
        yield 'only endpoints for every signed-in user' => ['core'];
        yield 'hash in the path' => ['article-import-export'];
        yield 'fixed words in the path' => ['datev'];
    }

    public function testAnswerThatIsNotDescribedFails(): void
    {
        $this->signIn();
        $this->requestJson(200, 'GET', '/v1/me');

        $this->description = new OpenApiDescription(['paths' => ['/v1/me' => ['get' => ['responses' => [
            200 => ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['user' => ['type' => 'object']]]]]],
        ]]]]]);
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('$.csrfToken: property is not described');
        $this->requestJson(200, 'GET', '/v1/me');
    }

    public function testUserHasOnlyTheGivenPrivileges(): int
    {
        $id = $this->signInWithPrivileges(['customer' => ['read']]);
        $this->requestJson(200, 'GET', '/v1/customers');
        $this->requestJson(403, 'GET', '/v1/customers/1');
        $this->requestJson(403, 'GET', '/v1/orders');

        return $id;
    }

    #[Depends('testUserHasOnlyTheGivenPrivileges')]
    public function testNothingIsLeftOfTheTestBefore(int $id): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertFalse($connection->fetchOne('SELECT id FROM s_core_auth WHERE id = ?', [$id]));
        static::assertFalse($connection->fetchOne("SELECT id FROM s_core_auth_roles WHERE name LIKE 'n5\\_test\\_%'"));
        $this->requestJson(401, 'GET', '/v1/customers');
    }

    protected function openApiDescription(): OpenApiDescription
    {
        return $this->description ?? OpenApiDescription::fromFile();
    }
}
