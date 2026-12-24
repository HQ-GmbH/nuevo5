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

namespace Shopware\Tests\Functional\PluginSdk;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\Components\Plugin\LoadCheck\CheckPluginInitializer;
use Nuevo5\PluginSdk\Command\ExtensionCheckCommand;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeRecorder;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use PDO;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\TestCase;
use Shopware;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\EmotionBundle\Service\StructConverter;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInstaller;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Tests\Functional\AdminApi\AdminApiRequestTrait;
use Shopware\Tests\Functional\AdminApi\EmotionRowsTrait;
use Shopware\Tests\Functional\TestKernel;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Zend_Db_Adapter_Abstract;
use Zend_Db_Table_Abstract;

/**
 * The example of the plugin SDK (plugin-sdk/examples/AcmeSizeAdvisor) in a running shop. It uses every extension point
 * of the server once, so this is the acceptance test of the SDK: do not adapt the example to a change of the core
 * without asking whether plugins of vendors would break as well.
 */
class PluginSdkExampleTest extends TestCase
{
    use AdminApiRequestTrait;
    use EmotionRowsTrait;

    private const NAME = 'AcmeSizeAdvisor';
    private const API = '/v1/plugins/acme-size-advisor';
    private const TABLE = ['name' => 'N5 Shirts', 'rows' => [
        ['size' => 'S', 'chest' => [84, 90], 'waist' => [68, 74], 'hip' => [90, 96]],
        ['size' => 'M', 'chest' => [90, 96], 'waist' => [74, 80], 'hip' => [96, 102]],
    ]];

    private static PluginWorld $world;

    private TestKernel $kernel;

    private Shopware $shopware;

    private ?Zend_Db_Adapter_Abstract $database;

    /**
     * The own container, not the one of the other tests
     */
    public function getContainer(): Container
    {
        return $this->kernel->getContainer();
    }

    /**
     * Installed once and outside of the transactions of the tests, because it creates tables.
     */
    #[BeforeClass]
    public static function installPlugin(): void
    {
        self::$world = new PluginWorld();
        $directory = self::$world->root . '/plugins/' . self::NAME;
        $files = new Filesystem();
        $files->mirror(__DIR__ . '/../../../plugin-sdk/examples/' . self::NAME, $directory);
        // The build of the pages is tested in admin-app/tests/sdk-examples.test.ts
        $files->mirror($directory . '/admin-src/public', $directory . '/Resources/admin');
        $files->dumpFile($directory . '/Resources/admin/index.js', 'export default function () {}');
        $files->dumpFile($directory . '/Resources/admin/style.css', '');

        self::inOwnShop(static function (Container $container): void {
            $service = $container->get(InstallerService::class);
            // InstallerService would also refresh the plugins of the core, which the other tests know as they were installed
            $container->get(PluginInstaller::class)->refreshPluginList(new DateTimeImmutable());
            $plugin = $service->getPluginByName(self::NAME);
            $service->installPlugin($plugin);
            $service->activatePlugin($plugin);
        });
    }

    #[AfterClass]
    public static function uninstallPlugin(): void
    {
        try {
            self::inOwnShop(static function (Container $container): void {
                $service = $container->get(InstallerService::class);
                $plugin = $service->getPluginByName(self::NAME);
                $connection = $container->get(Connection::class);
                $left = static fn (): array => array_map(intval(...), [
                    'tables' => $connection->fetchOne("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'acme\\_size%'"),
                    'element' => $connection->fetchOne("SELECT COUNT(*) FROM s_library_component WHERE x_type = 'acme-size-table'"),
                    'rights' => $connection->fetchOne("SELECT COUNT(*) FROM s_core_acl_resources WHERE name = 'acme_size_advisor'"),
                ]);

                $service->uninstallPlugin($plugin, false);
                static::assertSame(['tables' => 3, 'element' => 1, 'rights' => 1], $left(), 'the data are kept');
                $service->installPlugin($plugin);
                static::assertSame(['tables' => 3, 'element' => 1, 'rights' => 1], $left(), 'installed again with the data');
                $service->uninstallPlugin($plugin, true);
                static::assertSame(['tables' => 0, 'element' => 0, 'rights' => 0], $left());
                $connection->delete('s_core_plugins', ['name' => self::NAME]);
            });
        } finally {
            self::$world->remove();
        }
    }

    #[Before(100)]
    public function startShopWithPlugin(): void
    {
        $this->shopware = Shopware();
        $this->database = Zend_Db_Table_Abstract::getDefaultAdapter();
        $this->kernel = self::createKernel();
        $this->kernel->boot();
        Shopware($this->kernel->getContainer()->get('application'));
    }

