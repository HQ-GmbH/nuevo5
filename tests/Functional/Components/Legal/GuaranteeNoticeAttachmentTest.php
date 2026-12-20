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
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Enlight_Event_Handler_Default;
use Nuevo5\Components\Legal\GuaranteeNoticeAttachment;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Config;
use Zend_Mail;

/**
 * Guarantee notice and labels as PDF with the order confirmation (roadmap R2): migration 3166, rendering with the
 * core PDF renderer and the order mail filter.
 */
class GuaranteeNoticeAttachmentTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const NOTICE = 'media/image/nuevo5-test-guarantee-notice.png';

    private const LABEL = 'media/image/nuevo5-test-guarantee-label.png';

    private const SWITCHES = ['nuevo5GuaranteeNoticeOrderMail', 'nuevo5GuaranteeNoticeActive', 'nuevo5GuaranteeLabelActive', 'nuevo5GuaranteeNoticeImage'];

    private Connection $connection;

    private Shopware_Components_Config $config;

    private MediaServiceInterface $media;

    /**
     * @var array<string, mixed>
     */
    private array $previous = [];

    private ?Enlight_Event_Handler_Default $listener = null;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $config = $this->getContainer()->get('config');
        static::assertInstanceOf(Shopware_Components_Config::class, $config);
        $this->config = $config;
        $media = $this->getContainer()->get(MediaServiceInterface::class);
        static::assertInstanceOf(MediaServiceInterface::class, $media);
        $this->media = $media;

        foreach (self::SWITCHES as $name) {
            $this->previous[$name] = $this->config->get($name);
        }

        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);
        $this->media->write(self::NOTICE, $png);
        $this->media->write(self::LABEL, $png);
    }

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            $this->events()->removeListener($this->listener);
        }
        foreach ($this->previous as $name => $value) {
            $this->config->offsetSet($name, $value);
        }
        foreach ([self::NOTICE, self::LABEL] as $path) {
            if ($this->media->has($path)) {
                $this->media->delete($path);
            }
        }
        parent::tearDown();
    }

    public function testMigrationAddsSwitchAndSnippets(): void
    {
        $value = $this->connection->fetchOne("SELECT `value` FROM s_core_config_elements WHERE `name` = 'nuevo5GuaranteeNoticeOrderMail'");
        static::assertSame('b:1;', $value);

        $snippets = (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM s_core_snippets WHERE `namespace` = 'frontend/detail/legal_info' AND `name` LIKE 'GuaranteeDocument%'"
        );
        static::assertGreaterThanOrEqual(14, $snippets);

        $description = (string) $this->connection->fetchOne("SELECT `description` FROM s_core_config_elements WHERE `name` = 'nuevo5GuaranteeNoticeActive'");
        static::assertStringContainsString('Art. 246a § 1 Abs. 1 Satz 1 Nr. 11 EGBGB', $description);
        static::assertStringNotContainsString('zu verifizieren', $description);
    }

    public function testNoAttachmentWhileR2IsSwitchedOff(): void
    {
        $this->switch(notice: false, labels: false);

        static::assertNull($this->service()->create($this->variables('SW-NONE')));
    }

    public function testPdfWithNoticeAndLabelIsAttachedToOrderMail(): void
    {
        $orderNumber = $this->articleWithLabel();
        $this->switch(notice: true, labels: true);

        $labels = null;
        $this->listener = new Enlight_Event_Handler_Default(
            GuaranteeNoticeAttachment::EVENT_FILTER_HTML,
            static function (Enlight_Event_EventArgs $args) use (&$labels): void {
                $labels = $args->get('labels');
            }
        );
        $this->events()->registerListener($this->listener);

        $mail = new Zend_Mail('UTF-8');
        $result = $this->events()->filter('Shopware_Modules_Order_SendMail_Filter', $mail, [
            'subject' => $this,
            'context' => [],
            'variables' => $this->variables($orderNumber),
        ]);

        static::assertSame($mail, $result);
        $parts = $mail->getParts();
        static::assertCount(1, $parts);
        static::assertSame('application/pdf', $parts[0]->type);
        static::assertStringEndsWith('-20001.pdf', (string) $parts[0]->filename);
        static::assertStringStartsWith('%PDF-', $parts[0]->getRawContent());
        static::assertSame([['ordernumber' => $orderNumber, 'name' => 'Testartikel', 'years' => '5']], $labels);
    }

    private function switch(bool $notice, bool $labels): void
    {
        $this->config->offsetSet('nuevo5GuaranteeNoticeOrderMail', true);
        $this->config->offsetSet('nuevo5GuaranteeNoticeActive', $notice);
        $this->config->offsetSet('nuevo5GuaranteeLabelActive', $labels);
        $this->config->offsetSet('nuevo5GuaranteeNoticeImage', self::NOTICE);
    }

    private function articleWithLabel(): string
    {
        $row = $this->connection->fetchAssociative(
            'SELECT d.id, d.ordernumber FROM s_articles_details d INNER JOIN s_articles_attributes a ON a.articledetailsID = d.id ORDER BY d.id LIMIT 1'
        );
        if ($row === false) {
            static::markTestSkipped('No article in the test database');
        }

        $this->connection->executeStatement(
            'UPDATE s_articles_attributes SET nuevo5_guarantee_label = :label, nuevo5_guarantee_years = :years WHERE articledetailsID = :id',
            ['label' => self::LABEL, 'years' => '5', 'id' => $row['id']]
        );

        return (string) $row['ordernumber'];
    }

    /**
     * @return array<string, mixed>
     */
    private function variables(string $orderNumber): array
    {
        return [
            'ordernumber' => '20001',
            'sOrderDay' => '20.12.2026',
            'sOrderDetails' => [
                ['ordernumber' => $orderNumber, 'articlename' => 'Testartikel', 'modus' => 0],
            ],
        ];
    }

    private function service(): GuaranteeNoticeAttachment
    {
        $service = $this->getContainer()->get(GuaranteeNoticeAttachment::class);
        static::assertInstanceOf(GuaranteeNoticeAttachment::class, $service);

        return $service;
    }

    private function events(): Enlight_Event_EventManager
    {
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);

        return $events;
    }
}
