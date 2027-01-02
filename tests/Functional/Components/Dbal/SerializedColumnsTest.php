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

namespace Shopware\Tests\Functional\Components\Dbal;

use Doctrine\DBAL\Connection;
use Enlight_Components_Cron_Adapter_DBAL;
use Enlight_Components_Cron_Job;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ConfigWriter;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Config\Element;
use Shopware\Models\Mail\Mail;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Serialized values with an emoji stay readable in columns that cannot store it: at most the emoji is missing.
 */
class SerializedColumnsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testSettings(): void
    {
        $writer = $this->getContainer()->get(ConfigWriter::class);
        $writer->save('shopName', 'n5 😀 shop');
        static::assertSame('n5  shop', $writer->get('shopName'));

        $models = $this->getContainer()->get(ModelManager::class);
        $element = $models->getRepository(Element::class)->findOneBy(['name' => 'shopName']);
        static::assertInstanceOf(Element::class, $element);
        $element->setValue(['n5 😀']);
        $models->flush();
        $models->clear();
        static::assertSame(['n5 '], $models->getRepository(Element::class)->findOneBy(['name' => 'shopName'])?->getValue());
    }

    public function testContextOfTheLastMail(): void
    {
        $models = $this->getContainer()->get(ModelManager::class);
        $mail = $models->getRepository(Mail::class)->findOneBy(['name' => 'sORDER']);
        static::assertInstanceOf(Mail::class, $mail);
        $mail->setContext(['sName' => 'n5 😀', 'sOrder' => 'ä']);
        $models->flush();
        $models->clear();
        static::assertSame(['sName' => 'n5 ', 'sOrder' => 'ä'], $models->getRepository(Mail::class)->findOneBy(['name' => 'sORDER'])?->getContext());
    }

    public function testErrorOfACronjob(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $adapter = new Enlight_Components_Cron_Adapter_DBAL($connection);
        $id = (int) $connection->fetchOne('SELECT id FROM s_crontab ORDER BY id LIMIT 1');
        $job = $adapter->getJobById($id);
        static::assertInstanceOf(Enlight_Components_Cron_Job::class, $job);
        $job->setData(['error' => 'n5 😀']);
        $adapter->updateJob($job);
        static::assertSame(['error' => 'n5 '], (new Enlight_Components_Cron_Adapter_DBAL($connection))->getJobById($id)?->getData());
    }

    /**
     * The types "array" and "object" store every character, which these columns cannot.
     */
    public function testEntitiesUseTheTypesForTheirColumns(): void
    {
        $narrow = $this->getContainer()->get(Connection::class)->fetchFirstColumn(
            "SELECT LOWER(CONCAT(TABLE_NAME, '.', COLUMN_NAME)) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND CHARACTER_SET_NAME IN ('utf8', 'utf8mb3')"
        );
        $columns = [];
        foreach ($this->getContainer()->get(ModelManager::class)->getMetadataFactory()->getAllMetadata() as $entity) {
            foreach ($entity->getFieldNames() as $field) {
                if (\in_array($entity->getTypeOfField($field), ['array', 'object'], true)) {
                    $columns[] = strtolower($entity->getTableName() . '.' . $entity->getColumnName($field));
                }
            }
        }
        static::assertContains('s_core_config_elements.options', $columns);
        static::assertSame([], array_values(array_intersect($columns, $narrow)));
    }
}
