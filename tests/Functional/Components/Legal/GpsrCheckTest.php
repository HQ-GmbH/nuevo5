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

namespace Shopware\Tests\Functional\Components\Legal;

use Doctrine\DBAL\Connection;
use Nuevo5\Commands\GpsrCheckCommand;
use Nuevo5\Components\Legal\GpsrCheck;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Report of articles with missing manufacturer details (roadmap R4, Art. 19 Regulation (EU) 2023/988).
 */
class GpsrCheckTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
        // Isolate the test from demo data: no other active article counts
        $this->connection->executeStatement('UPDATE s_articles SET active = 0');
    }

    public function testCompleteManufacturerIsNotReported(): void
    {
        $this->article('Komplett', $this->manufacturer('Komplett GmbH', 'Weg 1, 12345 Ort', 'a@example.invalid'));

        static::assertSame(0, (new GpsrCheck($this->connection))->countArticles());
    }

    public function testMissingAddressAndEmailAreReported(): void
    {
        $id = $this->article('Ohne Angaben', $this->manufacturer('Leer GmbH', '', null));

        $articles = (new GpsrCheck($this->connection))->findArticles();

        static::assertCount(1, $articles);
        static::assertSame($id, $articles[0]['articleId']);
        static::assertSame(['address', 'email'], $articles[0]['missing']);
    }

    public function testResponsiblePersonIsRequiredOutsideTheEuOnly(): void
    {
        $inside = $this->manufacturer('EU GmbH', 'Weg 1', 'a@example.invalid');
        $outside = $this->manufacturer('Drittland Ltd', 'Road 1', 'b@example.invalid', outsideEu: true);
        $this->article('EU', $inside);
        $outsideArticle = $this->article('Drittland', $outside);

        $articles = (new GpsrCheck($this->connection))->findArticles();

        static::assertCount(1, $articles);
        static::assertSame($outsideArticle, $articles[0]['articleId']);
        static::assertSame(['responsiblePerson'], $articles[0]['missing']);
    }

    public function testArticleWithoutManufacturerIsReportedAndInactiveIsNot(): void
    {
        $noManufacturer = $this->article('Ohne Hersteller', null);
        $this->article('Inaktiv', null, active: false);

        $articles = (new GpsrCheck($this->connection))->findArticles();

        static::assertCount(1, $articles);
        static::assertSame($noManufacturer, $articles[0]['articleId']);
        static::assertContains('manufacturer', $articles[0]['missing']);
    }

    public function testOptionIsOffByDefault(): void
    {
        static::assertFalse((new GpsrCheck($this->connection))->isActive());
    }

    public function testCommandReportsAndOnlyFailsOnRequest(): void
    {
        $this->article('Ohne Angaben', $this->manufacturer('Leer GmbH', '', null));
        $command = $this->getContainer()->get(GpsrCheckCommand::class);

        $tester = new CommandTester($command);
        static::assertSame(0, $tester->execute([]));
        static::assertStringContainsString('Ohne Angaben', $tester->getDisplay());
        static::assertStringContainsString('1 active article(s)', $tester->getDisplay());

        static::assertSame(1, $tester->execute(['--fail-on-missing' => true]));

        $tester->execute(['--json' => true]);
        $json = json_decode($tester->getDisplay(), true, 512, JSON_THROW_ON_ERROR);
        static::assertSame(1, $json['total']);
    }

    private function manufacturer(string $name, string $address, ?string $email, bool $outsideEu = false): int
    {
        $this->connection->insert('s_articles_supplier', ['name' => $name, 'img' => '', 'link' => '', 'changed' => '2026-12-18 00:00:00']);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_supplier_attributes', [
            'supplierID' => $id,
            'nuevo5_gpsr_address' => $address,
            'nuevo5_gpsr_email' => $email,
            'nuevo5_gpsr_outside_eu' => $outsideEu ? 1 : 0,
        ]);

        return $id;
    }

    private function article(string $name, ?int $manufacturerId, bool $active = true): int
    {
        $this->connection->insert('s_articles', [
            'supplierID' => $manufacturerId,
            'name' => $name,
            'active' => $active ? 1 : 0,
            'changetime' => '2026-12-18 00:00:00',
            'pricegroupActive' => 0,
            'laststock' => 0,
            'crossbundlelook' => 0,
            'notification' => 0,
            'template' => '',
            'mode' => 0,
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
