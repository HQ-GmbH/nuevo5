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

namespace Shopware\Tests\Functional\Components\Pdf;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Enlight_Event_Handler_Default;
use Nuevo5\Components\Legal\GuaranteeNoticeDocument;
use Nuevo5\Components\Pdf\DocumentLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Document;

/**
 * Structure for screen readers in the PDFs of the shop, with the templates of the shop and an order of the demo data.
 *
 * If the environment variable NUEVO5_E_INVOICE_SAMPLES names a directory, the PDFs are copied there; the CI checks them
 * with veraPDF for PDF/UA-1 (.github/scripts/check-pdfa.sh).
 */
class AccessibleDocumentsTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const ORDER_ID = 15;

    private const IMAGE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function documentTypes(): iterable
    {
        yield 'invoice' => [1, 'invoice'];
        yield 'delivery note' => [2, 'delivery-note'];
        yield 'credit note' => [3, 'credit-note'];
        yield 'cancellation' => [4, 'cancellation'];
    }

    #[DataProvider('documentTypes')]
    public function testDocumentOfAnOrder(int $type, string $name): void
    {
        $this->assertAccessible($this->document($type), 'document-' . $name);
    }

    public function testDocumentWithSeveralPages(): void
    {
        $columns = implode(', ', array_map(static fn (string $column): string => '`' . $column . '`', array_values(array_filter(
            array_map('strval', array_keys($this->connection()->fetchAssociative('SELECT * FROM s_order_details WHERE orderID = ? AND modus = 0 LIMIT 1', [self::ORDER_ID]) ?: [])),
            static fn (string $column): bool => $column !== 'id'
        ))));
        for ($i = 0; $i < 45; ++$i) {
            $this->connection()->executeStatement("INSERT INTO s_order_details ($columns) SELECT $columns FROM s_order_details WHERE orderID = ? AND modus = 0 ORDER BY id LIMIT 1", [self::ORDER_ID]);
        }

        $pdf = $this->document(1);

        static::assertGreaterThan(2, preg_match_all('~/Type /Page\b~', $pdf));
        $this->assertAccessible($pdf, 'document-invoice-pages');
    }

    public function testLinksListsAndNestedTablesInTheTextsOfADocument(): void
    {
        $value = '<h3>Hinweise &amp; Größen – 5 €</h3><p>Fragen an <a href="mailto:info@example.org">info@example.org</a> oder auf <a href="https://example.org/hilfe">unserer Seite mit Antworten auf viele Fragen zu Versand, Rückgabe und Pflege</a>.</p>'
            . '<ul><li>Punkt eins</li><li>Punkt zwei<ol><li>Unterpunkt</li></ol></li></ul>'
            . '<table><tr><td>Links</td><td><table><tr><th>Größe</th><th>Maß</th></tr><tr><td>S</td><td>10 cm</td></tr></table></td></tr></table>'
            . '<p><img src="' . self::IMAGE . '" alt="Siegel"><img src="' . self::IMAGE . '" alt=""></p>';
        $this->connection()->executeStatement("UPDATE s_core_documents_box SET value = ? WHERE documentID = 1 AND name = 'Content_Info'", [$value]);

        $this->assertAccessible($this->document(1), 'document-invoice-content');
    }

    /**
     * Plugins and own templates that know nothing of the structure: the document is created, but announces nothing.
     */
    public function testImageWithoutAlternativeTextFromAPlugin(): void
    {
        $listener = static fn (Enlight_Event_EventArgs $args): string => str_replace('<div id="info">', '<div id="info"><img src="' . self::IMAGE . '"><eigenes>Text</eigenes>', (string) $args->getReturn());
        $events = $this->getContainer()->get('events');
        static::assertInstanceOf(Enlight_Event_EventManager::class, $events);
        $events->addListener('Shopware_Components_Document_Render_FilterHtml', $listener);
        try {
            $pdf = $this->document(1);
        } finally {
            $events->removeListener(new Enlight_Event_Handler_Default('Shopware_Components_Document_Render_FilterHtml', $listener));
        }

        static::assertStringContainsString('/StructTreeRoot', $pdf);
        static::assertStringNotContainsString('pdfuaid:part', $pdf);
    }

    public function testSepaMandate(): void
    {
        $template = clone Shopware()->Template();
        $template->addTemplateDir(__DIR__ . '/../../../../engine/Shopware/Plugins/Default/Core/PaymentMethods/Views/');
        $template->assign('config', ['sepaCompany' => 'Muster GmbH', 'sepaHeaderText' => 'Muster GmbH, Musterweg 1', 'sepaSellerId' => 'DE98ZZZ09999999999']);
        $template->assign('data', [
            'orderNumber' => '20001', 'accountHolder' => 'Erika Beispiel', 'address' => 'Musterweg 1', 'city' => 'Musterstadt',
            'zipCode' => '12345', 'bankName' => '', 'iban' => 'DE02120300000000202051', 'bic' => '',
        ]);
        $html = $template->fetch('frontend/plugins/sepa/email.tpl');

        /** @var array<string, mixed> $config */
        $config = $this->getContainer()->getParameter('shopware.mpdf.defaultConfig');
        $this->assertAccessible($this->renderer()->render(DocumentLanguage::declare($html, 'de_DE'), $config), 'sepa-mandate');
    }

    public function testGuaranteeNotice(): void
    {
        $html = GuaranteeNoticeDocument::html(
            [
                'title' => 'Hinweis auf das gesetzliche Gewährleistungsrecht',
                'intro' => 'Zu Ihrer Bestellung 20001 vom 15.01.2027',
                'noticeTitle' => 'Harmonisierte Mitteilung',
                'labelsTitle' => 'Haltbarkeitsgarantie des Herstellers',
                'articleNumber' => 'Artikelnummer',
                'years' => 'Jahre',
            ],
            self::IMAGE,
            [['ordernumber' => 'SW10001', 'name' => 'Becher „Classic“', 'years' => '3', 'image' => self::IMAGE]],
            'Text der Mitteilung'
        );
        static::assertStringContainsString('alt="Text der Mitteilung"', $html);

        $this->assertAccessible($this->renderer()->render(DocumentLanguage::declare($html, 'de_DE'), ['margin_top' => 15]), 'guarantee-notice');
    }

    private function assertAccessible(string $pdf, string $sample): void
    {
        static::assertStringContainsString('/StructTreeRoot', $pdf);
        static::assertStringContainsString('/Lang (de-DE)', $pdf);
        static::assertStringContainsString('<pdfuaid:part>1</pdfuaid:part>', $pdf);

        $directory = getenv('NUEVO5_E_INVOICE_SAMPLES');
        if (!\is_string($directory) || $directory === '') {
            return;
        }
        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }
        file_put_contents(rtrim($directory, '/') . '/' . $sample . '.pdf', $pdf);
    }

    private function document(int $type): string
    {
        $document = Shopware_Components_Document::initDocument(self::ORDER_ID, $type, [
            'netto' => false,
            'bid' => '20000',
            'date' => '15.01.2027',
            'delivery_date' => '14.01.2027',
            'shippingCostsAsPosition' => true,
            '_renderer' => 'pdf',
            '_preview' => true,
        ]);

        return $document->renderPdf($document->renderHtml());
    }

    private function renderer(): HtmlToPdfRenderer
    {
        $renderer = $this->getContainer()->get('shopware.pdf.html_renderer');
        static::assertInstanceOf(HtmlToPdfRenderer::class, $renderer);

        return $renderer;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
