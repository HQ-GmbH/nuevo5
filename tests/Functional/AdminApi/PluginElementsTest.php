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

use Nuevo5\Components\Plugin\LoadCheck\CheckPluginInitializer;
use Nuevo5\PluginSdk\Internal\PluginProbe;
use Nuevo5\PluginSdk\Webhook\IncomingSecrets;
use PDO;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\AfterClass;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\BeforeClass;
use PHPUnit\Framework\TestCase;
use Shopware;
use Shopware\Bundle\EmotionBundle\Service\EmotionServiceInterface;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Models\User\Rule;
use Shopware\Tests\Functional\TestKernel;
use Shopware\Tests\Unit\AdminApi\PluginWorld;
use Zend_Db_Adapter_Abstract;
use Zend_Db_Table_Abstract;

/**
 * Elements of shopping worlds, tiles and system checks of plugins with the contracts of the SDK (docs/plugins/).
 */
class PluginElementsTest extends TestCase
{
    use AdminApiRequestTrait;
    use EmotionRowsTrait;

    private const PLUGINS = ['N5El', 'N5ElOld'];

    private const DEFINITION = <<<'PHP'
        <?php
        namespace N5El;
        class Definition implements \Nuevo5\PluginSdk\Emotion\EmotionElementDefinition
        {
            public function xType(): string { return 'n5-size'; }
            public function limits(): \Nuevo5\PluginSdk\Emotion\ElementLimits { return new \Nuevo5\PluginSdk\Emotion\ElementLimits(minCols: 2, maxRows: 2); }
            public function fields(array $fields): array
            {
                foreach ($fields as &$field) {
                    if ($field['name'] === 'table_id') {
                        $field['form'] = ['type' => 'select', 'options' => [['value' => 1, 'label' => 'Shoes'], ['value' => 2, 'label' => 'Shirts'], ['value' => 9, 'label' => 'Gone']], 'required' => true];
                    } elseif ($field['name'] === 'state') {
                        $field['form']['readOnly'] = false;
                    } elseif ($field['name'] === 'rows') {
                        $field['form'] = ['type' => 'json'];
                    }
                }
                return $fields;
            }
            public function validate(array $values): array
            {
                if ($values['headline'] === 'throw') {
                    throw new \RuntimeException('N5 validation is broken');
                }
                if ($values['headline'] === 'nonsense') {
                    return ['unknown' => 'option'];
                }
                return $values['table_id'] === '9' ? ['table_id' => 'not_found'] : [];
            }
        }
        PHP;

    private const CHECK = <<<'PHP'
        <?php
        namespace N5El;
        class %s implements \Nuevo5\PluginSdk\Check\PluginCheck
        {
            public function key(): string { return '%s'; }
            public function rights(): array { return [['article', 'read']]; }
            public function info(string $language): \Nuevo5\PluginSdk\Check\PluginCheckInfo
            {
                return new \Nuevo5\PluginSdk\Check\PluginCheckInfo($language === 'de' ? 'Größentabellen' : 'Size tables', 'About', ['empty' => 'Without rows'], 'Do it', \Nuevo5\AdminApi\Dashboard\BackendLink::page('ext.n5-el.tables'));
            }
            public function run(): array { %s }
        }
        PHP;

    /**
     * Installs the elements with another label and one more field
     */
    private const INSTALL = <<<'PHP'
        public function install(\Shopware\Components\Plugin\Context\InstallContext $context)
        {
            $size = $this->container->get('shopware.emotion_component_installer')->createOrUpdate($this->getName(), 'N5 Size', ['name' => 'N5 Size', 'xtype' => 'n5-size', 'template' => 'component_n5_size', 'cls' => 'n5-size-new']);
            $size->createTextField(['name' => 'intro', 'fieldLabel' => 'Intro', 'allowBlank' => true]);
            $size->createTextField(['name' => 'headline', 'fieldLabel' => 'New headline', 'allowBlank' => true]);
            $size->createComboBoxField(['name' => 'table_id', 'fieldLabel' => 'Size table', 'store' => 'Shopware.apps.N5El.store.Table', 'displayField' => 'name', 'valueField' => 'id', 'allowBlank' => false]);
        }
        PHP;