    #[After(-100)]
    public function putTheShopBack(): void
    {
        Shopware($this->shopware);
        Zend_Db_Table_Abstract::setDefaultAdapter($this->database);
    }

    public function testCheckCommandFindsNothing(): void
    {
        $command = $this->getContainer()->get(ExtensionCheckCommand::class);
        $command->setContainer($this->getContainer());
        $tester = new CommandTester($command);

        static::assertSame(0, $tester->execute(['plugin' => self::NAME]), $tester->getDisplay());
        static::assertStringNotContainsString('Warning', $tester->getDisplay());
    }

    public function testTablesAreCreatedChangedAndDeleted(): void
    {
        $this->loginAsAdministrator();
        $id = $this->createTable();
        static::assertSame(['id' => $id] + self::TABLE, $this->call(200, 'GET', self::API . '/tables/' . $id));
        static::assertSame([['id' => $id, 'name' => 'N5 Shirts', 'rows' => 2, 'articles' => 0]], $this->call(200, 'GET', self::API . '/tables')['data']);

        static::assertSame([['field' => 'name', 'code' => 'taken']], $this->call(422, 'POST', self::API . '/tables', self::TABLE)['errors']);
        $wrong = ['name' => ' ', 'rows' => [['size' => 'S', 'chest' => [90, 84], 'waist' => [1, 2], 'hip' => 'x']]];
        static::assertSame(['name', 'rows.0.chest', 'rows.0.hip'], array_column($this->call(422, 'PUT', self::API . '/tables/' . $id, $wrong)['errors'], 'field'));
        $this->call(404, 'PUT', self::API . '/tables/999999', ['name' => 'N5 Other'] + self::TABLE);

        $this->call(200, 'PUT', self::API . '/tables/' . $id, ['name' => 'N5 New', 'rows' => []]);
        static::assertSame(['id' => $id, 'name' => 'N5 New', 'rows' => []], $this->call(200, 'GET', self::API . '/tables/' . $id));
        static::assertSame(204, $this->send('DELETE', self::API . '/tables/' . $id)->getStatusCode());
        $this->call(404, 'GET', self::API . '/tables/' . $id);
    }

    public function testEveryRouteAsksForItsRight(): void
    {
        $this->loginAsAdministrator();
        $id = $this->createTable();
        $orderId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_order WHERE status >= 0');

        $this->loginWith([['article', 'read'], ['articlelist', 'read']]);
        $this->call(403, 'GET', self::API . '/tables');
        static::assertNotContains('acme-size-advisor-gaps', array_column($this->call(200, 'GET', '/v1/dashboard')['tiles'], 'name'));
        static::assertSame([], $this->call(200, 'GET', '/v1/articles/schema')['extensionColumns']);

        $this->loginWith([['acme_size_advisor', 'read']]);
        $this->call(200, 'GET', self::API . '/tables');
        $this->call(403, 'GET', self::API . '/orders/' . $orderId);
        foreach ([['POST', '/tables'], ['PUT', '/tables/' . $id], ['DELETE', '/tables/' . $id], ['POST', '/assign'], ['POST', '/secret']] as [$method, $path]) {
            $this->call(403, $method, self::API . $path, []);
        }
        $this->loginWith([['acme_size_advisor', 'read'], ['order', 'read']]);
        $this->call(200, 'GET', self::API . '/orders/' . $orderId);
    }

