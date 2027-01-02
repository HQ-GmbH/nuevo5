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
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware_Components_Translation;

/**
 * Setup checklist through the Admin API (docs/backend/setup-checklist.md): every item recognises what is missing and what
 * has been done, "not needed" with a reason, privileges, and the tile of the start page.
 */
class SetupChecklistApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const TEXT = '<p>Own text</p>';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('setup-checklist', ['key' => 'mail']);
    }

    public function testEveryItemCanBeRead(): void
    {
        $this->signIn();
        $list = $this->requestJson(200, 'GET', '/v1/setup-checklist');

        static::assertSame(['shop-data', 'legal-pages', 'mail', 'theme', 'document-logo', 'taxes', 'shipping', 'payment', 'articles', 'https', 'cronjobs', 'software-updates'], array_column($list['items'], 'key'));
        static::assertNotContains('unknown', array_column($list['items'], 'status'));
        static::assertSame(12, array_sum($list['counts']));
        static::assertSame('done', $this->item('articles')['status']);
        static::assertNotSame([], $this->item('taxes')['facts']);
    }

    /**
     * @param callable(self): void $break
     * @param callable(self): void $repair
     */
    #[DataProvider('items')]
    public function testItemIsOpenUntilTheShopIsSetUp(string $key, string $code, callable $break, callable $repair): void
    {
        $this->signIn();
        $break($this);
        $item = $this->item($key);
        static::assertSame('open', $item['status']);
        static::assertContains($code, array_column($item['findings'], 'code'));

        $repair($this);
        static::assertNotContains($code, array_column($this->item($key)['findings'], 'code'));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: callable, 3: callable}>
     */
    public static function items(): iterable
    {
        yield 'shop name' => ['shop-data', 'default_name', static fn (self $test) => $test->config('shopName', null), static fn (self $test) => $test->config('shopName', 'My shop')];
        yield 'company' => ['shop-data', 'no_company', static fn (self $test) => $test->config('company', ' '), static fn (self $test) => $test->config('company', 'My company')];
        yield 'address' => ['shop-data', 'no_address', static fn (self $test) => $test->config('address', null), static fn (self $test) => $test->config('address', "Street 1\nTown")];
        yield 'example text' => ['legal-pages', 'example_text', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_cms_static SET html = ? WHERE id = 3', ['<p>Isericordaliter Occatio ter aut</p>']);
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_cms_static SET html = ?', [self::TEXT]);
        }];
        yield 'no imprint' => ['legal-pages', 'no_imprint', static function (self $test): void {
            $test->connection->executeStatement("UPDATE s_cms_static SET active = 0 WHERE description LIKE '%Impressum%' OR description LIKE '%mprint%' OR description LIKE '%egal notice%'");
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_cms_static SET active = 1, description = ?, html = ? WHERE id = 3', ['Impressum', self::TEXT]);
        }];
        yield 'example address' => ['mail', 'example_address', static fn (self $test) => $test->config('mail', 'info@example.com'), static fn (self $test) => $test->config('mail', 'info@my-shop.de')];
        yield 'mails to a file' => ['mail', 'only_file', static fn (self $test) => $test->config('mailer_mailer', 'file'), static fn (self $test) => $test->config('mailer_mailer', 'smtp')];
        yield 'address of a form' => ['mail', 'example_form', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_cms_support SET active = 1, email = ?', ['info@example.com']);
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_cms_support SET email = ?', ['info@my-shop.de']);
        }];
        yield 'logo' => ['theme', 'default_logo', static fn (self $test) => $test->logo('frontend/_public/src/img/logos/logo--tablet.png'), static fn (self $test) => $test->logo('media/image/my-logo.png')];
        yield 'logo of the invoice' => ['document-logo', 'no_logo', static fn (self $test) => $test->documentLogo(''), static fn (self $test) => $test->documentLogo('<p><img src="logo.png" alt=""></p>')];
        yield 'shipping of the installation' => ['shipping', 'example_method', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0');
            $test->shippingMethod(3.9);
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_premium_shippingcosts SET value = 4.9');
        }];
        yield 'no shipping' => ['shipping', 'no_method', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0');
        }, static fn (self $test) => $test->shippingMethod(4.9)];
        yield 'no payment' => ['payment', 'no_method', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_core_paymentmeans SET active = 0');
        }, static function (self $test): void {
            $test->connection->executeStatement("UPDATE s_core_paymentmeans SET active = 1 WHERE name = 'invoice'");
        }];
        yield 'bank account' => ['payment', 'no_bank_account', static function (self $test): void {
            $test->connection->executeStatement("UPDATE s_core_paymentmeans SET active = 1 WHERE name = 'prepayment'");
            $test->config('bankAccount', null);
        }, static fn (self $test) => $test->config('bankAccount', 'My bank')];
        yield 'placeholder instead of the bank account' => ['payment', 'bank_placeholder', static function (self $test): void {
            $test->connection->executeStatement("UPDATE s_core_paymentmeans SET active = 1 WHERE name = 'prepayment'");
            $test->connection->executeStatement("UPDATE s_core_config_mails SET contentHTML = CONCAT(contentHTML, 'Konto: ###<br/>') WHERE name = 'sORDER'");
        }, static function (self $test): void {
            $test->connection->executeStatement("UPDATE s_core_config_mails SET contentHTML = REPLACE(contentHTML, '###', '1') WHERE name = 'sORDER'");
        }];
        yield 'no active article' => ['articles', 'none_active', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_articles SET active = 0');
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_articles SET active = 1');
        }];
        yield 'no HTTPS, from the system check' => ['https', 'https-shop', static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_core_shops SET secure = 0');
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_core_shops SET secure = 1');
        }];
        yield 'cron jobs of the installation' => ['cronjobs', 'not_set_up', static function (self $test): void {
            $test->connection->executeStatement("UPDATE s_crontab SET `start` = '2010-10-16 12:26:44', `end` = '2010-10-16 12:26:44'");
        }, static function (self $test): void {
            $test->connection->executeStatement('UPDATE s_crontab SET `start` = ? WHERE active = 1', [date('Y-m-d H:i:s', time() - 7200)]);
        }];
    }

    public function testCronjobsThatStoppedLongAgoAreSetUp(): void
    {
        $this->signIn();
        $this->connection->executeStatement("UPDATE s_crontab SET `start` = '2025-01-01 00:00:00', `end` = '2025-01-01 00:00:00'");
        static::assertSame(['never_started'], array_column($this->item('cronjobs')['findings'], 'code'));
    }

    public function testPlaceholderInTheTranslatedOrderConfirmation(): void
    {
        $this->signIn();
        $this->connection->executeStatement("UPDATE s_core_paymentmeans SET active = 1 WHERE name = 'prepayment'");
        $this->config('bankAccount', 'My bank');
        static::assertNull($this->finding('payment', 'bank_placeholder'), 'the installation has none');

        $this->connection->insert('s_core_translations', [
            'objecttype' => 'config_mails',
            'objectkey' => (int) $this->connection->fetchOne("SELECT id FROM s_core_config_mails WHERE name = 'sORDER'"),
            'objectlanguage' => '98',
            'objectdata' => serialize(['content' => "Our bank connection:\nAccount: ###\nBIN: ###"]),
        ]);
        static::assertNotNull($this->finding('payment', 'bank_placeholder'));

        $this->connection->executeStatement("UPDATE s_core_paymentmeans SET active = 0 WHERE name = 'prepayment'");
        static::assertNull($this->finding('payment', 'bank_placeholder'), 'nobody gets the text');
    }

    public function testPagesCountForEachShop(): void
    {
        $this->signIn();
        $this->connection->executeStatement("UPDATE s_core_shops SET active = 1, locale_id = (SELECT id FROM s_core_locales WHERE locale = 'en_GB') WHERE id = 2");
        $this->connection->executeStatement("UPDATE s_cms_static SET active = 0 WHERE description REGEXP 'mpressum|mprint|egal notice'");
        $this->connection->executeStatement("UPDATE s_cms_static SET active = 1, description = 'Impressum', html = ?, `grouping` = 'left', shop_ids = NULL WHERE id = 3", [self::TEXT]);
        static::assertNull($this->finding('legal-pages', 'no_imprint'));

        $this->connection->executeStatement("UPDATE s_cms_static SET shop_ids = '|1|' WHERE id = 3");
        $name = (string) $this->connection->fetchOne('SELECT name FROM s_core_shops WHERE id = 2');
        static::assertSame(['code' => 'no_imprint', 'count' => 1, 'check' => null, 'shops' => [$name]], $this->finding('legal-pages', 'no_imprint'));

        $this->connection->executeStatement("UPDATE s_core_shops SET locale_id = (SELECT id FROM s_core_locales WHERE locale = 'fr_FR') WHERE id = 2");
        static::assertNull($this->finding('legal-pages', 'no_imprint'), 'names in other languages are unknown');

        $this->connection->executeStatement("UPDATE s_cms_static SET shop_ids = NULL, `grouping` = 'disabled' WHERE id = 3");
        static::assertContains('no_imprint', array_column($this->item('legal-pages')['findings'], 'code'), 'a draft is not visible');
    }

    public function testLogoOfTheInvoiceCountsForEachShop(): void
    {
        $this->signIn();
        $this->connection->executeStatement('UPDATE s_core_shops SET active = 1 WHERE id = 2');
        $this->documentLogo('');
        $shops = $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1');
        static::assertSame(\count($shops), $this->finding('document-logo', 'no_logo')['count'] ?? 0);

        $invoice = (int) $this->connection->fetchOne("SELECT id FROM s_core_documents WHERE `key` = 'invoice'");
        $this->getContainer()->get(Shopware_Components_Translation::class)->write(2, 'documents', 1, [$invoice => ['Logo_Value' => '<img src="logo.png">']]);
        static::assertSame(\count($shops) - 1, $this->finding('document-logo', 'no_logo')['count'] ?? 0);
    }

    public function testNotNeededWithAReason(): void
    {
        $this->config('company', null);
        $this->signIn();
        foreach ([[], ['reason' => ' '], ['reason' => str_repeat('x', 501)], ['reason' => "\u{1F600}"], ['reason' => 'x', 'other' => 1]] as $body) {
            $this->requestJson(422, 'POST', '/v1/setup-checklist/items/shop-data/skip', $body);
        }
        $this->requestJson(404, 'POST', '/v1/setup-checklist/items/unknown/skip', ['reason' => 'x']);

        $before = $this->requestJson(200, 'GET', '/v1/setup-checklist')['counts'];
        $list = $this->requestJson(200, 'POST', '/v1/setup-checklist/items/shop-data/skip', ['reason' => 'Only for testing']);
        static::assertSame([$before['open'] - 1, $before['skipped'] + 1], [$list['counts']['open'], $list['counts']['skipped']]);
        $item = $this->item('shop-data');
        static::assertSame('skipped', $item['status']);
        static::assertSame('Only for testing', $item['skipped']['reason']);
        static::assertNotNull($item['skipped']['user']);
        // A finding of the system check marked as intended is something else
        static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . Acknowledgements::TABLE . " WHERE check_key = 'setup-shop-data'"));

        $this->requestJson(200, 'POST', '/v1/setup-checklist/items/shop-data/skip', ['reason' => 'Other reason']);
        static::assertSame('Other reason', $this->item('shop-data')['skipped']['reason']);

        $this->requestJson(200, 'POST', '/v1/setup-checklist/items/shop-data/skip/delete', []);
        static::assertSame('open', $this->item('shop-data')['status']);
        static::assertNull($this->item('shop-data')['skipped']);
    }

    public function testDetailsNeedTheRightOfTheItem(): void
    {
        $this->config('company', null);
        $this->connection->executeStatement('UPDATE s_core_paymentmeans SET active = 0');
        $this->signInWithPrivileges(['config' => ['read', 'update']]);

        $payment = $this->item('payment');
        static::assertSame(['open', true, [], []], [$payment['status'], $payment['restricted'], $payment['findings'], $payment['facts']]);
        static::assertFalse($this->item('shop-data')['restricted']);
        $this->requestJson(403, 'POST', '/v1/setup-checklist/items/payment/skip', ['reason' => 'x']);
        $this->requestJson(403, 'POST', '/v1/setup-checklist/items/payment/skip/delete', []);
    }

    public function testTileDisappearsWhenNothingIsOpen(): void
    {
        $this->config('company', null);
        $this->signIn();
        static::assertContains('setup', $this->tiles());
        $tile = $this->requestJson(200, 'GET', '/v1/dashboard/tiles/setup')['data'];
        static::assertFalse($tile['complete']);
        static::assertSame('shop-data', $tile['next'][0]);
        static::assertLessThanOrEqual(3, \count($tile['next']));

        foreach ($this->requestJson(200, 'GET', '/v1/setup-checklist')['items'] as $item) {
            if ($item['status'] !== 'done') {
                $this->requestJson(200, 'POST', '/v1/setup-checklist/items/' . $item['key'] . '/skip', ['reason' => 'x']);
            }
        }
        static::assertNotContains('setup', $this->tiles());
        static::assertTrue($this->requestJson(200, 'GET', '/v1/setup-checklist')['complete']);
        static::assertTrue($this->requestJson(200, 'GET', '/v1/dashboard/tiles/setup')['data']['complete']);

        $this->requestJson(200, 'POST', '/v1/setup-checklist/items/shop-data/skip/delete', []);
        static::assertContains('setup', $this->tiles());

        $this->signInWithPrivileges(['order' => ['read']]);
        static::assertNotContains('setup', $this->tiles());
        $this->requestJson(404, 'GET', '/v1/dashboard/tiles/setup');
    }

    /**
     * @return list<string>
     */
    private function tiles(): array
    {
        return array_column($this->requestJson(200, 'GET', '/v1/dashboard')['tiles'], 'name');
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $key): array
    {
        return array_column($this->requestJson(200, 'GET', '/v1/setup-checklist')['items'], null, 'key')[$key];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function finding(string $key, string $code): ?array
    {
        return array_column($this->item($key)['findings'], null, 'code')[$code] ?? null;
    }

    /**
     * Value for every shop; null: the default
     */
    private function config(string $name, ?string $value): void
    {
        $element = (int) $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
        $this->connection->delete('s_core_config_values', ['element_id' => $element]);
        if ($value !== null) {
            $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize($value)]);
        }
    }

    private function logo(string $path): void
    {
        foreach ($this->connection->fetchFirstColumn("SELECT id FROM s_core_templates_config_elements WHERE name = 'desktopLogo'") as $element) {
            $this->connection->delete('s_core_templates_config_values', ['element_id' => (int) $element]);
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops') as $shop) {
                $this->connection->insert('s_core_templates_config_values', ['element_id' => (int) $element, 'shop_id' => (int) $shop, 'value' => serialize($path)]);
            }
        }
    }

    private function documentLogo(string $value): void
    {
        $this->connection->executeStatement("DELETE FROM s_core_translations WHERE objecttype = 'documents'");
        $this->connection->executeStatement("UPDATE s_core_documents_box SET value = ? WHERE name = 'Logo'", [$value]);
    }

    private function shippingMethod(float $costs): void
    {
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_premium_dispatch WHERE `type` = 0');
        $this->connection->update('s_premium_dispatch', ['active' => 1, 'name' => 'Standard Versand'], ['id' => $id]);
        $this->connection->delete('s_premium_shippingcosts', ['dispatchID' => $id]);
        $this->connection->executeStatement('INSERT INTO s_premium_shippingcosts (`from`, value, factor, dispatchID) VALUES (0, ?, 0, ?)', [$costs, $id]);
    }
}