    private const LEGACY = <<<'PHP'
        <?php
        class Shopware_Plugins_Backend_N5ElLegacy_Bootstrap extends Shopware_Components_Plugin_Bootstrap
        {
            public function getVersion() { return '1.0.0'; }
            public function getCapabilities() { return ['install' => true, 'update' => true, 'enable' => true, 'secureUninstall' => true]; }
            public function secureUninstall() { return true; }
            public function install()
            {
                $component = $this->createEmotionComponent(['name' => 'N5 Legacy', 'xtype' => 'n5-legacy', 'template' => 'component_n5_legacy', 'cls' => 'n5-legacy']);
                // The options of a radio field share their name
                $component->createRadioField(['name' => 'kind', 'fieldLabel' => 'Kind', 'allowBlank' => true]);
                $component->createRadioField(['name' => 'kind', 'fieldLabel' => 'Other kind', 'allowBlank' => true]);
                $component->createTextField(['name' => 'text', 'fieldLabel' => 'Text', 'allowBlank' => true]);
                $this->createWidget('n5-legacy');

                return true;
            }
        }
        PHP;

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

    #[BeforeClass]
    public static function createPlugins(): void
    {
        self::$world = new PluginWorld();
        $finding = '[new \Nuevo5\PluginSdk\Check\PluginCheckFinding("empty", \Nuevo5\AdminApi\SystemCheck\Severity::Warning, 3)]';
        $checks = [
            'EmptyCheck' => ['n5-el-empty', 'return ' . $finding . ';'],
            'BrokenCheck' => ['n5-el-broken', 'throw new \RuntimeException("SELECT secret");'],
            'SlowCheck' => ['n5-el-slow', '\Shopware()->Container()->get(\Doctrine\DBAL\Connection::class)->fetchOne("SELECT SLEEP(20)"); return [];'],
            // Limit of the database while a check runs, in milliseconds; MariaDB has seconds
            'LimitCheck' => ['n5-el-limit', '$limit = \Shopware()->Container()->get(\Doctrine\DBAL\Connection::class)->fetchAssociative("SHOW VARIABLES WHERE Variable_name IN (\'max_statement_time\', \'max_execution_time\')");
                return [new \Nuevo5\PluginSdk\Check\PluginCheckFinding("empty", \Nuevo5\AdminApi\SystemCheck\Severity::Warning, (int) ($limit["Value"] * ($limit["Variable_name"] === "max_statement_time" ? 1000 : 1)))];'],
            'ForeignCheck' => ['foreign-key', 'return [];'],
            'SecondCheck' => ['n5-el-empty', 'return [];'],
        ];
        $files = ['Definition.php' => self::DEFINITION];
        $services = ['Definition' => 'nuevo5.admin_api.emotion_element', 'CoreDefinition' => 'nuevo5.admin_api.emotion_element', 'Handler' => 'shopware_emotion.component_handler'];
        foreach ($checks as $class => [$key, $body]) {
            $files[$class . '.php'] = sprintf(self::CHECK, $class, $key, $body);
            $services[$class] = 'nuevo5.plugin_sdk.system_check';
        }
        $files['CoreDefinition.php'] = str_replace(['class Definition', "'n5-size'"], ['class CoreDefinition', "'emotion-components-banner'"], self::DEFINITION);
        $files['Handler.php'] = <<<'PHP'
            <?php
            namespace N5El;
            use Shopware\Bundle\EmotionBundle\Struct\Element;
            class Handler implements \Shopware\Bundle\EmotionBundle\ComponentHandler\ComponentHandlerInterface
            {
                public function supports(Element $element) { return $element->getComponent()->getType() === 'n5-size'; }
                public function prepare(\Shopware\Bundle\EmotionBundle\Struct\Collection\PrepareDataCollection $collection, Element $element, \Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface $context) {}
                public function handle(\Shopware\Bundle\EmotionBundle\Struct\Collection\ResolvedDataCollection $collection, Element $element, \Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface $context)
                {
                    $element->getData()->set('table', 'Table ' . $element->getConfig()->get('table_id'));
                }
            }
            PHP;
        foreach (['Tile' => 'n5-el-tile', 'ForeignTile' => 'foreign-tile'] as $class => $name) {
            $files[$class . '.php'] = '<?php namespace N5El; class ' . $class . ' implements \Nuevo5\AdminApi\Dashboard\DashboardTile {
                public function name(): string { return "' . $name . '"; }
                public function rights(): array { return [["article", "read"]]; }
                public function info(string $language): \Nuevo5\AdminApi\Dashboard\TileInfo { return new \Nuevo5\AdminApi\Dashboard\TileInfo(100, label: "Sizes"); }
                public function load(\Nuevo5\AdminApi\Security\AdminApiContext $context, string $language): array { return ["value" => 1]; }
            }';
            $services[$class] = 'nuevo5.admin_api.dashboard_tile';
        }
        $files['Resources/admin/extension.json'] = '{"sdk": "1.0", "prefix": "n5-el"}';
        self::addPlugin('N5El', $files + PluginWorld::files('N5El', body: self::INSTALL), $services);
        self::addPlugin('N5ElOld', [], []);
        self::$world->write('Local/Backend/N5ElLegacy/Bootstrap.php', self::LEGACY);
    }

