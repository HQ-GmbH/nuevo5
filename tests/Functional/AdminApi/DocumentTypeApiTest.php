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
use League\Flysystem\FilesystemOperator;
use League\Flysystem\StorageAttributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Document types with elements and preview in the Admin API (docs/backend/document-settings.md).
 */
class DocumentTypeApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const INVOICE = 1;

    private const TABLES = ['s_core_documents', 's_core_documents_box', 's_order_number', 's_order_documents', 's_order_documents_attributes', 's_core_translations', 's_emarketing_voucher_codes'];

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    /**
     * The preview registers a shop; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $this->getContainer()->get('models')->clear();
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('document-settings');
    }

    public function testListAndOptions(): void
    {
        $this->signIn();
        $types = array_column($this->requestJson(200, 'GET', '/v1/document-types')['data'], null, 'key');
        foreach (['invoice', 'delivery_note', 'credit', 'cancellation'] as $key) {
            static::assertTrue($types[$key]['delivered']);
            static::assertFalse($types[$key]['deletable']);
        }

        $options = $this->requestJson(200, 'GET', '/v1/document-types/options');
        $ranges = array_column($options['numberRanges'], null, 'name');
        static::assertSame([self::INVOICE], array_column($ranges['doc_0']['usedBy'], 'id'));
        static::assertSame((int) $this->connection->fetchOne("SELECT number + 1 FROM s_order_number WHERE name = 'doc_0'"), $ranges['doc_0']['next']);
        static::assertContains(['file' => 'index.tpl', 'missingIn' => []], $options['templates']);
        static::assertContains('{config name=shopName}', array_column($options['placeholders'], 'code'));
    }

    public function testCreateChangeAndDelete(): void
    {
        $this->signIn();
        $created = $this->create();
        static::assertCount(16, $created['elements']);
        static::assertSame([25, 10, 20, 20, 10], [$created['left'], $created['right'], $created['top'], $created['bottom'], $created['pageBreak']]);
        static::assertSame([false, 0, true, false], [$created['delivered'], $created['documentCount'], $created['deletable'], $created['keyEditable']]);
        static::assertSame([['field' => 'key', 'code' => 'taken']], $this->requestJson(422, 'POST', '/v1/document-types', self::input())['errors']);

        $path = '/v1/document-types/' . $created['id'];
        $changed = $this->requestJson(200, 'PUT', $path, [
            'changed' => $created['changed'], 'name' => 'Reminder', 'left' => 30, 'pageBreak' => 5, 'elements' => ['Footer' => ['value' => '<p>New footer</p>']],
        ]);
        static::assertSame(['Reminder', 30, 10, 5], [$changed['name'], $changed['left'], $changed['right'], $changed['pageBreak']]);
        $before = array_column($created['elements'], null, 'name');
        $after = array_column($changed['elements'], null, 'name');
        static::assertSame('<p>New footer</p>', $after['Footer']['value']);
        unset($before['Footer']['value'], $after['Footer']['value']);
        static::assertSame($before, $after);

        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $created['changed'], 'name' => 'Other'])['code']);
        $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'name' => 'Other']);

        $shopId = $this->otherShop();
        $this->requestJson(200, 'PUT', '/v1/translations/document-type/' . $created['id'] . '/' . $shopId, ['changed' => null, 'values' => ['name' => 'Translated']]);
        $this->requestJson(204, 'DELETE', $path);
        $this->requestJson(404, 'GET', $path);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_documents_box WHERE documentID = ?', [$created['id']]));
        static::assertArrayNotHasKey($created['id'], $this->documentTranslations($shopId));
        static::assertArrayHasKey(self::INVOICE, $this->documentTranslations($shopId) + [self::INVOICE => true]);
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('invalidValues')]
    public function testInvalidValues(array $values, string $field, string $code): void
    {
        $this->signIn();
        $answer = $this->requestJson(422, 'POST', '/v1/document-types', $values + self::input());
        static::assertSame([['field' => $field, 'code' => $code]], $answer['errors']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'unknown number range' => [['numbers' => 'n5_none'], 'numbers', 'option'];
        yield 'unknown template' => [['template' => 'n5_none.tpl'], 'template', 'option'];
        yield 'template outside of the theme' => [['template' => '../index.tpl'], 'template', 'invalid'];
        yield 'key with spaces' => [['key' => 'My document'], 'key', 'invalid'];
        yield 'no articles on a page' => [['pageBreak' => 0], 'pageBreak', 'min'];
        yield 'margin wider than the page' => [['left' => 300], 'left', 'max'];
        yield 'source that does not exist' => [['copyFrom' => 987654321], 'copyFrom', 'option'];
        yield 'emoji' => [['name' => "Mail \u{1F600}"], 'name', 'characters'];
    }

    public function testTheKeyStaysAsItIs(): void
    {
        $this->signIn();
        $created = $this->create();
        $path = '/v1/document-types/' . $created['id'];
        $refused = $this->requestJson(422, 'PUT', $path, ['changed' => $created['changed'], 'key' => 'n5_other']);
        static::assertSame([['field' => 'key', 'code' => 'readOnly']], $refused['errors']);
        $this->requestJson(200, 'PUT', $path, ['changed' => $created['changed'], 'key' => $created['key']]);

        // Types of old versions have none
        $this->connection->update('s_core_documents', ['`key`' => null], ['id' => (int) $created['id']]);
        $this->getContainer()->get('models')->clear();
        $old = $this->requestJson(200, 'GET', $path);
        static::assertTrue($old['keyEditable']);
        static::assertSame([['field' => 'key', 'code' => 'taken']], $this->requestJson(422, 'PUT', $path, ['changed' => $old['changed'], 'key' => 'invoice'])['errors']);
        static::assertSame(['n5_new', false], array_values(array_intersect_key(
            $this->requestJson(200, 'PUT', $path, ['changed' => $old['changed'], 'key' => 'n5_new']),
            ['key' => 1, 'keyEditable' => 1]
        )));
    }

    public function testDeliveredAndUsedTypesStay(): void
    {
        $this->signIn();
        static::assertSame('not_deletable', $this->requestJson(409, 'DELETE', '/v1/document-types/' . self::INVOICE . '?force=1')['code']);

        $created = $this->create();
        $orderId = (int) $this->connection->fetchOne('SELECT id FROM s_order WHERE ordernumber <> 0 ORDER BY id LIMIT 1');
        $this->connection->insert('s_order_documents', ['date' => '2026-01-01', 'type' => (int) $created['id'], 'userID' => 1, 'orderID' => $orderId, 'amount' => 1, 'docID' => '1', 'hash' => 'n5test']);
        $refused = $this->requestJson(409, 'DELETE', '/v1/document-types/' . $created['id'] . '?force=1');
        static::assertSame(['in_use', false, 'order', 1], [$refused['code'], $refused['forceable'], $refused['usages'][0]['type'], $refused['usages'][0]['count']]);
        static::assertSame([1, false], array_values(array_intersect_key(
            $this->requestJson(200, 'GET', '/v1/document-types/' . $created['id']),
            ['documentCount' => 1, 'deletable' => 1]
        )));
    }

    public function testCopiesElements(): void
    {
        $this->signIn();
        $shopId = $this->otherShop();
        $target = $this->create();
        $this->connection->insert('s_core_documents_box', ['documentID' => (int) $target['id'], 'name' => 'N5_Plugin', 'style' => '', 'value' => 'plugin']);
        $this->requestJson(200, 'PUT', '/v1/translations/document-type/' . $target['id'] . '/' . $shopId, ['changed' => null, 'values' => ['name' => 'Name', 'Logo_Value' => 'old']]);
        $source = $this->requestJson(200, 'GET', '/v1/document-types/' . self::INVOICE);
        $this->requestJson(200, 'PUT', '/v1/document-types/' . self::INVOICE, ['changed' => $source['changed'], 'elements' => ['Logo' => ['value' => '<p>Logo</p>', 'style' => 'height: 1mm;']]]);
        $stored = $this->requestJson(200, 'GET', '/v1/translations/document-type/' . self::INVOICE . '/' . $shopId);
        $this->requestJson(200, 'PUT', '/v1/translations/document-type/' . self::INVOICE . '/' . $shopId, ['changed' => $stored['changed'], 'values' => ['Logo_Value' => '<p>Translated logo</p>']]);

        $path = '/v1/document-types/' . self::INVOICE . '/copy-elements';
        static::assertSame([['field' => 'targetIds', 'code' => 'option']], $this->requestJson(422, 'POST', $path, ['targetIds' => [self::INVOICE], 'elements' => ['Logo']])['errors']);
        static::assertSame([['field' => 'elements', 'code' => 'required']], $this->requestJson(422, 'POST', $path, ['targetIds' => [$target['id']]])['errors']);

        static::assertSame(['updatedIds' => [$target['id']]], $this->requestJson(200, 'POST', $path, ['targetIds' => [$target['id']], 'elements' => ['Logo']]));
        $copied = array_column($this->requestJson(200, 'GET', '/v1/document-types/' . $target['id'])['elements'], null, 'name');
        static::assertSame(['<p>Logo</p>', 'height: 1mm;'], [$copied['Logo']['value'], $copied['Logo']['style']]);
        static::assertSame(array_column($target['elements'], null, 'name')['Footer'], $copied['Footer']);
        static::assertSame(['plugin', false], [$copied['N5_Plugin']['value'], $copied['N5_Plugin']['standard']]);
        static::assertSame('old', $this->documentTranslations($shopId)[$target['id']]['Logo_Value']);

        $this->requestJson(200, 'POST', $path, ['targetIds' => [$target['id']], 'elements' => ['Logo'], 'translations' => true]);
        static::assertSame(['name' => 'Name', 'Logo_Value' => '<p>Translated logo</p>'], $this->documentTranslations($shopId)[$target['id']]);

        $copy = $this->requestJson(201, 'POST', '/v1/document-types', ['key' => 'n5_copy', 'copyFrom' => $target['id'], 'left' => 12] + self::input());
        static::assertSame([12, 20], [$copy['left'], $copy['top']]);
        static::assertSame('<p>Logo</p>', array_column($copy['elements'], 'value', 'name')['Logo']);
        static::assertSame(['Logo_Value' => '<p>Translated logo</p>'], $this->documentTranslations($shopId)[$copy['id']]);
    }

    public function testBrokenTextsNeedAConfirmation(): void
    {
        $this->signIn();
        $created = $this->create();
        $path = '/v1/document-types/' . $created['id'];
        $body = ['changed' => $created['changed'], 'elements' => ['Footer' => ['value' => "Line\n{if}"]]];
        $problem = $this->requestJson(409, 'PUT', $path, $body);
        static::assertSame('template_error', $problem['code']);
        static::assertSame(['elements.Footer.value', 'syntax', 2], [$problem['templateErrors'][0]['field'], $problem['templateErrors'][0]['code'], $problem['templateErrors'][0]['line']]);
        $this->requestJson(200, 'PUT', $path, $body + ['ignoreTemplateErrors' => true]);

        static::assertSame([['field' => 'elements.Body.style', 'code' => 'invalid']], $this->requestJson(422, 'PUT', $path, [
            'changed' => null, 'force' => true, 'elements' => ['Body' => ['style' => 'color: red;</style><script>']],
        ])['errors']);
    }

    /**
     * Previews of every kind: no number is taken, no document and no file are created, no setting changes.
     */
    public function testPreviewSavesNothing(): void
    {
        $this->signIn();
        $created = $this->create();
        $before = $this->state();
        foreach ([self::INVOICE, 2, 3, 4, $created['id']] as $id) {
            $path = '/v1/document-types/' . $id;
            $preview = $this->requestJson(200, 'GET', $path . '/preview?multiplePages=1');
            static::assertNull($preview['error']);
            static::assertStringContainsString('12345', (string) $preview['html']);
            static::assertStringContainsString('<pagebreak', (string) $preview['html']);
            $draft = ['values' => ['numbers' => 'doc_1', 'elements' => ['Footer' => ['value' => 'Draft footer']]], 'multiplePages' => true];
            static::assertStringContainsString('Draft footer', (string) $this->requestJson(200, 'POST', $path . '/preview', $draft)['html']);
            foreach ([$this->request('GET', $path . '/preview-pdf'), $this->request('POST', $path . '/preview-pdf', $draft)] as $pdf) {
                static::assertSame([200, 'application/pdf'], [$pdf->getStatusCode(), $pdf->headers->get('Content-Type')]);
                static::assertStringStartsWith('%PDF-', (string) $pdf->getContent());
            }
        }
        static::assertSame($before, $this->state());
    }

    public function testPreviewShowsTheDraftOnly(): void
    {
        $this->signIn();
        $path = '/v1/document-types/' . self::INVOICE . '/preview';
        $preview = $this->requestJson(200, 'POST', $path, ['values' => [
            'left' => 33,
            'elements' => ['Content_Info' => ['value' => '<p>{config name=shopName}|{config name=mailerPassword}</p>', 'style' => 'color: rgb(1, 2, 3);']],
        ]]);
        static::assertSame(33, $preview['margins']['left']);
        static::assertStringContainsString('|[mailerPassword]</p>', (string) $preview['html']);
        static::assertStringContainsString('rgb(1, 2, 3)', (string) $preview['html']);
        static::assertSame(['mailerPassword'], $preview['hiddenSettings']);
        static::assertStringNotContainsString('rgb(1, 2, 3)', (string) $this->requestJson(200, 'GET', $path)['html']);

        static::assertSame('translation.None_Value', $this->requestJson(422, 'POST', $path, ['translation' => ['None_Value' => 'x']])['errors'][0]['field']);
        static::assertSame([['field' => 'translation.Footer_Style', 'code' => 'invalid']], $this->requestJson(422, 'POST', $path, ['translation' => ['Footer_Style' => '</style>']])['errors']);
        static::assertSame('values.elements.None', $this->requestJson(422, 'POST', $path, ['values' => ['elements' => ['None' => []]]])['errors'][0]['field']);
        $this->requestJson(422, 'GET', $path . '?shopId=987654321');
        $this->requestJson(404, 'GET', '/v1/document-types/987654321/preview');
    }

    public function testPreviewOfAShopWithItsTranslation(): void
    {
        $this->signIn();
        $shopId = $this->otherShop();
        $path = '/v1/translations/document-type/' . self::INVOICE . '/' . $shopId;
        $this->requestJson(200, 'PUT', $path, ['changed' => $this->requestJson(200, 'GET', $path)['changed'], 'values' => ['Content_Info_Value' => 'Stored translation']]);

        $preview = $this->requestJson(200, 'GET', '/v1/document-types/' . self::INVOICE . '/preview?shopId=' . $shopId);
        static::assertSame([$shopId, null], [$preview['shopId'], $preview['error']]);
        static::assertStringContainsString('Stored translation', (string) $preview['html']);
        static::assertContains('Content_Info_Value', $preview['translatedFields']);

        $draft = $this->requestJson(200, 'POST', '/v1/document-types/' . self::INVOICE . '/preview', ['shopId' => $shopId, 'translation' => ['Content_Info_Value' => null, 'Footer_Value' => 'Draft translation']]);
        static::assertStringNotContainsString('Stored translation', (string) $draft['html']);
        static::assertStringContainsString('Draft translation', (string) $draft['html']);
        static::assertStringNotContainsString('Stored translation', (string) $this->requestJson(200, 'GET', '/v1/document-types/' . self::INVOICE . '/preview')['html']);
    }

    public function testTextForTheLogo(): void
    {
        $this->signIn();
        $shopId = $this->otherShop();
        $path = '/v1/document-types/logo-text/';
        $this->connection->executeStatement('UPDATE s_core_shops SET title = ? WHERE id = ?', ['Zweiter <Shop>', $shopId]);
        $logo = '<p><img src="logo.png" alt="" style="height: 15mm;" /></p>';
        $this->connection->executeStatement("UPDATE s_core_documents_box SET value = ? WHERE documentID = ? AND name = 'Logo'", [$logo, self::INVOICE]);
        $html = fn (int $shop): string => (string) $this->requestJson(200, 'GET', '/v1/document-types/' . self::INVOICE . '/preview?shopId=' . $shop)['html'];

        $first = $this->requestJson(200, 'GET', $path . '1');
        static::assertSame('', $first['text']);
        static::assertNotSame('', $first['shopName']);
        static::assertStringContainsString('alt="' . htmlspecialchars($first['shopName']) . '"', $html(1));
        static::assertSame(['', 'Zweiter <Shop>'], array_values(array_intersect_key($this->requestJson(200, 'GET', $path . $shopId), ['text' => 1, 'shopName' => 1])));
        static::assertStringContainsString('alt="Zweiter &lt;Shop&gt;"', $html($shopId));

        // The text of the default shop applies until a shop has its own
        $saved = $this->requestJson(200, 'PUT', $path . '1', ['text' => ' Logo der Muster GmbH ', 'changed' => $first['changed']]);
        static::assertSame('Logo der Muster GmbH', $saved['text']);
        $other = $this->requestJson(200, 'GET', $path . $shopId);
        static::assertSame('Logo der Muster GmbH', $other['text']);
        static::assertStringContainsString('alt="Logo der Muster GmbH"', $html($shopId));
        $this->requestJson(200, 'PUT', $path . $shopId, ['text' => '', 'changed' => $other['changed']]);
        static::assertStringContainsString('alt="Zweiter &lt;Shop&gt;"', $html($shopId));
        static::assertStringContainsString('alt="Logo der Muster GmbH"', $html(1));

        // The stored text and a text of its own stay
        static::assertSame($logo, $this->connection->fetchOne("SELECT value FROM s_core_documents_box WHERE documentID = ? AND name = 'Logo'", [self::INVOICE]));
        $own = $this->requestJson(200, 'POST', '/v1/document-types/' . self::INVOICE . '/preview', ['values' => ['elements' => ['Logo' => ['value' => str_replace('alt=""', 'alt="Eigener Text"', $logo)]]]]);
        static::assertStringContainsString('alt="Eigener Text"', (string) $own['html']);
        static::assertStringNotContainsString('Logo der Muster GmbH', (string) $own['html']);

        $this->requestJson(409, 'PUT', $path . '1', ['text' => 'x', 'changed' => $first['changed']]);
        static::assertSame([['field' => 'text', 'code' => 'required']], $this->requestJson(422, 'PUT', $path . '1', ['changed' => $saved['changed']])['errors']);
        static::assertSame([['field' => 'text', 'code' => 'length']], $this->requestJson(422, 'PUT', $path . '1', ['text' => str_repeat('x', 256), 'changed' => $saved['changed']])['errors']);
        static::assertSame([['field' => 'text', 'code' => 'characters']], $this->requestJson(422, 'PUT', $path . '1', ['text' => 'Logo 😀', 'changed' => $saved['changed']])['errors']);
        $this->requestJson(404, 'GET', $path . '987654321');
    }

    #[DataProvider('forbiddenTexts')]
    public function testPreviewRefuses(string $text, string $code = 'blocked'): void
    {
        $this->signIn();
        $path = '/v1/document-types/' . self::INVOICE;
        $body = ['values' => ['elements' => ['Footer' => ['value' => "Line\n" . $text]]]];
        $preview = $this->requestJson(200, 'POST', $path . '/preview', $body);
        static::assertNull($preview['html']);
        static::assertSame(['elements.Footer.value', $code, 2], [$preview['error']['field'], $preview['error']['code'], $preview['error']['line']], (string) $preview['error']['message']);
        static::assertSame('template_error', $this->requestJson(409, 'POST', $path . '/preview-pdf', $body)['code']);
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}>
     */
    public static function forbiddenTexts(): iterable
    {
        yield 'function that calls functions' => ['{array_map("phpinfo", [1])|count}'];
        yield 'static class' => ['{Shopware\\Models\\Mail\\Mail::MAILTYPE_USER}'];
        yield 'constant' => ['{$smarty.const.PHP_VERSION}'];
        yield 'controller' => ['{action module=backend controller=index}'];
        yield 'file' => ['{fetch file="/etc/hostname"}'];
        yield 'syntax' => ['{if}', 'syntax'];
    }

    /**
     * Images of other servers are only loaded from pdf.allowedRemoteHosts; the preview tells which ones are missing.
     */
    public function testReportsImagesThePdfWillNotShow(): void
    {
        $this->signIn();
        $host = (string) $this->connection->fetchOne('SELECT host FROM s_core_shops WHERE `default` = 1');
        $preview = $this->requestJson(200, 'POST', '/v1/document-types/' . self::INVOICE . '/preview', ['values' => ['elements' => ['Logo' => [
            'value' => '<img src="https://images.example.org/logo.png"><img src="//' . $host . '/media/n5-none.png"><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=">',
            'style' => "background: url('http://other.example.org/a.png');",
        ]]]]);
        static::assertEqualsCanonicalizing([
            ['url' => 'https://images.example.org/logo.png', 'reason' => 'host'],
            ['url' => '//' . $host . '/media/n5-none.png', 'reason' => 'missing'],
            ['url' => 'http://other.example.org/a.png', 'reason' => 'host'],
        ], $preview['unavailableImages']);
    }

    /**
     * Existing documents are files that no setting changes.
     */
    public function testExistingDocumentsStay(): void
    {
        $this->signIn();
        $files = $this->getContainer()->get('shopware.filesystem.private');
        \assert($files instanceof FilesystemOperator);
        $files->write('documents/n5testdocument.pdf', '%PDF-stored');
        try {
            $orderId = (int) $this->connection->fetchOne('SELECT id FROM s_order WHERE ordernumber <> 0 ORDER BY id LIMIT 1');
            $this->connection->insert('s_order_documents', ['date' => '2026-01-01', 'type' => self::INVOICE, 'userID' => 1, 'orderID' => $orderId, 'amount' => 1, 'docID' => '4711', 'hash' => 'n5testdocument']);
            $row = $this->connection->fetchAssociative("SELECT * FROM s_order_documents WHERE hash = 'n5testdocument'");
            $type = $this->requestJson(200, 'GET', '/v1/document-types/' . self::INVOICE);
            $this->requestJson(200, 'PUT', '/v1/document-types/' . self::INVOICE, ['changed' => $type['changed'], 'name' => 'Bill', 'elements' => ['Footer' => ['value' => 'New']]]);

            static::assertSame('%PDF-stored', $files->read('documents/n5testdocument.pdf'));
            static::assertSame($row, $this->connection->fetchAssociative("SELECT * FROM s_order_documents WHERE hash = 'n5testdocument'"));
        } finally {
            $files->delete('documents/n5testdocument.pdf');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function input(): array
    {
        return ['name' => 'N5 document', 'key' => 'n5_document', 'numbers' => 'doc_0', 'template' => 'index.tpl'];
    }

    /**
     * @return array<string, mixed>
     */
    private function create(): array
    {
        return $this->requestJson(201, 'POST', '/v1/document-types', self::input());
    }

    private function otherShop(): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 0 ORDER BY id LIMIT 1');
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function documentTranslations(int $shopId): array
    {
        $data = $this->connection->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'documents' AND objectlanguage = ?", [$shopId]);

        return \is_string($data) ? unserialize($data, ['allowed_classes' => false]) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $state = [];
        foreach (self::TABLES as $table) {
            $state[$table] = $this->connection->fetchAllAssociative('SELECT * FROM ' . $table);
        }
        $files = $this->getContainer()->get('shopware.filesystem.private');
        \assert($files instanceof FilesystemOperator);
        $state['files'] = $files->directoryExists('documents')
            ? $files->listContents('documents', true)->map(static fn (StorageAttributes $file): string => $file->path())->toArray()
            : [];

        return $state;
    }
}
