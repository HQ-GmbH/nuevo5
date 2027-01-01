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

namespace Shopware\Tests\Functional\Bundle\MediaBundle;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Media\MediaReferenceScanner;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Field\IntegerField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * Media in the tables of content types. Creates a table of its own, which cannot be rolled back.
 */
class MediaReferenceScannerTest extends TestCase
{
    use ContainerTrait;

    private const TABLE = 's_custom_n5scan';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
        $this->connection->executeStatement('CREATE TABLE ' . self::TABLE . ' (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, picture INT NULL, gallery VARCHAR(255) NULL, year INT NULL, content TEXT NULL, settings LONGBLOB NULL)');
        $this->connection->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (id, picture, gallery, year, content, settings) VALUES (5, 815, ?, 2020, ?, ?)',
            ['|816|817|', '<img src="media/image/towel.jpg">', '{"backgroundMediaId":818}']
        );
    }

    protected function tearDown(): void
    {
        $this->connection->executeStatement('DROP TABLE ' . self::TABLE);
    }

    public function testFieldsOfAKnownType(): void
    {
        $type = new Type();
        $type->setInternalName('n5scan');
        $fields = [];
        foreach (['picture' => new MediaField(), 'gallery' => new MediaGrid(), 'year' => new IntegerField()] as $name => $fieldType) {
            $field = new Field();
            $field->setName($name);
            $field->setType($fieldType);
            $fields[] = $field;
        }
        $type->setFields($fields);
        $types = static::createStub(TypeProvider::class);
        $types->method('getTypes')->willReturn(['n5scan' => $type]);

        $found = (new MediaReferenceScanner($this->connection, $types))->scan(self::TABLE, []);
        static::assertEqualsCanonicalizing([815, 816, 817, 818], $found['ids'], 'not the year');
        static::assertContains('towel', $found['stems']);
        static::assertNull($found['next']);
    }

    /**
     * PHP names the class of such a field after the one it extends.
     */
    public function testFieldOfAPluginWithoutClassName(): void
    {
        $field = new Field();
        $field->setName('year');
        $field->setType(new class() extends IntegerField {
        });
        $type = new Type();
        $type->setInternalName('n5scan');
        $type->setFields([$field]);
        $types = static::createStub(TypeProvider::class);
        $types->method('getTypes')->willReturn(['n5scan' => $type]);

        static::assertContains(2020, (new MediaReferenceScanner($this->connection, $types))->scan(self::TABLE, [])['ids']);
    }

    /**
     * E.g. of a plugin that is not active: every number may be a medium.
     */
    public function testEveryNumberOfAnUnknownType(): void
    {
        $scanner = new MediaReferenceScanner($this->connection);

        static::assertContains(self::TABLE, $scanner->tables());
        static::assertNotContains('s_media', $scanner->tables());
        static::assertEqualsCanonicalizing([815, 816, 817, 818, 2020], $scanner->scan(self::TABLE, [])['ids']);
    }
}