    #[AfterClass]
    public static function removePlugins(): void
    {
        self::$world->remove();
    }

    #[Before(100)]
    public function startShopWithPlugins(): void
    {
        $this->shopware = Shopware();
        $this->database = Zend_Db_Table_Abstract::getDefaultAdapter();
        $this->kernel = $this->createKernel();
        $this->kernel->boot();
        Shopware($this->kernel->getContainer()->get('application'));
    }

    #[After(-100)]
    public function putTheShopBack(): void
    {
        Shopware($this->shopware);
        Zend_Db_Table_Abstract::setDefaultAdapter($this->database);
    }

    public function testDefinitionMakesFieldsEditableAndSetsLimits(): void
    {
        $this->install();
        $this->loginAsAdministrator();
        $components = array_column($this->call(200, 'GET', '/v1/emotions/components')['data'], null, 'xType');

        static::assertSame(['minCols' => 2, 'minRows' => 1, 'maxCols' => null, 'maxRows' => 2, 'known' => true], $components['n5-size']['limits']);
        $fields = array_column($components['n5-size']['fields'], null, 'name');
        static::assertSame([['value' => '1', 'label' => 'Shoes'], ['value' => '2', 'label' => 'Shirts'], ['value' => '9', 'label' => 'Gone']], $fields['table_id']['form']['options']);
        static::assertSame(['select', true, 'Size table', null], [$fields['table_id']['form']['type'], $fields['table_id']['form']['required'], $fields['table_id']['form']['label'], $fields['table_id']['reason']]);
        static::assertSame([false, true], [$fields['state']['form']['readOnly'], $fields['state']['form']['hidden']]);
        static::assertSame(['json', []], [$fields['rows']['form']['type'], $fields['rows']['form']['default']]);

        // Without a definition everything is as before
        static::assertFalse($components['n5-classic']['limits']['known']);
        static::assertSame([null, 'unknown_store'], [$components['n5-classic']['fields'][1]['form'], $components['n5-classic']['fields'][1]['reason']]);
        static::assertFalse($components['emotion-components-banner']['limits']['known'], 'elements of the core cannot be described');
    }

    public function testNewAndChangedElementsAreChecked(): void
    {
        $this->install();
        $this->loginAsAdministrator();
        $id = $this->emotion(['name' => 'N5 Sizes']);

        $errors = fn (array $place, array $values): array => $this->call(422, 'PUT', '/v1/emotions/' . $id, $this->body($id, [$this->newElement($place, $values)]))['errors'];
        static::assertSame([['field' => 'elements.0.position', 'code' => 'size']], $errors([1, 1, 1, 1], ['table_id' => '1']));
        static::assertSame([['field' => 'elements.0.values.table_id', 'code' => 'not_found']], $errors([1, 1, 1, 2], ['table_id' => '9']));
        static::assertSame([['field' => 'elements.0.values.table_id', 'code' => 'option']], $errors([1, 1, 1, 2], ['table_id' => '5', 'headline' => 'throw']));
        static::assertSame([['field' => 'elements.0.values.table_id', 'code' => 'required']], $errors([1, 1, 1, 2], []));

        // A mistake in the code of the plugin does not keep anyone from saving
        foreach (['throw', 'nonsense', 'Sizes'] as $headline) {
            $this->call(200, 'PUT', '/v1/emotions/' . $id, $this->body($id, [$this->newElement([1, 1, 1, 2], ['table_id' => '1', 'headline' => $headline, 'state' => 'open', 'rows' => [['a' => 1]]])]));
        }
        static::assertSame(['headline' => 'Sizes', 'table_id' => '1', 'state' => 'open', 'rows' => '[{"a":1}]'], $this->stored($id));

        // The storefront reads what was saved
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $elements = $this->getContainer()->get(EmotionServiceInterface::class)->getList([$id], $context)[$id]->getElements();
        static::assertCount(1, $elements);
        $element = reset($elements);
        static::assertSame(['Sizes', 'Table 1'], [$element->getConfig()->get('headline'), $element->getData()->get('table')]);
    }

