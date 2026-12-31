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

namespace Shopware\Tests\Functional\Components\Api;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Resource\PaymentMethods;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * The template of a payment method has a fixed format.
 */
class PaymentMethodsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function createResource(): PaymentMethods
    {
        return new PaymentMethods();
    }

    #[DataProvider('invalidTemplates')]
    public function testInvalidTemplateIsRefused(mixed $template): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $rows = $connection->fetchAllAssociative('SELECT * FROM s_core_paymentmeans ORDER BY id');
        $resource = $this->paymentMethods();

        foreach (['template', 'Template'] as $field) {
            foreach ([
                static fn () => $resource->create(['name' => 'n5_marker', 'description' => 'n5', $field => $template]),
                static fn () => $resource->update((int) $rows[0]['id'], [$field => $template]),
            ] as $save) {
                try {
                    $save();
                    static::fail('The template was not refused');
                } catch (CustomValidationException $exception) {
                    static::assertStringContainsString('template', $exception->getMessage());
                }
            }
        }
        static::assertSame($rows, $connection->fetchAllAssociative('SELECT * FROM s_core_paymentmeans ORDER BY id'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidTemplates(): iterable
    {
        yield 'parent directory' => ['n5/../marker.tpl'];
        yield 'absolute path' => ['/marker.tpl'];
        yield 'other characters' => ['n5 marker.tpl'];
        yield 'list' => [['marker.tpl']];
    }

    public function testValidAndStoredTemplatesAreKept(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $resource = $this->paymentMethods();

        $payment = $resource->create(['name' => 'n5_marker', 'description' => 'n5', 'template' => 'n5/marker.tpl']);
        static::assertSame('n5/marker.tpl', $payment->getTemplate());
        $id = (int) $payment->getId();
        static::assertSame('', $resource->update($id, ['template' => ''])->getTemplate());

        // From an older version
        $connection->update('s_core_paymentmeans', ['template' => 'n5 marker.tpl'], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $payment = $resource->update($id, ['description' => 'n5 changed', 'template' => 'n5 marker.tpl']);
        static::assertSame(['n5 changed', 'n5 marker.tpl'], [$payment->getDescription(), $payment->getTemplate()]);
    }

    private function paymentMethods(): PaymentMethods
    {
        static::assertInstanceOf(PaymentMethods::class, $this->resource);
        $this->resource->setContainer($this->getContainer());

        return $this->resource;
    }
}
