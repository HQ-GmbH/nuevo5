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
use Nuevo5\AdminApi\MailTemplate\MailTestSender;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Zend_Mail_Transport_Abstract;

/**
 * Mail templates in the Admin API (docs/backend/mail-templates.md). No test sends a mail: the transport is replaced.
 */
class MailTemplateApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    private Zend_Mail_Transport_Abstract $transport;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->transport = new class() extends Zend_Mail_Transport_Abstract {
            /**
             * @var list<array{recipients: string, header: string, body: string}>
             */
            public array $sent = [];

            protected function _sendMail(): void
            {
                $this->sent[] = ['recipients' => (string) $this->recipients, 'header' => (string) $this->header, 'body' => (string) $this->body];
            }
        };
        $this->getContainer()->get(MailTestSender::class)->transport = $this->transport;
    }

    /**
     * The preview registers a shop; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $this->getContainer()->get(MailTestSender::class)->transport = null;
        $this->getContainer()->get('models')->clear();
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('mail-templates');
    }

    public function testListNamesGroups(): void
    {
        $this->signIn();
        $items = array_column($this->requestJson(200, 'GET', '/v1/mail-templates')['data'], null, 'name');

        static::assertSame('system', $items['sORDER']['group']);
        static::assertNull($items['sORDER']['label']);
        static::assertFalse($items['sORDER']['deletable']);
        static::assertSame('orderStatus', $items['sORDERSTATEMAIL1']['group']);
        static::assertSame('paymentStatus', $items['sORDERSTATEMAIL12']['group']);
        static::assertNotEmpty($items['sORDERSTATEMAIL1']['label']);
        static::assertSame('document', $items['document_invoice']['group']);
        static::assertNotEmpty($items['document_invoice']['label']);
        static::assertSame('document', $items['sORDERDOCUMENTS']['group']);
    }

    public function testCreatesAndChangesATemplate(): void
    {
        $this->signIn();
        $created = $this->requestJson(201, 'POST', '/v1/mail-templates', ['name' => 'N5 Own', 'subject' => 'Hello', 'content' => 'Text']);
        static::assertSame('user', $created['group']);
        static::assertTrue($created['nameEditable']);
        static::assertTrue($created['edited']);
        $path = '/v1/mail-templates/' . $created['id'];

        $taken = $this->requestJson(422, 'POST', '/v1/mail-templates', ['name' => 'N5 Own', 'subject' => 'Hello']);
        static::assertSame([['field' => 'name', 'code' => 'taken']], $taken['errors']);
        // Recipients would get an empty mail
        $empty = $this->requestJson(422, 'PUT', $path, ['changed' => $created['changed'], 'isHtml' => true]);
        static::assertSame([['field' => 'contentHtml', 'code' => 'required']], $empty['errors']);

        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $created['changed'], 'name' => 'N5 Renamed', 'isHtml' => true, 'contentHtml' => '<p>Text</p>']);
        static::assertSame(['N5 Renamed', 'Hello', true, '<p>Text</p>'], [$changed['name'], $changed['subject'], $changed['isHtml'], $changed['contentHtml']]);

        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['changed' => $created['changed'], 'subject' => 'Other'])['code']);
        $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'subject' => 'Other']);
        $this->requestJson(404, 'PUT', '/v1/mail-templates/987654321', ['changed' => null]);
    }

    /**
     * Cron jobs know a template by its name only.
     */
    public function testCronJobsFollowANewName(): void
    {
        $this->signIn();
        $created = $this->requestJson(201, 'POST', '/v1/mail-templates', ['name' => 'N5 Cron', 'subject' => 'Hello']);
        $job = (int) $this->connection->fetchOne("SELECT id FROM s_crontab WHERE action = 'article_stock'");
        $others = $this->connection->fetchAllKeyValue('SELECT id, inform_template FROM s_crontab WHERE id <> ?', [$job]);
        $this->connection->update('s_crontab', ['inform_template' => 'N5 Cron'], ['id' => $job]);

        $this->requestJson(200, 'PUT', '/v1/mail-templates/' . $created['id'], ['changed' => $created['changed'], 'name' => 'N5 Cron new']);

        static::assertSame('N5 Cron new', $this->connection->fetchOne('SELECT inform_template FROM s_crontab WHERE id = ?', [$job]));
        static::assertSame($others, $this->connection->fetchAllKeyValue('SELECT id, inform_template FROM s_crontab WHERE id <> ?', [$job]));
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', '/v1/mail-templates/' . $created['id'])['code']);
    }

    /**
     * MySQL would store question marks without an error.
     */
    public function testEmojisAreNotLostSilently(): void
    {
        $this->signIn();
        $created = $this->requestJson(201, 'POST', '/v1/mail-templates', ['name' => 'N5 Emoji', 'subject' => 'Grüße – 20 €']);
        static::assertSame('Grüße – 20 €', $created['subject']);

        $refused = $this->requestJson(422, 'PUT', '/v1/mail-templates/' . $created['id'], ['changed' => $created['changed'], 'subject' => "Sale \u{1F600}"]);
        static::assertSame([['field' => 'subject', 'code' => 'characters']], $refused['errors']);
        static::assertSame($created['changed'], $this->requestJson(200, 'GET', '/v1/mail-templates/' . $created['id'])['changed']);
    }

    public function testTemplatesOfTheShopKeepTheirNameAndStay(): void
    {
        $this->signIn();
        $id = $this->idOf('sORDER');
        $refused = $this->requestJson(422, 'PUT', '/v1/mail-templates/' . $id, ['changed' => null, 'force' => true, 'name' => 'Other']);
        static::assertSame([['field' => 'name', 'code' => 'readOnly']], $refused['errors']);
        static::assertSame('not_deletable', $this->requestJson(409, 'DELETE', '/v1/mail-templates/' . $id)['code']);
        $result = $this->requestJson(200, 'POST', '/v1/mail-templates/delete', ['ids' => [$id, 987654321]]);
        static::assertSame([['id' => $id, 'name' => 'sORDER', 'code' => 'not_deletable']], $result['refused']);
        static::assertSame([987654321], $result['notFound']);

        $detail = $this->requestJson(200, 'GET', '/v1/mail-templates/' . $id);
        $saved = $this->requestJson(200, 'PUT', '/v1/mail-templates/' . $id, ['changed' => $detail['changed'], 'subject' => 'Your order']);
        static::assertSame(['Your order', $detail['content'], true], [$saved['subject'], $saved['content'], $saved['edited']]);
        // A mail of the shop changes the stored data, but not what the editor shows
        $this->connection->update('s_core_config_mails', ['context' => serialize(['a' => 1])], ['id' => $id]);
        static::assertSame($saved['changed'], $this->requestJson(200, 'GET', '/v1/mail-templates/' . $id)['changed']);
    }

    public function testBrokenTextsNeedAConfirmation(): void
    {
        $this->signIn();
        $id = $this->idOf('sORDER');
        $body = ['changed' => null, 'force' => true, 'content' => "Hello\n{if \$sComment}\nno end"];
        $problem = $this->requestJson(409, 'PUT', '/v1/mail-templates/' . $id, $body);
        static::assertSame('template_error', $problem['code']);
        static::assertSame(['content', 'syntax'], [$problem['templateErrors'][0]['field'], $problem['templateErrors'][0]['code']]);
        static::assertIsInt($problem['templateErrors'][0]['line']);

        $saved = $this->requestJson(200, 'PUT', '/v1/mail-templates/' . $id, $body + ['ignoreTemplateErrors' => true]);
        static::assertSame($body['content'], $saved['content']);
        // Old notation of a variable without "$"
        $this->requestJson(200, 'PUT', '/v1/mail-templates/' . $id, ['content' => 'Number {sOrderNumber}'] + $body);
    }

    /**
     * Every template the shop comes with must have invented data that let it render.
     */
    public function testPreviewOfAllTemplates(): void
    {
        $this->signIn();
        $failed = [];
        foreach ($this->requestJson(200, 'GET', '/v1/mail-templates')['data'] as $item) {
            $preview = $this->requestJson(200, 'GET', '/v1/mail-templates/' . $item['id'] . '/preview');
            if ($preview['error'] !== null || $preview['subject'] === '' || trim((string) $preview['text']) === '') {
                $failed[$item['name']] = $preview['error'] ?? 'empty';
            }
        }
        static::assertSame([], $failed);
    }

    public function testPreviewUsesInventedDataAndSavesNothing(): void
    {
        $this->signIn();
        $id = $this->idOf('sORDER');
        $context = serialize([
            'sOrderNumber' => '4711', 'billingaddress' => ['lastname' => 'Geheim', 'firstname' => 'Petra'], 'secretField' => 'Secret of Petra',
        ]);
        $this->connection->update('s_core_config_mails', ['context' => $context], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $before = $this->connection->fetchAssociative('SELECT * FROM s_core_config_mails WHERE id = ?', [$id]);

        $preview = $this->requestJson(200, 'POST', '/v1/mail-templates/' . $id . '/preview', ['values' => [
            'subject' => 'Order {$sOrderNumber}',
            'contentHtml' => '<p>{$billingaddress.lastname} {$secretField} {$sOrderDetails|count} {$sOrderDetails.0.price|currency}</p>',
        ]]);

        static::assertNull($preview['error']);
        static::assertSame('Order 20003', $preview['subject']);
        static::assertStringContainsString('Mustermann Beispieltext 2 19,95', $preview['html']);
        static::assertStringNotContainsString('Geheim', $preview['html'] . $preview['text']);
        static::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM s_core_config_mails WHERE id = ?', [$id]));
        $variables = array_column($this->requestJson(200, 'GET', '/v1/mail-templates/' . $id . '/variables')['data'], 'example', 'path');
        static::assertSame('Beispieltext', $variables['secretField']);
        static::assertStringNotContainsString('Petra', (string) json_encode($variables));
        $this->requestJson(422, 'POST', '/v1/mail-templates/' . $id . '/preview', ['shopId' => 987654321]);
        $this->requestJson(422, 'POST', '/v1/mail-templates/' . $id . '/preview', ['values' => ['context' => []]]);
    }

    public function testPreviewShowsTheTranslationOfTheShop(): void
    {
        $this->signIn();
        $id = $this->idOf('sORDER');
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE active = 1 AND `default` = 0 ORDER BY id LIMIT 1');
        $this->requestJson(200, 'PUT', '/v1/translations/mail-template/' . $id . '/' . $shopId, ['changed' => null, 'values' => ['subject' => 'Translated {$sOrderNumber}']]);

        $preview = $this->requestJson(200, 'GET', '/v1/mail-templates/' . $id . '/preview?shopId=' . $shopId);
        static::assertSame([$shopId, 'Translated 20003', ['subject']], [$preview['shopId'], $preview['subject'], $preview['translatedFields']]);
        static::assertNotSame('Translated 20003', $this->requestJson(200, 'GET', '/v1/mail-templates/' . $id . '/preview')['subject']);
    }

    /**
     * The choice of shops offers them, and their mails are prepared before the shop opens.
     */
    public function testPreviewOfAShopThatIsNotActive(): void
    {
        $this->signIn();
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 0 ORDER BY id LIMIT 1');
        $this->connection->update('s_core_shops', ['active' => 0], ['id' => $shopId]);
        $this->getContainer()->get('models')->clear();

        $preview = $this->requestJson(200, 'GET', '/v1/mail-templates/' . $this->idOf('sORDER') . '/preview?shopId=' . $shopId);
        static::assertSame([$shopId, null], [$preview['shopId'], $preview['error']]);
    }

    public function testPreviewHidesSettings(): void
    {
        $this->signIn();
        $id = $this->idOf('sORDER');
        $preview = $this->requestJson(200, 'POST', '/v1/mail-templates/' . $id . '/preview', ['values' => [
            'content' => '{config name=mailerPassword} {$sConfig.mailerPassword} {config name=shopName} {$sConfig.sSHOPNAME}',
        ]]);
        static::assertNull($preview['error']);
        static::assertStringStartsWith('[mailerPassword] [mailerPassword] ', $preview['text']);
        static::assertStringNotContainsString('[', substr($preview['text'], 34));
        static::assertSame(['mailerPassword'], $preview['hiddenSettings']);
    }

    #[DataProvider('forbiddenTexts')]
    public function testPreviewRefuses(string $text, string $code = 'blocked'): void
    {
        $this->signIn();
        $preview = $this->requestJson(200, 'POST', '/v1/mail-templates/' . $this->idOf('sORDER') . '/preview', ['values' => ['content' => "Line\n" . $text]]);

        static::assertNull($preview['text']);
        static::assertSame(['content', $code], [$preview['error']['field'], $preview['error']['code']], (string) $preview['error']['message']);
        if ($code !== 'runtime') {
            static::assertSame(2, $preview['error']['line']);
        }
        static::assertStringNotContainsString('eval:', $preview['error']['message']);
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}>
     */
    public static function forbiddenTexts(): iterable
    {
        yield 'function that calls functions' => ['{array_map("phpinfo", [1])|count}'];
        yield 'modifier that calls functions' => ['{["phpinfo"]|array_map:[1]|count}'];
        yield 'sorting function' => ['{$x = [2, 1]}{$x|usort:"phpinfo"}'];
        yield 'command' => ['{system("id")}'];
        yield 'static class' => ['{Shopware\\Models\\Mail\\Mail::MAILTYPE_USER}'];
        yield 'constant' => ['{$smarty.const.PHP_VERSION}'];
        yield 'super global' => ['{$smarty.server.PATH}'];
        yield 'template object' => ['{$smarty.template_object}'];
        yield 'controller' => ['{action module=backend controller=index}'];
        yield 'file' => ['{fetch file="/etc/hostname"}'];
        yield 'included file' => ['{include file="file:/etc/hostname"}', 'runtime'];
        yield 'syntax' => ['{if}', 'syntax'];
    }

    public function testTestMailGoesToTheGivenAddressOnly(): void
    {
        $this->signIn();
        $path = '/v1/mail-templates/' . $this->idOf('sORDER') . '/test-mail';
        static::assertSame([['field' => 'recipient', 'code' => 'required']], $this->requestJson(422, 'POST', $path, [])['errors']);
        static::assertSame([['field' => 'recipient', 'code' => 'invalid']], $this->requestJson(422, 'POST', $path, ['recipient' => 'a@example.org, b@example.org'])['errors']);
        static::assertSame('template_error', $this->requestJson(409, 'POST', $path, ['recipient' => 'test@example.org', 'values' => ['subject' => '{if}']])['code']);
        static::assertSame([], $this->sent());

        $answer = $this->requestJson(200, 'POST', $path, ['recipient' => 'test@example.org', 'values' => ['subject' => 'Order {$sOrderNumber}']]);
        static::assertSame(['recipient' => 'test@example.org', 'remaining' => MailTestSender::MAX_PER_HOUR - 1], $answer);
        $sent = $this->sent();
        static::assertCount(1, $sent);
        static::assertSame('test@example.org', $sent[0]['recipients']);
        static::assertStringContainsString('Subject: [Test] Order 20003', $sent[0]['header']);
        $log = $this->connection->fetchAssociative('SELECT * FROM s_core_log ORDER BY id DESC LIMIT 1');
        static::assertIsArray($log);
        static::assertStringContainsString('sORDER', $log['text']);
        static::assertStringNotContainsString('test@example.org', (string) json_encode($log));

        // The remaining ones of the hour
        for ($number = 1; $number < MailTestSender::MAX_PER_HOUR; ++$number) {
            unset($log['id']);
            $this->connection->executeStatement(
                'INSERT INTO s_core_log (type, `key`, text, date, user, ip_address, user_agent, value4) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                array_values($log)
            );
        }
        $refused = $this->request('POST', $path, ['recipient' => 'test@example.org']);
        static::assertSame(429, $refused->getStatusCode());
        static::assertGreaterThan(0, (int) $refused->headers->get('Retry-After'));
        static::assertCount(1, $this->sent());
    }

    public function testDuplicateCopiesEverythingButTheStoredData(): void
    {
        $this->signIn();
        $id = $this->idOf('sORDER');
        $this->connection->update('s_core_config_mails', ['context' => serialize(['sComment' => 'Petra Geheim'])], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        $mediaId = $this->insertMedium('n5-terms');
        $this->requestJson(200, 'POST', '/v1/mail-templates/' . $id . '/attachments', ['mediaIds' => [$mediaId]]);
        $shopId = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 0 ORDER BY id LIMIT 1');
        $this->requestJson(200, 'PUT', '/v1/translations/mail-template/' . $id . '/' . $shopId, ['changed' => null, 'values' => ['subject' => 'Translated']]);

        $copy = $this->requestJson(201, 'POST', '/v1/mail-templates/' . $id . '/duplicate', []);
        static::assertSame(['sORDER (Kopie)', 'user', true], [$copy['name'], $copy['group'], $copy['deletable']]);
        static::assertSame('sORDER (Kopie 2)', $this->requestJson(201, 'POST', '/v1/mail-templates/' . $id . '/duplicate', [])['name']);
        $path = '/v1/mail-templates/' . $copy['id'];
        static::assertSame([$mediaId], array_map(static fn (array $row): int => $row['medium']['mediaId'], $this->requestJson(200, 'GET', $path . '/attachments')['data']));
        static::assertSame('Translated', $this->requestJson(200, 'GET', $path . '/preview?shopId=' . $shopId)['subject']);
        static::assertStringNotContainsString('Geheim', (string) $this->connection->fetchOne('SELECT context FROM s_core_config_mails WHERE id = ?', [$copy['id']]));
        // The variables of the original are known without its name
        static::assertStringContainsString('20003', (string) $this->requestJson(200, 'GET', $path . '/preview')['text']);

        // Used by a cron job
        $job = (int) $this->connection->fetchOne("SELECT id FROM s_crontab WHERE action = 'article_stock'");
        $this->connection->update('s_crontab', ['inform_template' => 'sORDER (Kopie)'], ['id' => $job]);
        $used = $this->requestJson(409, 'DELETE', $path);
        static::assertSame(['in_use', 'cron-job', false], [$used['code'], $used['usages'][0]['type'], $used['forceable']]);
        $this->connection->update('s_crontab', ['inform_template' => ''], ['id' => $job]);

        $this->requestJson(204, 'DELETE', $path);
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_translations WHERE objecttype = 'config_mails' AND objectkey = ?", [$copy['id']]));
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_config_mails_attachments WHERE mailID = ?', [$copy['id']]));
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_config_mails_attachments WHERE mailID = ? AND mediaID = ?', [$id, $mediaId]));
    }

    #[DataProvider('attributeRows')]
    public function testDuplicateCopiesTranslationsOfFreeTextFields(bool $hasRow): void
    {
        $this->signIn();
        $id = $this->idOf('sVOUCHER');
        $table = 's_core_config_mails_attributes';
        $this->connection->delete($table, ['mailID' => $id]);
        if ($hasRow) {
            $this->connection->insert($table, ['mailID' => $id]);
        }
        $data = serialize(['__attribute_n5_note' => 'Note']);
        $this->connection->insert('s_core_translations', ['objecttype' => $table, 'objectdata' => $data, 'objectkey' => $id, 'objectlanguage' => '2', 'dirty' => 1]);

        $copy = $this->requestJson(201, 'POST', '/v1/mail-templates/' . $id . '/duplicate', []);

        static::assertSame([$data], $this->connection->fetchFirstColumn('SELECT objectdata FROM s_core_translations WHERE objecttype = ? AND objectkey = ?', [$table, $copy['id']]));
        static::assertSame($hasRow ? 1 : 0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE mailID = ?', [$copy['id']]));
    }

    /**
     * @return iterable<string, array{0: bool}>
     */
    public static function attributeRows(): iterable
    {
        yield 'with free text fields' => [true];
        yield 'translation only' => [false];
    }

    public function testAttachmentsForAllShopsOrOne(): void
    {
        $this->signIn();
        $path = '/v1/mail-templates/' . $this->idOf('sORDER') . '/attachments';
        $first = $this->insertMedium('n5-first');
        $second = $this->insertMedium('n5-second');
        $this->requestJson(200, 'POST', $path, ['mediaIds' => [$first, $second], 'shopId' => null]);
        // Attached once, even if sent again
        $rows = $this->requestJson(200, 'POST', $path, ['mediaIds' => [$first], 'shopId' => null])['data'];
        static::assertSame([[$first, null], [$second, null]], array_map(static fn (array $row): array => [$row['medium']['mediaId'], $row['shopId']], $rows));

        $moved = array_column($this->requestJson(200, 'PUT', $path . '/' . $rows[0]['id'], ['shopId' => 1])['data'], 'shopId', 'id');
        static::assertSame(1, $moved[$rows[0]['id']]);
        $back = array_column($this->requestJson(200, 'PUT', $path . '/' . $rows[0]['id'], ['shopId' => null])['data'], 'shopId', 'id');
        static::assertNull($back[$rows[0]['id']]);
        $this->requestJson(200, 'POST', $path, ['mediaIds' => [$first], 'shopId' => 1]);
        static::assertSame([['field' => 'shopId', 'code' => 'duplicate']], $this->requestJson(422, 'PUT', $path . '/' . $rows[0]['id'], ['shopId' => 1])['errors']);
        static::assertSame([['field' => 'shopId', 'code' => 'not_found']], $this->requestJson(422, 'POST', $path, ['mediaIds' => [$first], 'shopId' => 987654321])['errors']);
        static::assertSame([['field' => 'mediaIds', 'code' => 'not_found']], $this->requestJson(422, 'POST', $path, ['mediaIds' => [987654321]])['errors']);
        // Attachments of another template
        $other = '/v1/mail-templates/' . $this->idOf('sVOUCHER') . '/attachments';
        $this->requestJson(404, 'PUT', $other . '/' . $rows[0]['id'], ['shopId' => 1]);
        $this->requestJson(200, 'POST', $other . '/delete', ['ids' => [$rows[0]['id']]]);
        static::assertCount(3, $this->requestJson(200, 'GET', $path)['data']);

        static::assertCount(1, $this->requestJson(200, 'POST', $path . '/delete', ['ids' => array_column($rows, 'id')])['data']);
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media WHERE id = ?', [$first]));
    }

    public function testReadersSeeTheStoredPreviewOnly(): void
    {
        $this->signInWithPrivileges(['mail' => ['read']]);
        $path = '/v1/mail-templates/' . $this->idOf('sORDER');
        $this->requestJson(200, 'GET', $path . '/preview');
        $this->requestJson(403, 'POST', $path . '/preview', ['values' => []]);
        $this->requestJson(403, 'POST', $path . '/test-mail', ['recipient' => 'test@example.org']);
        static::assertSame([], $this->sent());
    }

    /**
     * @return list<array{recipients: string, header: string, body: string}>
     */
    private function sent(): array
    {
        return $this->transport->sent ?? [];
    }

    private function idOf(string $name): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM s_core_config_mails WHERE name = ?', [$name]);
    }

    private function insertMedium(string $name): int
    {
        $this->connection->insert('s_media', [
            'albumID' => -10, 'name' => $name, 'description' => '', 'path' => 'media/pdf/' . $name . '.pdf', 'type' => 'PDF',
            'extension' => 'pdf', 'file_size' => 1, 'userID' => 1, 'created' => '2026-01-01',
        ]);

        return (int) $this->connection->lastInsertId();
    }
}