    public function testOldElementsOutsideTheLimitsStayAndMove(): void
    {
        $this->install();
        $this->loginAsAdministrator();
        $id = $this->emotion(['name' => 'N5 Sizes']);
        $this->element($id, 'n5-size', [1, 1, 3, 1], ['table_id' => '9', 'headline' => 'Old'], ['xl' => 1]);

        // Neither the size nor the record that is gone keeps anyone from saving the rest
        $body = $this->body($id);
        $this->call(200, 'PUT', '/v1/emotions/' . $id, ['settings' => ['name' => 'N5 New']] + $body);
        $body = $this->body($id);
        $body['elements'][0]['viewports']['xl'] = ['startRow' => 2, 'endRow' => 4] + $body['elements'][0]['viewports']['xl'];
        $this->call(200, 'PUT', '/v1/emotions/' . $id, $body);

        $body = $this->body($id);
        $body['elements'][0]['viewports']['xl']['endRow'] = 5;
        static::assertSame([['field' => 'elements.0.viewports.xl', 'code' => 'size']], $this->call(422, 'PUT', '/v1/emotions/' . $id, $body)['errors']);
        $body['elements'][0]['viewports']['xl'] = ['endRow' => 2, 'endCol' => 2] + $body['elements'][0]['viewports']['xl'];
        $this->call(200, 'PUT', '/v1/emotions/' . $id, $body);

        $body = $this->body($id);
        $body['elements'][0]['values'] = array_map(static fn (array $value): array => $value['name'] === 'headline' ? ['value' => 'New'] + $value : $value, $body['elements'][0]['values']);
        static::assertSame([['field' => 'elements.0.values.table_id', 'code' => 'not_found']], $this->call(422, 'PUT', '/v1/emotions/' . $id, $body)['errors']);
    }

    public function testContentSurvivesWhileThePluginIsOff(): void
    {
        $this->install();
        $this->loginAsAdministrator();
        $id = $this->emotion(['name' => 'N5 Sizes']);
        $this->element($id, 'n5-size', [1, 1, 1, 2], ['table_id' => '1', 'headline' => 'Kept', 'rows' => '[{"a":1}]'], ['xl' => 1]);
        $this->element($id, 'n5-classic', [2, 1, 2, 2], ['text' => 'Kept too', 'choice' => '7'], ['xl' => 1]);
        $values = fn (): array => $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element_value WHERE emotionID = ? ORDER BY id', [$id]);
        $before = $values();

        $this->connection->executeStatement("UPDATE s_core_plugins SET active = 0 WHERE name IN ('N5El', 'N5ElOld')");
        $components = array_column($this->call(200, 'GET', '/v1/emotions/components')['data'], null, 'xType');
        static::assertFalse($components['n5-size']['limits']['known']);
        $body = $this->body($id);
        $body['elements'][0]['viewports']['xl'] = ['startRow' => 5, 'endRow' => 5] + $body['elements'][0]['viewports']['xl'];
        $this->call(200, 'PUT', '/v1/emotions/' . $id, $body);
        static::assertSame($before, $values());
        // The shop still reads the page, also an element without anything in the shop that prepares it
        $context = $this->getContainer()->get(ContextServiceInterface::class)->createShopContext(1);
        $elements = $this->getContainer()->get(EmotionServiceInterface::class)->getList([$id], $context)[$id]->getElements();
        static::assertSame(['Kept', 'Kept too'], array_values(array_map(static fn (Element $element): string => (string) ($element->getConfig()->get('headline') ?? $element->getConfig()->get('text')), $elements)));
        $body = $this->body($id);
        $body['elements'][0]['values'][0]['value'] = 'Changed';
        static::assertSame('readOnly', $this->call(422, 'PUT', '/v1/emotions/' . $id, $body)['errors'][0]['code']);

        $this->connection->executeStatement("UPDATE s_core_plugins SET active = 1 WHERE name IN ('N5El', 'N5ElOld')");
        $this->call(200, 'PUT', '/v1/emotions/' . $id, $this->body($id));
        static::assertSame($before, $values());
    }

