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
use Nuevo5\PluginMigration\Fix\FixContext;
use Nuevo5\PluginMigration\Fix\FixerRegistry;
use Nuevo5\PluginMigration\Fix\PluginFixer;
use Nuevo5\PluginMigration\Fix\UnifiedDiff;
use Nuevo5\PluginMigration\Migration\PluginWriter;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

/**
 * The automatic rewrites of the plugin migration (engine/Nuevo5/PluginMigration/Fix).
 */
class PluginFixerTest extends TestCase
{
    /**
     * Every fixer named by a rule exists, and every fixer has a case in fixerProvider().
     */
    public function testEveryRuleFixerExistsAndIsTested(): void
    {
        $registry = FixerRegistry::createDefault();
        $tested = array_unique(array_map(static fn (array $case): string => $case[0], iterator_to_array(self::fixerProvider())));
        $used = [];
        foreach (RuleSet::createDefault()->all() as $rule) {
            if ($rule->fix === null) {
                continue;
            }
            $key = (string) $rule->fix['fixer'];
            static::assertTrue($registry->has($key), $rule->id . ': unknown fixer ' . $key);
            static::assertContains($key, $tested, 'No test case for fixer ' . $key);
            $used[] = $key;
        }
        static::assertNotSame([], $used);
    }

    #[DataProvider('fixerProvider')]
    public function testFixer(string $fixer, string $before, string $after, ?string $argument = null): void
    {
        $code = "<?php\n" . $before . "\n";
        $lines = array_fill_keys(range(1, substr_count($code, "\n") + 1), $argument ?? true);

        $result = PluginFixer::createDefault()->fixCode($code, [$fixer => $lines], new FixContext());

        static::assertSame("<?php\n" . $after . "\n", $result ?? $code);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string, 3?: string}> fixer, before, after, argument of the finding
     */
    public static function fixerProvider(): iterable
    {
        yield 'parameter colon in setParameter' => ['parameter-colon', '$qb->setParameter(\':id\', 1);', '$qb->setParameter(\'id\', 1);'];
        yield 'parameter colon in array keys' => ['parameter-colon', '$c->fetchAssoc(\'SELECT :a\', [\':a\' => 1, \'b\' => 2]);', '$c->fetchAssoc(\'SELECT :a\', [\'a\' => 1, \'b\' => 2]);'];
        yield 'parameter colon in setParameters' => ['parameter-colon', '$qb->setParameters([":a" => 1]);', '$qb->setParameters(["a" => 1]);'];
        yield 'parameter without colon unchanged' => ['parameter-colon', '$qb->setParameter($name, 1);', '$qb->setParameter($name, 1);'];
        yield 'implicit nullable class' => ['implicit-nullable', 'function f(Foo $x = null) {}', 'function f(?Foo $x = null) {}'];
        yield 'implicit nullable scalar' => ['implicit-nullable', 'function f(int $x = null) {}', 'function f(?int $x = null) {}'];
        yield 'implicit nullable union' => ['implicit-nullable', 'function f(int|string $x = null) {}', 'function f(int|string|null $x = null) {}'];
        yield 'explicit nullable unchanged' => ['implicit-nullable', 'function f(?Foo $x = null, mixed $y = null) {}', 'function f(?Foo $x = null, mixed $y = null) {}'];
        yield 'zend order expression' => ['zend-db-expr', '$select->order(\'RAND()\');', '$select->order(new \Zend_Db_Expr(\'RAND()\'));'];
        yield 'zend group expression' => ['zend-db-expr', '$select->group(\'COALESCE(a, 0) DESC\');', '$select->group(new \Zend_Db_Expr(\'COALESCE(a, 0) DESC\'));'];
        yield 'zend table fetchAll' => ['zend-db-expr', '$table->fetchAll(null, \'RAND()\');', '$table->fetchAll(null, new \Zend_Db_Expr(\'RAND()\'));'];
        yield 'zend column unchanged' => ['zend-db-expr', '$select->order(\'name ASC\');', '$select->order(\'name ASC\');'];
        yield 'get_class in class' => ['get-class', 'class A { function f() { return get_class(); } }', 'class A { function f() { return self::class; } }'];
        yield 'get_class with argument unchanged' => ['get-class', 'class A { function f() { return get_class($this); } }', 'class A { function f() { return get_class($this); } }'];
        yield 'master request method' => ['main-request', 'if ($event->isMasterRequest()) {}', 'if ($event->isMainRequest()) {}'];
        yield 'master request constant' => ['main-request', "use Symfony\\Component\\HttpKernel\\HttpKernelInterface;\n\$t = HttpKernelInterface::MASTER_REQUEST;", "use Symfony\\Component\\HttpKernel\\HttpKernelInterface;\n\$t = \\Symfony\\Component\\HttpKernel\\HttpKernelInterface::MAIN_REQUEST;"];
        yield 'other constant unchanged' => ['main-request', '$t = Other::MASTER_REQUEST;', '$t = Other::MASTER_REQUEST;'];
        yield 'request content type' => ['request-content-type', '$f = $request->getContentType();', '$f = $request->getContentTypeFormat();'];
        yield 'flysystem visibility' => ['flysystem-visibility', '$v = \League\Flysystem\AdapterInterface::VISIBILITY_PRIVATE;', '$v = \League\Flysystem\Visibility::PRIVATE;'];
        yield 'array parameter type' => ['array-parameter-type', "use Doctrine\\DBAL\\Connection;\n\$t = [Connection::PARAM_STR_ARRAY];", "use Doctrine\\DBAL\\Connection;\n\$t = [\\Doctrine\\DBAL\\ArrayParameterType::STRING];"];
        yield 'directory separator' => ['directory-separator', '$p = __DIR__ . DS . \'a\';', '$p = __DIR__ . DIRECTORY_SEPARATOR . \'a\';'];
        yield 'dbal fetchAll' => ['dbal-fetch-methods', '$rows = $c->fetchAll(\'SELECT 1\', [\'a\' => 1], [\\PDO::PARAM_INT]);', '$rows = $c->fetchAllAssociative(\'SELECT 1\', [\'a\' => 1], [\\PDO::PARAM_INT]);'];
        yield 'dbal fetchAssoc' => ['dbal-fetch-methods', '$row = $c->fetchAssoc(\'SELECT 1\');', '$row = $c->fetchAssociative(\'SELECT 1\');'];
        yield 'dbal fetchArray' => ['dbal-fetch-methods', '$row = $c->fetchArray(\'SELECT 1\', [1]);', '$row = $c->fetchNumeric(\'SELECT 1\', [1]);'];
        yield 'dbal fetchColumn' => ['dbal-fetch-methods', '$id = $c->fetchColumn(\'SELECT 1\', []);', '$id = $c->fetchOne(\'SELECT 1\', []);'];
        yield 'dbal fetch method of other case' => ['dbal-fetch-methods', '$id = $c->fetchcolumn(\'SELECT 1\');', '$id = $c->fetchOne(\'SELECT 1\');'];
        yield 'dbal fetchColumn with column index unchanged' => ['dbal-fetch-methods', '$id = $c->fetchColumn(\'SELECT 1, 2\', [], 1);', '$id = $c->fetchColumn(\'SELECT 1, 2\', [], 1);'];
        yield 'dbal fetchAll with four arguments unchanged' => ['dbal-fetch-methods', '$rows = $c->fetchAll(\'SELECT 1\', [], [], 1);', '$rows = $c->fetchAll(\'SELECT 1\', [], [], 1);'];
        yield 'dbal fetchAll with named argument unchanged' => ['dbal-fetch-methods', '$rows = $c->fetchAll(sql: \'SELECT 1\');', '$rows = $c->fetchAll(sql: \'SELECT 1\');'];
        yield 'dbal fetchAll on statement unchanged' => ['dbal-fetch-methods', '$rows = $c->executeQuery(\'SELECT 1\')->fetchAll(\\PDO::FETCH_COLUMN);', '$rows = $c->executeQuery(\'SELECT 1\')->fetchAll(\\PDO::FETCH_COLUMN);'];
        yield 'dbal fetchColumn on result unchanged' => ['dbal-fetch-methods', '$id = $qb->execute()->fetchColumn();', '$id = $qb->execute()->fetchColumn();'];
        yield 'dbal chained connection call' => ['dbal-fetch-methods', '$rows = $this->getConnection()->fetchAll(\'SELECT 1\');', '$rows = $this->getConnection()->fetchAllAssociative(\'SELECT 1\');'];
        yield 'result fetchAll unique' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_UNIQUE);', '$r->fetchAllAssociativeIndexed();'];
        yield 'result fetchAll group and unique' => ['dbal-result-fetch', '$r->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_UNIQUE);', '$r->fetchAllAssociativeIndexed();'];
        yield 'result fetchAll group' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_GROUP);', '\\Nuevo5\\Components\\Dbal\\GroupedResult::fetchAllAssociativeGrouped($r);'];
        yield 'result fetchAll group and column' => ['dbal-result-fetch', '$x = $qb->execute()->fetchAll(PDO::FETCH_COLUMN | PDO::FETCH_GROUP);', '$x = \\Nuevo5\\Components\\Dbal\\GroupedResult::fetchAllColumnGrouped($qb->executeQuery());'];
        yield 'result fetchAll objects unchanged' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_OBJ);', '$r->fetchAll(\\PDO::FETCH_OBJ);'];
        yield 'type constant' => ['dbal-type-constant', "use Doctrine\\DBAL\\Types\\Type;\n\$t = [Type::DATETIME, Type::TARRAY];", "use Doctrine\\DBAL\\Types\\Type;\n\$t = [\\Doctrine\\DBAL\\Types\\Types::DATETIME_MUTABLE, Type::TARRAY];"];
        yield 'new exception' => ['dbal-exception-new', "use Doctrine\\DBAL\\DBALException;\nthrow new DBALException('a', 1);", "use Doctrine\\DBAL\\DBALException;\nthrow new \\Doctrine\\DBAL\\Exception\\InvalidArgumentException('a', 1);"];
        yield 'new exception of the plugin' => ['dbal-exception-new', 'throw new DBALException(\'a\');', 'throw new DBALException(\'a\');'];
        yield 'event class' => ['symfony-class', "use Symfony\\Component\\HttpKernel\\Event\\GetResponseEvent;\nuse Symfony\\Component\\EventDispatcher\\Event;\nfunction f(GetResponseEvent \$e) {}", "use Symfony\\Component\\HttpKernel\\Event\\RequestEvent as GetResponseEvent;\nuse Symfony\\Contracts\\EventDispatcher\\Event;\nfunction f(GetResponseEvent \$e) {}"];
        yield 'event class by full name' => ['symfony-class', 'function f(\\Symfony\\Component\\HttpKernel\\Event\\FilterResponseEvent $e) {}', 'function f(\\Symfony\\Component\\HttpKernel\\Event\\ResponseEvent $e) {}'];
        yield 'exception event' => ['exception-event', '$e = [$event->getException(), $x->getException()];', '$e = [$event->getThrowable(), $x->getException()];', '$event'];
        yield 'extended type' => ['extended-type', "class A {\n    /**\n     * @return string\n     */\n    public function getExtendedType()\n    {\n        return FormType::class;\n    }\n}", "class A {\n    /**\n     * @return iterable<string>\n     */\n    public static function getExtendedTypes(): iterable\n    {\n        return [FormType::class];\n    }\n}"];
        yield 'call without effect' => ['discarded-call', "\$a = curl_exec(\$ch);\n@curl_close(\$ch);\n// free it\nimagedestroy(\$this->image);\nreturn \$a;", "\$a = curl_exec(\$ch);\n// free it\n\nreturn \$a;"];
        yield 'call with an effect unchanged' => ['discarded-call', "curl_close(\$this->open());\nfclose(\$f);\n\$x = curl_close(\$ch);", "curl_close(\$this->open());\nfclose(\$f);\n\$x = curl_close(\$ch);"];
        yield 'encoding functions' => ['encoding-function', '$a = utf8_encode($b) . \\utf8_decode($c);', '$a = mb_convert_encoding($b, \'UTF-8\', \'ISO-8859-1\') . \\mb_convert_encoding($c, \'ISO-8859-1\', \'UTF-8\');'];
        yield 'null argument' => ['null-argument', '$q = http_build_query($a, null, \'&\'); $t = trim(null); $r = round(1.5, null);', '$q = http_build_query($a, \'\', \'&\'); $t = trim(\'\'); $r = round(1.5, 0);'];
        yield 'null argument that is allowed' => ['null-argument', '$d = json_decode($a, null); f(null); $x = in_array(null, $a);', '$d = json_decode($a, null); f(null); $x = in_array(null, $a);'];
        yield 'null argument of a function of the plugin' => ['null-argument', 'namespace X; $a = Tools\trim(null) . trim(null);', 'namespace X; $a = Tools\trim(null) . trim(\'\');'];
        yield 'default value before a required parameter' => ['required-parameter', 'function f(Foo $a = null, $b = 1, int|string $c = null, $d, $e = 2) {}', 'function f(?Foo $a, $b, int|string|null $c, $d, $e = 2) {}'];
        yield 'default values in order' => ['required-parameter', 'function f($a, $b = 1, ...$c) {}', 'function f($a, $b = 1, ...$c) {}'];
        yield 'exception as context' => ['log-context', '$logger->error(\'a\', $e); $logger->error(\'a\', [$e]); $other->error(\'a\', $e);', '$logger->error(\'a\', [\'exception\' => $e]); $logger->error(\'a\', [$e]); $other->error(\'a\', $e);', '$logger'];
        yield 'processor call' => ['processor-call', '$r = $p->__invoke($r);', '$r = $p->__invoke(\\Nuevo5\\Components\\Log\\LogRecordFactory::fromArray($r))->toArray();', '$p'];
        yield 'processor as function' => ['processor-call', '$r = $f($p([\'a\' => 1]));', '$r = $f($p(\\Nuevo5\\Components\\Log\\LogRecordFactory::fromArray([\'a\' => 1]))->toArray());', '$p'];
        yield 'dynamic properties' => ['dynamic-properties', "/** A */\nclass A\n{\n}", "/** A */\n#[\\AllowDynamicProperties]\nclass A\n{\n}"];
        yield 'query builder numbers' => ['querybuilder-value', '$qb->set(\'a\', 0)->set(\'b\', 1.5)->setValue(\'c\', true);', '$qb->set(\'a\', \'0\')->set(\'b\', \'1.5\')->setValue(\'c\', \'1\');'];
        yield 'query builder expression' => ['querybuilder-value', '$qb->set(\'a\', $a + 1)->set(\'b\', $b)->set(\'c\', \':c\');', '$qb->set(\'a\', \strval($a + 1))->set(\'b\', (string) $b)->set(\'c\', \':c\');'];
        yield 'decimal annotation' => ['decimal-column', '/** @ORM\\Column(type="decimal", nullable=false) */', '/** @ORM\\Column(type="decimal", precision=10, scale=0, nullable=false) */', 'precision,scale'];
        yield 'decimal attribute' => ['decimal-column', '#[ORM\\Column(type: Types::DECIMAL, precision: 8)]', '#[ORM\\Column(type: Types::DECIMAL, scale: 0, precision: 8)]', 'scale'];
        yield 'deprecated service' => ['deprecated-service', '<deprecated>Since 6.0</deprecated>', '<deprecated package="" version="6.0">Since 6.0</deprecated>'];
        yield 'deprecated service complete' => ['deprecated-service', '<deprecated package="a" version="1">x</deprecated>', '<deprecated package="a" version="1">x</deprecated>'];
        yield 'inner block' => ['inner-block', "{block name='a'}\n{block name='b'}{\$smarty.block.parent}{/block}\n{/block}", "{block name='a'}\n{\$smarty.block.parent}\n{/block}", 'b'];
        yield 'inner block with append unchanged' => ['inner-block', "{block name='a'}{block name='b' append}{\$smarty.block.parent}{/block}{/block}", "{block name='a'}{block name='b' append}{\$smarty.block.parent}{/block}{/block}", 'b'];
        yield 'metadata cache' => ['doctrine-cache', "\$c = \$config->getMetadataCacheImpl();\n\$c->deleteAll();\n\$config->getQueryCacheImpl()->flushAll();", "\$c = \$config->getDoctrineCache();\n\$c?->deleteAll();\n\$config->getDoctrineCache()?->flushAll();"];
        yield 'metadata cache in another function' => ['doctrine-cache', "function a() { \$c = \$config->getResultCacheImpl(); }\nfunction b() { \$c->deleteAll(); }", "function a() { \$c = \$config->getDoctrineCache(); }\nfunction b() { \$c->deleteAll(); }"];
        yield 'entity of event arguments' => ['event-args-entity', '$args->getEntity()->setOwner($model->getEntity());', '$args->getObject()->setOwner($model->getEntity());', '$args'];
        yield 'entity manager of event arguments' => ['event-args-entity', '$this->args->getEntityManager()->flush();', '$this->args->getObjectManager()->flush();', '$this->args'];
        yield 'attribute type in update' => ['attribute-type', '$crud->update(\'s_articles_attributes\', \'n5\', \'int\', []);', '$crud->update(\'s_articles_attributes\', \'n5\', \'string\', []);'];
        yield 'attribute type in list' => ['attribute-type', '$x = [[\'s_articles_attributes\', \'n5\', \'int\', []], [\'a\', \'b\', \'int\']];', '$x = [[\'s_articles_attributes\', \'n5\', \'string\', []], [\'a\', \'b\', \'int\']];'];
        yield 'driver connection import' => ['driver-connection', "use Doctrine\\DBAL\\Driver\\Connection;\nfunction f(Connection \$c) {}", "use Doctrine\\DBAL\\Connection;\nfunction f(Connection \$c) {}"];
        yield 'driver connection next to the connection' => ['driver-connection', "use Doctrine\\DBAL\\Connection;\nuse Doctrine\\DBAL\\{Driver\\Connection as Driver};", "use Doctrine\\DBAL\\Connection;\nuse Doctrine\\DBAL\\Connection as Driver;"];
        yield 'driver connection in a group' => ['driver-connection', "use A\\B;\nuse Doctrine\\DBAL\\Driver\\{Connection, Statement};\n\$a  =  1;", "use A\\B;\nuse Doctrine\\DBAL\\Driver\\{Statement};\nuse Doctrine\\DBAL\\Connection;\n\$a  =  1;"];
        yield 'driver connection by full name' => ['driver-connection', 'function f(\\Doctrine\\DBAL\\Driver\\Connection $c) {}', 'function f(\\Doctrine\\DBAL\\Connection $c) {}'];
        yield 'driver connection implemented' => ['driver-connection', "use Doctrine\\DBAL\\Driver\\Connection;\nabstract class A implements Connection {}", "use Doctrine\\DBAL\\Driver\\Connection;\nabstract class A implements Connection {}"];
        yield 'result fetchAll without mode' => ['dbal-result-fetch', '$r->fetchAll();', '$r->fetchAllAssociative();'];
        yield 'result fetchAll assoc' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_ASSOC);', '$r->fetchAllAssociative();'];
        yield 'result fetchAll num' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_NUM);', '$r->fetchAllNumeric();'];
        yield 'result fetchAll column' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_COLUMN);', '$r->fetchFirstColumn();'];
        yield 'result fetchAll key pair' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_KEY_PAIR);', '$r->fetchAllKeyValue();'];
        yield 'result fetchAll unique assoc' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_UNIQUE | \\PDO::FETCH_ASSOC);', '$r->fetchAllAssociativeIndexed();'];
        yield 'result fetchAll assoc unique reversed' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_ASSOC | \\PDO::FETCH_UNIQUE);', '$r->fetchAllAssociativeIndexed();'];
        yield 'result fetchAll with imported PDO' => ['dbal-result-fetch', "use PDO;\n\$r->fetchAll(PDO::FETCH_COLUMN);", "use PDO;\n\$r->fetchFirstColumn();"];
        yield 'result fetch without mode' => ['dbal-result-fetch', '$row = $r->fetch();', '$row = $r->fetchAssociative();'];
        yield 'result fetch assoc' => ['dbal-result-fetch', '$row = $r->fetch(\\PDO::FETCH_ASSOC);', '$row = $r->fetchAssociative();'];
        yield 'result fetch num' => ['dbal-result-fetch', '$row = $r->fetch(\\PDO::FETCH_NUM);', '$row = $r->fetchNumeric();'];
        yield 'result fetch column' => ['dbal-result-fetch', '$id = $r->fetch(\\PDO::FETCH_COLUMN);', '$id = $r->fetchOne();'];
        yield 'result fetchColumn' => ['dbal-result-fetch', '$id = $r->fetchColumn();', '$id = $r->fetchOne();'];
        yield 'result fetchColumn zero' => ['dbal-result-fetch', '$id = $r->fetchColumn(0);', '$id = $r->fetchOne();'];
        yield 'result of execute becomes executeQuery' => ['dbal-result-fetch', 'return $query->execute()->fetchAll(\\PDO::FETCH_COLUMN);', 'return $query->executeQuery()->fetchFirstColumn();'];
        yield 'result of execute with parameters' => ['dbal-result-fetch', '$rows = $statement->execute([1])->fetchAll();', '$rows = $statement->executeQuery([1])->fetchAllAssociative();'];
        yield 'result of executeQuery keeps its name' => ['dbal-result-fetch', '$ids = $c->executeQuery(\'SELECT 1\')->fetchAll(\\PDO::FETCH_COLUMN);', '$ids = $c->executeQuery(\'SELECT 1\')->fetchFirstColumn();'];
        yield 'result fetch object unchanged' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_OBJ);', '$r->fetchAll(\\PDO::FETCH_OBJ);'];
        yield 'result fetch both unchanged' => ['dbal-result-fetch', '$r->fetch(\\PDO::FETCH_BOTH);', '$r->fetch(\\PDO::FETCH_BOTH);'];
        yield 'result fetch key pair unchanged' => ['dbal-result-fetch', '$r->fetch(\\PDO::FETCH_KEY_PAIR);', '$r->fetch(\\PDO::FETCH_KEY_PAIR);'];
        yield 'result fetchAll with variable mode unchanged' => ['dbal-result-fetch', '$r->fetchAll($mode);', '$r->fetchAll($mode);'];
        yield 'result fetchColumn with index unchanged' => ['dbal-result-fetch', '$r->fetchColumn(1);', '$r->fetchColumn(1);'];
        yield 'result fetchAll with two arguments unchanged' => ['dbal-result-fetch', '$r->fetchAll(\\PDO::FETCH_CLASS, Foo::class);', '$r->fetchAll(\\PDO::FETCH_CLASS, Foo::class);'];
        yield 'result fetchAll with unimported PDO in a namespace unchanged' => ['dbal-result-fetch', "namespace A;\n\$r->fetchAll(PDO::FETCH_COLUMN);", "namespace A;\n\$r->fetchAll(PDO::FETCH_COLUMN);"];
        yield 'result fetchAll of a static call unchanged' => ['dbal-result-fetch', 'Foo::query()->fetchAll();', 'Foo::query()->fetchAll();'];
        yield 'result fetchAll of another call unchanged' => ['dbal-result-fetch', '$this->load()->fetchAll(\\PDO::FETCH_COLUMN);', '$this->load()->fetchAll(\\PDO::FETCH_COLUMN);'];
        yield 'connection fixer leaves a PDO mode alone' => ['dbal-fetch-methods', '$r->fetchAll(\\PDO::FETCH_COLUMN);', '$r->fetchAll(\\PDO::FETCH_COLUMN);'];
        yield 'result fixer leaves connection arguments alone' => ['dbal-result-fetch', '$rows = $c->fetchAll(\'SELECT 1\', []);', '$rows = $c->fetchAll(\'SELECT 1\', []);'];
        yield 'return type class' => ['return-type', 'class A { function f() { return $this->a; } }', 'class A { function f(): ?\Foo\Bar { return $this->a; } }', '?Foo\Bar'];
        yield 'return type union' => ['return-type', 'class A { function f() { return true; } }', 'class A { function f(): bool|string { return true; } }', 'bool|string'];
        yield 'return type void' => ['return-type', 'class A { function f() { $this->a(); } }', 'class A { function f(): void { $this->a(); } }', 'void'];
        yield 'return type void drops null' => ['return-type', "class A {\n    function f()\n    {\n        if (\$a) {\n            return null;\n        }\n        \$this->a();\n    }\n}", "class A {\n    function f(): void\n    {\n        if (\$a) {\n            return;\n        }\n        \$this->a();\n    }\n}", 'void'];
        yield 'return type void keeps the call' => ['return-type', "class A {\n    function f()\n    {\n        return \$this->b->f();\n    }\n}", "class A {\n    function f(): void\n    {\n        \$this->b->f();\n        return;\n    }\n}", 'void'];
        yield 'command without value' => ['return-type', "class A {\n    function execute()\n    {\n        if (\$a) {\n            return;\n        }\n        \$b = function () {\n            return null;\n        };\n    }\n}", "class A {\n    function execute(): int\n    {\n        if (\$a) {\n            return 0;\n        }\n        \$b = function () {\n            return null;\n        };\n        return 0;\n    }\n}", 'int'];
        yield 'command with value' => ['return-type', 'class A { function execute() { return 2; } }', 'class A { function execute(): int { return 2; } }', 'int'];
        yield 'different return types on a line unchanged' => ['return-type', 'class A { function f() { return 1; } function g() {} }', 'class A { function f() { return 1; } function g() {} }', "int\nvoid"];
        yield 'return type without argument unchanged' => ['return-type', 'class A { function f() { return 1; } }', 'class A { function f() { return 1; } }'];
        yield 'existing return type unchanged' => ['return-type', 'class A { function f(): int { return 1; } }', 'class A { function f(): int { return 1; } }', 'string'];
        yield 'container value' => ['container-get-value', '$a = $this->container->get(\'x.config\');', '$a = $this->container->getValue(\'x.config\');', 'x.config'];
        yield 'container value in a controller' => ['container-get-value', '$a = $this->get(\'x.config\')[\'b\'];', '$a = $this->container->getValue(\'x.config\')[\'b\'];', 'x.config'];
        yield 'two container values on a line' => ['container-get-value', '$a = [$c->get(\'x.a\'), $c->get(\'x.b\'), $c->get(\'y\')];', '$a = [$c->getValue(\'x.a\'), $c->getValue(\'x.b\'), $c->get(\'y\')];', "x.a\nx.b"];
        yield 'other service on the line unchanged' => ['container-get-value', '$a = $c->get(\'y\');', '$a = $c->get(\'y\');', 'x.config'];
        yield 'process string' => ['process-string', "use Symfony\\Component\\Process\\Process;\n\$p = new Process(\$command, \$dir);", "use Symfony\\Component\\Process\\Process;\n\$p = Process::fromShellCommandline(\$command, \$dir);"];
        yield 'process array unchanged' => ['process-string', '$p = new \Symfony\Component\Process\Process([\'ls\']);', '$p = new \Symfony\Component\Process\Process([\'ls\']);'];
        yield 'other process class unchanged' => ['process-string', '$p = new Process(\'ls\');', '$p = new Process(\'ls\');'];
        yield 'implode order' => ['implode-order', '$a = implode($ids, \', \');', '$a = implode(\', \', $ids);'];
        yield 'implode in the right order unchanged' => ['implode-order', '$a = implode(\', \', $ids);', '$a = implode(\', \', $ids);'];
        yield 'dbal exception import' => ['dbal-exception', "use Doctrine\\DBAL\\DBALException;\ntry {} catch (DBALException \$e) {}", "use Doctrine\\DBAL\\Exception as DBALException;\ntry {} catch (DBALException \$e) {}"];
        yield 'dbal exception import with alias' => ['dbal-exception', 'use Doctrine\DBAL\DBALException as E;', 'use Doctrine\DBAL\Exception as E;'];
        yield 'dbal exception in catch' => ['dbal-exception', 'try {} catch (\Doctrine\DBAL\DBALException $e) {}', 'try {} catch (\Doctrine\DBAL\Exception $e) {}'];
        yield 'dbal exception in a group' => ['dbal-exception', 'use Doctrine\DBAL\{Connection, DBALException};', 'use Doctrine\DBAL\{Connection, Exception as DBALException};'];
        yield 'public service' => ['public-service', '<service class="A" id="a.b"/><service id="a"/>', '<service class="A" id="a.b"/><service id="a" public="true"/>', 'a'];
        yield 'private service' => ['public-service', "<service public='false' id='a'>", "<service public='true' id='a'>", 'a'];
        yield 'service in a comment unchanged' => ['public-service', "<!-- <service id=\"a\"/>\n--><service id=\"a\"/>", "<!-- <service id=\"a\"/>\n--><service id=\"a\" public=\"true\"/>", 'a'];
        yield 'two services on a line' => ['public-service', '<service id="a"/><service id="b"/>', '<service id="a" public="true"/><service id="b" public="true"/>', "a\nb"];
        yield 'public service without argument unchanged' => ['public-service', '<service id="a"/>', '<service id="a"/>'];
        yield 'namespaced DS unchanged' => ['directory-separator', '$p = Foo\DS;', '$p = Foo\DS;'];
    }

    public function testOnlyLinesWithFindingsAreChanged(): void
    {
        $code = "<?php\n\$qb->setParameter(':a', 1);\n\$qb->setParameter(':b', 2);\n";

        $result = PluginFixer::createDefault()->fixCode($code, ['parameter-colon' => [3 => true]], new FixContext());

        static::assertSame("<?php\n\$qb->setParameter(':a', 1);\n\$qb->setParameter('b', 2);\n", $result);
    }

    public function testRenameIsSkippedIfThePluginDeclaresTheMethod(): void
    {
        $code = "<?php\n\$this->isMasterRequest();\n";

        static::assertNull(PluginFixer::createDefault()->fixCode($code, ['main-request' => [2 => true]], new FixContext(['ismasterrequest' => true])));
    }

    public function testDbalFetchRenameIsSkippedIfThePluginDeclaresTheMethod(): void
    {
        $code = "<?php\n\$this->fetchAll('SELECT 1');\n";

        static::assertNull(PluginFixer::createDefault()->fixCode($code, ['dbal-fetch-methods' => [2 => true]], new FixContext(['fetchall' => true])));
    }

    public function testDbalFetchMethodsAreSplitIntoFixableAndManualFindings(): void
    {
        $directory = FixturePlugin::materialize('N5FixtureLegacy');
        try {
            $report = PluginScanner::createDefault()->scan($directory);
            $outcomes = [];
            foreach ($report->findings as $finding) {
                if (str_starts_with($finding->rule->id, 'dbal-fetch-methods') || str_starts_with($finding->rule->id, 'dbal-result-fetch')) {
                    $outcomes[$finding->rule->id] = $finding->outcome()->value;
                }
            }
            ksort($outcomes);

            static::assertSame(
                [
                    'dbal-fetch-methods' => 'adaptable',
                    'dbal-fetch-methods-arguments' => 'blocked',
                    'dbal-result-fetch' => 'works',
                    'dbal-result-fetch-manual' => 'blocked',
                    'dbal-result-fetch-removed' => 'adaptable',
                ],
                $outcomes
            );

            $patched = '';
            foreach (PluginFixer::createDefault()->fix($report, $directory) as $patch) {
                if (str_ends_with($patch->file, 'DoctrineUsage.php')) {
                    $patched = $patch->after;
                }
            }
            static::assertStringContainsString("\$this->connection->fetchAllAssociative('SELECT 1');", $patched);
            static::assertStringContainsString("\$db->fetchOne('SELECT 1', []);", $patched);
            static::assertStringContainsString("\$db->fetchColumn('SELECT 1, 2', [], 1);", $patched);
            static::assertStringContainsString("\$db->executeQuery('SELECT 1')->fetchFirstColumn();", $patched);
            static::assertStringContainsString('$qb->executeQuery()->fetchFirstColumn();', $patched);
            static::assertStringContainsString("->executeQuery('SELECT 1, 2')->fetchAllKeyValue();", $patched);
            static::assertStringContainsString('fetchAllAssociativeIndexed();', $patched);
            static::assertStringContainsString('GroupedResult::fetchAllAssociativeGrouped($result);', $patched);
            static::assertStringContainsString('$result->fetchColumn(2);', $patched);
            static::assertStringContainsString('$statement->fetchAll();', $patched);
            static::assertStringContainsString('$unknown->fetchAll(\\PDO::FETCH_COLUMN);', $patched);
            static::assertStringContainsString('$statement->fetchAll();', $patched);
        } finally {
            FixturePlugin::remove($directory);
        }
    }

    public function testFormattingAndCommentsArePreserved(): void
    {
        $code = "<?php\n// comment\nfunction f(Foo   \$x = null,   \$y = 1) /* keep */\n{\n    return \$y;\n}\n";

        $result = PluginFixer::createDefault()->fixCode($code, ['implicit-nullable' => [3 => true]], new FixContext());

        static::assertSame("<?php\n// comment\nfunction f(?Foo   \$x = null,   \$y = 1) /* keep */\n{\n    return \$y;\n}\n", $result);
    }

    public function testInvalidCodeIsNotChanged(): void
    {
        static::assertNull(PluginFixer::createDefault()->fixCode("<?php\nfunction (\n", ['get-class' => [2 => true]], new FixContext()));
    }

    public function testUnifiedDiff(): void
    {
        static::assertSame('', UnifiedDiff::create("a\n", "a\n", 'a/x', 'b/x'));
        static::assertSame(
            "--- a/x\n+++ b/x\n@@ -1,3 +1,3 @@\n a\n-b\n+B\n c\n",
            UnifiedDiff::create("a\nb\nc", "a\nB\nc", 'a/x', 'b/x')
        );
        static::assertSame(
            "--- a/x\n+++ b/x\n@@ -1,2 +1,3 @@\n a\n+n\n b\n",
            UnifiedDiff::create("a\nb", "a\nn\nb", 'a/x', 'b/x')
        );
    }

    /**
     * Fixes the legacy fixture plugin into a copy: the original stays unchanged, the fixed findings are gone from
     * the copy and no new findings appear.
     */
    public function testFixedCopyOfFixturePlugin(): void
    {
        $source = FixturePlugin::materialize('N5FixtureLegacy');
        $output = FixturePlugin::createTemporaryDirectory();
        try {
            $before = self::checksums($source);
            $scanner = PluginScanner::createDefault();
            $report = $scanner->scan($source);
            $patches = PluginFixer::createDefault()->fix($report, $source);
            static::assertNotSame([], $patches);
            static::assertContains('Resources/services.xml', array_map(static fn ($patch): string => $patch->file, $patches));

            $written = (new PluginWriter())->write($source, $output . '/out', $patches);
            static::assertSame($before, self::checksums($source), 'The original must not change.');
            static::assertSame('N5FixtureLegacy', basename($written));

            $after = $scanner->scan($written);
            $keys = static fn (array $findings): array => array_map(static fn ($finding): string => $finding->file . ':' . $finding->rule->id, $findings);
            $beforeKeys = $keys($report->findings);
            $afterKeys = $keys($after->findings);
            static::assertSame([], array_values(array_diff($afterKeys, $beforeKeys)), 'The fixes must not cause new findings.');
            foreach ($after->findings as $finding) {
                static::assertFalse(
                    self::lineWasPatched($patches, $finding->file, $finding->line, $finding->rule->id),
                    'Still reported after the fix: ' . $finding->file . ':' . $finding->line . ' ' . $finding->rule->id
                );
            }
            static::assertLessThan(\count($report->findings), \count($after->findings));
        } finally {
            FixturePlugin::remove($source);
            FixturePlugin::remove($output);
        }
    }

    public function testWriterRefusesExistingOrNestedTarget(): void
    {
        $source = FixturePlugin::materialize('N5FixtureClean');
        try {
            $writer = new PluginWriter();
            try {
                $writer->write($source, $source, []);
                static::fail('Existing target accepted');
            } catch (RuntimeException) {
            }
            $this->expectException(RuntimeException::class);
            $writer->write($source, $source . '/N5FixtureClean/Resources/out', []);
        } finally {
            FixturePlugin::remove($source);
        }
    }

    /**
     * @param list<\Nuevo5\PluginMigration\Fix\FilePatch> $patches
     */
    private static function lineWasPatched(array $patches, string $file, int $line, string $rule): bool
    {
        foreach ($patches as $patch) {
            if ($patch->file === $file && \in_array($rule, $patch->rules, true)) {
                $before = explode("\n", $patch->before);
                $after = explode("\n", $patch->after);

                return ($before[$line - 1] ?? null) !== ($after[$line - 1] ?? null);
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private static function checksums(string $directory): array
    {
        $sums = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $sums[substr($file->getPathname(), \strlen($directory))] = (string) md5_file($file->getPathname());
            }
        }
        ksort($sums);

        return $sums;
    }
}
