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

namespace Shopware\Tests\Unit\PluginMigration;

use FilesystemIterator;
use Nuevo5\PluginMigration\Scanner\BackendControllers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Which classic backend controllers of a plugin count as callable for every backend user.
 */
class BackendControllersTest extends TestCase
{
    private const CLASS_NAME = 'class Shopware_Controllers_Backend_AcmeOrders extends ';

    /**
     * @param array<string, string> $php
     * @param array<string, string> $xml
     * @param list<string>          $expected
     */
    #[DataProvider('reportedProvider')]
    #[DataProvider('silentProvider')]
    public function testControllers(array $php, array $xml, array $expected): void
    {
        $php = array_map(static fn (string $code): string => "<?php\n" . $code, $php);

        static::assertSame($expected, array_column(BackendControllers::withoutRights($php, $xml), 'name'));
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, list<string>}>
     */
    public static function reportedProvider(): iterable
    {
        $save = '{ public function saveAction() { $this->get("db")->insert("a", []); } }';
        $list = '{ public function listAction() { $this->View()->assign("data", $this->orders()); } }';
        $orders = static fn (string $code, array $xml = []): array => [['Controllers/Backend/AcmeOrders.php' => $code], $xml, ['AcmeOrders']];
        yield 'saves' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $save);
        yield 'reads' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $list);
        yield 'model only' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_Application { protected $model = "A"; }');
        yield 'page without Ext JS' => $orders(self::CLASS_NAME . 'Enlight_Controller_Action { public function indexAction() { $this->View()->assign("a", 1); } }');
        yield 'child of a controller of the shop' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_Order {}');
        yield 'namespace' => $orders('namespace Acme\Controllers\Backend; class AcmeOrders extends \Shopware_Controllers_Backend_ExtJs ' . $list);
        yield 'tagged service' => [
            ['Admin/Orders.php' => 'namespace Acme\Admin; class Orders extends \Enlight_Controller_Action ' . $list],
            ['Resources/services.xml' => '<container xmlns="http://symfony.com/schema/dic/services"><services><service id="Acme\Admin\Orders"><tag name="shopware.controller" module="backend" controller="AcmeOrders"/></service></services></container>'],
            ['AcmeOrders'],
        ];
        yield 'own base class' => [
            [
                'Controllers/Backend/Base.php' => 'namespace Acme\Controllers\Backend; abstract class Base extends \Shopware_Controllers_Backend_ExtJs ' . $save,
                'Controllers/Backend/AcmeOrders.php' => 'namespace Acme\Controllers\Backend; class AcmeOrders extends Base {}',
            ],
            [],
            ['AcmeOrders'],
        ];
        yield 'rules without a resource' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs { protected function initAcl() { $this->addAclPermission("list", "read"); $this->addAclPermissions("read", ["get"]); $this->_isAllowed("read"); } public function listAction() { $this->a(); } }');
        yield 'resource of another name' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $list, ['Resources/acl.xml' => '<acl><resource name="acme_orders"><privilege name="read"/></resource></acl>']);
        yield 'shared resource that does not exist' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs { protected function initAcl() { $this->setAclResourceName("acme"); } public function listAction() { $this->a(); } }');
        yield 'empty acl.xml' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $list, ['Resources/acl.xml' => '']);
        yield 'broken acl.xml' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $list, ['Resources/acl.xml' => '<acl>']);
        yield 'resource in capital letters is never found' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $list . ' class A { function b($acl) { $acl->createResource("AcmeOrders"); } }');
        yield 'resource of the constant has another name' => $orders(self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs ' . $list . ' class A { const NAME = "acme"; function b($acl) { $acl->createResource(self::NAME); } }');
        yield 'widget that saves' => [['Controllers/Backend/AcmeWidget.php' => 'class Shopware_Controllers_Backend_AcmeWidget extends Shopware_Controllers_Backend_ExtJs { public function noteAction() { file_put_contents("a", "b"); } }'], [], ['AcmeWidget']];
        yield 'widget with SQL' => [['Controllers/Backend/AcmeWidget.php' => 'class Shopware_Controllers_Backend_AcmeWidget extends Shopware_Controllers_Backend_ExtJs { public function noteAction() { $this->get("db")->query("UPDATE a SET b = {$this->b}"); } }'], [], ['AcmeWidget']];
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>, list<string>}>
     */
    public static function silentProvider(): iterable
    {
        $list = 'public function listAction() { $this->View()->assign("data", $this->orders()); }';
        $orders = static fn (string $body, string $more = '', array $xml = []): array => [['Controllers/Backend/AcmeOrders.php' => self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs { ' . $body . ' ' . $list . ' } ' . $more], $xml, []];
        yield 'resource in acl.xml' => $orders('', xml: ['Resources/acl.xml' => '<acl><resource name="acmeorders"><privilege name="read"/></resource></acl>']);
        yield 'resource of the installation' => $orders('', 'class A { function install() { Shopware()->Acl()->createResource("acmeorders", ["read"]); } }');
        yield 'resource of a constant' => $orders('', 'class A { const NAME = "acmeorders"; function install($acl) { $acl->createResource(A::NAME); } }');
        yield 'name known at runtime only' => $orders('', 'class A { function install($acl, $names) { foreach ($names as $name) { $acl->createResource($name); } } }');
        yield 'resource by SQL' => $orders('', 'class A { function install($db) { $db->query("INSERT INTO s_core_acl_resources (name) VALUES (?)", ["a"]); } }');
        yield 'resource by model' => $orders('', 'class A { function install() { return new \Shopware\Models\User\Resource(); } }');
        $shared = 'protected function initAcl() { $this->setAclResourceName("acme"); }';
        yield 'shared resource in acl.xml' => $orders($shared, xml: ['Resources/acl.xml' => '<acl><resource name="acme"/></acl>']);
        yield 'shared resource of the installation' => $orders($shared, 'class A { function install($acl) { $acl->createResource("acme"); } }');
        yield 'resource of the shop' => $orders('protected function initAcl() { $this->setAclResourceName("order"); }');
        yield 'shared resource known at runtime only' => $orders('protected function initAcl() { $this->setAclResourceName(\Other\Plugin::RESOURCE); }');
        yield 'empty actions' => [['Controllers/Backend/AcmeOrders.php' => self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs { public function saveAction() {} }'], [], []];
        yield 'checks itself' => $orders('public function preDispatch() { if (!$this->_isAllowed("read", "order")) { throw new Exception(); } }');
        yield 'checks the role' => $orders('public function preDispatch() { if (!$this->get("auth")->getIdentity()->role->getAdmin()) { throw new Exception(); } }');
        yield 'rights of other resources' => $orders('protected function initAcl() { $this->addAclPermissions("read", ["list"], "order"); }');
        yield 'for every signed-in user on purpose' => $orders('protected function initAcl() { $this->allowForSignedInUsers(["list"]); }');
        yield 'without signing in' => $orders('public function init() { Shopware()->Plugins()->Backend()->Auth()->setNoAuth(); }');
        yield 'check in the base class' => [
            [
                'Controllers/Backend/AcmeOrders.php' => self::CLASS_NAME . 'AcmeBase { ' . $list . ' }',
                'Components/AcmeBase.php' => 'abstract class AcmeBase extends Shopware_Controllers_Backend_ExtJs { use AcmeRights; }',
                'Components/AcmeRights.php' => 'trait AcmeRights { protected function initAcl() { $this->setAclResourceName("acme"); } }',
            ],
            ['Resources/acl.xml' => '<acl><resource name="acme"/></acl>'],
            [],
        ];
        yield 'scripts of a module only' => [['Controllers/Backend/AcmeOrders.php' => self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs {}'], [], []];
        yield 'widget that reads' => [['Controllers/Backend/AcmeWidget.php' => 'class Shopware_Controllers_Backend_AcmeWidget extends Shopware_Controllers_Backend_ExtJs { ' . $list . ' }'], [], []];
        yield 'storefront' => [['Controllers/Frontend/Acme.php' => 'class Shopware_Controllers_Frontend_Acme extends Enlight_Controller_Action { public function saveAction() {} }', 'A.php' => '// Shopware_Controllers_Backend_X'], [], []];
        yield 'syntax error' => [['Controllers/Backend/AcmeOrders.php' => self::CLASS_NAME . '{'], [], []];
    }

    /**
     * The plugins that come with the shop: custom/project is part of BundledPluginsCompatibilityTest.
     */
    public function testControllersOfAnInstalledPlugin(): void
    {
        $rest = 'extends Shopware_Controllers_Api_Rest { ';
        $php = array_map(static fn (string $code): string => "<?php\n" . $code, [
            'a.php' => self::CLASS_NAME . 'Shopware_Controllers_Backend_ExtJs { public function listAction() { $this->a(); } }',
            'b.php' => 'class Shopware_Controllers_Backend_AcmeShared extends Shopware_Controllers_Backend_ExtJs { protected function initAcl() { $this->setAclResourceName("acme"); } public function listAction() { $this->a(); } }',
            'c.php' => 'class Setup { function install($acl, $names) { foreach ($names as $name) { $acl->createResource($name); } } }',
            'd.php' => 'class Shopware_Controllers_Api_AcmeOpen ' . $rest . 'public function indexAction() { $this->View()->assign("data", $this->orders()); } }',
            'e.php' => 'namespace Acme\Controllers\Api; class Named extends \Shopware_Controllers_Api_Rest { public function postAction() { $this->a(); } }',
            'f.php' => 'class Shopware_Controllers_Api_AcmeResource ' . $rest . 'public function init() { $this->resource = \Shopware\Components\Api\Manager::getResource("Acme"); } public function indexAction() { $this->resource->getList(); } }',
            'g.php' => 'class Shopware_Controllers_Api_AcmeRole ' . $rest . 'public function indexAction() { if ($this->get("auth")->getIdentity()->role->getAdmin()) { $this->a(); } } }',
            'h.php' => 'class Shopware_Controllers_Api_AcmeArticles extends Shopware_Controllers_Api_Articles { public function indexAction() { parent::indexAction(); } }',
            'i.php' => 'abstract class Shopware_Controllers_Api_AcmeBase ' . $rest . 'public function indexAction() { $this->a(); } }',
        ]);
        $names = static fn (array $resources): array => array_map(
            static fn (array $found): array => array_column($found, 'name'),
            BackendControllers::ofInstalledPlugin($php, [], $resources)
        );

        static::assertSame(['backend' => ['AcmeOrders', 'AcmeShared'], 'api' => ['AcmeOpen', 'Named']], $names([]));
        static::assertSame(['backend' => [], 'api' => ['AcmeOpen', 'Named']], $names(['acme', 'acmeorders']));
        static::assertSame(['backend' => [], 'api' => []], BackendControllers::ofInstalledPlugin(['a.php' => '<?php class A {}'], [], []));
    }

    public function testPluginsOfTheShopHaveNoFindings(): void
    {
        $root = __DIR__ . '/../../../engine/Shopware/Plugins/Default';
        $php = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $php[substr($file->getPathname(), \strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
            }
        }

        static::assertArrayHasKey('Core/RebuildIndex/Controllers/Seo.php', $php);
        static::assertSame([], BackendControllers::withoutRights($php, []));
    }
}