    public function testContentSurvivesAnUninstallationThatKeepsTheData(): void
    {
        $this->install();
        $this->loginAsAdministrator();
        $id = $this->emotion(['name' => 'N5 Sizes']);
        $this->element($id, 'n5-size', [1, 1, 1, 2], ['table_id' => '1', 'headline' => 'Kept', 'rows' => '[{"a":1}]'], ['xl' => 1]);
        $before = $this->rowsOf($id);
        $component = $this->componentOf('n5-size');
        static::assertNotNull($component);
        $service = $this->getContainer()->get(InstallerService::class);
        $plugin = $service->getPluginByName('N5El');

        $service->uninstallPlugin($plugin, false);
        static::assertSame($before, $this->rowsOf($id));
        static::assertSame($component, $this->componentOf('n5-size'));
        $described = array_column($this->call(200, 'GET', '/v1/emotions/components')['data'], null, 'xType')['n5-size'];
        static::assertSame(['name' => 'N5El', 'label' => 'N5El Label', 'active' => false], $described['plugin'], 'still an element of the plugin, not of the core');
        $this->call(200, 'PUT', '/v1/emotions/' . $id, $this->body($id));
        static::assertSame($before, $this->rowsOf($id));

        $service->installPlugin($plugin);
        static::assertSame($before, $this->rowsOf($id));
        $installed = $this->componentOf('n5-size');
        static::assertNotNull($installed);
        static::assertSame([$component['id'], 'n5-size-new'], [$installed['id'], $installed['cls']]);
        foreach ($component['fields'] as $name => $fieldId) {
            static::assertSame($fieldId, $installed['fields'][$name]);
        }
        static::assertCount(5, $installed['fields'], 'one new field, none twice');
        static::assertSame('New headline', $this->connection->fetchOne('SELECT field_label FROM s_library_component_field WHERE id = ?', [$installed['fields']['headline']]));

        // Together with the data everything goes
        $service->uninstallPlugin($plugin, true);
        static::assertSame([[], []], $this->rowsOf($id));
        static::assertNull($this->componentOf('n5-size'));
        static::assertNotNull($this->componentOf('n5-classic'), 'only elements of this plugin');
    }

    /**
     * Plugins may look for an element under another name than the one they store it with. Without this the next
     * installation after one that kept the data, and every update, would fail on the unique name.
     */
    public function testElementIsFoundByItsStoredName(): void
    {
        $this->install();
        $component = $this->componentOf('n5-size');
        static::assertNotNull($component);
        $installer = $this->getContainer()->get('shopware.emotion_component_installer');
        $installer->createOrUpdate('N5El', 'N5-Size', ['name' => 'N5 Size', 'xtype' => 'n5-size', 'template' => 'component_n5_size', 'cls' => 'n5-size-new']);
        $this->getContainer()->get('models')->flush();

        $updated = $this->componentOf('n5-size');
        static::assertNotNull($updated);
        static::assertSame([$component['id'], 'n5-size-new', $component['fields']], [$updated['id'], $updated['cls'], $updated['fields']]);
    }

    public function testKeptContentGoesWithTheEntryOfThePlugin(): void
    {
        $this->install();
        $id = $this->emotion(['name' => 'N5 Sizes']);
        $this->element($id, 'n5-size', [1, 1, 1, 2], ['headline' => 'Kept']);
        $service = $this->getContainer()->get(InstallerService::class);
        $plugin = $service->getPluginByName('N5El');
        $service->uninstallPlugin($plugin, false);
        static::assertNotSame([[], []], $this->rowsOf($id));

        $models = $this->getContainer()->get('models');
        $models->remove($plugin);
        $models->flush();
        static::assertSame([[], []], $this->rowsOf($id));
        static::assertNull($this->componentOf('n5-size'));
    }

    public function testSecretsOfIncomingWebhooksGoWithTheData(): void
    {
        $service = $this->getContainer()->get(InstallerService::class);
        $secrets = $this->getContainer()->get(IncomingSecrets::class);
        $names = ['n5-el', 'n5-el.orders', 'n5-elsewhere', 'n5-other'];
        array_map($secrets->get(...), $names);
        $left = fn (): array => $this->connection->fetchFirstColumn("SELECT SUBSTRING(`name`, 12) FROM s_nuevo5_secret WHERE `name` LIKE 'webhook-in:n5-%' ORDER BY `name`");

        $this->install();
        $plugin = $service->getPluginByName('N5El');
        $service->uninstallPlugin($plugin, false);
        static::assertSame($names, $left());

        $service->installPlugin($plugin);
        $service->uninstallPlugin($plugin);
        static::assertSame(['n5-elsewhere', 'n5-other'], $left());
    }

