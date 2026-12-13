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

namespace Shopware\Tests\Functional\_sql\migrations;

use Doctrine\DBAL\Connection;
use Migrations_Migration3014;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\MigrationTestTrait;

class Migrations_Migration3014Test extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use MigrationTestTrait;

    private const MIGRATION_NUMBER = 3014;

    private const FIXTURE = __DIR__ . '/fixtures/migration3014-delivered-google-templates.json';

    public function testInstallationDataContainsTheCorrectedTemplates(): void
    {
        $this->loadMigration();
        $connection = $this->getConnection();

        static::assertSame(
            ['header' => Migrations_Migration3014::TEXT_HEADER, 'body' => Migrations_Migration3014::TEXT_BODY, 'footer' => Migrations_Migration3014::TEXT_FOOTER],
            $connection->fetchAssociative('SELECT `header`, `body`, `footer` FROM s_export WHERE id = 1')
        );
        static::assertSame(
            ['header' => Migrations_Migration3014::XML_HEADER, 'body' => Migrations_Migration3014::XML_BODY, 'footer' => Migrations_Migration3014::XML_FOOTER],
            $connection->fetchAssociative('SELECT `header`, `body`, `footer` FROM s_export WHERE id = 15')
        );
    }

    public function testDeliveredHashesMatchTheDeliveredTemplates(): void
    {
        $this->loadMigration();
        $delivered = $this->getDeliveredTemplates();

        foreach (['text' => Migrations_Migration3014::DELIVERED_TEXT, 'xml' => Migrations_Migration3014::DELIVERED_XML] as $type => $hashes) {
            static::assertSame($hashes['header'], [hash('sha256', $delivered[$type]['header'])]);
            static::assertSame($hashes['footer'], [hash('sha256', $delivered[$type]['footer'])]);
            static::assertSame($hashes['body'], [
                hash('sha256', $delivered[$type]['body']),
                hash('sha256', $this->withThumbnailSize4($delivered[$type]['body'])),
            ]);
        }
    }

    public function testMigrationUpdatesUnchangedDeliveredTemplates(): void
    {
        $delivered = $this->getDeliveredTemplates();

        // Delivered state of the installation data (text) and of migration 212 (XML, thumbnail size 4)
        $this->setTemplate(1, $delivered['text']['header'], $delivered['text']['body'], $delivered['text']['footer']);
        $this->setTemplate(15, $delivered['xml']['header'], $this->withThumbnailSize4($delivered['xml']['body']), $delivered['xml']['footer']);

        $this->runMigration();

        static::assertSame(
            ['header' => Migrations_Migration3014::TEXT_HEADER, 'body' => Migrations_Migration3014::TEXT_BODY, 'footer' => Migrations_Migration3014::TEXT_FOOTER],
            $this->getTemplate(1)
        );
        static::assertSame(
            ['header' => Migrations_Migration3014::XML_HEADER, 'body' => Migrations_Migration3014::XML_BODY, 'footer' => Migrations_Migration3014::XML_FOOTER],
            $this->getTemplate(15)
        );
    }

    public function testMigrationKeepsTemplatesChangedByTheShopOperator(): void
    {
        $delivered = $this->getDeliveredTemplates();

        // Changed by the shop operator: the text template in the body, the XML template only in the footer
        $changedTextBody = str_replace('Neu{#S#}', 'neu{#S#}', $delivered['text']['body']);
        static::assertNotSame($delivered['text']['body'], $changedTextBody);
        $this->setTemplate(1, $delivered['text']['header'], $changedTextBody, $delivered['text']['footer']);
        $changedXmlFooter = $delivered['xml']['footer'] . "\n";
        $this->setTemplate(15, $delivered['xml']['header'], $delivered['xml']['body'], $changedXmlFooter);

        $this->runMigration();

        static::assertSame(
            ['header' => $delivered['text']['header'], 'body' => $changedTextBody, 'footer' => $delivered['text']['footer']],
            $this->getTemplate(1)
        );
        static::assertSame(
            ['header' => $delivered['xml']['header'], 'body' => $delivered['xml']['body'], 'footer' => $changedXmlFooter],
            $this->getTemplate(15)
        );
    }

    private function runMigration(): void
    {
        $migration = $this->loadMigration();
        $migration->up('update');
        foreach ($migration->getSql() as $sql) {
            $this->getConnection()->executeStatement($sql);
        }
    }

    private function loadMigration(): Migrations_Migration3014
    {
        // loads the migration file, which declares the class and its constants
        $migration = $this->getMigration($this->createPDOConnection(), self::MIGRATION_NUMBER);
        static::assertInstanceOf(Migrations_Migration3014::class, $migration);

        return $migration;
    }

    /**
     * @return array{text: array{header: string, body: string, footer: string}, xml: array{header: string, body: string, footer: string}}
     */
    private function getDeliveredTemplates(): array
    {
        /** @var array{text: array{header: string, body: string, footer: string}, xml: array{header: string, body: string, footer: string}} $delivered */
        $delivered = json_decode((string) file_get_contents(self::FIXTURE), true, 512, JSON_THROW_ON_ERROR);

        return $delivered;
    }

    private function withThumbnailSize4(string $body): string
    {
        $changed = str_replace('{$sArticle.image|image:1}', '{$sArticle.image|image:4}', $body);
        static::assertNotSame($body, $changed);

        return $changed;
    }

    private function setTemplate(int $id, string $header, string $body, string $footer): void
    {
        $this->getConnection()->executeStatement(
            'UPDATE s_export SET `header` = ?, `body` = ?, `footer` = ? WHERE id = ?',
            [$header, $body, $footer, $id]
        );
    }

    /**
     * @return array<string, mixed>|false
     */
    private function getTemplate(int $id)
    {
        return $this->getConnection()->fetchAssociative('SELECT `header`, `body`, `footer` FROM s_export WHERE id = ?', [$id]);
    }

    private function getConnection(): Connection
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