    public function testAssignmentAppearsInEveryPlace(): void
    {
        $this->loginAsAdministrator();
        $id = $this->createTable();
        $position = $this->connection->fetchAssociative('SELECT d.orderID, d.articleID FROM s_order_details d INNER JOIN s_articles a ON a.id = d.articleID AND a.active = 1 WHERE d.modus = 0 ORDER BY d.id LIMIT 1');
        static::assertIsArray($position);
        $articleId = (int) $position['articleID'];
        $tile = $this->call(200, 'GET', '/v1/dashboard/tiles/acme-size-advisor-gaps')['data'];

        static::assertSame(['done' => 1, 'missing' => [99999999]], $this->call(200, 'POST', self::API . '/assign', ['ids' => [$articleId, 99999999], 'tableId' => $id]));
        $this->call(422, 'POST', self::API . '/assign', ['ids' => [$articleId], 'tableId' => $id + 1000]);

        $article = $this->call(200, 'GET', self::API . '/articles/' . $articleId);
        static::assertSame([$id, [['value' => $id, 'label' => 'N5 Shirts']]], [$article['tableId'], $article['tables']]);
        $order = $this->call(200, 'GET', self::API . '/orders/' . $position['orderID'])['data'];
        static::assertContains('N5 Shirts', array_column($order, 'table'));

        $now = $this->call(200, 'GET', '/v1/dashboard/tiles/acme-size-advisor-gaps')['data'];
        static::assertSame([$tile['missing'] - 1, $tile['active']], [$now['missing'], $now['active']]);
        static::assertSame((string) $now['missing'], $now['rows'][0]['value']);

        $number = (string) $this->connection->fetchOne('SELECT d.ordernumber FROM s_articles a INNER JOIN s_articles_details d ON d.id = a.main_detail_id WHERE a.id = ?', [$articleId]);
        $rows = array_column($this->call(200, 'GET', '/v1/articles?limit=50&with=ext.acme-size-advisor.table&q=' . rawurlencode($number))['data'], null, 'articleId');
        static::assertSame('N5 Shirts', $rows[$articleId]['ext']['acme-size-advisor']['table']);

        $report = $this->call(200, 'GET', '/v1/reports/acme-size-advisor-usage?from=' . date('Y-m-d') . '&to=' . date('Y-m-d'));
        static::assertSame([['name' => 'N5 Shirts', 'number' => 1]], $report['rows']);

        static::assertSame(['done' => 1, 'missing' => []], $this->call(200, 'POST', self::API . '/assign', ['ids' => [$articleId], 'tableId' => null]));
        static::assertNull($this->call(200, 'GET', self::API . '/articles/' . $articleId)['tableId']);
    }

    /**
     * Changes are only delivered outside of a transaction, so this test ends its own and removes its row itself.
     */
    public function testDeletedArticleLosesItsTable(): void
    {
        $this->connection->rollBack();
        $table = $this->tableOfArticles();
        $left = fn (): int => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE article_id = 99999999');
        try {
            $this->connection->executeStatement('INSERT INTO ' . $table . " (article_id, table_id, created_at) VALUES (99999999, 1, '2026-12-24 10:00:00')");
            $recorder = $this->getContainer()->get(ChangeRecorder::class);

            $recorder->record(ChangedEntity::Article, ChangeType::Updated, [99999999], ['name']);
            $this->kernel->terminate(Request::create('/'), new Response());
            static::assertSame(1, $left());

            $recorder->record(ChangedEntity::Article, ChangeType::Deleted, [99999999]);
            static::assertSame(1, $left(), 'only after the answer');
            $this->kernel->terminate(Request::create('/'), new Response());
            static::assertSame(0, $left());
        } finally {
            $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE article_id = 99999999');
            $this->connection->beginTransaction();
        }
    }

    public function testAnotherSystemSendsATable(): void
    {
        $secret = $this->getContainer()->get(IncomingSecrets::class)->get('acme-size-advisor');
        $body = (string) json_encode(self::TABLE);
        $post = function (string $id, string $body, string $signature): int {
            $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_WEBHOOK_ID' => $id, 'HTTP_WEBHOOK_TIMESTAMP' => (string) time(), 'HTTP_WEBHOOK_SIGNATURE' => $signature];

            return $this->handler->handle(Request::create('/admin-api' . self::API . '/hooks/tables', 'POST', [], [], [], $server, $body))->getStatusCode();
        };
        $signed = static fn (string $id, string $body): string => WebhookSignature::sign($id, time(), $body, [$secret]);

        static::assertSame(401, $post('msg_n5_1', $body, 'v1,x'));
        static::assertSame(204, $post('msg_n5_1', $body, $signed('msg_n5_1', $body)));
        static::assertSame(200, $post('msg_n5_1', $body, $signed('msg_n5_1', $body)), 'known already');
        static::assertSame(204, $post('msg_n5_2', $body, $signed('msg_n5_2', $body)));
        static::assertSame(422, $post('msg_n5_3', '{"name":""}', $signed('msg_n5_3', '{"name":""}')));

        $this->loginAsAdministrator();
        static::assertSame([['N5 Shirts', 2]], array_map(static fn (array $table): array => [$table['name'], $table['rows']], $this->call(200, 'GET', self::API . '/tables')['data']));
    }

    public function testSystemCheckNamesEmptyTables(): void
    {
        $this->loginAsAdministrator();
        $run = fn (): array => $this->call(200, 'POST', '/v1/system-checks/check', ['keys' => ['acme-size-advisor-empty']])['data'][0];
        static::assertSame('ok', $run()['status']);
        $this->call(200, 'POST', self::API . '/tables', ['name' => 'N5 Empty', 'rows' => []]);
        $found = $run();
        static::assertSame(['warning', 1], [$found['status'], $found['count']]);
    }

