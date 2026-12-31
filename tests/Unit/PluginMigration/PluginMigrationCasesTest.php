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

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\PluginMigration\Fix\FixContext;
use Nuevo5\PluginMigration\Fix\Fixer\DbalExceptionNewFixer;
use Nuevo5\PluginMigration\Fix\PluginFixer;
use Nuevo5\PluginMigration\Report\Finding;
use Nuevo5\PluginMigration\Report\ScanReport;
use Nuevo5\PluginMigration\Report\TextRenderer;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smarty;
use SmartyException;
use TypeError;

/**
 * Cases of the plugin migration that need their own plugin: branches for old Shopware versions, blocks in templates and
 * archives without a licence file.
 */
class PluginMigrationCasesTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            FixturePlugin::remove($directory);
        }
        $this->directories = [];
    }

    /**
     * each() stands for code that breaks in nuevo5.
     */
    #[DataProvider('branchProvider')]
    public function testBranchesForOtherVersions(string $code, bool $reported, ?string $version = '5.7.20'): void
    {
        $report = $this->scan(['Uses.php' => "<?php\n" . $code . "\n"], $version);

        static::assertSame($reported ? ['php-removed-functions'] : [], $report->ruleIds());
    }

    /**
     * @return iterable<string, array{0: string, 1: bool, 2?: string|null}>
     */
    public static function branchProvider(): iterable
    {
        $version = 'Shopware()->Config()->get(\'version\')';
        yield 'else of a newer version' => ["if (version_compare($version, '5.7.0', '>=')) { a(); } else { each([]); }", false];
        yield 'branch of an older version' => ["if (version_compare($version, '5.7', '<')) { each([]); }", false];
        yield 'negated' => ["if (!version_compare($version, '5.7', '>=')) { each([]); }", false];
        yield 'property' => ['if (version_compare(Shopware()->Config()->version, \'5.2.0\', \'lt\')) { each([]); }', false];
        yield 'container parameter' => ['if (version_compare($this->container->getParameter(\'shopware.release.version\'), \'5.6\', \'<\')) { each([]); }', false];
        yield 'elseif after a certain branch' => ["if (version_compare($version, '5.5', '>=')) { a(); } elseif (\$x) { each([]); }", false];
        yield 'and with an unknown part' => ["if (\$x && version_compare($version, '5.5', '<')) { each([]); }", false];
        yield 'or with an unknown part' => ["if (\$x || version_compare($version, '5.5', '<')) { each([]); }", true];
        yield 'legacy bootstrap' => ['class Shopware_Plugins_Frontend_Fixture_Bootstrap extends Shopware_Components_Plugin_Bootstrap { function f() { if ($this->assertMinimumVersion(\'5.2\')) { a(); } else { each([]); } } }', false];
        yield 'missing core interface' => ['if (!interface_exists(\'\Shopware\Components\CSRFWhitelistAware\')) { each([]); }', false];

        yield 'branch that runs' => ["if (version_compare($version, '5.7.0', '>=')) { each([]); }", true];
        yield 'version unknown (checkout without release information)' => ["if (version_compare($version, '5.7', '<')) { each([]); }", true, null];
        yield 'other version' => ['if (version_compare($pluginVersion, \'5.7\', \'<\')) { each([]); }', true];
        yield 'version in a variable' => ["if (version_compare($version, \$minimum, '<')) { each([]); }", true];
        yield 'elseif before a certain branch' => ["if (\$x) { each([]); } elseif (version_compare($version, '5.5', '>=')) { a(); }", true];
        yield 'class of another plugin' => ['if (!class_exists(\'Shopware_Plugins_Core_Router_Bootstrap\')) { each([]); }', true];
        yield 'class of the plugin' => ['if (!class_exists(\'FixtureClass\')) { each([]); }', true];
        yield 'class that does not exist in the shop' => ['if (class_exists(\'\Shopware\Components\FixtureMissing\')) { each([]); }', true];
        yield 'after the if' => ["if (version_compare($version, '5.7', '<')) { a(); } each([]);", true];
    }

    /**
     * The same page with Smarty 4: the new inner block stops it, without its tags it shows the content of the shop.
     */
    public function testInnerBlockWithParentContent(): void
    {
        $child = "{extends file='base.tpl'}\n{block name='frontend_index_header'}\n    <b>\n    {block name='n5_fixture_inner'}\n        {if true}{\$smarty.block.parent}{/if}\n    {/block}\n    </b>\n{/block}\n";
        $report = $this->scan(['Resources/views/frontend/index/index.tpl' => $child]);

        static::assertSame(['Resources/views/frontend/index/index.tpl:4:smarty-inner-block-parent:n5_fixture_inner'], self::keys($report));
        $patches = PluginFixer::createDefault()->fix($report, $this->directories[0]);
        static::assertCount(1, $patches);
        static::assertSame("{extends file='base.tpl'}\n{block name='frontend_index_header'}\n    <b>\n\n        {if true}{\$smarty.block.parent}{/if}\n\n    </b>\n{/block}\n", $patches[0]->after);

        static::assertSame('<b>shop</b>', preg_replace('/\s+/', '', $this->render($patches[0]->after)));
        $this->expectException(SmartyException::class);
        $this->render($child);
    }

    /**
     * Findings of new rules: reported, not reported, and gone after one run of the tool.
     *
     * @param list<string> $before
     * @param list<string> $after
     */
    #[DataProvider('adaptedProvider')]
    public function testCodeIsAdaptedInOneRun(string $code, array $before, array $after = []): void
    {
        $report = $this->scan(['Uses.php' => "<?php\n" . $code . "\n"]);
        static::assertSame($before, $report->ruleIds());

        $patches = PluginFixer::createDefault()->fix($report, $this->directories[0]);
        $adapted = $patches === [] ? "<?php\n" . $code . "\n" : $patches[0]->after;
        $again = $this->scan(['Uses.php' => $adapted]);
        static::assertSame($after, $again->ruleIds(), $adapted);
        static::assertSame([], PluginFixer::createDefault()->fix($again, $this->directories[1]));
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>, 2?: list<string>}>
     */
    public static function adaptedProvider(): iterable
    {
        yield 'type and default value of the same parameter' => ['function f(Foo $a = null, $b) {}', ['php80-optional-before-required', 'php84-implicit-nullable']];
        yield 'exception with import' => [
            "use Doctrine\\DBAL\\DBALException;\ntry { a(); } catch (DBALException \$e) { throw new DBALException('a'); }",
            ['dbal-exception-name', 'dbal-exception-new'],
        ];
        yield 'processors one after another' => [
            "function f(array \$r) {\n    \$a = new \\Monolog\\Processor\\WebProcessor();\n    return \$a(\$r);\n}",
            ['monolog-processor-array-call'],
        ];
        yield 'log record in an array' => ["function f(\\Monolog\\LogRecord \$r) {\n    \$a = new \\Monolog\\Processor\\WebProcessor();\n    return \$a(\$r);\n}", []];
        yield 'groups' => ['function f(\Doctrine\DBAL\Result $r) { return $r->fetchAll(\PDO::FETCH_GROUP | \PDO::FETCH_COLUMN); }', ['dbal-result-fetch-removed']];
        yield 'anonymous class' => [
            "return new class() extends \\Symfony\\Component\\Console\\Command\\Command {\n    protected function execute(\$input, \$output)\n    {\n        return 0;\n    }\n};",
            ['symfony-command-execute-return-type'],
        ];
        yield 'undeclared property' => ['class A { function f() { $this->a[] = 1; } }', ['php82-dynamic-property']];
        yield 'undeclared property of a readonly class' => ['readonly class A { function f() { $this->a = 1; } }', []];
        yield 'class derived from the exception of the database layer' => [
            "use Doctrine\\DBAL\\DBALException;\nclass A extends DBALException {}",
            ['dbal-exception-name', 'dbal-removed-classes'],
            ['dbal-removed-classes'],
        ];
        yield 'static call of the exception of the database layer' => ['throw \Doctrine\DBAL\Exception::notSupported(\'a\');', ['dbal-removed-classes'], ['dbal-removed-classes']];
        yield 'exception with the interface of the database layer' => ['class A extends \RuntimeException implements \Doctrine\DBAL\Exception {} $a = \Doctrine\DBAL\Exception::class;', []];
        yield 'variable of a loop after a catch' => ['function f(\Psr\Log\LoggerInterface $l, $a) { try { a(); } catch (\Exception $e) {} foreach ($a as $e) { $l->error(\'a\', $e); } }', []];
        yield 'variable of a list after a catch' => ['function f(\Psr\Log\LoggerInterface $l, $a) { try { a(); } catch (\Exception $e) {} [$e] = $a; $l->error(\'a\', $e); }', []];
        yield 'logger from the container' => ['function f($c) { try { a(); } catch (\Exception $e) { $c->get(\'pluginlogger\')->error(\'a\', $e); } }', ['psr3-exception-context']];
        yield 'property of the parent class' => ['class A extends B { function f() { $this->a = 1; } }', []];
        yield 'declared properties' => ['class A { public $a; function __construct(private int $b) { $this->a = 1; $this->b = 2; echo $this->c; } }', []];
        yield 'property with a setter' => ['class A { function __set($a, $b) {} function f() { $this->a = 1; } }', []];
        yield 'entity of the plugin as parent' => [
            "/**\n * @ORM\\Entity\n */\nclass A {}\n/**\n * @ORM\\Entity\n */\nclass B extends A {}",
            ['orm-annotations', 'orm-entity-extends-entity'],
            ['orm-annotations', 'orm-entity-extends-entity'],
        ];
        yield 'entity with an inheritance type' => ["/**\n * @ORM\\Entity\n * @ORM\\InheritanceType(\"JOINED\")\n */\nclass A {}\n/**\n * @ORM\\Entity\n */\nclass B extends A {}", ['orm-annotations'], ['orm-annotations']];
        yield 'model without its own mapping' => ['class B extends \Shopware\Models\Media\Media {}', []];

        $psr = "class A implements \\Psr\\Http\\Message\\%s\n{\n%s\n}";
        yield 'copy of a message' => [
            sprintf($psr, 'ResponseInterface', "    private int \$code = 200;\n    public function getStatusCode() { return \$this->code; }\n    public function withStatus(\$code, \$reason = '') { \$new = clone \$this; \$new->code = \$code; return \$new; }"),
            ['psr7-return-types'],
        ];
        yield 'values of a private property' => [
            sprintf($psr, 'StreamInterface', "    private \$text = '';\n    private \$size = null;\n    public function __construct(string \$text) { \$this->text = \$text; \$this->size = (int) \$text; }\n    public function getContents() { return \$this->text; }\n    public function getSize() { return \$this->size; }"),
            ['psr7-return-types'],
        ];
        yield 'private property without a value' => [
            sprintf($psr, 'StreamInterface', "    private \$text;\n    public function f(string \$text) { \$this->text = \$text; }\n    public function getContents() { return \$this->text; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'private property written elsewhere' => [
            sprintf($psr, 'StreamInterface', "    private \$text = '';\n    public function f(\$x) { preg_match('/a/', 'a', \$this->text); }\n    public function getContents() { return \$this->text; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'private property written by a variable name' => [
            sprintf($psr, 'StreamInterface', "    private \$text = '';\n    public function f(\$k, \$v) { \$this->\$k = \$v; }\n    public function getContents() { return \$this->text; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'reference to a private property' => [
            sprintf($psr, 'StreamInterface', "    private \$text = '';\n    public function f() { \$a = [&\$this->text]; \$a[0] = 1; }\n    public function getContents() { return \$this->text; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'parameter changed before it is stored' => [
            sprintf($psr, 'StreamInterface', "    private \$text = '';\n    public function f(string \$text) { [\$text] = g(); \$this->text = \$text; }\n    public function getContents() { return \$this->text; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'nullable property by its comment' => [
            sprintf($psr, 'MessageInterface', "    /** @var ?\\Psr\\Http\\Message\\StreamInterface */\n    private \$body;\n    public function getBody() { return \$this->body; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'property set to null' => [
            sprintf($psr, 'MessageInterface', "    /** @var \\Psr\\Http\\Message\\StreamInterface */\n    private \$body;\n    public function f() { \$this->body = null; }\n    public function getBody() { return \$this->body; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'entry added to a list' => [
            sprintf($psr, 'ServerRequestInterface', "    private \$attributes = [];\n    public function withAttribute(\$n, \$v) { \$c = clone \$this; \$c->attributes[\$n] = \$v; return \$c; }\n    public function getAttributes() { return \$this->attributes; }"),
            ['psr7-return-types'],
        ];
        yield 'nullable property' => [
            sprintf($psr, 'StreamInterface', "    private ?string \$text = null;\n    public function getContents() { return \$this->text; }"),
            ['psr7-return-types-manual'],
            ['psr7-return-types-manual'],
        ];
        yield 'reading action without token' => ['class A { function getWhitelistedCSRFActions() { return [\'index\', \'export\', \'settings\', \'addressList\', \'editor\', \'mode\' => \'create\']; } }', []];
        yield 'writing actions without token' => ['class A { function getWhitelistedCSRFActions() { return [\'saveAll\', \'add_item\']; } }', ['nuevo5-csrf-whitelist'], ['nuevo5-csrf-whitelist']];
        yield 'text about another table' => ['$a = \'SELECT * FROM s_core_config_values_old\';', []];
    }

    /**
     * The same class without a name: the same findings, and the tool adapts it as well.
     */
    #[DataProvider('classProvider')]
    public function testAnonymousClassesAreCheckedLikeNamedOnes(string $class, string $rule, bool $isFixed = false): void
    {
        $variants = [
            'named' => 'class Fixture ' . $class,
            'returned' => 'return new class() ' . $class . ';',
            'with arguments' => 'f(new class(1, [2]) ' . $class . ');',
            'inside a class' => "namespace Fixture;\nclass Outer extends \\Symfony\\Component\\Console\\Command\\Command\n{\n    function f()\n    {\n        \$a = new class() " . $class . ";\n    }\n}",
        ];
        foreach ($variants as $name => $code) {
            $before = "<?php\n" . $code . "\n";
            $report = $this->scan(['Uses.php' => $before]);
            static::assertSame([$rule], $report->ruleIds(), $name);
            $patches = PluginFixer::createDefault()->fix($report, (string) end($this->directories));
            static::assertSame($isFixed ? [] : [$rule], $this->scan(['Uses.php' => $patches[0]->after ?? $before])->ruleIds(), $name . ': ' . ($patches[0]->after ?? ''));
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function classProvider(): iterable
    {
        yield 'console command' => ["extends \\Symfony\\Component\\Console\\Command\\Command\n{\n    protected function execute(\$input, \$output)\n    {\n        return 0;\n    }\n}", 'symfony-command-execute-return-type', true];
        yield 'console command, value unknown' => ["extends \\Symfony\\Component\\Console\\Command\\Command\n{\n    protected function execute(\$input, \$output)\n    {\n        return f();\n    }\n}", 'symfony-command-execute-return-manual'];
        yield 'method of a library' => ["implements \\Psr\\Http\\Message\\StreamInterface\n{\n    public function getContents()\n    {\n        return '';\n    }\n}", 'psr7-return-types', true];
        yield 'column type' => ["extends \\Doctrine\\DBAL\\Types\\StringType\n{\n    public function convertToPHPValue(\$value, \$platform)\n    {\n        return f();\n    }\n}", 'dbal-type-signatures'];
        yield 'form extension' => ["extends \\Symfony\\Component\\Form\\AbstractTypeExtension\n{\n    public function getExtendedType()\n    {\n        return 'a';\n    }\n}", 'symfony-form-extended-type', true];
        yield 'static property' => ["extends \\Symfony\\Component\\Console\\Command\\Command\n{\n    protected static \$defaultName = 'a';\n}", 'symfony-command-default-name'];
        yield 'undeclared property' => ["\n{\n    public function f()\n    {\n        \$this->a = 1;\n    }\n}", 'php82-dynamic-property', true];
        yield 'CSRF exceptions' => ["\n{\n    public function getWhitelistedCSRFActions()\n    {\n        return ['saveAll'];\n    }\n}", 'nuevo5-csrf-whitelist'];
        yield 'class that is gone' => ["extends \\Doctrine\\DBAL\\DBALException\n{\n}", 'dbal-removed-classes'];
    }

    /**
     * The type of an object of an anonymous class is known, as for a class with a name.
     */
    public function testObjectsOfAnonymousClasses(): void
    {
        $parent = '\\Symfony\\Component\\DependencyInjection\\Container';
        foreach (["class A extends $parent {}\n\$a = new A();", "\$a = new class() extends $parent {};"] as $code) {
            static::assertSame(['symfony-container-chaining'], $this->scan(['Uses.php' => "<?php\n" . $code . "\n\$a->set('a', \$b)->set('c', \$d);\n"])->ruleIds(), $code);
        }
        // Returned where the interface is expected: the return type can be added
        $factory = "class F implements \\Psr\\Http\\Message\\MessageInterface\n{\n    public function getBody()\n    {\n        return new class() implements \\Psr\\Http\\Message\\StreamInterface {};\n    }\n}";
        static::assertSame(['psr7-return-types'], $this->scan(['Uses.php' => "<?php\n" . $factory . "\n"])->ruleIds());
    }

    /**
     * What the replacement of "new DBALException()" relies on.
     */
    public function testReplacementOfTheDbalExceptionIsCaught(): void
    {
        $class = DbalExceptionNewFixer::REPLACEMENT;
        $exception = new $class('a', 5);

        static::assertContains(\Doctrine\DBAL\Exception::class, class_implements($class));
        static::assertSame(['a', 5], [$exception->getMessage(), $exception->getCode()]);
    }

    /**
     * A plugin that asks for encryption gets no finding for its secret settings.
     */
    public function testSecretSettings(): void
    {
        $xml = '<config><elements><element type="password"><name>key</name></element><element type="textarea"><name>private_key</name><options><secret>true</secret></options></element><element type="select"><name>apiToken</name></element></elements></config>';

        static::assertSame(['nuevo5-config-unencrypted'], $this->scan(['Resources/config.xml' => $xml])->ruleIds());
        static::assertSame([], $this->scan(['Resources/config.xml' => $xml, 'Resources/admin/extension.json' => '{"encryptSettings": true}'])->ruleIds());
        static::assertSame([], $this->scan(['Resources/config.xml' => '<config><elements/></config>'])->ruleIds());
    }

    /**
     * A class of a library in services.xml: part of the plugin, in its vendor directory or missing.
     */
    public function testClassesOfServices(): void
    {
        $services = '<container><services><service id="a" class="League\Fixture\Own"/></services></container>';
        $class = "<?php\nnamespace League\\Fixture;\nclass Own {}\n";

        static::assertSame(['library-service-class-missing'], $this->scan(['Resources/services.xml' => $services])->ruleIds());
        static::assertSame([], $this->scan(['Resources/services.xml' => $services, 'Lib/Own.php' => $class])->ruleIds());
        static::assertSame([], $this->scan(['Resources/services.xml' => $services, 'vendor/autoload.php' => '<?php'])->ruleIds());
    }

    #[DataProvider('templateProvider')]
    public function testTemplatesWithoutFinding(string $template): void
    {
        $report = $this->scan([
            'Resources/views/frontend/index/index.tpl' => $template,
            'Resources/views/frontend/other.tpl' => "{block name='n5_fixture_other'}{/block}",
        ]);

        static::assertSame([], self::keys($report));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function templateProvider(): iterable
    {
        yield 'parent of the outer block' => ["{block name='frontend_index_header'}{block name='n5_new'}x{/block}{\$smarty.block.parent}{/block}"];
        yield 'inner block of the shop' => ["{block name='frontend_index_header'}{block name='frontend_index_content'}{\$smarty.block.parent}{/block}{/block}"];
        yield 'inner block of another template of the plugin' => ["{block name='frontend_index_header'}{block name='n5_fixture_other'}{\$smarty.block.parent}{/block}{/block}"];
        yield 'block of the shop inside a new block' => ["{block name='frontend_index_header'}{block name='n5_new'}{block name='frontend_index_content'}{\$smarty.block.parent}{/block}{/block}{/block}"];
        yield 'name built at runtime' => ["{block name='frontend_index_header'}{block name=\"n5_{\$x}\"}{\$smarty.block.parent}{/block}{/block}"];
        yield 'outer block unknown' => ["{block name='n5_outer'}{block name='n5_new'}{\$smarty.block.parent}{/block}{/block}"];
        yield 'comment' => ["{block name='frontend_index_header'}{* {block name='n5_new'}{\$smarty.block.parent}{/block} *}{/block}"];
        yield 'tags that do not match' => ["{block name='frontend_index_header'}{block name='n5_new'}{\$smarty.block.parent}{/block}"];
    }

    public function testDeprecatedServicesGetTheNameAndVersionOfThePlugin(): void
    {
        $xml = "<container>\n<service id=\"a\"><deprecated>Since v6.0.3</deprecated></service>\n<!-- <deprecated>x</deprecated> -->\n<service id=\"b\"><deprecated package=\"own\"/></service>\n</container>\n";

        static::assertSame(
            "<container>\n<service id=\"a\"><deprecated package=\"Fixture\" version=\"6.0.3\">Since v6.0.3</deprecated></service>\n<!-- <deprecated>x</deprecated> -->\n<service id=\"b\"><deprecated package=\"own\" version=\"2.1.0\"/></service>\n</container>\n",
            PluginFixer::createDefault()->fixCode($xml, ['deprecated-service' => [2 => true, 4 => true]], new FixContext([], 'Fixture', '2.1.0'))
        );
    }

    /**
     * Annotations are changed in the text, code in the syntax tree: both changes must survive.
     */
    public function testTextAndCodeOfAFileAreFixedTogether(): void
    {
        static::assertSame(
            "<?php\nclass A {\n    /** @Column(type=\"decimal\", precision=10, scale=0) */\n    private \$a;\n    function f(?A \$x = null) {}\n}\n",
            PluginFixer::createDefault()->fixCode(
                "<?php\nclass A {\n    /** @Column(type=\"decimal\") */\n    private \$a;\n    function f(A \$x = null) {}\n}\n",
                ['decimal-column' => [3 => 'precision,scale'], 'implicit-nullable' => [5 => true]],
                new FixContext()
            )
        );
    }

    /**
     * What the hint of dbal-querybuilder-value says about DBAL 4: values() takes numbers.
     */
    public function testQueryBuilderTakesNumbersInValuesOnly(): void
    {
        $qb = new QueryBuilder(static::createStub(Connection::class));

        static::assertSame('INSERT INTO s_fixture (active) VALUES(0)', $qb->insert('s_fixture')->values(['active' => 0])->getSQL());
        $this->expectException(TypeError::class);
        \call_user_func(static fn (mixed $value): QueryBuilder => $qb->update('s_fixture')->set('active', $value), 0);
    }

    public function testArchiveWithoutLicenceFile(): void
    {
        $text = 'Hinweis: Im Plugin-Ordner liegt keine Lizenzdatei';
        $report = $this->scan([], license: null);
        static::assertFalse($report->plugin->toArray()['licenseFile']);
        static::assertTrue($report->plugin->requiresConsent());
        static::assertStringContainsString($text, (new TextRenderer())->render($report));
        static::assertStringContainsString('lege die Lizenzdatei von dort', (string) $report->plugin->licenseFileHint());

        $report = $this->scan([], license: 'MIT');
        static::assertFalse($report->plugin->requiresConsent());
        static::assertStringContainsString('steht nur in den Metadaten', (string) $report->plugin->licenseFileHint());

        // A file the tool does not read counts as well
        $report = $this->scan(['license.rst' => 'text'], license: 'MIT');
        static::assertTrue($report->plugin->toArray()['licenseFile']);
        static::assertStringNotContainsString($text, (new TextRenderer())->render($report));
        static::assertTrue($this->scan(['MIT-LICENSE' => 'text'])->plugin->hasLicenseFile);
        static::assertTrue($this->scan(['LICENSES/MIT.txt' => 'text'])->plugin->hasLicenseFile);
        static::assertFalse($this->scan(['license.php' => '<?php'])->plugin->hasLicenseFile);
    }

    /**
     * @param array<string, string> $files
     */
    private function scan(array $files, ?string $version = null, ?string $license = 'MIT'): ScanReport
    {
        $directory = FixturePlugin::createTemporaryDirectory();
        $this->directories[] = $directory;
        $files['plugin.xml'] = '<plugin><version>1.0.0</version>' . ($license === null ? '' : '<license>' . $license . '</license>') . '</plugin>';
        foreach ($files as $file => $content) {
            if (!is_dir(\dirname($directory . '/' . $file))) {
                mkdir(\dirname($directory . '/' . $file), 0700, true);
            }
            file_put_contents($directory . '/' . $file, $content);
        }
        $project = __DIR__ . '/../../../';
        $scanner = new PluginScanner(
            RuleSet::createDefault(),
            require $project . 'engine/Nuevo5/PluginMigration/Resources/types.php',
            classExists: static fn (string $class): bool => class_exists($class) || interface_exists($class),
            shopwareVersion: $version,
            templateDirectories: [$project . 'themes/Frontend/Bare']
        );

        return $scanner->scan($directory);
    }

    /**
     * @return list<string>
     */
    private static function keys(ScanReport $report): array
    {
        return array_map(static fn (Finding $finding): string => $finding->file . ':' . $finding->line . ':' . $finding->rule->id . ':' . $finding->subject, $report->findings);
    }

    private function render(string $template): string
    {
        $directory = FixturePlugin::createTemporaryDirectory();
        $this->directories[] = $directory;
        file_put_contents($directory . '/base.tpl', "{block name='frontend_index_header'}shop{/block}");
        file_put_contents($directory . '/child.tpl', $template);
        $smarty = new Smarty();
        $smarty->setTemplateDir($directory);
        $smarty->setCompileDir($directory . '/compiled');

        $level = ob_get_level();
        try {
            return $smarty->fetch('child.tpl');
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
        }
    }
}