    public function testLegacyPluginKeepsItsElementsToo(): void
    {
        $service = $this->getContainer()->get(InstallerService::class);
        $service->refreshPluginList();
        $plugin = $service->getPluginByName('N5ElLegacy');
        $service->installPlugin($plugin);
        $fields = fn (): array => $this->connection->fetchAllAssociative("SELECT f.* FROM s_library_component_field f JOIN s_library_component c ON c.id = f.componentID WHERE c.x_type = 'n5-legacy' ORDER BY f.id");
        $installed = $fields();
        static::assertSame(['kind', 'kind', 'text'], array_column($installed, 'name'));
        $id = $this->emotion(['name' => 'N5 Legacy']);
        $this->element($id, 'n5-legacy', [1, 1, 1, 1], ['text' => 'Kept']);
        $before = $this->rowsOf($id);

        // As sw:plugin:uninstall --secure
        $service->uninstallPlugin($plugin, false);
        static::assertSame($before, $this->rowsOf($id));
        $service->installPlugin($plugin);
        static::assertSame($before, $this->rowsOf($id));
        static::assertSame($installed, $fields());

        $service->uninstallPlugin($plugin, true);
        static::assertSame([[], []], $this->rowsOf($id));
        static::assertNull($this->componentOf('n5-legacy'));
    }

    public function testRightForAWidgetGoesWithTheLegacyPlugin(): void
    {
        $service = $this->getContainer()->get(InstallerService::class);
        $service->refreshPluginList();
        $plugin = $service->getPluginByName('N5ElLegacy');
        $service->installPlugin($plugin);
        $right = $this->connection->fetchAssociative("SELECT id, resourceID FROM s_core_acl_privileges WHERE name = 'n5-legacy'");
        static::assertIsArray($right);
        $this->connection->insert('s_core_acl_roles', ['roleID' => 1, 'resourceID' => (int) $right['resourceID'], 'privilegeID' => (int) $right['id']]);
        $assignments = 'SELECT COUNT(*) FROM s_core_acl_roles WHERE privilegeID = ' . (int) $right['id'];
        static::assertSame(1, (int) $this->connection->fetchOne($assignments));
        // As in every request of the backend: with all assignments in the entity manager
        $this->getContainer()->get('models')->getRepository(Rule::class)->findAll();

        $service->uninstallPlugin($plugin, false);

        static::assertSame(0, (int) $this->connection->fetchOne($assignments));
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_acl_privileges WHERE name = 'n5-legacy'"));
        static::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM s_core_widgets WHERE name = 'n5-legacy'"));
        static::assertNull($plugin->getInstalled());
        $this->getContainer()->get('models')->flush();
    }

    public function testChecksOfPluginsOnThePage(): void
    {
        $this->addRows();
        $this->connection->update('s_core_plugins', ['translations' => '{"de": {"label": "Größenberater"}, "en": {"label": "Size advisor"}}'], ['name' => 'N5El']);
        $this->loginAsAdministrator();
        $checks = array_column($this->call(200, 'GET', '/v1/system-checks')['checks'], null, 'key');
        static::assertSame(['plugins', null, false], [$checks['n5-el-empty']['group'], $checks['n5-el-empty']['status'], $checks['n5-el-empty']['restricted']]);
        static::assertArrayNotHasKey('foreign-key', $checks);
        static::assertNull($checks['extensions-off']['plugin']);

        $answer = array_column($this->call(200, 'POST', '/v1/system-checks/check', ['keys' => ['n5-el-empty', 'n5-el-broken', 'n5-el-slow', 'n5-el-limit']])['data'], null, 'key');
        // That the database stops a query at the limit: DashboardApiTest::testSlowQueryIsStopped()
        static::assertSame(5000, $answer['n5-el-limit']['count']);
        $empty = $answer['n5-el-empty'];
        static::assertSame(['warning', 3, [['params' => [], 'code' => 'empty', 'severity' => 'warning', 'count' => 3]]], [$empty['status'], $empty['count'], $empty['details']]);
        static::assertSame(['N5El', 'Größenberater', ['empty' => 'Without rows'], 'ext.n5-el.tables'], [$empty['plugin']['name'], $empty['plugin']['label'], $empty['plugin']['findings'], $empty['plugin']['link']['route']]);
        static::assertSame(['unknown', 'unknown'], [$answer['n5-el-broken']['status'], $answer['n5-el-slow']['status']]);
        static::assertStringNotContainsString('secret', (string) json_encode($answer));

        // Marked as intended like a finding of the core
        $this->call(200, 'POST', '/v1/system-checks/results/n5-el-empty/acknowledgements', ['findings' => [['entityId' => 0, 'reason' => 'empty']], 'comment' => 'Test', 'expiresOn' => '']);
        $checks = array_column($this->call(200, 'GET', '/v1/system-checks')['checks'], null, 'key');
        static::assertSame(['ok', 1], [$checks['n5-el-empty']['status'], $checks['n5-el-empty']['acknowledged']]);

        $this->loginWith([['systeminfo', 'read']]);
        $checks = array_column($this->call(200, 'GET', '/v1/system-checks')['checks'], null, 'key');
        static::assertTrue($checks['n5-el-empty']['restricted']);
        $this->call(403, 'POST', '/v1/system-checks/check', ['keys' => ['n5-el-empty']]);
    }

