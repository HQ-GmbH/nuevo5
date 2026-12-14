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

namespace Shopware\Tests\Functional\Components\Model;

use Doctrine\DBAL\Connection;
use Doctrine\Deprecations\Deprecation;
use LogicException;
use Nuevo5\Components\Dbal\Connection as CoreConnection;
use PHPUnit\Framework\TestCase;
use Shopware\Models\Country\Country;
use Shopware\Tests\Functional\Helper\CoreBridgeGuard;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use TypeError;

/**
 * Bridge for plugins: setFirstResult()/setMaxResults() of the ORM and DBAL query builders of the core accept numeric
 * strings (Doctrine ORM 3 and DBAL 4: int only).
 */
class QueryBuilderResultLimitTest extends TestCase
{
    use ContainerTrait;

    public function testOrmQueryBuilderAcceptsNumericStrings(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_ORM_RESULT_LIMIT] ?? 0;

        // The functional tests forbid the bridge for the core (CoreBridgeGuard); here it is tested on purpose.
        $countries = CoreBridgeGuard::allow(function (): array {
            $builder = $this->getContainer()->get('models')->createQueryBuilder()
                ->select('country.id')
                ->from(Country::class, 'country')
                ->orderBy('country.id')
                ->setFirstResult('1')
                ->setMaxResults('2');
            static::assertSame(1, $builder->getFirstResult());
            static::assertSame(2, $builder->getMaxResults());

            return $builder->getQuery()->getArrayResult();
        });

        static::assertCount(2, $countries);
        static::assertSame($before + 2, Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_ORM_RESULT_LIMIT] ?? 0);
    }

    public function testDbalQueryBuilderAcceptsNumericStringsAndNullAsOffset(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_DBAL_RESULT_LIMIT] ?? 0;

        $ids = CoreBridgeGuard::allow(function (): array {
            $builder = $this->getCoreConnection()->createQueryBuilder()
                ->select('id')
                ->from('s_core_countries')
                ->orderBy('id')
                ->setFirstResult(null)
                ->setMaxResults('3');
            static::assertSame(0, $builder->getFirstResult());
            static::assertSame(3, $builder->getMaxResults());

            return $builder->executeQuery()->fetchFirstColumn();
        });

        static::assertCount(3, $ids);
        static::assertSame($before + 2, Deprecation::getTriggeredDeprecations()[CoreBridgeGuard::LINK_DBAL_RESULT_LIMIT] ?? 0);
    }

    public function testNonNumericValuesStillFail(): void
    {
        $this->expectException(TypeError::class);

        $this->getContainer()->get('models')->createQueryBuilder()->setMaxResults('all');
    }

    public function testCoreUseOfTheResultLimitBridgeFailsTheFunctionalTests(): void
    {
        $line = __LINE__ + 2;
        try {
            $this->getCoreConnection()->createQueryBuilder()->setFirstResult('5');
            static::fail('The guard did not reject the offset as string.');
        } catch (LogicException $e) {
            static::assertStringContainsString('of the DBAL query builder by ' . __FILE__ . ':' . $line, $e->getMessage());
        } finally {
            // Expected violation: do not let it fail the whole run.
            $violations = CoreBridgeGuard::takeViolations(__FILE__);
        }
        static::assertSame([__FILE__ . ':' . $line => 1], $violations);
    }

    private function getCoreConnection(): CoreConnection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(CoreConnection::class, $connection);

        return $connection;
    }
}
