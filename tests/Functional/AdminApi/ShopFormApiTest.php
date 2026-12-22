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
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use PHPUnit\Framework\TestCase;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Forms of the shop in the Admin API (docs/backend/forms.md).
 */
class ShopFormApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    /**
     * Saving writes the SEO URLs of all shops and leaves the last one registered; other tests expect the default shop.
     */
    protected function tearDown(): void
    {
        $this->getContainer()->get('models')->clear();
        $shop = $this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault();
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('forms');
    }

    public function testCreatesReadsAndChangesAForm(): void
    {
        $this->signIn();
        $form = $this->create();
        $id = (int) $form['id'];
        static::assertFalse($form['active']);
        static::assertSame([], $form['shopIds']);
        static::assertSame([], $form['addresses']);
        static::assertSame([['email', 1], ['street;no', 2]], array_map(static fn (array $field): array => [$field['name'], $field['position']], $form['fields']));
        static::assertSame([['emailTemplate', 'unknown', '{sVars.gone}']], array_map(static fn (array $problem): array => [$problem['field'], $problem['code'], $problem['text']], $form['mailProblems']));
        static::assertNotFalse($this->connection->fetchOne('SELECT id FROM s_cms_support_attributes WHERE cmsSupportID = ?', [$id]));

        $this->startNewRequest();
        $html = " <p class=\"a\">{x}</p>\r\n";
        $changed = $this->requestJson(200, 'PUT', '/v1/forms/' . $id, ['changed' => $form['changed'], 'active' => true, 'shopIds' => [1], 'text' => $html]);
        static::assertSame([$html, [1], true], [$changed['text'], $changed['shopIds'], $changed['active']]);
        static::assertSame('|1|', $this->connection->fetchOne('SELECT shop_ids FROM s_cms_support WHERE id = ?', [$id]));
        // The SEO URL exists without the cron job
        static::assertCount(1, $changed['addresses']);
        static::assertTrue($changed['addresses'][0]['seo']);
        static::assertStringContainsStringIgnoringCase('n5-formular', $changed['addresses'][0]['url']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', '/v1/forms/' . $id, ['changed' => $form['changed'], 'name' => 'Other'])['code']);

        $list = $this->requestJson(200, 'GET', '/v1/forms?q=N5+Formular&filter[shopId]=1&filter[active]=1&sort=-fieldCount');
        static::assertSame([[$id, 2, [1]]], array_map(static fn (array $row): array => [$row['id'], $row['fieldCount'], $row['shopIds']], $list['data']));
        static::assertSame([], $this->requestJson(200, 'GET', '/v1/forms?q=N5+Formular&filter[shopId]=2')['data']);

        $problem = $this->requestJson(422, 'PUT', '/v1/forms/' . $id, ['changed' => null, 'force' => true, 'email' => 'x', 'emailSubject' => '']);
        static::assertSame([['field' => 'email', 'code' => 'invalid'], ['field' => 'emailSubject', 'code' => 'required']], $problem['errors']);
        $problem = $this->requestJson(422, 'POST', '/v1/forms', ['name' => 'N5', 'fields' => [['name' => 'a', 'label' => 'A'], ['name' => 'A', 'label' => 'B']]]);
        static::assertContains(['field' => 'fields.1.name', 'code' => 'taken'], $problem['errors']);
        // Without "active" nobody sees the form by accident
        static::assertFalse($this->requestJson(201, 'POST', '/v1/forms', ['name' => 'N5 zwei', 'email' => 'n5@example.org', 'emailSubject' => 'x', 'emailTemplate' => 'x'])['active']);
        $this->requestJson(404, 'GET', '/v1/forms/987654321');
        $this->requestJson(404, 'PUT', '/v1/forms/987654321', ['changed' => null]);
        $this->requestJson(404, 'DELETE', '/v1/forms/987654321');
    }

    public function testChangesFields(): void
    {
        $this->signIn();
        $form = $this->create();
        $path = '/v1/forms/' . $form['id'];
        [$email, $street] = array_column($form['fields'], 'id');
        $this->getContainer()->get('translation')->write(2, 'forms', (int) $form['id'], ['emailSubject' => 'From {sVars.email}', 'name' => 'N5 form']);

        $this->startNewRequest();
        $added = $this->requestJson(201, 'POST', $path . '/fields', ['name' => 'when', 'label' => 'Wann', 'type' => 'date', 'required' => true]);
        static::assertSame(['when', 'date', 'normal', true, 3], array_map(static fn (string $key): mixed => $added['fields'][2][$key], ['name', 'type', 'class', 'required', 'position']));
        $date = $added['fields'][2]['id'];
        static::assertSame([['field' => 'name', 'code' => 'taken']], $this->requestJson(422, 'POST', $path . '/fields', ['name' => 'NO', 'label' => 'x'])['errors']);

        // The mail follows the new name, also where it is translated
        $this->startNewRequest();
        $renamed = $this->requestJson(200, 'PUT', $path . '/fields/' . $email, ['changed' => $form['fields'][0]['changed'], 'name' => 'mail', 'updatePlaceholders' => true]);
        static::assertSame('Von {sVars.mail}', $renamed['emailSubject']);
        static::assertSame('From {sVars.mail}', $this->getContainer()->get('translation')->read(2, 'forms', (int) $form['id'])['emailSubject']);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path . '/fields/' . $email, ['changed' => $form['fields'][0]['changed'], 'label' => 'x'])['code']);
        $this->startNewRequest();
        $renamed = $this->requestJson(200, 'PUT', $path . '/fields/' . $email, ['changed' => null, 'force' => true, 'name' => 'email']);
        static::assertSame('Von {sVars.mail}', $renamed['emailSubject']);
        static::assertSame(['{sVars.mail}', '{sVars.gone}'], array_column($renamed['mailProblems'], 'text'));

        $this->startNewRequest();
        $sorted = $this->requestJson(200, 'PUT', $path . '/fields/order', ['ids' => [$date, $street, $email]]);
        static::assertSame([[$date, 1], [$street, 2], [$email, 3]], array_map(static fn (array $field): array => [$field['id'], $field['position']], $sorted['fields']));
        // Sorting is no change of a field
        static::assertSame($renamed['fields'][0]['changed'], $sorted['fields'][2]['changed']);
        static::assertSame('fields_changed', $this->requestJson(409, 'PUT', $path . '/fields/order', ['ids' => [$date, $street]])['code']);

        $this->getContainer()->get('translation')->write(2, 'forms_elements', $date, ['label' => 'When']);
        $this->startNewRequest();
        $this->requestJson(204, 'DELETE', $path . '/fields/' . $date);
        static::assertFalse($this->connection->fetchOne("SELECT id FROM s_core_translations WHERE objecttype = 'forms_elements' AND objectkey = ?", [$date]));
        $this->requestJson(404, 'DELETE', $path . '/fields/' . $date);
        // A field of another form
        $other = $this->create();
        $this->requestJson(404, 'PUT', $path . '/fields/' . $other['fields'][0]['id'], ['changed' => null, 'label' => 'x']);
        $this->requestJson(404, 'DELETE', $path . '/fields/' . $other['fields'][0]['id']);
    }

    /**
     * The page of the form is cached, so every change of a field has to renew it, also a translated one.
     */
    public function testChangesOfFieldsRenewThePage(): void
    {
        $this->signIn();
        $form = $this->create();
        $path = '/v1/forms/' . $form['id'];
        [$first, $second] = array_column($form['fields'], 'id');
        $translation = '/v1/translations/form-field/' . $first . '/2';
        foreach ([
            [201, 'POST', $path . '/fields', ['name' => 'more', 'label' => 'Mehr']],
            [200, 'PUT', $path . '/fields/' . $first, ['changed' => null, 'force' => true, 'label' => 'Mail']],
            [200, 'PUT', $translation, ['changed' => null, 'values' => ['label' => 'Your mail']]],
            [204, 'DELETE', $path . '/fields/' . $second, null],
        ] as [$status, $method, $address, $body]) {
            $this->startNewRequest();
            static::assertSame(['f' . $form['id']], $this->renewedBy(fn () => $body === null ? $this->requestJson($status, $method, $address) : $this->requestJson($status, $method, $address, $body)), $method . ' ' . $address);
        }
        $ids = array_reverse(array_column($this->requestJson(200, 'GET', $path)['fields'], 'id'));
        $this->startNewRequest();
        static::assertSame(['f' . $form['id']], $this->renewedBy(fn () => $this->requestJson(200, 'PUT', $path . '/fields/order', ['ids' => $ids])));
    }

    public function testCopiesWithFieldsAndTranslations(): void
    {
        $this->signIn();
        $form = $this->create();
        $id = (int) $form['id'];
        $this->connection->update('s_cms_support', ['ticket_typeID' => 7, 'isocode' => 'en'], ['id' => $id]);
        $translation = $this->getContainer()->get('translation');
        $translation->write(2, 'forms', $id, ['name' => 'N5 form', 'emailSubject' => 'Subject']);
        $translation->write(2, 'forms_elements', $form['fields'][0]['id'], ['label' => 'Your mail']);
        $translation->write(2, 's_cms_support_attributes', $id, ['__attribute_n5' => 'x']);

        $this->startNewRequest();
        $copy = $this->requestJson(201, 'POST', '/v1/forms/' . $id . '/duplicate', ['name' => 'N5 Kopie']);
        static::assertNotSame($id, $copy['id']);
        static::assertSame('N5 Kopie', $copy['name']);
        $same = ['active', 'email', 'emailSubject', 'emailTemplate', 'text', 'text2', 'shopIds'];
        static::assertSame(array_intersect_key($form, array_flip($same)), array_intersect_key($copy, array_flip($same)));
        $fields = static fn (array $form): array => array_map(static fn (array $field): array => array_diff_key($field, ['id' => 1, 'changed' => 1]), $form['fields']);
        static::assertSame($fields($form), $fields($copy));
        static::assertSame(['ticket_typeID' => '7', 'isocode' => 'en'], array_map(strval(...), $this->connection->fetchAssociative('SELECT ticket_typeID, isocode FROM s_cms_support WHERE id = ?', [$copy['id']]) ?: []));
        // Not the translated name, it would hide the new one
        static::assertSame(['emailSubject' => 'Subject'], $translation->read(2, 'forms', (int) $copy['id']));
        static::assertSame(['label' => 'Your mail'], $translation->read(2, 'forms_elements', $copy['fields'][0]['id']));
        static::assertSame(['__attribute_n5' => 'x'], $translation->read(2, 's_cms_support_attributes', (int) $copy['id']));

        $this->requestJson(422, 'POST', '/v1/forms/' . $id . '/duplicate', ['name' => ' ']);
        $this->requestJson(400, 'POST', '/v1/forms/' . $id . '/duplicate', []);
        $this->requestJson(404, 'POST', '/v1/forms/987654321/duplicate', ['name' => 'x']);
    }

    /**
     * Neither when it is saved nor when the core writes all URLs.
     */
    public function testAnInactiveFormDoesNotTakeTheAddressOfAnother(): void
    {
        $this->signIn();
        $form = $this->create();
        $this->requestJson(200, 'PUT', '/v1/forms/' . $form['id'], ['changed' => $form['changed'], 'active' => true]);
        $addresses = fn (): array => $this->connection->fetchAllAssociative('SELECT subshopID, path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 ORDER BY subshopID', ['sViewport=forms&sFid=' . $form['id']]);
        $before = $addresses();
        static::assertNotSame([], $before);

        $same = $this->create();
        static::assertSame($form['name'], $same['name']);
        static::assertSame($before, $addresses());
        $table = $this->getContainer()->get('modules')->getModule('RewriteTable');
        $table->baseSetup();
        $table->sCreateRewriteTableContent();
        static::assertSame($before, $addresses());
    }

    public function testDeletingWarnsAboutLinks(): void
    {
        $this->signIn();
        $form = $this->create();
        $id = (int) $form['id'];
        $this->requestJson(200, 'PUT', '/v1/forms/' . $id, ['changed' => $form['changed'], 'active' => true]);
        $free = (int) $this->create()['id'];
        foreach ([$id, $id . '1'] as $target) {
            $this->connection->insert('s_core_snippets', ['namespace' => 'n5/test', 'shopID' => 1, 'localeID' => 1, 'name' => 'n5' . $target, 'value' => '<a href="{url controller=forms sFid=' . $target . '}">x</a>', 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        }
        $page = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_cms_static');
        $this->connection->update('s_cms_static', ['link' => 'shopware.php?sViewport=forms&sFid=' . $id], ['id' => $page]);
        // Another page leads there by the SEO address
        $address = $this->connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1', ['sViewport=forms&sFid=' . $id]);
        static::assertIsString($address);
        $this->connection->update('s_cms_static', ['link' => '/' . $address], ['id' => (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_cms_static')]);
        $element = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'inquiryid'");
        $this->connection->executeStatement('DELETE FROM s_core_config_values WHERE element_id = ?', [$element]);
        $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize($id)]);
        $this->getContainer()->get('translation')->write(2, 'forms', $id, ['name' => 'N5 form']);
        $this->getContainer()->get('translation')->write(2, 'forms_elements', $form['fields'][0]['id'], ['label' => 'Your mail']);

        $usages = $this->requestJson(200, 'GET', '/v1/usages/form?ids[]=' . $id)['data'][0];
        static::assertTrue($usages['forceable']);
        static::assertSame([['snippet', 1, 'breaks'], ['shop-page', 2, 'breaks'], ['setting', 1, 'breaks']], array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['effect']], $usages['usages']));
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', '/v1/forms/' . $id)['code']);

        $this->startNewRequest();
        $answer = $this->requestJson(200, 'POST', '/v1/forms/delete', ['ids' => [$id, $free, 987654321]]);
        static::assertSame(['deleted' => [$free], 'notFound' => [987654321], 'inUse' => [['id' => $id, 'name' => 'N5 Formular', 'forceable' => true]]], $answer);

        $this->startNewRequest();
        $renewed = $this->renewedBy(fn () => $this->requestJson(204, 'DELETE', '/v1/forms/' . $id . '?force=1'));
        static::assertSame(['f' . $id], $renewed);
        static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_cms_support_fields WHERE supportID = ?', [$id]));
        static::assertFalse($this->connection->fetchOne('SELECT id FROM s_cms_support_attributes WHERE cmsSupportID = ?', [$id]));
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_translations WHERE objecttype = 'forms' AND objectkey = ? OR objecttype = 'forms_elements' AND objectkey = ?", [$id, $form['fields'][0]['id']]));
        $this->requestJson(404, 'DELETE', '/v1/forms/' . $id);
    }

    /**
     * A shop without a value of its own uses the preset of the setting.
     */
    public function testTheInquiryFormOfTheSettingsIsInUse(): void
    {
        $this->signIn();
        $element = $this->connection->fetchAssociative("SELECT id, value FROM s_core_config_elements WHERE name = 'inquiryid'");
        static::assertIsArray($element);
        $this->connection->executeStatement('DELETE FROM s_core_config_values WHERE element_id = ?', [$element['id']]);
        $id = (int) unserialize((string) $element['value'], ['allowed_classes' => false]);
        static::assertContains('setting', array_column($this->requestJson(200, 'GET', '/v1/usages/form?ids[]=' . $id)['data'][0]['usages'], 'type'));
    }

    public function testPreviewShowsUnsavedValuesAndTranslations(): void
    {
        $this->signIn();
        $form = $this->create();
        $path = '/v1/forms/' . $form['id'] . '/preview';
        $answer = $this->requestJson(200, 'POST', $path, ['shopId' => 1, 'name' => 'A & B', 'text' => '<h2>N5 Kopf</h2>', 'emailSubject' => '{sVars.email} {sVars.no}', 'emailTemplate' => "{sVars.street}\n<b>{sVars.gone}</b>{if}"]);
        static::assertSame(1, $answer['shopId']);
        static::assertStringContainsString('<h1 class="forms--title">A &amp; B</h1>', $answer['html']);
        static::assertStringContainsString('<h2>N5 Kopf</h2>', $answer['html']);
        static::assertStringContainsString('<label class="field--label" for="email">E-Mail*</label>', $answer['html']);
        static::assertMatchesRegularExpression('/<input type="email" class="normal is--required required"[^>]* name="email"/', $answer['html']);
        static::assertStringContainsString('name="no"', $answer['html']);
        static::assertStringContainsString('Danke', $answer['confirmationHtml']);
        static::assertSame([], $answer['translated']);
        static::assertSame(['(E-Mail) (Nr.)', "(Straße)\n{sVars.gone}{if}", '(E-Mail)', ['n5@example.org']], [$answer['mail']['subject'], $answer['mail']['text'], $answer['mail']['replyTo'], $answer['mail']['to']]);
        static::assertSame(['html', 'unknown', 'html', 'smarty'], self::codes($answer['mail']['problems']));
        static::assertSame('N5 Formular', $this->connection->fetchOne('SELECT name FROM s_cms_support WHERE id = ?', [$form['id']]));

        $translation = $this->getContainer()->get('translation');
        $translation->write(2, 'forms', (int) $form['id'], ['name' => 'N5 form', 'emailSubject' => 'Subject']);
        $translation->write(2, 'forms_elements', $form['fields'][0]['id'], ['label' => 'Your mail']);
        $answer = $this->requestJson(200, 'POST', $path, ['shopId' => 2]);
        static::assertSame(['N5 form', 'Subject'], [$answer['title'], $answer['mail']['subject']]);
        static::assertStringContainsString('Your mail*', $answer['html']);
        static::assertSame(['name', 'emailSubject', 'fields'], $answer['translated']);

        static::assertSame([['field' => 'shopId', 'code' => 'not_found']], $this->requestJson(422, 'POST', $path, ['shopId' => 987654])['errors']);
        static::assertSame([['field' => 'active', 'code' => 'unknown']], $this->requestJson(422, 'POST', $path, ['active' => true])['errors']);
        $this->requestJson(404, 'POST', '/v1/forms/987654321/preview', ['shopId' => 1]);
    }

    /**
     * @return array<string, mixed>
     */
    private function create(): array
    {
        $this->startNewRequest();
        $form = $this->requestJson(201, 'POST', '/v1/forms', [
            'name' => 'N5 Formular', 'active' => false, 'email' => 'n5@example.org', 'emailSubject' => 'Von {sVars.email}', 'emailTemplate' => "{sVars.street} {sVars.no}\n{sVars.gone}", 'text2' => '<p>Danke</p>',
            'fields' => [
                ['name' => 'email', 'label' => 'E-Mail', 'type' => 'email', 'required' => true],
                ['name' => 'street;no', 'label' => 'Straße;Nr.', 'type' => 'text2'],
            ],
        ]);
        $this->startNewRequest();

        return $form;
    }

    /**
     * @param list<array<string, mixed>> $problems
     *
     * @return list<string>
     */
    private static function codes(array $problems): array
    {
        return array_map(strval(...), array_column($problems, 'code'));
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string> cache ids
     */
    private function renewedBy(callable $change): array
    {
        $renewed = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$renewed): void {
            $renewed[] = (string) $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $events->registerListener($handler);
        try {
            $change();
        } finally {
            $events->removeListener($handler);
        }

        return $renewed;
    }

    /**
     * Every request of a browser starts without loaded models.
     */
    private function startNewRequest(): void
    {
        $this->getContainer()->get('models')->clear();
    }
}
