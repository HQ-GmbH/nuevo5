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

namespace Shopware\Tests\Unit\Components\Legal;

use Doctrine\DBAL\Connection;
use Enlight_Components_Snippet_Namespace;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Nuevo5\Components\Legal\GuaranteeNoticeAttachment;
use Nuevo5\Components\Legal\GuaranteeNoticeMailSubscriber;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Zend_Mail;

class GuaranteeNoticeAttachmentTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\nnotice";

    /**
     * @var array<string, mixed>
     */
    private array $config = [];

    /**
     * @var array<string, string>
     */
    private array $files = [];

    /**
     * @var array<string, array{label: string|null, years: string|null}>
     */
    private array $attributes = [];

    private ?string $renderedHtml = null;

    private bool $rendererFails = false;

    private Enlight_Event_EventManager $events;

    protected function setUp(): void
    {
        parent::setUp();
        $this->events = new Enlight_Event_EventManager();
        $this->config = [
            'nuevo5GuaranteeNoticeOrderMail' => true,
            'nuevo5GuaranteeNoticeActive' => true,
            'nuevo5GuaranteeLabelActive' => true,
            'nuevo5GuaranteeNoticeImage' => 'media/image/notice.png',
        ];
        $this->files = ['media/image/notice.png' => self::PNG, 'media/image/label-5.png' => self::PNG];
        $this->attributes = [
            'SW10001' => ['label' => 'media/image/label-5.png', 'years' => '5'],
            'SW10002' => ['label' => null, 'years' => null],
        ];
    }

    public function testNoAttachmentIfSwitchedOff(): void
    {
        $this->config['nuevo5GuaranteeNoticeOrderMail'] = false;
        static::assertNull($this->service()->create($this->variables()));

        $this->config['nuevo5GuaranteeNoticeOrderMail'] = true;
        $this->config['nuevo5GuaranteeNoticeActive'] = false;
        $this->config['nuevo5GuaranteeLabelActive'] = false;
        static::assertNull($this->service()->create($this->variables()));
        static::assertNull($this->renderedHtml);
    }

    public function testPdfContainsNoticeAndLabelsOfOrderedArticles(): void
    {
        $attachment = $this->service()->create($this->variables());

        static::assertNotNull($attachment);
        static::assertSame('%PDF-test', $attachment['content']);
        static::assertSame('application/pdf', $attachment['mimeType']);
        static::assertSame('Gewaehrleistungshinweis-20001.pdf', $attachment['filename']);
        static::assertIsString($this->renderedHtml);
        static::assertStringContainsString('Zu Ihrer Bestellung 20001 vom 20.12.2026', $this->renderedHtml);
        static::assertSame(2, substr_count($this->renderedHtml, 'data:image/png;base64,' . base64_encode(self::PNG)));
        static::assertStringContainsString('Stuhl (Artikelnummer SW10001): 5 Jahre', $this->renderedHtml);
        static::assertStringNotContainsString('SW10002', $this->renderedHtml);
        static::assertStringNotContainsString('Versand', $this->renderedHtml);
    }

    public function testNothingToSendWithoutNoticeImageAndLabels(): void
    {
        $this->config['nuevo5GuaranteeNoticeImage'] = '';
        $this->attributes = [];

        static::assertNull($this->service()->create($this->variables()));
    }

    public function testMissingOrForeignImagesAreSkipped(): void
    {
        $this->config['nuevo5GuaranteeNoticeImage'] = 'https://example.org/notice.png';
        $this->files['media/image/label-5.png'] = '<svg/>';

        static::assertNull($this->service()->create($this->variables()));
    }

    public function testPluginsCanChangeHtmlAndRemoveAttachment(): void
    {
        $this->events->addListener(GuaranteeNoticeAttachment::EVENT_FILTER_HTML, static function (Enlight_Event_EventArgs $args): string {
            static::assertSame('20001', $args->get('orderNumber'));
            static::assertTrue($args->get('notice'));
            static::assertSame([['ordernumber' => 'SW10001', 'name' => 'Stuhl', 'years' => '5']], $args->get('labels'));

            return $args->getReturn() . '<!-- plugin -->';
        });
        $attachment = $this->service()->create($this->variables());
        static::assertNotNull($attachment);
        static::assertStringEndsWith('<!-- plugin -->', (string) $this->renderedHtml);

        $this->events->addListener(GuaranteeNoticeAttachment::EVENT_FILTER_ATTACHMENT, static fn (): bool => false);
        static::assertNull($this->service()->create($this->variables()));
    }

    public function testRendererErrorDoesNotStopTheMail(): void
    {
        $this->rendererFails = true;

        static::assertNull($this->service()->create($this->variables()));
    }

    public function testSubscriberAttachesPdfToOrderMail(): void
    {
        $mail = new Zend_Mail('UTF-8');
        $args = new Enlight_Event_EventArgs(['variables' => $this->variables()]);
        $args->setReturn($mail);

        $result = (new GuaranteeNoticeMailSubscriber($this->service()))->onFilterOrderMail($args);

        static::assertSame($mail, $result);
        $parts = $mail->getParts();
        static::assertCount(1, $parts);
        static::assertSame('application/pdf', $parts[0]->type);
        static::assertSame('Gewaehrleistungshinweis-20001.pdf', $parts[0]->filename);
    }

    /**
     * @return array<string, mixed>
     */
    private function variables(): array
    {
        return [
            'ordernumber' => '20001',
            'sOrderDay' => '20.12.2026',
            'sOrderDetails' => [
                ['ordernumber' => 'SW10001', 'articlename' => 'Stuhl', 'modus' => 0],
                ['ordernumber' => 'SW10001', 'articlename' => 'Stuhl', 'modus' => 0],
                ['ordernumber' => 'SW10002', 'articlename' => 'Tisch', 'modus' => 0],
                ['ordernumber' => 'SHIPPINGDISCOUNT', 'articlename' => 'Versand', 'modus' => 4],
            ],
        ];
    }

    private function service(): GuaranteeNoticeAttachment
    {
        $config = static::createStub(Shopware_Components_Config::class);
        $config->method('get')->willReturnCallback(fn (string $name) => $this->config[$name] ?? null);

        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociativeIndexed')->willReturnCallback(
            fn (string $sql, array $params): array => array_intersect_key($this->attributes, array_flip($params['numbers']))
        );

        $media = static::createStub(MediaServiceInterface::class);
        $media->method('has')->willReturnCallback(fn (string $path): bool => isset($this->files[$path]));
        $media->method('read')->willReturnCallback(fn (string $path) => $this->files[$path] ?? false);

        $renderer = static::createStub(HtmlToPdfRenderer::class);
        $renderer->method('render')->willReturnCallback(function (string $html): string {
            if ($this->rendererFails) {
                throw new RuntimeException('render failed');
            }
            $this->renderedHtml = $html;

            return '%PDF-test';
        });

        $namespace = static::createStub(Enlight_Components_Snippet_Namespace::class);
        $namespace->method('get')->willReturnCallback(static fn (string $name, $default = null) => $default);
        $snippets = static::createStub(Shopware_Components_Snippet_Manager::class);
        $snippets->method('getNamespace')->willReturn($namespace);

        // A mail can be sent without a shop, e.g. on the command line
        $context = static::createStub(ContextServiceInterface::class);
        $context->method('getShopContext')->willThrowException(new RuntimeException('no shop'));

        return new GuaranteeNoticeAttachment($config, $connection, $media, $renderer, $this->events, $snippets, new NullLogger(), $context);
    }
}
