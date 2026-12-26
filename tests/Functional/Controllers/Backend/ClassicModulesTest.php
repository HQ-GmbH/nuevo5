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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * What the modules of the classic backend store, count and answer.
 */
class ClassicModulesTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testCategoriesKeepTheirPlaceAndName(): void
    {
        $main = (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE `default` = 1');
        $parent = $this->category('n5 parent', $main);
        $child = $this->category('n5 child', $parent);

        $this->assertRefused('Category/moveTreeItem', ['id' => $parent, 'parentId' => $child, 'position' => 0]);
        $this->assertRefused('Category/delete', ['id' => $main]);
        $this->assertRefused('Category/updateDetail', ['id' => $child, 'name' => ' ']);
        static::assertSame('n5 child', $this->connection->fetchOne('SELECT description FROM s_categories WHERE id = ?', [$child]));

        $this->translation('category', $child);
        $this->assertAccepted('Category/delete', ['id' => $parent]);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$child]));
        static::assertFalse($this->connection->fetchOne("SELECT 1 FROM s_core_translations WHERE objecttype = 'category' AND objectkey = ?", [$child]));
    }

    public function testSettingsRefuseWhatTheShopCannotUse(): void
    {
        $country = $this->connection->fetchAssociative('SELECT id, countryname AS name, countryiso AS iso, iso3 FROM s_core_countries WHERE id = 2');
        static::assertIsArray($country);
        foreach ([['iso' => 'de'], ['iso' => 'GB'], ['iso3' => 'D'], ['forceStateInRegistration' => true, 'displayStateInRegistration' => false]] as $change) {
            $this->assertRefused('Config/saveValues', ['_repositoryClass' => 'country'] + $change + $country);
        }
        $this->assertAccepted('Config/saveValues', ['_repositoryClass' => 'country'] + $country);

        $currency = $this->connection->fetchAssociative('SELECT id, currency, name, `standard` AS `default`, factor, templatechar AS symbol, symbol_position AS symbolPosition, position FROM s_core_currencies WHERE id = 2');
        static::assertIsArray($currency);
        $this->assertRefused('Config/saveValues', ['_repositoryClass' => 'currency', 'currency' => 'EUR'] + $currency);
        $this->assertRefused('Config/saveValues', ['_repositoryClass' => 'currency', 'currency' => 'us'] + $currency);
    }

    public function testAnEmptySettingOfAShopKeepsUsingTheInheritedValue(): void
    {
        $form = (int) $this->connection->fetchOne('SELECT form_id FROM s_core_config_elements WHERE form_id > 0 ORDER BY id LIMIT 1');
        $this->connection->insert('s_core_config_elements', ['form_id' => $form, 'name' => 'n5Number', 'value' => 'i:30;', 'label' => 'n5', 'type' => 'number', 'required' => 0, 'position' => 0, 'scope' => 1, 'options' => serialize(['minValue' => 6])]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_core_shops', ['main_id' => 1, 'name' => 'n5', 'position' => 0, 'secure' => 0, 'category_id' => 3, 'locale_id' => 1, 'currency_id' => 1, 'customer_group_id' => 1, 'customer_scope' => 0, '`default`' => 0, 'active' => 1]);
        $shop = (int) $this->connection->lastInsertId();
        $save = fn ($value) => ['id' => $form, 'elements' => [['id' => $id, 'name' => 'n5Number', 'type' => 'number', 'value' => 30, 'values' => [['shopId' => $shop, 'value' => $value]]]]];
        $stored = fn () => $this->connection->fetchOne('SELECT value FROM s_core_config_values WHERE element_id = ? AND shop_id = ?', [$id, $shop]);

        $this->assertAccepted('Config/saveForm', $save(''));
        $this->assertAccepted('Config/saveForm', $save(null));
        $this->assertRefused('Config/saveForm', $save(3));
        static::assertFalse($stored());
        $this->assertAccepted('Config/saveForm', $save(10));
        $this->assertRefused('Config/saveForm', $save(''));
        static::assertSame('i:10;', $stored());
    }

    public function testNewVoucherCodesKeepRedeemedOnes(): void
    {
        $voucher = ['description' => 'n5', 'numberofunits' => 5, 'value' => 1, 'minimumcharge' => 0, 'shippingfree' => 0, 'valid_from' => null, 'valid_to' => null, 'ordercode' => '', 'percental' => 0, 'numorder' => 1, 'strict' => 0, 'taxconfig' => 'default'];
        $this->connection->insert('s_emarketing_vouchers', ['vouchercode' => 'N5GENERAL', 'modus' => 0, 'ordercode' => 'n5a'] + $voucher);
        $this->connection->insert('s_emarketing_vouchers', ['vouchercode' => '', 'modus' => 1, 'ordercode' => 'n5b'] + $voucher);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_emarketing_voucher_codes', ['voucherID' => $id, 'code' => 'N5GENERAL', 'cashed' => 1]);

        $this->assertAccepted('Voucher/createVoucherCodes', ['voucherId' => $id, 'numberOfUnits' => 5, 'codePattern' => 'N5%d%d%d%d%d%d', 'deletePreviousVoucherCodes' => 'false']);
        static::assertSame('1', (string) $this->connection->fetchOne("SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ? AND code = 'N5GENERAL'", [$id]));
        static::assertSame('5', (string) $this->connection->fetchOne("SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ? AND code <> 'N5GENERAL'", [$id]));
    }

    public function testDiscountsOfACustomerGroupAreChangedInPlace(): void
    {
        $group = (int) $this->connection->fetchOne("SELECT id FROM s_core_customergroups WHERE groupkey = 'H'");
        $save = fn (array $discounts): array => $this->callBackend('Config/saveValues', ['_repositoryClass' => 'customerGroup', 'id' => $group, 'key' => 'H', 'name' => 'Händler', 'discounts' => $discounts]);

        static::assertTrue($save([['value' => 100, 'discount' => 5], ['value' => 200, 'discount' => 10]])['success']);
        $first = $this->connection->fetchOne('SELECT id FROM s_core_customergroups_discounts WHERE groupID = ? AND basketdiscountstart = 100', [$group]);
        static::assertTrue($save([['value' => 100, 'discount' => 7]])['success']);
        static::assertEquals([['id' => $first, 'basketdiscount' => 7, 'basketdiscountstart' => 100]], $this->connection->fetchAllAssociative('SELECT id, basketdiscount, basketdiscountstart FROM s_core_customergroups_discounts WHERE groupID = ?', [$group]));

        static::assertFalse($save([['value' => 100, 'discount' => 1], ['value' => 100, 'discount' => 2]])['success']);
        static::assertEquals(7, $this->connection->fetchOne('SELECT basketdiscount FROM s_core_customergroups_discounts WHERE groupID = ?', [$group]));
    }

    public function testDispatchAndPaymentInUseStay(): void
    {
        $this->connection->insert('s_order', ['ordernumber' => 'n5-1', 'userID' => 1, 'paymentID' => 4, 'dispatchID' => 9, 'status' => 0, 'invoice_amount' => 10, 'currencyFactor' => 1, 'ordertime' => '2026-01-01 10:00:00', 'subshopID' => 1, 'language' => '1'] + $this->orderTexts());
        $this->assertRefused('Shipping/delete', ['id' => 9]);
        $this->assertRefused('Payment/deletePayment', ['id' => 4]);
        static::assertEquals(9, $this->connection->fetchOne('SELECT id FROM s_premium_dispatch WHERE id = 9'));
        static::assertEquals(4, $this->connection->fetchOne('SELECT id FROM s_core_paymentmeans WHERE id = 4'));
    }

    public function testASiteNeedsNameAndGroup(): void
    {
        $texts = array_fill_keys(['tpl1variable', 'tpl1path', 'tpl2variable', 'tpl2path', 'tpl3variable', 'tpl3path', 'html', 'link', 'target', 'pageTitle', 'metaKeywords', 'metaDescription'], '');
        $answer = $this->assertAccepted('Site/saveSite', ['description' => 'n5 page', 'grouping' => 'left,bottom', 'position' => 1, 'active' => 1, 'parentId' => 0] + $texts);
        $row = $this->connection->fetchAssociative("SELECT id, `grouping` FROM s_cms_static WHERE description = 'n5 page'");
        static::assertIsArray($row, (string) json_encode($answer));
        static::assertSame('left|bottom', $row['grouping']);

        $this->assertRefused('Site/saveSite', ['helperId' => $row['id'], 'description' => 'n5 page', 'grouping' => '', 'position' => 1] + $texts);
        static::assertSame('left|bottom', $this->connection->fetchOne('SELECT `grouping` FROM s_cms_static WHERE id = ?', [$row['id']]));
    }

    public function testTheOverviewCountsDaysWithoutVisitors(): void
    {
        $this->connection->executeStatement("DELETE FROM s_statistics_visitors WHERE datum BETWEEN '2019-03-01' AND '2019-03-03'");
        $this->connection->insert('s_statistics_visitors', ['shopID' => 1, 'datum' => '2019-03-01', 'uniquevisits' => 10, 'pageimpressions' => 30, 'deviceType' => 'desktop']);
        $this->connection->insert('s_statistics_visitors', ['shopID' => 1, 'datum' => '2019-03-01', 'uniquevisits' => 5, 'pageimpressions' => 10, 'deviceType' => 'mobile']);
        foreach (['2019-03-01 10:00:00' => 20, '2019-03-02 11:00:00' => 40] as $time => $amount) {
            $this->connection->insert('s_order', ['ordernumber' => 'n5-' . $amount, 'userID' => 1, 'paymentID' => 4, 'dispatchID' => 9, 'status' => 0, 'invoice_amount' => $amount, 'currencyFactor' => 2, 'ordertime' => $time, 'subshopID' => 1, 'language' => '1'] + $this->orderTexts());
        }

        $days = array_column($this->assertAccepted('Overview/getOrderSummary', ['fromDate' => '2019-03-01', 'toDate' => '2019-03-03'])['data'], null, 'date');
        static::assertCount(2, $days);
        [$second, $first] = array_values($days);
        static::assertEquals([15, 40, 1, 10], [$first['visits'], $first['hits'], $first['countOrders'], $first['amount']]);
        static::assertEquals([0, 1, 20], [(int) $second['visits'], $second['countOrders'], $second['amount']]);
    }

    public function testTheConversionRatesOfEveryDayHaveTheSameColumns(): void
    {
        $this->connection->insert('s_statistics_visitors', ['shopID' => 1, 'datum' => '2019-04-01', 'uniquevisits' => 10, 'pageimpressions' => 30, 'deviceType' => 'desktop']);
        $this->connection->insert('s_order', ['ordernumber' => 'n5-1', 'userID' => 1, 'paymentID' => 4, 'dispatchID' => 9, 'status' => 0, 'invoice_amount' => 1, 'currencyFactor' => 1, 'ordertime' => '2019-04-02 10:00:00', 'subshopID' => 1, 'language' => '1'] + $this->orderTexts());

        $data = $this->assertAccepted('Analytics/getRating', ['fromDate' => '2019-04-01', 'toDate' => '2019-04-03', 'selectedShops' => '1'])['data'];
        static::assertCount(2, $data);
        static::assertSame(array_keys($data[0]), array_keys($data[1]));
        static::assertSame([10, 1], [array_sum(array_column($data, 'visits')), array_sum(array_column($data, 'orderCount'))]);
    }

    public function testAnUnknownSortingShowsNoProducts(): void
    {
        static::assertSame([], $this->assertAccepted('ManualSorting/list', ['categoryId' => 3, 'sortingId' => 99999])['data']);
    }

    public function testDeletingWhatIsGoneAlreadyIsNoError(): void
    {
        foreach (['Voucher/deleteVoucher' => ['id' => 999999], 'Partner/deletePartner' => ['id' => 999999], 'ProductFeed/deleteFeed' => ['id' => 999999], 'Banner/deleteBanner' => ['id' => 999999], 'Log/deleteLogs' => ['id' => 999999]] as $path => $params) {
            static::assertNotFalse($this->callBackend($path, $params)['success'] ?? false, $path);
        }
    }

    public function testACopiedMailTemplateHasItsOwnAttachmentsAndName(): void
    {
        $this->connection->executeStatement("INSERT INTO s_core_config_mails (name, frommail, fromname, subject, content, contentHTML, ishtml, attachment, mailtype, context, dirty) VALUES ('n5mail', '', '', 's', 'c', '', 0, '', 1, NULL, 0)");
        $mail = (int) $this->connection->lastInsertId();
        $media = (int) $this->connection->fetchOne('SELECT id FROM s_media ORDER BY id LIMIT 1');
        $this->connection->insert('s_core_config_mails_attachments', ['mailID' => $mail, 'mediaID' => $media, 'shopID' => null]);

        $this->assertAccepted('Mail/copyMail', ['id' => $mail]);
        $this->assertAccepted('Mail/copyMail', ['id' => $mail]);

        $copies = $this->connection->fetchFirstColumn("SELECT id FROM s_core_config_mails WHERE name IN ('Copy of n5mail', 'Copy of n5mail (2)')");
        static::assertCount(2, $copies);
        foreach ([$mail, ...$copies] as $id) {
            static::assertEquals(1, $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_config_mails_attachments WHERE mailID = ?', [$id]));
        }
    }

    public function testTheNameOfADocumentMailStays(): void
    {
        $id = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_mails WHERE name = 'document_invoice'");
        if ($id === 0) {
            $this->connection->executeStatement("INSERT INTO s_core_config_mails (name, frommail, fromname, subject, content, contentHTML, ishtml, attachment, mailtype, context, dirty) VALUES ('document_invoice', '', '', 's', 'c', '', 0, '', 4, NULL, 0)");
            $id = (int) $this->connection->lastInsertId();
        }
        $this->assertAccepted('Mail/updateMail', ['id' => $id, 'name' => 'n5', 'subject' => 'n5 subject', 'content' => 'c', 'contentHtml' => '', 'fromMail' => 'a@example.org', 'fromName' => 'n5', 'isHtml' => 0]);
        static::assertSame(['name' => 'document_invoice', 'subject' => 'n5 subject'], $this->connection->fetchAssociative('SELECT name, subject FROM s_core_config_mails WHERE id = ?', [$id]));
    }

    public function testAnAlbumWithAlbumsBelowStays(): void
    {
        $this->connection->insert('s_media_album', ['name' => 'n5 parent', 'parentID' => null, 'position' => 1]);
        $parent = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_media_album', ['name' => 'n5 sub', 'parentID' => $parent, 'position' => 1]);
        $child = (int) $this->connection->lastInsertId();

        $this->assertRefused('MediaManager/removeAlbum', ['albumID' => $parent]);
        $this->assertAccepted('MediaManager/removeAlbum', ['albumID' => $child]);
        $this->assertAccepted('MediaManager/removeAlbum', ['albumID' => $parent]);
        static::assertFalse($this->connection->fetchOne('SELECT 1 FROM s_media_album WHERE id IN (?, ?)', [$parent, $child]));
    }

    public function testMailsAreOnlySentAgainToValidAddresses(): void
    {
        $this->connection->insert('s_mail_log', ['subject' => 'n5', 'sender' => 'a@example.org', 'sent_at' => '2026-01-01 00:00:00', 'content_text' => 'n5', 'content_html' => '']);
        $this->assertRefused('MailLog/resendMail', ['id' => $this->connection->lastInsertId(), 'recipients' => [['mailAddress' => 'not an address']]]);
    }

    public function testTemplatesOfShoppingWorldsInUseStay(): void
    {
        $this->connection->insert('s_emotion_templates', ['name' => 'n5 template', 'file' => 'n5.tpl']);
        $template = (int) $this->connection->lastInsertId();
        $emotion = (int) $this->connection->fetchOne('SELECT id FROM s_emotion WHERE preview_id IS NULL ORDER BY id LIMIT 1');
        if ($emotion === 0) {
            $emotion = $this->emotion();
        }
        $this->connection->update('s_emotion', ['template_id' => $template], ['id' => $emotion]);

        static::assertFalse($this->callBackend('Emotion/deleteTemplate', ['id' => 1])['success']);
        static::assertFalse($this->callBackend('Emotion/deleteTemplate', ['id' => $template])['success']);
        static::assertSame(['n5 template'], array_column($this->assertAccepted('Emotion/getTemplates', ['search' => 'n5 temp', 'start' => 0, 'limit' => 20])['data'], 'name'));

        $this->connection->update('s_emotion', ['template_id' => 1], ['id' => $emotion]);
        $this->assertAccepted('Emotion/deleteTemplate', ['id' => $template]);
    }

    public function testACopiedShoppingWorldKeepsTranslationsAtTheRightElement(): void
    {
        $emotion = $this->emotion();
        $component = (int) $this->connection->fetchOne("SELECT id FROM s_library_component WHERE x_type = 'emotion-components-html-element'");
        foreach (['one', 'two'] as $text) {
            // Hidden elements all have the same place
            $this->connection->insert('s_emotion_element', ['emotionID' => $emotion, 'componentID' => $component, 'start_row' => 1, 'start_col' => 1, 'end_row' => 1, 'end_col' => 1, 'css_class' => $text]);
            $this->translation('emotionElement', (int) $this->connection->lastInsertId(), $text);
        }

        $this->assertAccepted('Emotion/duplicate', ['emotionId' => $emotion, 'forDevice' => '0']);
        $copy = $this->connection->fetchOne("SELECT id FROM s_emotion WHERE name = 'n5 world - Copy'");
        $texts = $this->connection->fetchAllKeyValue("SELECT e.css_class, t.objectdata FROM s_emotion_element e INNER JOIN s_core_translations t ON t.objecttype = 'emotionElement' AND t.objectkey = e.id WHERE e.emotionID = ?", [$copy]);
        static::assertCount(2, $texts);
        foreach ($texts as $class => $data) {
            static::assertStringContainsString((string) $class, (string) $data);
        }
    }

    public function testTheListOfShoppingWorldsShowsAllCategories(): void
    {
        $emotion = $this->emotion();
        $main = (int) $this->connection->fetchOne('SELECT category_id FROM s_core_shops WHERE `default` = 1');
        foreach (['n5 aaa', 'n5 bbb'] as $name) {
            $this->connection->insert('s_emotion_categories', ['emotion_id' => $emotion, 'category_id' => $this->category($name, $main)]);
        }
        $data = $this->assertAccepted('Emotion/list', ['filter' => [['property' => 'filter', 'value' => 'n5 aaa']], 'start' => 0, 'limit' => 20])['data'];
        static::assertSame(['n5 aaa,n5 bbb'], array_column($data, 'categoriesNames'));
    }

    public function testSavingATranslationReportsSuccess(): void
    {
        $this->assertAccepted('Translation/saveTranslation', ['type' => 'forms', 'key' => 5, 'language' => 2, 'merge' => 0, 'data' => ['name' => 'n5']]);
        static::assertStringContainsString('n5', (string) $this->connection->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'forms' AND objectkey = 5 AND objectlanguage = '2'"));
    }

    public function testAnswersToRatingsGetADate(): void
    {
        $this->connection->insert('s_articles_vote', ['articleID' => 2, 'name' => 'n5', 'headline' => 'n5', 'comment' => '', 'points' => 5, 'datum' => '2020-01-01 00:00:00', 'active' => 1, 'email' => '', 'answer' => '']);
        $id = (int) $this->connection->lastInsertId();
        $date = fn () => $this->connection->fetchOne('SELECT answer_date FROM s_articles_vote WHERE id = ?', [$id]);

        $this->assertAccepted('Vote/update', ['id' => $id, 'answer' => 'Danke']);
        static::assertStringStartsWith(date('Y-'), (string) $date());
        $this->assertAccepted('Vote/update', ['id' => $id, 'answer' => '']);
        static::assertNull($date());
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function assertAccepted(string $path, array $params): array
    {
        $answer = $this->callBackend($path, $params);
        static::assertTrue($answer['success'] ?? null, $path . ': ' . json_encode($answer, JSON_PARTIAL_OUTPUT_ON_ERROR));

        return $answer;
    }

    /**
     * @param array<array-key, mixed> $params
     */
    private function assertRefused(string $path, array $params): void
    {
        $answer = $this->callBackend($path, $params);
        static::assertFalse($answer['success'] ?? null, $path . ': ' . json_encode($answer, JSON_PARTIAL_OUTPUT_ON_ERROR));
        $message = $answer['message'] ?? $answer['errorMsg'] ?? '';
        static::assertIsString($message);
        static::assertNotSame('', $message, $path);
    }

    private function category(string $name, int $parent): int
    {
        $path = (string) $this->connection->fetchOne('SELECT path FROM s_categories WHERE id = ?', [$parent]);
        $this->connection->insert('s_categories', ['parent' => $parent, 'path' => '|' . $parent . ($path === '' ? '|' : $path), 'description' => $name, 'active' => 1, 'added' => '2026-01-01', 'changed' => '2026-01-01', '`left`' => 0, '`right`' => 0, 'level' => 0, 'blog' => 0, 'hidefilter' => 0, 'hidetop' => 0]);

        return (int) $this->connection->lastInsertId();
    }

    private function emotion(): int
    {
        $this->connection->executeStatement("INSERT INTO s_emotion (active, name, `cols`, cell_spacing, cell_height, article_height, `rows`, create_date, modified, template_id, device, fullscreen, mode, position, is_landingpage, seo_title, seo_keywords, seo_description) VALUES (0, 'n5 world', 4, 10, 185, 2, 20, NOW(), NOW(), 1, '0,1,2,3,4', 0, 'fluid', 1, 0, '', '', '')");

        return (int) $this->connection->lastInsertId();
    }

    private function translation(string $type, int $key, string $text = 'n5'): void
    {
        $this->connection->insert('s_core_translations', ['objecttype' => $type, 'objectdata' => serialize(['description' => $text]), 'objectkey' => $key, 'objectlanguage' => '2', 'dirty' => 1]);
    }

    /**
     * @return array<string, string|int>
     */
    private function orderTexts(): array
    {
        return array_fill_keys(['transactionID', 'comment', 'customercomment', 'internalcomment', 'partnerID', 'temporaryID', 'referer', 'trackingcode', 'currency'], '')
            + array_fill_keys(['invoice_amount_net', 'invoice_shipping', 'invoice_shipping_net', 'net', 'taxfree', 'cleared'], 0);
    }
}