    public function testExtensionsThatAreOff(): void
    {
        $this->addRows();
        $this->loginAsAdministrator();
        $run = fn (string $key): array => $this->call(200, 'POST', '/v1/system-checks/check', ['keys' => [$key]])['data'][0];

        // The plugins of the test are outside the directory of the shop
        $result = $run('extensions-off');
        static::assertSame(['warning', ['not_public']], [$result['status'], array_column($result['details'], 'code')]);
        static::assertStringNotContainsString('N5El', (string) json_encode($result), 'stored without names');
        static::assertSame(['N5El Label'], array_column($this->call(200, 'GET', '/v1/system-checks/results/extensions-off/findings')['data'], 'label'));
        $this->connection->update('s_core_plugins', ['translations' => '{"de": {"label": "Größenberater"}, "en": {"label": "Size advisor"}}'], ['name' => 'N5El']);
        static::assertSame(['Größenberater'], array_column($this->call(200, 'GET', '/v1/system-checks/results/extensions-off/findings')['data'], 'label'));
    }

    public function testNamesInSharedRegistersBeginWithThePrefix(): void
    {
        $this->addRows();
        $this->loginAsAdministrator();
        $tiles = array_column($this->call(200, 'GET', '/v1/dashboard')['tiles'], 'name');
        static::assertContains('n5-el-tile', $tiles);
        static::assertNotContains('foreign-tile', $tiles);
        $this->call(200, 'GET', '/v1/dashboard/tiles/n5-el-tile');

        $faults = implode("\n", array_column($this->getContainer()->get(PluginProbe::class)->check('N5El'), 'message'));
        foreach (['"foreign-tile" must begin with the prefix "n5-el"', '"foreign-key" must begin with the prefix', 'System check "n5-el-empty" exists twice', '"emotion-components-banner" belongs to the core'] as $text) {
            static::assertStringContainsString($text, $faults);
        }

        // Only with the right the tile names
        $this->loginWith([['order', 'read']]);
        static::assertNotContains('n5-el-tile', array_column($this->call(200, 'GET', '/v1/dashboard')['tiles'], 'name'));
        $this->call(404, 'GET', '/v1/dashboard/tiles/n5-el-tile');
    }

    /**
     * @param array<string, string> $files
     * @param array<string, string> $services tag by class
     */
    private static function addPlugin(string $name, array $files, array $services): void
    {
        $xml = '';
        foreach ($services as $class => $tag) {
            $xml .= '<service id="' . $name . '\\' . $class . '" class="' . $name . '\\' . $class . '"><tag name="' . $tag . '"/></service>';
        }
        self::$world->addPlugin('plugins/' . $name, $files + PluginWorld::files($name) + [
            'Resources/services.xml' => '<?xml version="1.0"?><container xmlns="http://symfony.com/schema/dic/services"><services>' . $xml . '</services></container>',
        ]);
    }

    /**
     * Entries of the plugins in the database, in the transaction of the test.
     */
    private function addRows(): void
    {
        foreach (self::PLUGINS as $name) {
            $this->connection->insert('s_core_plugins', [
                'name' => $name, 'label' => $name . ' Label', 'namespace' => 'ShopwarePlugins', 'source' => '', 'active' => 1, 'added' => '2026-12-23 10:00:00',
                'installation_date' => '2026-12-23 10:00:00', 'version' => '1.0.0', 'capability_update' => 1, 'capability_install' => 1, 'capability_enable' => 1,
                'capability_secure_uninstall' => 1,
            ]);
        }
    }

