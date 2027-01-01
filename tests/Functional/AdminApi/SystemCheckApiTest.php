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
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckCronSubscriber;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRegistry;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRunner;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadObstacle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\Request;

/**
 * System check through the Admin API (docs/backend/system-check.md): every data check with a record of its own that is
 * broken, marking as intended, privileges.
 */
class SystemCheckApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testOnlyTheUsualHeadersOfAProxyAreTrusted(): void
    {
        static::assertSame(
            Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT,
            $this->getContainer()->getParameter('shopware.trustedheaderset')
        );
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('system-check', ['key' => 'article-price']);
    }

    public function testAllChecksRunOnTheDemoData(): void
    {
        $this->signIn();
        $overview = $this->requestJson(200, 'GET', '/v1/system-checks');
        $keys = array_column(array_filter($overview['checks'], static fn (array $check): bool => !$check['live'] && $check['key'] !== 'webserver-paths'), 'key');
        $result = $this->requestJson(200, 'POST', '/v1/system-checks/check', ['keys' => $keys]);
        static::assertSame([], $result['busy']);
        static::assertSame($keys, array_column($result['data'], 'key'));
        foreach ($result['data'] as $check) {
            static::assertNotNull($check['checkedAt'], $check['key']);
            static::assertNotContains('check_failed', array_column($check['details'], 'code'), $check['key']);
            // As in the page: the answer matches the description, and neither paths nor hashes are in it
            $findings = json_encode($this->requestJson(200, 'GET', '/v1/system-checks/results/' . $check['key'] . '/findings'));
            static::assertStringNotContainsString((string) json_encode($this->getContainer()->getParameter('kernel.root_dir')), (string) $findings);
            static::assertStringNotContainsString('$2y$', (string) $findings);
        }
        $summary = $this->requestJson(200, 'GET', '/v1/system-checks/summary');
        static::assertLessThanOrEqual(3, \count($summary['top']));
    }

    /**
     * The console may start processes where the web server must not, so its result would say nothing.
     */
    public function testTrialStartOfPluginsNeverRunsAtNight(): void
    {
        $this->signIn();
        $this->connection->executeStatement('DELETE FROM ' . SystemCheckRunner::TABLE);
        $overview = $this->requestJson(200, 'GET', '/v1/system-checks');
        $checks = array_column($overview['checks'], null, 'key');
        static::assertSame([false, false], [$checks['plugin-trial']['nightly'], $checks['plugin-trial']['onDemand']]);
        static::assertSame([false, true], [$checks['plugin-trial-start']['nightly'], $checks['plugin-trial-start']['onDemand']]);
        $unchecked = array_filter($overview['checks'], static fn (array $check): bool => $check['status'] === null);
        static::assertArrayHasKey('plugin-trial-start', array_column($unchecked, null, 'key'));
        static::assertSame(\count($unchecked) - 1, $overview['unchecked'], 'does not keep the light from turning green');
    }

    /**
     * The plugin management warns because of the last trial start and points to this check.
     */
    public function testCheckOfTheTrialKnowsWhatTheLastOneHasShown(): void
    {
        $this->signIn();
        $loadCheck = $this->getContainer()->get(PluginLoadCheck::class);
        $remember = new ReflectionMethod($loadCheck, 'remember');
        $details = fn (): array => $this->requestJson(200, 'POST', '/v1/system-checks/check', ['keys' => ['plugin-trial']])['data'][0]['details'];
        try {
            $remember->invoke($loadCheck, new PluginLoadObstacle(PluginLoadObstacle::OTHER_VERSION, ['process' => '7.4', 'shop' => '8.3']));
            static::assertSame([['params' => ['process' => '7.4', 'shop' => '8.3'], 'code' => 'other_version', 'severity' => 'warning', 'count' => 1]], $details());
        } finally {
            $remember->invoke($loadCheck, null);
        }
        static::assertSame([], $details());
    }

    public function testMailTemplatesTheShopCannotSendAreFound(): void
    {
        $key = 'mail-template-commands';
        $id = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_mails WHERE name = 'sORDER'");
        $codes = fn (): string => implode(', ', $this->reasonsOf($key, $id));
        static::assertSame('', $codes());
        $content = (string) $this->connection->fetchOne('SELECT content FROM s_core_config_mails WHERE id = ?', [$id]);

        // A tag nobody knows may belong to a plugin that registers it in the shop only
        $this->connection->update('s_core_config_mails', ['content' => $content . '{n5_unknown}'], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        static::assertSame('', $codes());

        $this->connection->update('s_core_config_mails', ['content' => $content . '{array_map("strrev", ["a"])|count}'], ['id' => $id]);
        $this->getContainer()->get('models')->clear();
        static::assertSame('blocked', $codes());

        $this->connection->update('s_core_config_mails', ['content' => $content], ['id' => $id]);
        $this->connection->delete('s_core_translations', ['objecttype' => 'config_mails', 'objectkey' => $id]);
        $this->connection->insert('s_core_translations', [
            'objecttype' => 'config_mails', 'objectkey' => $id, 'objectlanguage' => '2', 'objectdata' => serialize(['subject' => '{PHP_VERSION}']),
        ]);
        $this->getContainer()->get('models')->clear();
        static::assertSame('blocked_translation', $codes());

        $element = (int) $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'emailfooterplain'");
        $this->connection->executeStatement('DELETE FROM s_core_config_values WHERE element_id = ?', [$element]);
        $this->connection->insert('s_core_config_values', ['element_id' => $element, 'shop_id' => 1, 'value' => serialize('{fetch file="n5"}')]);
        static::assertSame(['setting_emailfooterplain' => 'blocked_setting'], $this->reasonsOf($key, 0));
        $this->getContainer()->get('models')->clear();
    }

    /**
     * @param callable(Connection, string): int $save stores the text and returns the id of the record
     */
    #[DataProvider('storedTexts')]
    public function testStoredTextsWithCommandsThatAreNotAllowedAreFound(string $key, string $code, string $record, callable $save, bool $hasName = false): void
    {
        $this->signIn();
        $findings = fn (int $id): array => array_values(array_filter(
            $this->requestJson(200, 'GET', '/v1/system-checks/results/' . $key . '/findings')['data'],
            static fn (array $finding): bool => $finding['entityId'] === $id && $finding['code'] === $code
        ));
        $id = $save($this->connection, 'n5 {$name|upper} {if $name}1{/if}');
        static::assertSame([], $findings($id));

        $save($this->connection, "n5\n{fetch file=\"n5\"}");
        $found = $findings($id);
        static::assertCount(1, $found);
        static::assertSame(2, $found[0]['params']['line']);
        static::assertSame($record, $found[0]['record']['type']);
        static::assertSame($id, $found[0]['record']['id']);
        static::assertSame($hasName, $found[0]['record']['name'] !== null);
        static::assertSame($key === 'page-text-commands' ? 'warning' : 'error', $found[0]['severity']);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: callable(Connection, string): int, 4?: bool}>
     */
    public static function storedTexts(): iterable
    {
        $translation = static fn (string $type, int $id, callable $data): callable => static function (Connection $connection, string $text) use ($type, $id, $data): int {
            $connection->delete('s_core_translations', ['objecttype' => $type]);
            $connection->insert('s_core_translations', ['objecttype' => $type, 'objectkey' => 1, 'objectlanguage' => '2', 'objectdata' => serialize($data($text))]);

            return $id;
        };
        $setting = static fn (string $name): callable => static function (Connection $connection, string $text) use ($name): int {
            $id = (int) $connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ?', [$name]);
            $connection->delete('s_core_config_values', ['element_id' => $id]);
            $connection->insert('s_core_config_values', ['element_id' => $id, 'shop_id' => 1, 'value' => serialize($text)]);

            return $id;
        };

        yield 'document' => ['stored-template-commands', 'document', 'document_type', static function (Connection $connection, string $text): int {
            $connection->executeStatement("UPDATE s_core_documents_box SET value = ? WHERE documentID = 1 AND name = 'Header'", [$text]);

            return 1;
        }];
        yield 'translation of a document' => ['stored-template-commands', 'document', 'document_type', $translation('documents', 1, static fn (string $text): array => [1 => ['Header_Value' => $text]])];
        yield 'newsletter' => ['stored-template-commands', 'newsletter', 'newsletter', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne("SELECT id FROM s_campaigns_mailings WHERE subject = 'N5'");
            if ($id === 0) {
                $connection->insert('s_campaigns_mailings', [
                    'datum' => '2026-01-01', '`groups`' => '', 'subject' => 'N5', 'sendermail' => '', 'sendername' => '', 'plaintext' => 0, 'templateID' => 1,
                    'languageID' => 1, 'status' => 0, 'locked' => null, 'recipients' => 0, 'clicked' => 0, 'customergroup' => 'EK', 'publish' => 0,
                ]);
                $id = (int) $connection->lastInsertId();
                $connection->insert('s_campaigns_containers', ['promotionID' => $id, 'value' => '', 'type' => 'ctText', 'description' => '', 'position' => 1]);
                $connection->insert('s_campaigns_html', ['parentID' => (int) $connection->lastInsertId(), 'headline' => '', 'html' => '', 'image' => '', 'link' => '', 'alignment' => '']);
            }
            $connection->executeStatement('UPDATE s_campaigns_html h INNER JOIN s_campaigns_containers c ON c.id = h.parentID SET h.html = ? WHERE c.promotionID = ?', [$text, $id]);

            return $id;
        }];
        yield 'product export' => ['stored-template-commands', 'product_export', 'product_export', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_export');
            $connection->update('s_export', ['active' => 1, 'body' => $text], ['id' => $id]);

            return $id;
        }];
        yield 'SEO address' => ['stored-template-commands', 'setting', 'setting', $setting('routerarticletemplate'), true];
        yield 'content type' => ['stored-template-commands', 'content_type', 'content_type', static function (Connection $connection, string $text): int {
            $connection->delete('s_content_types', ['internalName' => 'n5texts']);
            $connection->insert('s_content_types', ['id' => 900001, 'internalName' => 'n5texts', 'name' => 'N5', 'config' => json_encode(['showInFrontend' => true, 'seoUrlTemplate' => $text], JSON_THROW_ON_ERROR)]);

            return 900001;
        }, true];
        yield 'country' => ['page-text-commands', 'country', 'country', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_core_countries');
            $connection->update('s_core_countries', ['notice' => $text], ['id' => $id]);

            return $id;
        }];
        yield 'translation of a country' => ['page-text-commands', 'country', 'country', $translation('config_countries', 2, static fn (string $text): array => [2 => ['notice' => $text]])];
        yield 'payment method' => ['page-text-commands', 'payment_method', 'payment_method', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans');
            $connection->update('s_core_paymentmeans', ['additionaldescription' => $text], ['id' => $id]);

            return $id;
        }];
        yield 'code element' => ['page-text-commands', 'emotion', 'emotion', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL');
            $field = $connection->fetchAssociative("SELECT id, componentID FROM s_library_component_field WHERE name = 'smarty'");
            static::assertIsArray($field);
            $component = (int) $field['componentID'];
            $element = (int) $connection->fetchOne('SELECT id FROM s_emotion_element WHERE emotionID = ? AND componentID = ?', [$id, $component]);
            if ($element === 0) {
                $connection->insert('s_emotion_element', ['emotionID' => $id, 'componentID' => $component, 'start_row' => 1, 'start_col' => 1, 'end_row' => 1, 'end_col' => 1]);
                $element = (int) $connection->lastInsertId();
                $connection->insert('s_emotion_element_value', ['emotionID' => $id, 'elementID' => $element, 'componentID' => $component, 'fieldID' => (int) $field['id'], 'value' => '']);
            }
            $connection->update('s_emotion_element_value', ['value' => $text], ['elementID' => $element, 'fieldID' => (int) $field['id']]);

            return $id;
        }];
        yield 'shop page' => ['page-text-commands', 'shop_page', 'shop_page', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_cms_static');
            $connection->update('s_cms_static', ['tpl1variable' => 'n5', 'tpl1path' => 'string:' . $text], ['id' => $id]);

            return $id;
        }];
        yield 'setting' => ['page-text-commands', 'setting', 'setting', $setting('mainFeatures'), true];
        yield 'snippet' => ['page-text-commands', 'snippet', 'snippet', static function (Connection $connection, string $text): int {
            $id = (int) $connection->fetchOne('SELECT MIN(id) FROM s_core_snippets');
            $connection->update('s_core_snippets', ['value' => $text], ['id' => $id]);

            return $id;
        }, true];
    }

    /**
     * @param callable(self): int        $break  creates the broken record and returns its id
     * @param callable(self, int): mixed $repair
     */
    #[DataProvider('brokenRecords')]
    public function testDataCheckFindsARecordUntilItIsRepaired(string $key, string $reason, string $code, callable $break, callable $repair): void
    {
        $id = $break($this);
        static::assertSame([$reason => $code], $this->reasonsOf($key, $id));
        $repair($this, $id);
        static::assertSame([], $this->reasonsOf($key, $id));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3: callable, 4: callable}>
     */
    public static function brokenRecords(): iterable
    {
        yield 'main variant missing' => ['article-main-variant', 'missing', 'missing', static function (self $test): int {
            $article = $test->article();
            $test->connection->update('s_articles', ['main_detail_id' => null], ['id' => $article['id']]);

            return $article['id'];
        }, static fn (self $test, int $id) => $test->connection->executeStatement('UPDATE s_articles SET main_detail_id = (SELECT id FROM s_articles_details WHERE articleID = :id) WHERE id = :id', ['id' => $id])];
        yield 'main variant without attributes' => ['article-main-variant', 'no_attributes', 'no_attributes', static function (self $test): int {
            $article = $test->article();
            $test->connection->delete('s_articles_attributes', ['articledetailsID' => $article['variant']]);

            return $article['id'];
        }, static fn (self $test, int $id) => $test->connection->executeStatement('INSERT INTO s_articles_attributes (articledetailsID) SELECT main_detail_id FROM s_articles WHERE id = ?', [$id])];
        yield 'main variant inactive' => ['article-main-variant', 'inactive', 'inactive', static function (self $test): int {
            $article = $test->article();
            $test->connection->update('s_articles_details', ['active' => 0], ['id' => $article['variant']]);

            return $article['id'];
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_details', ['active' => 1], ['articleID' => $id])];
        yield 'tax missing' => ['article-tax', 'missing', 'missing', static function (self $test): int {
            $id = $test->article()['id'];
            $test->connection->update('s_articles', ['taxID' => 999999], ['id' => $id]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_articles', ['taxID' => 1], ['id' => $id])];
        yield 'price missing' => ['article-price', 'EK', 'no_price', static function (self $test): int {
            $id = $test->article()['variant'];
            $test->connection->update('s_articles_prices', ['price' => 0], ['articledetailsID' => $id]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_prices', ['price' => 5], ['articledetailsID' => $id])];
        yield 'price of a group is 0' => ['article-price', 'H', 'group_without_price', static function (self $test): int {
            $article = $test->article();
            $test->price($article, 'H', 1, 'beliebig', 0.0);

            return $article['variant'];
            // Without rows of its own the group uses the prices of EK
        }, static fn (self $test, int $id) => $test->connection->delete('s_articles_prices', ['articledetailsID' => $id, 'pricegroup' => 'H'])];
        yield 'gap between price steps' => ['article-price-steps', 'EK', 'gap', static function (self $test): int {
            $article = $test->article();
            $test->connection->update('s_articles_prices', ['`to`' => '9'], ['articledetailsID' => $article['variant']]);
            $test->price($article, 'EK', 11, 'beliebig', 4.0);

            return $article['variant'];
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_prices', ['`from`' => 10], ['articledetailsID' => $id, '`from`' => 11])];
        yield 'last price step ends' => ['article-price-steps', 'EK', 'gap', static function (self $test): int {
            $article = $test->article();
            $test->connection->update('s_articles_prices', ['`to`' => '9'], ['articledetailsID' => $article['variant']]);

            return $article['variant'];
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_prices', ['`to`' => 'beliebig'], ['articledetailsID' => $id])];
        foreach (['EK', 'H'] as $discountGroup) {
            yield 'price steps and price group, discount for ' . $discountGroup => ['article-price-group-steps', 'both', 'both', static function (self $test) use ($discountGroup): int {
                $article = $test->article();
                $test->connection->update('s_articles_prices', ['`to`' => '9'], ['articledetailsID' => $article['variant']]);
                $test->price($article, 'EK', 10, 'beliebig', 4.0);
                $priceGroup = $test->insert('s_core_pricegroups', ['description' => 'n5']);
                $test->insert('s_core_pricegroups_discounts', ['groupID' => $priceGroup, 'customergroupID' => (int) $test->connection->fetchOne('SELECT id FROM s_core_customergroups WHERE groupkey = ?', [$discountGroup]), 'discount' => 10, 'discountstart' => 10]);
                $test->connection->update('s_articles', ['pricegroupID' => $priceGroup, 'pricegroupActive' => 1], ['id' => $article['id']]);

                return $article['id'];
                // A price of its own without steps, or the price group switched off
            }, static fn (self $test, int $id) => $discountGroup === 'H'
                ? $test->price(['id' => $id, 'variant' => (int) $test->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id])], 'H', 1, 'beliebig', 4.0)
                : $test->connection->update('s_articles', ['pricegroupActive' => 0], ['id' => $id])];
        }
        yield 'in no shop' => ['article-not-in-shop', 'no_shop', 'no_shop', static fn (self $test): int => $test->article()['id'], static fn (self $test, int $id) => $test->connection->executeStatement('INSERT INTO s_articles_categories_ro (articleID, categoryID, parentCategoryID) SELECT ?, category_id, category_id FROM s_core_shops WHERE id = 1', [$id])];
        yield 'image missing' => ['article-image-missing', 'missing', 'missing', static fn (self $test): int => $test->article()['id'], static fn (self $test, int $id) => $test->insert('s_articles_img', ['articleID' => $id, 'main' => 1, 'media_id' => $test->mediaId()])];
        yield 'image without file' => ['article-image-broken', 'media', 'media', static function (self $test): int {
            $id = $test->article()['id'];
            $test->insert('s_articles_img', ['articleID' => $id, 'main' => 1, 'media_id' => null]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_img', ['media_id' => $test->mediaId()], ['articleID' => $id])];
        yield 'no preview image' => ['article-image-broken', 'cover', 'cover', static function (self $test): int {
            $id = $test->article()['id'];
            $test->insert('s_articles_img', ['articleID' => $id, 'main' => 2, 'media_id' => $test->mediaId()]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_img', ['main' => 1], ['articleID' => $id])];
        yield 'variant without the picture others have' => ['article-variant-image', 'missing', 'missing', static function (self $test): int {
            $article = $test->article();
            $test->connection->update('s_articles', ['configurator_set_id' => 1], ['id' => $article['id']]);
            $other = $test->insert('s_articles_details', ['articleID' => $article['id'], 'ordernumber' => 'n5-' . bin2hex(random_bytes(6)), 'kind' => 2, 'active' => 1]);
            $image = $test->insert('s_articles_img', ['articleID' => $article['id'], 'main' => 1, 'media_id' => $test->mediaId()]);
            $test->insert('s_articles_img', ['articleID' => null, 'parent_id' => $image, 'article_detail_id' => $other, 'main' => 1]);

            return $article['variant'];
        }, static fn (self $test, int $id) => $test->connection->executeStatement('UPDATE s_articles_img c JOIN s_articles_img p ON p.id = c.parent_id JOIN s_articles_details d ON d.articleID = p.articleID SET c.article_detail_id = d.id WHERE d.id = ?', [$id])];
        foreach (['no_reference' => ['purchaseunit' => '0.5', 'referenceunit' => null, 'unitID' => 1], 'no_unit' => ['purchaseunit' => '0.5', 'referenceunit' => '1', 'unitID' => null]] as $reason => $values) {
            yield 'base price: ' . $reason => ['article-base-price', $reason, $reason, static function (self $test) use ($values): int {
                $id = $test->article()['variant'];
                $test->connection->update('s_articles_details', $values, ['id' => $id]);

                return $id;
            }, static fn (self $test, int $id) => $test->connection->update('s_articles_details', ['purchaseunit' => '0.5', 'referenceunit' => '1', 'unitID' => (int) $test->connection->fetchOne('SELECT MIN(id) FROM s_core_units')], ['id' => $id])];
        }
        yield 'maximum below minimum' => ['article-purchase-limits', 'max_below_min', 'max_below_min', static function (self $test): int {
            $id = $test->article()['variant'];
            $test->connection->update('s_articles_details', ['minpurchase' => 5, 'maxpurchase' => 2], ['id' => $id]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_articles_details', ['maxpurchase' => 5], ['id' => $id])];
        yield 'empty category' => ['category-empty', 'empty', 'empty', static fn (self $test): int => $test->insert('s_categories', ['parent' => 3, 'path' => '|3|', 'description' => 'n5 test', 'active' => 1]), static fn (self $test, int $id) => $test->connection->update('s_categories', ['cmstext' => 'Text'], ['id' => $id])];
        yield 'stream with a missing manufacturer' => ['stream-references', 'not_found', 'not_found', static fn (self $test): int => $test->insert('s_product_streams', ['name' => 'n5 test', 'type' => 1, 'conditions' => json_encode(['Shopware\Bundle\SearchBundle\Condition\ManufacturerCondition' => ['manufacturerIds' => [999999]]])]), static fn (self $test, int $id) => $test->connection->update('s_product_streams', ['conditions' => json_encode(['Shopware\Bundle\SearchBundle\Condition\ManufacturerCondition' => ['manufacturerIds' => [(int) $test->connection->fetchOne('SELECT MIN(id) FROM s_articles_supplier')]]], JSON_THROW_ON_ERROR)], ['id' => $id])];
        yield 'empty selection' => ['stream-references', 'empty_selection', 'empty_selection', static fn (self $test): int => $test->insert('s_product_streams', ['name' => 'n5 test', 'type' => 2]), static fn (self $test, int $id) => $test->insert('s_product_streams_selection', ['stream_id' => $id, 'article_id' => $test->article()['id']])];
        yield 'shipping without costs' => ['shipping-incomplete', 'no_costs', 'no_costs', static fn (self $test): int => $test->shipping(false, true), static fn (self $test, int $id) => $test->insert('s_premium_shippingcosts', ['dispatchID' => $id])];
        yield 'shipping without country' => ['shipping-incomplete', 'no_country', 'no_country', static fn (self $test): int => $test->shipping(true, false), static fn (self $test, int $id) => $test->connection->insert('s_premium_dispatch_countries', ['dispatchID' => $id, 'countryID' => 2])];
        yield 'shipping with a fixed tax' => ['shipping-fixed-tax', 'fixed_tax', 'fixed_tax', static function (self $test): int {
            $id = $test->shipping(true, true);
            $test->connection->update('s_premium_dispatch', ['tax_calculation' => 1], ['id' => $id]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_premium_dispatch', ['tax_calculation' => 0], ['id' => $id])];
        yield 'country without shipping' => ['country-without-shipping', 'no_shipping', 'no_shipping', static function (self $test): int {
            $test->withoutFallbackShipping();

            return $test->insert('s_core_countries', ['countryname' => 'n5 test', 'countryiso' => 'XX', 'active' => 1, 'allow_shipping' => 1]);
        }, static fn (self $test, int $id) => $test->connection->insert('s_premium_dispatch_countries', ['dispatchID' => $test->shipping(true, true), 'countryID' => $id])];
        yield 'payment without shipping' => ['payment-unusable', 'no_shipping', 'no_shipping', static function (self $test): int {
            $test->withoutFallbackShipping();

            return $test->insert('s_core_paymentmeans', ['name' => 'n5_test', 'description' => 'n5 test', 'active' => 1]);
        }, static fn (self $test, int $id) => $test->connection->insert('s_premium_dispatch_paymentmeans', ['dispatchID' => $test->shipping(true, true), 'paymentID' => $id])];
        yield 'shop without category' => ['shop-setup', 'no_category', 'no_category', static function (self $test): int {
            $test->connection->update('s_core_shops', ['category_id' => 999999], ['id' => 1]);

            return 1;
        }, static fn (self $test, int $id) => $test->connection->update('s_core_shops', ['category_id' => 3], ['id' => $id])];
        yield 'currency without factor' => ['shop-setup', 'factor_one', 'factor_one', static function (self $test): int {
            $id = $test->insert('s_core_currencies', ['currency' => 'XXX', 'name' => 'n5 test', 'factor' => 1, 'standard' => 0]);
            $test->connection->insert('s_core_shop_currencies', ['shop_id' => 1, 'currency_id' => $id]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_core_currencies', ['factor' => 1.2], ['id' => $id])];
        yield 'customer without address' => ['customer-records', 'no_address', 'no_address', static fn (self $test): int => $test->insert('s_user', ['email' => 'n5-test@example.org', 'customergroup' => 'EK', 'active' => 1, 'customernumber' => 'n5-1']), static fn (self $test, int $id) => $test->connection->update('s_user', ['active' => 0], ['id' => $id])];
        yield 'customer without group' => ['customer-records', 'no_group', 'no_group', static fn (self $test): int => $test->insert('s_user', ['email' => 'n5-test@example.org', 'customergroup' => 'N5X', 'active' => 1, 'customernumber' => 'n5-1']), static fn (self $test, int $id) => $test->connection->update('s_user', ['active' => 0], ['id' => $id])];
        yield 'order without items' => ['order-incomplete', 'no_items', 'no_items', static fn (self $test): int => $test->order(), static fn (self $test, int $id) => $test->insert('s_order_details', ['orderID' => $id, 'ordernumber' => 'n5-1', 'articleordernumber' => 'n5', 'name' => 'n5 test'])];
        yield 'order without address' => ['order-incomplete', 'no_address', 'no_address', static function (self $test): int {
            $id = $test->order();
            $test->connection->delete('s_order_billingaddress', ['orderID' => $id]);
            $test->insert('s_order_details', ['orderID' => $id, 'ordernumber' => 'n5-1', 'articleordernumber' => 'n5', 'name' => 'n5 test']);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_order', ['status' => 4], ['id' => $id])];
        yield 'user who never signed in' => ['user-accounts', 'never_used', 'never_used', static fn (self $test): int => $test->createBackendUser('n5_test_user', bin2hex(random_bytes(8)), 1), static fn (self $test, int $id) => $test->connection->update('s_core_auth', ['lastlogin' => date('Y-m-d H:i:s')], ['id' => $id])];
        yield 'user with an old hash' => ['user-accounts', 'weak_hash', 'weak_hash', static function (self $test): int {
            $id = $test->createBackendUser('n5_test_user', bin2hex(random_bytes(8)), 1);
            $test->connection->update('s_core_auth', ['encoder' => 'md5', 'lastlogin' => date('Y-m-d H:i:s')], ['id' => $id]);

            return $id;
        }, static fn (self $test, int $id) => $test->connection->update('s_core_auth', ['encoder' => 'bcrypt'], ['id' => $id])];
        yield 'token without end' => ['access-tokens', 'no_expiry', 'no_expiry', static fn (self $test): int => $test->insert('s_nuevo5_admin_api_token', ['name' => 'n5 test', 'token_hash' => str_repeat('a', 64), 'role_id' => 1, 'created_at' => date('Y-m-d H:i:s')]), static fn (self $test, int $id) => $test->connection->update('s_nuevo5_admin_api_token', ['revoked_at' => date('Y-m-d H:i:s')], ['id' => $id])];
    }

    public function testMarkAsIntended(): void
    {
        $this->signIn();
        $article = $this->article();
        $this->connection->update('s_articles_prices', ['price' => 0], ['articledetailsID' => $article['variant']]);
        $this->price($article, 'H', 1, 'beliebig', 0.0);
        $path = '/v1/system-checks/results/article-price';
        $before = $this->requestJson(200, 'POST', '/v1/system-checks/check', ['keys' => ['article-price']])['data'][0];

        $finding = ['entityId' => $article['variant'], 'reason' => 'EK'];
        $comment = "Muster \u{1F642}";
        $entry = $this->requestJson(200, 'POST', $path . '/acknowledgements', ['findings' => [$finding], 'comment' => $comment])['data'][0];
        static::assertSame([$before['count'] - 1, $before['acknowledged'] + 1], [$entry['count'], $entry['acknowledged']]);
        // Another reason of the same record is still open
        static::assertSame(['H' => 'group_without_price'], $this->reasonsOf('article-price', $article['variant']));
        $marked = $this->requestJson(200, 'GET', $path . '/acknowledgements')['data'][0];
        static::assertSame([$comment, 'demo', 'variant', $article['id']], [$marked['comment'], $marked['user'], $marked['record']['type'], $marked['record']['id']]);

        // Nothing can be hidden in advance
        $this->assertErrors(['findings.0.reason' => 'not_found'], $path, ['findings' => [['entityId' => $article['variant'], 'reason' => 'B']], 'comment' => 'x']);
        $this->assertErrors(['comment' => 'required', 'findings' => 'required'], $path, ['findings' => [], 'comment' => ' ']);
        $this->assertErrors(['expiresOn' => 'min'], $path, ['findings' => [$finding], 'comment' => 'x', 'expiresOn' => '2020-01-01']);

        // Until the end of the day
        $this->connection->executeStatement('UPDATE s_nuevo5_system_check_acknowledgements SET expires_at = ? WHERE entity_id = ?', [date('Y-m-d H:i:s', time() - 60), $article['variant']]);
        static::assertCount(2, $this->reasonsOf('article-price', $article['variant']));

        $this->requestJson(200, 'POST', $path . '/acknowledgements', ['findings' => [['entityId' => $article['variant'], 'reason' => 'H']], 'comment' => 'x', 'expiresOn' => date('Y-m-d')]);
        static::assertSame(['EK' => 'no_price'], $this->reasonsOf('article-price', $article['variant']));
        $entry = $this->requestJson(200, 'POST', $path . '/acknowledgements/delete', ['entityId' => $article['variant'], 'reason' => 'H'])['data'][0];
        static::assertSame($before['count'], $entry['count']);
    }

    public function testSecurityFindingsAreAcceptedForAWhileOnly(): void
    {
        $this->signIn();
        $path = '/v1/system-checks/results/user-accounts';
        $id = (int) $this->connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
        $body = ['findings' => [['entityId' => $id, 'reason' => 'default_name']], 'comment' => 'x'];
        $this->assertErrors(['expiresOn' => 'required'], $path, $body);
        $this->assertErrors(['expiresOn' => 'max'], $path, $body + ['expiresOn' => date('Y-m-d', time() + 182 * 86400)]);
        $this->requestJson(200, 'POST', $path . '/acknowledgements', $body + ['expiresOn' => date('Y-m-d', time() + 100 * 86400)]);
        static::assertArrayNotHasKey('default_name', $this->reasonsOf('user-accounts', $id));

        // Never: the test environment is no production environment
        $this->assertErrors(['findings.0.reason' => 'not_acknowledgeable'], '/v1/system-checks/results/debug-mode', ['findings' => [['entityId' => 0, 'reason' => 'on']], 'comment' => 'x', 'expiresOn' => date('Y-m-d')]);
    }

    public function testDetailsNeedTheRightOfTheCheck(): void
    {
        $this->connection->executeStatement('REPLACE INTO ' . SystemCheckRunner::TABLE . " (check_key, status, finding_count, details, checked_at) VALUES ('csrf', 'error', 1, '[]', NOW()), ('customer-records', 'error', 7, '[]', NOW())");
        $this->signInWithPrivileges(['systeminfo' => ['read']]);
        $overview = $this->requestJson(200, 'GET', '/v1/system-checks');
        $checks = array_column($overview['checks'], null, 'key');
        static::assertSame('error', $overview['status']);
        // One entry for all security checks: their names would tell the weak spot
        static::assertSame(['security'], array_column(array_filter($overview['checks'], static fn (array $check): bool => $check['group'] === 'security'), 'key'));
        static::assertSame([true, 'error', null], [$checks['security']['restricted'], $checks['security']['status'], $checks['security']['checkedAt']]);
        static::assertSame([true, 'error', 0], [$checks['customer-records']['restricted'], $checks['customer-records']['status'], $checks['customer-records']['count']]);
        static::assertFalse($checks['disk-space']['restricted']);
        foreach (['customer-records', 'csrf'] as $key) {
            $this->requestJson(403, 'GET', '/v1/system-checks/results/' . $key . '/findings');
            $this->requestJson(403, 'GET', '/v1/system-checks/results/' . $key . '/acknowledgements');
            $this->requestJson(403, 'POST', '/v1/system-checks/check', ['keys' => ['disk-space', $key]]);
        }
        static::assertStringNotContainsString('csrf', (string) json_encode($this->requestJson(200, 'GET', '/v1/system-checks/summary')));

        // Users need both rights
        $this->signInWithPrivileges(['systeminfo' => ['read', 'security']]);
        $this->requestJson(403, 'GET', '/v1/system-checks/results/user-accounts/findings');
        $this->requestJson(200, 'GET', '/v1/system-checks/results/csrf/findings');
        $this->requestJson(404, 'GET', '/v1/system-checks/results/unknown/findings');
        $this->requestJson(400, 'POST', '/v1/system-checks/check', ['keys' => ['unknown']]);
        $this->requestJson(400, 'POST', '/v1/system-checks/check', ['keys' => []]);
    }

    public function testClosedShopIsShownAtOnce(): void
    {
        $this->signIn();
        static::assertFalse($this->requestJson(200, 'GET', '/v1/system-checks/summary')['closed']);
        $element = $this->connection->fetchOne("SELECT id FROM s_core_config_elements WHERE name = 'setoffline'");
        $this->connection->executeStatement('REPLACE INTO s_core_config_values (element_id, shop_id, value) VALUES (?, 1, ?)', [$element, 'b:1;']);
        static::assertTrue($this->requestJson(200, 'GET', '/v1/system-checks/summary')['closed']);
        static::assertSame(['closed' => 'closed'], $this->reasonsOf('maintenance-mode', 1));
    }

    public function testAFailingCheckIsUnknown(): void
    {
        $runner = $this->getContainer()->get(SystemCheckRunner::class);
        $broken = $this->ownCheck(static fn (): iterable => throw new RuntimeException('secret'));
        static::assertTrue($runner->run($broken, new CheckContext()));
        $result = $runner->results()['n5-test'];
        static::assertSame('unknown', $result['status']);
        static::assertStringNotContainsString('secret', (string) json_encode($result));
    }

    public function testNightlyRun(): void
    {
        $this->connection->executeStatement('DELETE FROM ' . SystemCheckRunner::TABLE);
        $this->connection->insert(SystemCheckRunner::TABLE, ['check_key' => 'gone', 'status' => 'error', 'checked_at' => '2020-01-01 00:00:00']);
        // The self-test of the web server requests the shop: not in tests
        $registry = $this->getContainer()->get(SystemCheckRegistry::class);
        $checks = array_filter($registry->all(), static fn (SystemCheck $check): bool => $check->key !== 'webserver-paths');
        $some = static::createStub(SystemCheckRegistry::class);
        $some->method('all')->willReturn($checks);
        $runner = $this->getContainer()->get(SystemCheckRunner::class);
        $subscriber = new SystemCheckCronSubscriber($some, $runner, $this->getContainer()->get(Acknowledgements::class));
        $result = $subscriber->run();
        static::assertSame(0, $result['busy']);
        $results = $runner->results();
        static::assertCount($result['checked'], $results);
        static::assertArrayNotHasKey('gone', $results);
        // Values of the web process would be wrong on the console
        static::assertArrayNotHasKey('debug-mode', $results);
        static::assertArrayHasKey('article-price', $results);
    }

    public function testTaxDivisionOnlyMattersWithDifferentTaxRates(): void
    {
        $this->connection->executeStatement('UPDATE s_articles SET taxID = 1');
        $this->setTaxDivision(false);
        static::assertSame([], $this->reasonsOf('tax-division', 0));

        $this->connection->executeStatement('UPDATE s_articles SET taxID = 4 WHERE active = 1 ORDER BY id LIMIT 1');
        static::assertSame(['off' => 'off'], $this->reasonsOf('tax-division', 0));

        $this->setTaxDivision(true);
        static::assertSame([], $this->reasonsOf('tax-division', 0));
    }

    private function ownCheck(callable $find): ListCheck
    {
        return new ListCheck('n5-test', SystemCheck::GROUP_DATA, [['systeminfo', 'read']], $this->getContainer()->get(Acknowledgements::class), $find(...));
    }

    /**
     * @return array<string, string> reason => code of the open findings of a record
     */
    private function reasonsOf(string $key, int $entityId): array
    {
        $check = $this->getContainer()->get(SystemCheckRegistry::class)->get($key);
        $reasons = [];
        foreach ($check->findings(new CheckContext(), 1000, [$entityId]) as $finding) {
            static::assertInstanceOf(CheckFinding::class, $finding);
            $reasons[$finding->reason] = $finding->code;
        }

        return $reasons;
    }

    /**
     * @param array<string, string> $expected
     * @param array<string, mixed>  $body
     */
    private function assertErrors(array $expected, string $path, array $body): void
    {
        $errors = array_column($this->requestJson(422, 'POST', $path . '/acknowledgements', $body)['errors'], 'code', 'field');
        ksort($errors);
        ksort($expected);
        static::assertSame($expected, $errors);
    }

    /**
     * Article without any problem except that it is in no category and has no image.
     *
     * @return array{id: int, variant: int}
     */
    private function article(): array
    {
        $id = $this->insert('s_articles', ['name' => 'n5 test', 'taxID' => 1, 'supplierID' => 1, 'active' => 1]);
        $variant = $this->insert('s_articles_details', ['articleID' => $id, 'ordernumber' => 'n5-' . bin2hex(random_bytes(6)), 'kind' => 1, 'active' => 1, 'minpurchase' => 1]);
        $this->connection->update('s_articles', ['main_detail_id' => $variant], ['id' => $id]);
        $this->connection->insert('s_articles_attributes', ['articledetailsID' => $variant]);
        $article = ['id' => $id, 'variant' => $variant];
        $this->price($article, 'EK', 1, 'beliebig', 5.0);

        return $article;
    }

    /**
     * @param array{id: int, variant: int} $article
     */
    private function price(array $article, string $group, int $from, string $to, float $price): void
    {
        $this->connection->insert('s_articles_prices', ['pricegroup' => $group, '`from`' => $from, '`to`' => $to, 'articleID' => $article['id'], 'articledetailsID' => $article['variant'], 'price' => $price]);
    }

    private function order(): int
    {
        $id = $this->insert('s_order', ['ordernumber' => 'n5-' . bin2hex(random_bytes(6)), 'status' => 0]);
        $this->insert('s_order_billingaddress', ['orderID' => $id]);

        return $id;
    }

    private function shipping(bool $costs, bool $country): int
    {
        $id = $this->insert('s_premium_dispatch', ['name' => 'n5 test', 'type' => 0, 'active' => 1]);
        $this->connection->insert('s_premium_dispatch_paymentmeans', ['dispatchID' => $id, 'paymentID' => (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_core_paymentmeans WHERE active = 1')]);
        if ($costs) {
            $this->insert('s_premium_shippingcosts', ['dispatchID' => $id]);
        }
        if ($country) {
            $this->connection->insert('s_premium_dispatch_countries', ['dispatchID' => $id, 'countryID' => 2]);
        }

        return $id;
    }

    /**
     * With a fallback every country and every payment method can be used.
     */
    private function withoutFallbackShipping(): void
    {
        $this->connection->executeStatement('UPDATE s_premium_dispatch SET active = 0 WHERE type = 1');
    }

    private function setTaxDivision(bool $on): void
    {
        $this->connection->executeStatement("DELETE v FROM s_core_config_values v JOIN s_core_config_elements e ON e.id = v.element_id WHERE e.name = 'proportionalTaxCalculation'");
        $this->connection->update('s_core_config_elements', ['value' => serialize($on)], ['name' => 'proportionalTaxCalculation']);
    }

    private function mediaId(): int
    {
        return (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_media');
    }

    /**
     * Fills columns that need a value.
     *
     * @param array<string, mixed> $values
     */
    private function insert(string $table, array $values): int
    {
        foreach ($this->connection->fetchAllAssociative('SHOW COLUMNS FROM ' . $table) as $column) {
            if ($column['Null'] === 'YES' || $column['Default'] !== null || $column['Extra'] !== '' || \array_key_exists($column['Field'], $values)) {
                continue;
            }
            $type = (string) $column['Type'];
            $values[$column['Field']] = match (true) {
                str_starts_with($type, 'date') => '2026-01-01 00:00:00',
                preg_match('/int|decimal|double|float/', $type) === 1 => 0,
                default => '',
            };
        }
        $query = $this->connection->createQueryBuilder()->insert($table);
        foreach ($values as $column => $value) {
            $query->setValue('`' . $column . '`', ':' . $column)->setParameter($column, $value);
        }
        $query->executeStatement();

        return (int) $this->connection->lastInsertId();
    }
}
