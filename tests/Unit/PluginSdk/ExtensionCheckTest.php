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

namespace Shopware\Tests\Unit\PluginSdk;

use InvalidArgumentException;
use Nuevo5\PluginSdk\Internal\AclFile;
use Nuevo5\PluginSdk\Internal\ExtensionCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Unit\AdminApi\PluginWorld;

/**
 * What nuevo5:extension:check finds in the files of a plugin, without running its code.
 */
class ExtensionCheckTest extends TestCase
{
    private const MANIFEST = '{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js"}';

    private PluginWorld $world;

    protected function setUp(): void
    {
        $this->world = new PluginWorld();
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testCorrectPluginHasNoFindings(): void
    {
        static::assertSame([], $this->check([
            'Resources/admin/extension.json' => self::MANIFEST,
            'Resources/admin/index.js' => "// import x from './old.js'\nimport { a } from './part-k3x9q2ab.js';\nexport default (sdk) => sdk.load('pages/list.js');\nconst important = 'import';",
            'Resources/admin/pages/list.js' => "export default () => import('../part-k3x9q2ab.js');",
            'Resources/admin/part-k3x9q2ab.js' => 'export const a = 1;',
            'Resources/admin/style.css' => '/* p { color: #fff } */ .acme-x p, .acme-x:not(p) > a { color: rgb(var(--v-theme-primary)); } @media (min-width: 600px) { .acme-x { margin: 0; } }'
                . ' @keyframes acme-x-turn { from { opacity: 0; } to { opacity: 1; } } [data-v-12ab34cd] { padding: 0; }',
            'Resources/acl.xml' => '<acl><resource name="acme_x"><privilege name="read"/></resource><resource name="acme_x_more"><privilege name="read"/></resource></acl>',
            'Resources/services.xml' => self::services('<service id="AcmeX\Api\A"><tag name="nuevo5.admin_api.controller"/></service>'
                . '<prototype namespace="AcmeX\Service\" resource="../Service"/><prototype namespace="AcmeX\" resource="../*" exclude="../Api"/>'
                . '<instanceof id="AcmeX\Handler"><tag name="acme.handler"/></instanceof>'),
            'Resources/frontend/js/acme.js' => "// like $.plugin() of jQuery\n" . 'const $ = (a) => a; const text = `${$(1)}`; document.addEventListener("nuevo5:after-replace", () => a.$.each());',
        ]));
        static::assertSame([], $this->check([
            'Resources/admin/extension.json' => '{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js", "replacedSettings": {"btnTest": "setup"}}',
            'Resources/admin/index.js' => 'export default(a)=>{a.pages.add({name:"setup"})}',
            'Resources/config.xml' => '<config><elements><element type="button"><name>btnTest</name></element></elements></config>',
        ]), 'button replaced by a page');
        static::assertSame([], $this->check(['Resources/frontend/js/acme.js' => "$.plugin('acmeX', {});"]), 'plugins from before the SDK keep their scripts');
        static::assertSame([], $this->check(['Resources/views/frontend/index/index.tpl' => '']), 'plugins from before the SDK may register their templates in other ways');
        static::assertSame([], $this->check([]), 'plugin that does not use the SDK');
        static::assertSame([], $this->check([
            'Controllers/Backend/AcmeX.php' => '<?php class Shopware_Controllers_Backend_AcmeX extends Shopware_Controllers_Backend_Application { protected function initAcl() { $this->setAclResourceName("acme_x"); } }',
            'Resources/acl.xml' => '<acl><resource name="acme_x"><privilege name="read"/></resource></acl>',
            'vendor/acme/lib/Controllers/Backend/Lib.php' => '<?php class Shopware_Controllers_Backend_Lib extends Shopware_Controllers_Backend_Application {}',
        ]), 'classic controller with a right');
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('mistakeProvider')]
    public function testMistakes(array $files, string $level, string $text): void
    {
        $findings = $this->check($files + ['Resources/admin/extension.json' => self::MANIFEST, 'Resources/admin/index.js' => '']);

        static::assertCount(1, $findings, json_encode($findings, JSON_THROW_ON_ERROR));
        static::assertSame($level, $findings[0]['level']);
        static::assertStringContainsString($text, $findings[0]['text']);
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function mistakeProvider(): iterable
    {
        $file = static fn (string $name, string $content = ''): array => ['Resources/admin/' . $name => $content];
        yield 'unknown field' => [$file('extension.json', '{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js", "style": "a.css"}'), 'error', 'unknown field "style"'];
        yield 'missing file' => [$file('extension.json', '{"sdk": "1.0", "prefix": "acme-x", "entry": "main.js"}'), 'error', '"main.js" is missing'];
        yield 'capital letters' => [$file('Table.js'), 'error', 'lower case'];
        yield 'source map' => [$file('index.js.map'), 'error', 'source maps'];
        yield 'PHP file' => [$file('config.php'), 'error', '"config.php"'];
        yield 'blocked directory' => [$file('media/a.svg'), 'error', 'must not be called "media"'];
        yield 'static import' => [$file('index.js', "import x from './table.js'"), 'error', 'has no hash in its name'];
        yield 'import after comments' => [$file('index.js', "// one\n/* two */\nimport x from './table.js'\n// three"), 'error', 'has no hash in its name'];
        yield 'import without a name' => [$file('index.js', "'use strict'; import \"./table.js\";"), 'error', 'has no hash in its name'];
        yield 'export from' => [$file('index.js', "export { a, b } from './table.js';"), 'error', 'has no hash in its name'];
        yield 'bundled vue is missing' => [$file('index.js', "import { h,\n ref } from 'vue';"), 'error', 'imports "vue"'];
        yield 'selector without a class' => [$file('a.css', 'h1 { margin: 0; }'), 'warning', 'selector "h1"'];
        yield 'fixed colour' => [$file('a.css', '.acme { color: #1a2b3c; }'), 'warning', 'fixed colour (#1a2b3c)'];
        yield 'resource without the prefix' => [['Resources/acl.xml' => '<acl><resource name="sizes"><privilege name="read"/></resource></acl>'], 'warning', 'should start with "acme_x"'];
        yield 'rights' => [['Resources/acl.xml' => '<acl><resource name="Acme X"><privilege name="read"/></resource></acl>'], 'error', 'Resources/acl.xml'];
        $script = static fn (string $code): array => ['Resources/frontend/js/sub/acme.js' => $code];
        yield 'jQuery' => [$script('(function ($) { $(".a").show(); })(jQuery);'), 'warning', '"Resources/frontend/js/sub/acme.js" uses jQuery (jQuery)'];
        yield 'plugin of the theme' => [$script("$.plugin('acmeX', {});"), 'warning', 'uses jQuery ($.plugin)'];
        yield 'ready event' => [$script('$(document).ready(start);'), 'warning', 'uses jQuery ($(document))'];
        yield 'state manager' => [$script("StateManager.addPlugin('.a', 'acmeX');"), 'warning', 'uses jQuery (StateManager.addPlugin)'];
        yield 'classic controller without a right' => [['Controllers/Backend/AcmeX.php' => "<?php\nclass Shopware_Controllers_Backend_AcmeX extends Shopware_Controllers_Backend_Application {}"], 'warning', 'Controllers/Backend/AcmeX.php:2: every backend user may call the controller "AcmeX". The shop checks rights only if there is a resource "acmex"'];
        yield 'classic controller with a resource that does not exist' => [['Controllers/Backend/AcmeX.php' => '<?php class Shopware_Controllers_Backend_AcmeX extends Shopware_Controllers_Backend_Application { protected function initAcl() { $this->setAclResourceName("acme_x"); } }'], 'warning', 'it has to exist as well'];
        $template = ['Resources/views/frontend/index/index.tpl' => ''];
        yield 'templates the shop does not know' => [$template, 'warning', '$autoloadViews = true'];
        yield 'templates with the switch off' => [$template + ['AcmeX.php' => "<?php class AcmeX extends Plugin {\n    // protected \$autoloadViews = true;\n    protected \$autoloadViews = false;\n}"], 'warning', '$autoloadViews = true'];
        yield 'templates known only to a package' => [$template + ['vendor/acme/lib/A.php' => '<?php $view->addTemplateDir($directory);'], 'warning', '$autoloadViews = true'];
        $tag = '<tag name="nuevo5.admin_api.report"/>';
        yield 'prototype' => [['Resources/services.xml' => self::services('<prototype namespace="AcmeX\Report\" resource="../Report">' . $tag . '</prototype>')], 'error', '<prototype namespace="AcmeX\Report\">'];
        yield 'instanceof' => [['Resources/services.xml' => self::services('<instanceof id="Nuevo5\AdminApi\Report\Report">' . $tag . '</instanceof>')], 'error', '<instanceof id='];
        yield 'defaults' => [['Resources/services.xml' => self::services('<defaults>' . $tag . '</defaults>')], 'error', '<defaults>'];
        yield 'usage provider without a type' => [['Resources/services.xml' => self::services('<service id="AcmeX\Usages"><tag name="nuevo5.admin_api.usage_provider"/></service>')], 'warning', 'has no attribute "record-type"'];
        yield 'prototype over tagged classes' => [['Resources/services.xml' => self::services('<service id="AcmeX\Report\A">' . $tag . '</service><prototype namespace="AcmeX\" resource="../"/>')], 'warning', 'Exclude their directory'];
        yield 'secrets without a statement' => [['Resources/services.xml' => self::services('<service id="AcmeX\Secrets"><tag name="nuevo5.plugin_sdk.secret_store"/></service>')], 'warning', 'does not say "storesSecrets"'];
        yield 'secrets without a service' => [$file('extension.json', '{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js", "storesSecrets": true}'), 'warning', 'No service has the tag nuevo5.plugin_sdk.secret_store'];
        yield 'credentials with a mistake in the name' => [$file('extension.json', '{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js", "credentialRights": [["acme_x", "credentials"]], "credentialSettings": ["publicKey", "publickey"]}')
            + ['Resources/config.xml' => '<config><elements><element type="text"><name>publicKey</name></element></elements></config>'], 'warning', 'names "publickey"'];
        $replaced = static fn (string $setting, string $page): array => $file('extension.json', '{"sdk": "1.0", "prefix": "acme-x", "entry": "index.js", "replacedSettings": {"' . $setting . '": "' . $page . '"}}')
            + ['Resources/config.xml' => '<config><elements><element type="button"><name>btnTest</name></element></elements></config>'];
        yield 'replaced button with a mistake in the name' => [$replaced('btntest', 'setup') + $file('index.js', "sdk.pages.add({ name: 'setup' });"), 'warning', '"replacedSettings" names "btntest"'];
        yield 'replaced button without its page' => [$replaced('btnTest', 'setup') + $file('index.js', "sdk.pages.add({ name: 'set-up' });\n// 'setup'"), 'warning', 'names the page "setup"'];
        yield 'import of another file' => [[
            'Resources/services.xml' => '<container xmlns="http://symfony.com/schema/dic/services"><imports><import resource="services/*.xml"/></imports></container>',
            'Resources/services/admin.xml' => self::services('<prototype namespace="AcmeX\" resource="../">' . $tag . '</prototype>'),
        ], 'error', 'Resources/services/admin.xml: <prototype'];
    }

    /**
     * @param array<string, string> $files
     */
    #[DataProvider('knownTemplatesProvider')]
    public function testTemplatesTheShopKnows(array $files): void
    {
        static::assertSame([], $this->check($files + ['Resources/admin/extension.json' => self::MANIFEST, 'Resources/admin/index.js' => '']));
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function knownTemplatesProvider(): iterable
    {
        $template = ['Resources/views/frontend/index/index.tpl' => ''];
        yield 'switch of the class' => [$template + ['AcmeX.php' => "<?php class AcmeX extends Plugin {\n    protected \$autoloadViews = true;\n}"]];
        yield 'typed switch' => [$template + ['AcmeX.php' => '<?php class AcmeX extends Plugin { protected bool $autoloadViews=TRUE; }']];
        yield 'method of the class' => [$template + ['AcmeX.php' => '<?php class AcmeX extends Plugin { public function hasAutoloadViews(): bool { return true; } }']];
        yield 'directory by hand' => [$template + ['Subscriber/Templates.php' => '<?php $view->addTemplateDir($this->path . "/Resources/views");']];
        yield 'event of the theme' => [$template + ['Subscriber/Templates.php' => "<?php return ['Theme_Inheritance_Template_Directories_Collected' => 'add'];"]];
        yield 'only elements of shopping worlds' => [['Resources/views/emotion_components/widgets/emotion/a.tpl' => '']];
    }

    public function testPluginWithoutAVersionOfTheSdkGetsAHint(): void
    {
        $findings = $this->check(['Resources/services.xml' => self::services('<service id="AcmeX\A"><tag name="nuevo5.admin_api.report"/></service>')]);
        static::assertSame(['warning'], array_column($findings, 'level'));
        static::assertStringContainsString('does not name its version', $findings[0]['text']);
    }

    public function testRightsWithTextsAndDependencies(): void
    {
        $this->world->write('AcmeAcl/Resources/acl.xml', '<acl><resource name="acme_x"><label lang="de">Größen</label><label>Sizes</label>'
            . '<privilege name="read"/><privilege name="update" requires="read"><label lang="de">Ändern</label></privilege></resource></acl>');
        $rights = AclFile::ofPlugin($this->world->root . '/AcmeAcl');

        static::assertIsArray($rights);
        static::assertSame(['read', 'update'], array_keys($rights['acme_x']['privileges']));
        static::assertSame('read', $rights['acme_x']['privileges']['update']['requires']);
        static::assertSame(['Größen', 'Sizes', 'Sizes'], array_map(static fn (string $language): ?string => AclFile::label($rights['acme_x']['labels'], $language), ['de_AT', 'en_GB', 'fr_FR']));
        static::assertSame('Ändern', AclFile::label($rights['acme_x']['privileges']['update']['labels'], 'en_GB'), 'better than nothing');
        static::assertNull(AclFile::label([], 'de_DE'));
        static::assertNull(AclFile::ofPlugin($this->world->root . '/AcmeNone'));
    }

    #[DataProvider('invalidRightsProvider')]
    public function testInvalidRightsDoNotNameThePathOnTheServer(string $xml): void
    {
        $this->world->write('AcmeAcl/Resources/acl.xml', $xml);
        try {
            AclFile::ofPlugin($this->world->root . '/AcmeAcl');
            static::fail('accepted');
        } catch (InvalidArgumentException $exception) {
            static::assertStringNotContainsString($this->world->root, $exception->getMessage());
            static::assertStringNotContainsString((string) getcwd(), $exception->getMessage(), 'libxml names it');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidRightsProvider(): iterable
    {
        yield 'no XML' => ['<acl>'];
        yield 'no privileges' => ['<acl><resource name="acme_x"/></acl>'];
        yield 'twice' => ['<acl><resource name="a"><privilege name="read"/></resource><resource name="a"><privilege name="read"/></resource></acl>'];
        yield 'privilege twice' => ['<acl><resource name="a"><privilege name="read"/><privilege name="read"/></resource></acl>'];
        yield 'unknown requirement' => ['<acl><resource name="a"><privilege name="read" requires="update"/></resource></acl>'];
        yield 'needs itself' => ['<acl><resource name="a"><privilege name="read" requires="read"/></resource></acl>'];
    }

    private static function services(string $services): string
    {
        return '<container xmlns="http://symfony.com/schema/dic/services"><services>' . $services . '</services></container>';
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<array{level: 'error'|'warning', text: string}>
     */
    private function check(array $files): array
    {
        $name = 'Acme' . bin2hex(random_bytes(3));
        $this->world->addPlugin($name, $files + ['AcmeX.php' => '<?php']);

        return ExtensionCheck::run($this->world->root . '/' . $name);
    }
}