    /**
     * Elements as the plugins install them.
     */
    private function install(): void
    {
        $this->addRows();
        $installer = $this->getContainer()->get('shopware.emotion_component_installer');
        $size = $installer->createOrUpdate('N5El', 'N5 Size', ['name' => 'N5 Size', 'xtype' => 'n5-size', 'template' => 'component_n5_size', 'cls' => 'n5-size']);
        $size->createTextField(['name' => 'headline', 'fieldLabel' => 'Headline', 'allowBlank' => true]);
        $size->createComboBoxField(['name' => 'table_id', 'fieldLabel' => 'Size table', 'store' => 'Shopware.apps.N5El.store.Table', 'displayField' => 'name', 'valueField' => 'id', 'allowBlank' => false]);
        $size->createHiddenField(['name' => 'state', 'allowBlank' => true]);
        $size->createField(['xtype' => 'hiddenfield', 'name' => 'rows', 'valueType' => 'json', 'allowBlank' => true]);
        $classic = $installer->createOrUpdate('N5ElOld', 'N5 Classic', ['name' => 'N5 Classic', 'xtype' => 'n5-classic', 'template' => 'component_n5_classic', 'cls' => 'n5-classic']);
        $classic->createTextField(['name' => 'text', 'fieldLabel' => 'Text', 'allowBlank' => true]);
        $classic->createComboBoxField(['name' => 'choice', 'fieldLabel' => 'Choice', 'store' => 'Shopware.apps.N5ElOld.store.Choice', 'displayField' => 'name', 'valueField' => 'id', 'allowBlank' => true]);
        $this->getContainer()->get('models')->flush();
    }

    /**
     * What a client sends for a shopping world it has just read.
     *
     * @param list<array<string, mixed>>|null $elements null: those it has
     *
     * @return array<string, mixed>
     */
    private function body(int $id, ?array $elements = null): array
    {
        $emotion = $this->call(200, 'GET', '/v1/emotions/' . $id);

        return ['changed' => $emotion['changed'], 'elements' => $elements ?? $emotion['elements']];
    }

    /**
     * @param array{int, int, int, int} $place
     * @param array<string, mixed>      $values by field name
     *
     * @return array<string, mixed>
     */
    private function newElement(array $place, array $values): array
    {
        $componentId = (int) $this->connection->fetchOne("SELECT id FROM s_library_component WHERE x_type = 'n5-size'");
        $sent = [];
        foreach ($values as $name => $value) {
            $sent[] = ['fieldId' => (int) $this->connection->fetchOne('SELECT id FROM s_library_component_field WHERE componentID = ? AND name = ?', [$componentId, $name]), 'name' => $name, 'value' => $value];
        }

        return ['key' => 'new', 'componentId' => $componentId, 'position' => array_combine(['startRow', 'startCol', 'endRow', 'endCol'], $place), 'values' => $sent];
    }

    /**
     * @return array{list<array<string, mixed>>, list<array<string, mixed>>} elements and values of a shopping world
     */
    private function rowsOf(int $emotionId): array
    {
        return [
            $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element WHERE emotionID = ? ORDER BY id', [$emotionId]),
            $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element_value WHERE emotionID = ? ORDER BY id', [$emotionId]),
        ];
    }

    /**
     * @return array{id: int, cls: string, fields: array<string, string|null>}|null
     */
    private function componentOf(string $xType): ?array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, cls FROM s_library_component WHERE x_type = ?', [$xType]);
        static::assertLessThan(2, \count($rows), 'never twice');

        return $rows === [] ? null : [
            'id' => (int) $rows[0]['id'],
            'cls' => (string) $rows[0]['cls'],
            'fields' => $this->connection->fetchAllKeyValue('SELECT name, id FROM s_library_component_field WHERE componentID = ? ORDER BY id', [$rows[0]['id']]),
        ];
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(int $emotionId): array
    {
        return $this->connection->fetchAllKeyValue('SELECT f.name, v.value FROM s_emotion_element_value v INNER JOIN s_library_component_field f ON f.id = v.fieldID WHERE v.emotionID = ? ORDER BY f.id', [$emotionId]);
    }

    private function createKernel(): TestKernel
    {
        return new class(self::$world->paths(), self::PLUGINS) extends TestKernel {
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
                    'Local' => $this->pluginDirectories['Local'],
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