    public function testElementInTheDesignerAndInTheShop(): void
    {
        $this->loginAsAdministrator();
        $id = $this->createTable();
        $component = array_column($this->call(200, 'GET', '/v1/emotions/components')['data'], null, 'xType')['acme-size-table'];
        $fields = array_column($component['fields'], null, 'name');
        static::assertSame([2, 4, [['value' => (string) $id, 'label' => 'N5 Shirts']]], [$component['limits']['minCols'], $component['limits']['maxRows'], $fields['table_id']['form']['options']]);

        $emotionId = $this->emotion(['name' => 'N5 Sizes']);
        $this->element($emotionId, 'acme-size-table', [1, 1, 2, 2], ['headline' => 'N5 <b>Sizes</b>', 'table_id' => (string) $id], ['xl' => 1]);
        $renewed = $this->renewedBy(fn () => $this->call(200, 'PUT', self::API . '/tables/' . $id, self::TABLE));
        static::assertSame(['e' . $emotionId], $renewed);

        $html = $this->draw($emotionId);
        static::assertStringContainsString('N5 &lt;b&gt;Sizes&lt;/b&gt;', $html);
        static::assertMatchesRegularExpression('/<tr data-size="M" data-chest="96" data-waist="80" data-hip="102">/', $html);
        static::assertMatchesRegularExpression('/<form[^>]*\bhidden>/', $html, 'only with JavaScript');
        static::assertStringContainsString('data-no-match="Zu diesen Maßen passt keine Größe."', $html);

        static::assertSame(204, $this->send('DELETE', self::API . '/tables/' . $id)->getStatusCode());
        static::assertStringNotContainsString('data-acme-size-table', $this->draw($emotionId));
    }

    /**
     * Only the example creates it: the database of the static analysis does not know it.
     */
    private function tableOfArticles(): string
    {
        return 'acme_size_table_article';
    }

    private function createTable(): int
    {
        return $this->call(200, 'POST', self::API . '/tables', self::TABLE)['id'];
    }

    /**
     * The element as the template of the plugin shows it.
     */
    private function draw(int $emotionId): string
    {
        $container = $this->getContainer();
        $context = $container->get(ContextServiceInterface::class)->createShopContext(1);
        $elements = $container->get(EmotionServiceInterface::class)->getList([$emotionId], $context)[$emotionId]->getElements();
        $element = reset($elements);
        static::assertNotFalse($element);
        // As the shop does it for a theme: the plugin has to hand in its directory
        $directories = $container->get('events')->filter('Theme_Inheritance_Template_Directories_Collected', []);
        static::assertIsArray($directories);
        static::assertContains(self::$world->root . '/plugins/' . self::NAME . '/Resources/views', $directories);
        $engine = $container->get('template');
        $engine->addTemplateDir($directories);
        $template = $engine->createTemplate('widgets/emotion/components/component_acme_size_table.tpl');
        $template->assign('Data', $container->get(StructConverter::class)->convertEmotionElement($element)['data']);

        return $template->fetch();
    }

    /**
     * @param callable(Container): void $work
     */
    private static function inOwnShop(callable $work): void
    {
        $shopware = Shopware();
        $database = Zend_Db_Table_Abstract::getDefaultAdapter();
        $kernel = self::createKernel();
        $kernel->boot();
        Shopware($kernel->getContainer()->get('application'));
        try {
            $work($kernel->getContainer());
        } finally {
            Shopware($shopware);
            Zend_Db_Table_Abstract::setDefaultAdapter($database);
        }
    }

    private static function createKernel(): TestKernel
    {
        return new class(self::$world->paths(), [self::NAME]) extends TestKernel {
            /**
             * @param array<string, string> $pluginDirectories
             * @param list<string>          $switchedOn
             */
            public function __construct(private readonly array $pluginDirectories, private readonly array $switchedOn)
            {
                parent::__construct('testing', true);
            }

            protected function initializeConfig(): void
            {
                parent::initializeConfig();
                $this->config['plugin_directories'] = [
                    'ShopwarePlugins' => $this->pluginDirectories['ShopwarePlugins'],
                    'ProjectPlugins' => $this->pluginDirectories['ProjectPlugins'],
                ] + $this->config['plugin_directories'];
            }

            /**
             * @param array<string, string> $pluginDirectories
             */
            protected function createPluginInitializer(PDO $connection, array $pluginDirectories): PluginInitializer
            {
                return new CheckPluginInitializer($connection, $pluginDirectories, $this->switchedOn, [], []);
            }
        };
    }
}
