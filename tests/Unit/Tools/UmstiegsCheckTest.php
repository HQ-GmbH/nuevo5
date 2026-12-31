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

namespace Shopware\Tests\Unit\Tools;

use Generator;
use Nuevo5\PluginMigration\Rule\CheckRules;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\UmstiegsCheck\CheckData;
use Nuevo5\UmstiegsCheck\Checker;
use Nuevo5\UmstiegsCheck\Constraint;
use Nuevo5\UmstiegsCheck\CoreFiles;
use Nuevo5\UmstiegsCheck\EncoderDetector;
use Nuevo5\UmstiegsCheck\GrantParser;
use Nuevo5\UmstiegsCheck\PluginMetaParser;
use Nuevo5\UmstiegsCheck\Redactor;
use Nuevo5\UmstiegsCheck\Report;
use Nuevo5\UmstiegsCheck\RuleScanner;
use Nuevo5\UmstiegsCheck\TemplateLabelScanner;
use Nuevo5\UmstiegsCheck\Util;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

use function Nuevo5\UmstiegsCheck\parseArguments;

use const Nuevo5\UmstiegsCheck\BASE_LAST_MIGRATION;
use const Nuevo5\UmstiegsCheck\BASE_VERSION;
use const Nuevo5\UmstiegsCheck\FIRST_NUEVO5_MIGRATION;
use const Nuevo5\UmstiegsCheck\MIN_MARIADB;
use const Nuevo5\UmstiegsCheck\MIN_MYSQL;
use const Nuevo5\UmstiegsCheck\RECOMMENDED_MARIADB;
use const Nuevo5\UmstiegsCheck\RECOMMENDED_MYSQL;
use const Nuevo5\UmstiegsCheck\STATUS_ERROR;
use const Nuevo5\UmstiegsCheck\STATUS_OK;
use const Nuevo5\UmstiegsCheck\STATUS_WARNING;
use const Nuevo5\UmstiegsCheck\TARGET_PHP_VERSIONS;
use const Nuevo5\UmstiegsCheck\TESTED_MARIADB;
use const Nuevo5\UmstiegsCheck\TESTED_MYSQL;

// Loaded here because data providers run before setUpBeforeClass(); the script only runs main() when executed directly.
require_once __DIR__ . '/../../../tools/umstiegs-check/nuevo5-umstiegs-check.php';

/**
 * Logic of the stand-alone migration check tools/umstiegs-check/nuevo5-umstiegs-check.php that works
 * without a shop database, plus guards that keep the script in sync with the requirements of nuevo5,
 * read-only and compatible with PHP 7.4.
 */
class UmstiegsCheckTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../../tools/umstiegs-check/nuevo5-umstiegs-check.php';

    /**
     * @param list<string>|null $expected
     */
    #[DataProvider('constraintProvider')]
    public function testAllowedTargetVersions(string $constraint, ?array $expected): void
    {
        static::assertSame($expected, Constraint::allowedTargetVersions($constraint));
    }

    /**
     * @return Generator<string, array{string, list<string>|null}>
     */
    public static function constraintProvider(): Generator
    {
        yield 'caret 7.4' => ['^7.4', []];
        yield 'caret 7.4 or 8.0' => ['^7.4 || ^8.0', ['8.3', '8.4', '8.5']];
        yield 'single pipe' => ['^7.2|^8.0', ['8.3', '8.4', '8.5']];
        yield 'range with upper bound' => ['>=7.4 <8.3', []];
        yield 'range with comma' => ['>=7.4,<8.4', ['8.3']];
        yield 'operator with space' => ['>= 7.2', ['8.3', '8.4', '8.5']];
        yield 'tilde patch' => ['~8.3.0', ['8.3']];
        yield 'tilde minor' => ['~8.3', ['8.3', '8.4', '8.5']];
        yield 'nuevo5 itself' => ['~8.3.0 || ~8.4.0 || ~8.5.0', ['8.3', '8.4', '8.5']];
        yield 'wildcard' => ['8.*', ['8.3', '8.4', '8.5']];
        yield 'minor wildcard' => ['8.4.*', ['8.4']];
        yield 'star' => ['*', ['8.3', '8.4', '8.5']];
        yield 'hyphen range' => ['7.4 - 8.3', ['8.3']];
        yield 'not equal' => ['>=8.0 !=8.4.0', ['8.3', '8.5']];
        yield 'unparsable' => ['dev-master', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('maxVersionProvider')]
    public function testMaxVersionExcludesBase(string $maxVersion, bool $expected): void
    {
        static::assertSame($expected, PluginMetaParser::maxVersionExcludesBase($maxVersion));
    }

    /**
     * @return Generator<string, array{string, bool}>
     */
    public static function maxVersionProvider(): Generator
    {
        yield '5.7.99 allows 5.7.20' => ['5.7.99', false];
        yield '5.7.20 allows 5.7.20' => ['5.7.20', false];
        yield '5.7.19 excludes' => ['5.7.19', true];
        yield '5.6.99 excludes' => ['5.6.99', true];
        yield '5.7 is compared as 5.7.0' => ['5.7', true];
        yield 'wildcard 5.7.*' => ['5.7.*', false];
        yield 'wildcard 5.*' => ['5.*', false];
        yield 'wildcard 5.6.*' => ['5.6.*', true];
        yield 'empty' => ['', false];
    }

    #[DataProvider('encoderProvider')]
    public function testEncoderDetection(string $head, ?string $expected): void
    {
        static::assertSame($expected, EncoderDetector::detect($head));
    }

    /**
     * @return Generator<string, array{string, string|null}>
     */
    public static function encoderProvider(): Generator
    {
        yield 'ionCube loader check' => ["<?php //0046a\nif(!extension_loaded('ionCube Loader')){\$__oc=strtolower(substr(php_uname(),0,3));", 'ionCube'];
        yield 'ionCube header only' => ["<?php //004fb\n// binary data", 'ionCube'];
        yield 'SourceGuardian' => ["<?php\n/* SourceGuardian (version 13) */\nif(!function_exists('sg_load')){", 'SourceGuardian'];
        yield 'Zend Guard' => ['<?php @Zend;' . "\n4123;", 'Zend Guard'];
        yield 'phpBolt' => ["<?php\nbolt_decrypt( __FILE__ , 'key'); return 0;", 'phpBolt'];
        yield 'plain plugin' => ["<?php\nnamespace MyPlugin;\n\nclass MyPlugin extends \\Shopware\\Components\\Plugin\n{\n}\n", null];
        yield 'mention in comment is not enough' => ["<?php\n// Works without the encoder of another vendor.\n", null];
        yield 'not php' => ['ionCube Loader', null];
    }

    public function testLoaderExtension(): void
    {
        static::assertSame('ionCube Loader', EncoderDetector::loaderExtension('ionCube'));
        static::assertNull(EncoderDetector::loaderExtension('unknown'));
    }

    public function testParsePluginXml(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<plugin xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
    <label lang="en">Example</label>
    <label lang="de">Beispiel</label>
    <version>1.2.3</version>
    <author>Example vendor</author>
    <compatibility minVersion="5.2.0" maxVersion="5.6.99">
        <blacklist>5.7.20</blacklist>
    </compatibility>
</plugin>
XML;
        static::assertSame([
            'version' => '1.2.3',
            'label' => 'Beispiel',
            'author' => 'Example vendor',
            'minVersion' => '5.2.0',
            'maxVersion' => '5.6.99',
            'blacklist' => ['5.7.20'],
            'license' => null,
        ], PluginMetaParser::parsePluginXml($xml));
    }

    public function testParsePluginXmlRejectsInvalidInput(): void
    {
        static::assertNull(PluginMetaParser::parsePluginXml(''));
        static::assertNull(PluginMetaParser::parsePluginXml('<config/>'));
        static::assertNull(PluginMetaParser::parsePluginXml('<plugin><version>'));
        static::assertNull(PluginMetaParser::parsePluginXml('<?xml version="1.0"?><!DOCTYPE plugin [<!ENTITY x SYSTEM "file:///etc/passwd">]><plugin><version>&x;</version></plugin>'));
    }

    public function testParsePluginJson(): void
    {
        $json = '{"label":{"de":"Beispiel","en":"Example"},"author":"Example vendor","currentVersion":"2.0.0","compatibility":{"minimumVersion":"5.0.0","maximumVersion":"5.7.99","blacklist":["5.7.5"]}}';
        static::assertSame([
            'version' => '2.0.0',
            'label' => 'Beispiel',
            'author' => 'Example vendor',
            'minVersion' => '5.0.0',
            'maxVersion' => '5.7.99',
            'blacklist' => ['5.7.5'],
            'license' => null,
        ], PluginMetaParser::parsePluginJson($json));
        static::assertNull(PluginMetaParser::parsePluginJson('no json'));
    }

    public function testPhpConstraintFromComposerJson(): void
    {
        static::assertSame('^7.4 || ^8.0', PluginMetaParser::phpConstraintFromComposerJson('{"require":{"php":"^7.4 || ^8.0"}}'));
        static::assertNull(PluginMetaParser::phpConstraintFromComposerJson('{"require":{"ext-json":"*"}}'));
        static::assertNull(PluginMetaParser::phpConstraintFromComposerJson('{'));
    }

    /**
     * @param list<string> $grants
     * @param list<string> $expected
     */
    #[DataProvider('grantProvider')]
    public function testMissingPrivileges(array $grants, array $expected): void
    {
        static::assertSame($expected, GrantParser::missingPrivileges($grants, 'shop_db'));
    }

    /**
     * @return Generator<string, array{list<string>, list<string>}>
     */
    public static function grantProvider(): Generator
    {
        yield 'all privileges on database' => [['GRANT USAGE ON *.* TO `shop`@`localhost`', 'GRANT ALL PRIVILEGES ON `shop_db`.* TO `shop`@`localhost`'], []];
        yield 'all on everything' => [["GRANT ALL PRIVILEGES ON *.* TO 'root'@'localhost' WITH GRANT OPTION"], []];
        yield 'escaped pattern' => [['GRANT ALL PRIVILEGES ON `shop\\_%`.* TO `shop`@`%`'], []];
        yield 'list of privileges' => [['GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER, CREATE TEMPORARY TABLES, LOCK TABLES ON `shop_db`.* TO `shop`@`localhost`'], []];
        yield 'read only user' => [['GRANT SELECT ON `shop_db`.* TO `reader`@`localhost`'], ['INSERT', 'UPDATE', 'DELETE', 'CREATE', 'DROP', 'ALTER', 'INDEX']];
        yield 'other database' => [['GRANT ALL PRIVILEGES ON `other`.* TO `shop`@`localhost`'], GrantParser::REQUIRED];
        yield 'table level only' => [['GRANT ALL PRIVILEGES ON `shop_db`.`s_articles` TO `shop`@`localhost`'], GrantParser::REQUIRED];
    }

    public function testRedactorRemovesConnectionData(): void
    {
        $redactor = new Redactor(['username' => 'shopuser', 'password' => 'geheim123', 'host' => 'db.example', 'dbname' => 'shop_db']);
        $message = "SQLSTATE[HY000] [1045] Access denied for user 'shopuser'@'db.example' to database 'shop_db' (geheim123)";
        $redacted = $redactor->redact($message);
        static::assertStringNotContainsString('shopuser', $redacted);
        static::assertStringNotContainsString('geheim123', $redacted);
        static::assertStringNotContainsString('db.example', $redacted);
        static::assertStringContainsString('SQLSTATE[HY000] [1045]', $redacted);
    }

    public function testCoreServiceOverrides(): void
    {
        $xml = <<<'XML'
<services>
    <service id="my_plugin.subscriber" class="MyPlugin\Subscriber"/>
    <service id="shopware_storefront.list_product_service" class="MyPlugin\ListProductService"/>
    <service id="my_plugin.decorator" class="MyPlugin\Decorator" decorates="shopware_storefront.product_service">
        <argument type="service" id="my_plugin.decorator.inner"/>
    </service>
    <service id="Shopware\Components\Foo" class="MyPlugin\Foo"></service>
</services>
XML;
        static::assertSame(['shopware_storefront.list_product_service', 'Shopware\\Components\\Foo'], Checker::coreServiceOverrides($xml));
    }

    /**
     * @param array<string, mixed>  $config
     * @param array<string, string> $server
     */
    #[DataProvider('proxies')]
    public function testProxyInFrontOfTheShop(array $config, array $server, bool $isConsole, ?string $status, bool $isForwardedOnly = false): void
    {
        $result = Checker::proxy($config, $server, $isConsole);
        static::assertSame($status, $result[0] ?? null);
        if ($result !== null) {
            static::assertStringContainsString("'trustedproxies' => ['127.0.0.1']", $result[2]);
            static::assertSame($isForwardedOnly, str_contains($result[2], 'trustedheaderset'));
        }
    }

    /**
     * @return Generator<string, array{0: array<string, mixed>, 1: array<string, string>, 2: bool, 3: string|null, 4?: bool}>
     */
    public static function proxies(): Generator
    {
        yield 'no proxy' => [[], ['REMOTE_ADDR' => '192.0.2.1'], false, null];
        yield 'host' => [[], ['HTTP_X_FORWARDED_HOST' => 'shop.example'], false, STATUS_WARNING];
        yield 'encryption' => [['trustedproxies' => []], ['HTTP_X_FORWARDED_PROTO' => 'https'], false, STATUS_WARNING];
        yield 'visitor' => [[], ['HTTP_X_FORWARDED_FOR' => '192.0.2.1', 'HTTP_FORWARDED' => 'for=192.0.2.1'], false, STATUS_WARNING];
        yield 'only Forwarded' => [[], ['HTTP_FORWARDED' => 'for=192.0.2.1;proto=https'], false, STATUS_WARNING, true];
        yield 'entry in config.php' => [['trustedproxies' => ['127.0.0.1']], ['HTTP_X_FORWARDED_HOST' => 'shop.example'], false, null];
        $visitor = ['REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1', 'HTTP_HOST' => 'shop.example', 'HTTPS' => 'on'];
        yield 'web server knows the visitor' => [[], $visitor, false, null];
        yield 'web server knows the visitor, all headers' => [[], ['HTTP_X_FORWARDED_FOR' => '192.0.2.1, 198.51.100.7', 'HTTP_X_FORWARDED_HOST' => 'Shop.example', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_FORWARDED' => 'for=192.0.2.1;proto=https'] + $visitor, false, null];
        yield 'web server knows the visitor, IPv6' => [[], ['REMOTE_ADDR' => '2001:db8::1', 'HTTP_X_FORWARDED_FOR' => '2001:DB8:0::1'] + $visitor, false, null];
        yield 'web server names the proxy' => [[], ['REMOTE_ADDR' => '198.51.100.7'] + $visitor, false, STATUS_WARNING];
        yield 'two proxies with the same address' => [[], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1, 127.0.0.1'] + $visitor, false, STATUS_WARNING];
        yield 'other host' => [[], ['HTTP_X_FORWARDED_HOST' => 'www.shop.example'] + $visitor, false, STATUS_WARNING];
        yield 'encryption not known' => [[], ['HTTPS' => 'off', 'HTTP_X_FORWARDED_PROTO' => 'https'] + $visitor, false, STATUS_WARNING];
        yield 'encryption not known, Forwarded' => [[], ['HTTPS' => '', 'HTTP_FORWARDED' => 'for=192.0.2.1;proto=https'] + $visitor, false, STATUS_WARNING];
        yield 'command line' => [[], [], true, STATUS_OK];
        yield 'command line, entry in config.php' => [['trustedproxies' => ['127.0.0.1']], [], true, null];
    }

    public function testAdminPathSegments(): void
    {
        static::assertSame(['admin', 'admin-api', 'admin-app'], Checker::adminPathSegments([]));
        static::assertSame(
            ['verwaltung', 'verwaltung-api', 'admin-app'],
            Checker::adminPathSegments(['admin' => ['path' => '/verwaltung/', 'api_path' => 'verwaltung-api']])
        );
        static::assertSame(['admin', 'admin-api', 'admin-app'], Checker::adminPathSegments(['admin' => 'kein Array']));
    }

    public function testAdminPathCollisions(): void
    {
        $segments = ['admin', 'admin-api', 'admin-app'];
        static::assertSame(
            ['admin', 'admin/', 'admin/schuhe/', 'admin-api/v1'],
            Checker::adminPathCollisions(['admin', 'admin/', 'admin/schuhe/', 'administration/', 'Admin/', 'admin-api/v1', 'shop/admin/'], $segments)
        );
        static::assertSame([], Checker::adminPathCollisions(['admins/', 'adminbereich'], $segments));
    }

    public function testFieldsWithPlaceholderButWithoutLabel(): void
    {
        $template = <<<'TPL'
            <form>
                <input type="text" name="search" placeholder="{s name="SearchPlaceholder"}Suchbegriff …{/s}" />
                <input type="email" id="newsletter" name="email" placeholder="E-Mail" />
                <label for="newsletter">E-Mail</label>
                <label>Name <input name="name" placeholder="Max"></label>
                <input name="zip" placeholder="PLZ" aria-label="Postleitzahl">
                <input type="hidden" name="token" placeholder="x">
                <input name="plain">
                <textarea name="comment"
                    placeholder="Ihre Nachricht"></textarea>
            </form>
            TPL;

        static::assertSame(
            [
                '2: <input type="text" name="search" placeholder="{s name="SearchPlaceholder"}Suchbegriff …{/s}" />',
                '9: <textarea name="comment" placeholder="Ihre Nachricht">',
            ],
            TemplateLabelScanner::unlabelledFields($template)
        );
        static::assertSame([], TemplateLabelScanner::unlabelledFields('<p>Kein Formular</p>'));
    }

    public function testReportExitCodes(): void
    {
        $report = new Report();
        $report->add('A', STATUS_OK, 'ok', 'ok');
        static::assertSame(0, $report->exitCode());
        $report->add('A', STATUS_WARNING, 'warning', 'warning');
        static::assertSame(1, $report->exitCode());
        $report->add('A', STATUS_ERROR, 'error', 'error');
        static::assertSame(2, $report->exitCode());
        static::assertSame(1, $report->count(STATUS_ERROR));
        $report->add('B', STATUS_OK, 'b', 'b');
        $report->add('A', STATUS_OK, 'a2', 'a2');
        static::assertSame(['A', 'B'], array_keys($report->grouped()));
        static::assertCount(4, $report->grouped()['A']);
    }

    public function testConfigNamesThePluginItLoads(): void
    {
        $directory = sys_get_temp_dir() . '/' . uniqid('umstieg-config-', true);
        mkdir($directory);
        file_put_contents($directory . '/config.php', "<?php require_once __DIR__ . '/custom/plugins/OldCache/Store.php';");
        try {
            static::assertTrue(Util::configLoads($directory, 'OldCache'));
            static::assertFalse(Util::configLoads($directory, 'Old'));
            static::assertFalse(Util::configLoads($directory . '/missing', 'OldCache'));
        } finally {
            unlink($directory . '/config.php');
            rmdir($directory);
        }
    }

    public function testUtilities(): void
    {
        static::assertSame('5.7.20', Util::normalizeVersion('v5.7.20'));
        static::assertSame('10.11.6', Util::normalizeVersion('10.11.6-MariaDB-0+deb12u1'));
        static::assertSame('8.4.0', Util::normalizeVersion('8.4'));
        static::assertNull(Util::normalizeVersion('___VERSION___'));
        static::assertSame(268435456, Util::iniBytes('256M'));
        static::assertSame(-1, Util::iniBytes('-1'));
        static::assertSame(2147483648, Util::iniBytes('2G'));
    }

    #[DataProvider('databaseVersions')]
    public function testDatabaseVersion(string $raw, bool $isMariaDb, string $version, bool $supported): void
    {
        static::assertSame([$isMariaDb, $version], Util::databaseVersion($raw));
        static::assertSame($supported, version_compare($version, $isMariaDb ? MIN_MARIADB : MIN_MYSQL, '>='));
    }

    /**
     * @return Generator<string, array{string, bool, string, bool}>
     */
    public static function databaseVersions(): Generator
    {
        yield 'MySQL 5.7' => ['5.7.44-log', false, '5.7.44', false];
        yield 'MySQL 8.0' => ['8.0.35-0ubuntu0.22.04.1', false, '8.0.35', true];
        yield 'Amazon Aurora' => ['8.0.mysql_aurora.3.05.2', false, '8.0.0', true];
        yield 'MariaDB 10.5' => ['10.5.29-MariaDB', true, '10.5.29', false];
        yield 'MariaDB 10.5 with prefix' => ['5.5.5-10.5.29-MariaDB-log', true, '10.5.29', false];
        yield 'MariaDB 10.6 with prefix' => ['5.5.5-10.6.12-MariaDB-0ubuntu0.22.04.1', true, '10.6.12', true];
        yield 'MariaDB with prefix, without suffix' => ['5.5.5-10.11.6-log', true, '10.11.6', true];
        yield 'MariaDB 5.5.5 itself' => ['5.5.5-MariaDB', true, '5.5.5', false];
    }

    #[DataProvider('shopwareVersions')]
    public function testOnlyTheBaseVersionMayBeMigrated(string $version, string $status): void
    {
        static::assertSame($status, Checker::shopwareVersion($version)[0]);
    }

    /**
     * @return Generator<string, array{string, string}>
     */
    public static function shopwareVersions(): Generator
    {
        yield '5.6.10' => ['5.6.10', 'FEHLER'];
        yield '5.7.19' => ['5.7.19', 'FEHLER'];
        yield '5.7.20' => ['5.7.20', 'OK'];
        yield '5.8.0' => ['5.8.0', 'FEHLER'];
    }

    #[DataProvider('databaseServers')]
    public function testDatabaseServer(bool $isMariaDb, string $version, string $status, bool $newerRecommended): void
    {
        [$actual, $text, $advice] = Checker::databaseServer($isMariaDb, $version);

        static::assertSame($status, $actual);
        static::assertStringContainsString($version, $text);
        static::assertSame($newerRecommended, str_contains($advice, 'MySQL 8.4 oder MariaDB 10.11'));
    }

    /**
     * @return Generator<string, array{bool, string, string, bool}>
     */
    public static function databaseServers(): Generator
    {
        yield 'MySQL too old' => [false, '5.7.44', 'FEHLER', false];
        yield 'MySQL minimum' => [false, '8.0.46', 'OK', true];
        yield 'MySQL recommended' => [false, '8.4.7', 'OK', false];
        yield 'MySQL newer' => [false, '9.5.0', 'WARNUNG', false];
        yield 'MariaDB too old' => [true, '10.5.29', 'FEHLER', false];
        yield 'MariaDB minimum' => [true, '10.6.24', 'OK', true];
        yield 'MariaDB not tested' => [true, '10.8.8', 'WARNUNG', true];
        yield 'MariaDB recommended' => [true, '10.11.14', 'OK', false];
        yield 'MariaDB newer' => [true, '11.4.9', 'WARNUNG', false];
        yield 'not mistaken for 10.1' => [true, '10.1', 'FEHLER', false];
    }

    /**
     * The versions named as tested are those of the workflows, the recommended ones are among them.
     */
    public function testTestedDatabasesMatchTheWorkflows(): void
    {
        $workflows = '';
        foreach (['ci.yml', 'database-minimum.yml'] as $file) {
            $workflows .= file_get_contents(__DIR__ . '/../../../.github/workflows/' . $file);
        }
        preg_match_all("/mysql: (?:\[ )?'(\d+\.\d+)'/", $workflows, $mysql);
        preg_match_all('/mariadb:(\d+\.\d+)/', $workflows, $mariaDb);
        // The matrix names the version of MariaDB in the column "mysql", too
        $mysqlVersions = array_values(array_diff(array_unique($mysql[1]), $mariaDb[1]));
        $mariaDbVersions = array_values(array_unique($mariaDb[1]));
        sort($mysqlVersions);
        usort($mariaDbVersions, static fn (string $a, string $b): int => version_compare($a, $b));

        static::assertSame(TESTED_MYSQL, $mysqlVersions);
        static::assertSame(TESTED_MARIADB, $mariaDbVersions);
        static::assertContains(RECOMMENDED_MYSQL, TESTED_MYSQL);
        static::assertContains(RECOMMENDED_MARIADB, TESTED_MARIADB);
    }

    public function testParseArguments(): void
    {
        $options = parseArguments(['check.php', '--json', '--bericht=bericht.txt', '--shop=/srv/shop', '--ohne-groesse', '--x']);
        static::assertTrue($options['json']);
        static::assertSame('bericht.txt', $options['report']);
        static::assertSame('/srv/shop', $options['shop']);
        static::assertFalse($options['size']);
        static::assertSame(['--x'], $options['unknown']);
        static::assertNull($options['feedback']);
        static::assertSame('../r.json', parseArguments(['check.php', '--rueckmeldung=../r.json'])['feedback']);
        static::assertSame(['--rueckmeldung', '--rueckmeldung='], parseArguments(['check.php', '--rueckmeldung', '--rueckmeldung='])['unknown']);
    }

    /**
     * The plugin rules in the check are a copy of those of the plugin migration tool.
     */
    public function testRulesMatchThePluginMigrationTool(): void
    {
        $rules = CheckRules::export(RuleSet::createDefault());
        static::assertGreaterThan(30, \count($rules));
        static::assertEquals($rules, CheckData::rules(), 'Run php build/umstiegs-check/generate.php');
        static::assertEquals(CheckRules::services($rules), json_decode(CheckData::section('services'), true), 'Run php build/umstiegs-check/generate.php');
    }

    /**
     * @param list<string> $expected rules that must be found
     */
    #[DataProvider('pluginCode')]
    public function testRuleScanner(string $extension, string $code, array $expected): void
    {
        $found = array_keys((new RuleScanner(CheckData::rules()))->scan($extension, $code));
        sort($found);
        sort($expected);
        static::assertSame($expected, $found);
    }

    /**
     * @return Generator<string, array{string, string, list<string>}>
     */
    public static function pluginCode(): Generator
    {
        yield 'nothing' => ['php', '<?php namespace A; class B { public function c(): int { return $this->fetchAll(); } }', []];
        yield 'connection from the container' => ['php', '<?php $x = $this->get(\'dbal_connection\')->fetchAll(\'SELECT 1\');', ['dbal-fetch-methods']];
        yield 'Zend adapter keeps the method' => ['php', '<?php $x = Shopware()->Db()->fetchAll(\'SELECT 1\');', []];
        yield 'connection as parameter' => ['php', '<?php use Doctrine\DBAL\Connection; class A { public function __construct(Connection $db) { $this->db = $db; } public function b() { return $this->db->fetchColumn(\'SELECT 1\'); } }', ['dbal-fetch-methods']];
        yield 'other type of the same name' => ['php', '<?php class A { public function __construct(Connection $db) { $this->db = $db; } public function b() { return $this->db->fetchColumn(\'SELECT 1\'); } }', []];
        yield 'comments and strings' => ['php', "<?php // mysql_query('x')\n\$a = 'mysql_query(1)';", []];
        yield 'removed function' => ['php', "<?php mysql_query('x');", ['php-removed-functions']];
        yield 'method of the same name' => ['php', '<?php $a->mysql_query(1); class B { function mysql_query() {} }', []];
        yield 'broken file' => ['php', '<?php class { function ( use {{', []];
        yield 'command without return type' => ['php', '<?php class A extends \Symfony\Component\Console\Command\Command { protected function execute($input, $output) { return $this->b(); } }', ['symfony-command-execute-return-type']];
        yield 'command with return type' => ['php', '<?php class A extends \Symfony\Component\Console\Command\Command { protected function execute($input, $output): int { return 0; } }', []];
        yield 'not XML' => ['xml', '<container><services>', []];
        yield 'template comment' => ['tpl', '{* {php}echo 1;{/php} *}', []];
    }

    public function testCoreFiles(): void
    {
        $delivered = CoreFiles::delivered();
        static::assertGreaterThan(15000, \count($delivered));
        static::assertArrayHasKey('engine/Shopware/Kernel.php', $delivered);
        static::assertSame([5], array_values(array_unique(array_map('strlen', $delivered))));

        $root = sys_get_temp_dir() . '/umstiegs-check-' . bin2hex(random_bytes(6));
        mkdir($root . '/engine/Shopware/Plugins/Local', 0777, true);
        $kernel = "<?php\n'version' => '%s',\n";
        file_put_contents($root . '/engine/Shopware/Kernel.php', \sprintf($kernel, '5.7.20'));
        file_put_contents($root . '/engine/Shopware/a.php', 'changed');
        file_put_contents($root . '/engine/Shopware/new.php', 'new');
        file_put_contents($root . '/engine/Shopware/Plugins/Local/own.php', 'own');
        file_put_contents($root . '/shopware.php', "a\r\nb\r\n");
        $sum = static fn (string $content): string => substr(md5($content, true), 0, 5);
        try {
            static::assertSame(
                ['changed' => ['engine/Shopware/a.php'], 'missing' => ['engine/Shopware/gone.php'], 'added' => ['engine/Shopware/new.php']],
                CoreFiles::compare($root, [
                    'engine/Shopware/Kernel.php' => $sum(\sprintf($kernel, '')),
                    'engine/Shopware/a.php' => $sum('delivered'),
                    'engine/Shopware/gone.php' => $sum('gone'),
                    'shopware.php' => $sum("a\nb\n"),
                    'vendor/tests-left-out.php' => $sum(''),
                ])
            );
        } finally {
            foreach (['engine/Shopware/Kernel.php', 'engine/Shopware/a.php', 'engine/Shopware/new.php', 'engine/Shopware/Plugins/Local/own.php', 'shopware.php'] as $file) {
                unlink($root . '/' . $file);
            }
            foreach (['engine/Shopware/Plugins/Local', 'engine/Shopware/Plugins', 'engine/Shopware', 'engine', ''] as $directory) {
                rmdir($root . '/' . $directory);
            }
        }
    }

    public function testOwnLinesInTheBlockOfHtaccessAreReported(): void
    {
        $root = sys_get_temp_dir() . '/umstiegs-check-' . bin2hex(random_bytes(6));
        mkdir($root);
        $block = "# BEGIN Shopware\n# text\n<IfModule mod_rewrite.c>\nRewriteEngine on\n%s</IfModule>\n# END Shopware\n";
        $result = static function (string $htaccess) use ($root): ?array {
            file_put_contents($root . '/.htaccess', $htaccess);
            $report = new Report();
            (new ReflectionMethod(Checker::class, 'checkHtaccess'))->invoke(new Checker($root, $report, false));

            return ($report->getResults()[0] ?? null)?->details;
        };
        try {
            file_put_contents($root . '/.htaccess.dist', \sprintf($block, "#RewriteBase /shopware/\nOptions -Indexes\n"));
            static::assertNull($result('Redirect / /shop'));
            static::assertNull($result("Redirect /a /b\r\n" . str_replace("\n", "\r\n", \sprintf($block, "  Options  -Indexes\n")) . 'Redirect /c /d'));
            static::assertSame(
                ['geändert oder ergänzt: RewriteBase /shop/', 'entfernt: Options -Indexes'],
                $result(\sprintf($block, "RewriteBase /shop/\n"))
            );
        } finally {
            unlink($root . '/.htaccess');
            unlink($root . '/.htaccess.dist');
            rmdir($root);
        }
    }

    public function testLicenseOfPlugin(): void
    {
        $meta = PluginMetaParser::parsePluginXml('<plugin><version>1</version><license>MIT</license></plugin>');
        static::assertNotNull($meta);
        static::assertSame('MIT', $meta['license']);
        static::assertSame('MIT', PluginMetaParser::licenseOfText("Any title\n\nPermission is hereby granted, free  of\ncharge, to any person"));
        static::assertSame('AGPL-3.0', PluginMetaParser::licenseOfText("GNU AFFERO GENERAL PUBLIC LICENSE\n Version 3, 19 November 2007"));
        static::assertNull(PluginMetaParser::licenseOfText('All rights reserved'));
    }

    /**
     * The check must know the PHP versions, database minimums, extensions and the upstream base of nuevo5.
     */
    public function testRequirementsMatchTheRepository(): void
    {
        $root = __DIR__ . '/../../..';
        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true);
        static::assertIsArray($composer);
        static::assertSame(implode(' || ', array_map(static function (string $v): string {
            return '~' . $v . '.0';
        }, TARGET_PHP_VERSIONS)), $composer['require']['php']);

        $required = array_map('strtolower', Checker::requiredExtensions());
        foreach (array_keys($composer['require']) as $package) {
            $package = (string) $package;
            if (strpos($package, 'ext-') === 0) {
                static::assertContains(strtolower(substr($package, 4)), $required, $package . ' missing in the check');
            }
        }

        $system = simplexml_load_file($root . '/engine/Shopware/Components/Check/Data/System.xml');
        static::assertNotFalse($system);
        foreach ($system->requirement as $requirement) {
            $name = (string) $requirement->name;
            if ((string) $requirement->group === 'extension' && !\in_array($name, ['gd_jpg', 'freetype'], true)) {
                static::assertContains(strtolower($name), $required, $name . ' missing in the check');
            }
            if ($name === 'database') {
                static::assertSame(MIN_MYSQL, (string) $requirement->mysql);
                static::assertSame(MIN_MARIADB, (string) $requirement->mariadb);
            }
        }

        $highest = 0;
        foreach (glob($root . '/_sql/migrations/*.php') ?: [] as $file) {
            $number = (int) basename($file);
            if ($number < FIRST_NUEVO5_MIGRATION && $number > $highest) {
                $highest = $number;
            }
        }
        static::assertSame(BASE_LAST_MIGRATION, $highest);
        static::assertSame('"shopware/shopware": "' . BASE_VERSION . '"', '"shopware/shopware": "' . $composer['replace']['shopware/shopware'] . '"');
    }

    /**
     * The script runs on the old shop, so it must stay parseable and runnable on PHP 7.4.
     */
    public function testScriptUsesNoSyntaxOrFunctionsNewerThanPhp74(): void
    {
        $code = self::code();
        $forbiddenTokens = ['T_MATCH', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_ATTRIBUTE', 'T_ENUM', 'T_READONLY'];
        $forbiddenFunctions = ['str_contains', 'str_starts_with', 'str_ends_with', 'get_debug_type', 'fdiv', 'get_resource_id', 'preg_last_error_msg', 'array_is_list', 'array_find', 'array_any', 'array_all', 'json_validate', 'mb_trim'];
        $tokens = token_get_all($code);
        foreach ($tokens as $index => $token) {
            if (!\is_array($token)) {
                continue;
            }
            static::assertNotContains(token_name($token[0]), $forbiddenTokens, 'Line ' . $token[2]);
            if ($token[0] === T_STRING) {
                static::assertNotContains(strtolower($token[1]), $forbiddenFunctions, 'Line ' . $token[2]);
                static::assertNotContains(strtolower($token[1]), ['mixed', 'never'], 'Line ' . $token[2]);
            }
            if ($token[0] === T_ELLIPSIS) {
                static::assertNotSame(')', $tokens[$index + 1] ?? null, 'First-class callable syntax in line ' . $token[2]);
            }
        }
        static::assertDoesNotMatchRegularExpression('/catch\s*\(\s*[\w\\\\|]+\s*\)/', $code, 'catch without variable needs PHP 8.0');
        static::assertDoesNotMatchRegularExpression('/function\s*\w*\s*\([^)]*\w\|\w[^)]*\$/', $code, 'union types need PHP 8.0');
        static::assertDoesNotMatchRegularExpression('/\)\s*:\s*\??(static|\w+\|\w+)\b/', $code, 'static or union return types need PHP 8.0');
    }

    /**
     * The check is read-only and offline: only SELECT, SHOW and the read-only session statement, no network calls.
     */
    public function testScriptIsReadOnlyAndOffline(): void
    {
        $code = self::code();
        preg_match_all('/(?:->query|->exec|->rows|->scalar|->scalarInt)\(\s*\'([^\']*)/', $code, $matches);
        static::assertNotEmpty($matches[1]);
        foreach ($matches[1] as $sql) {
            static::assertMatchesRegularExpression('/^(SELECT|SHOW GRANTS|SET SESSION TRANSACTION READ ONLY)\b/', $sql);
        }
        static::assertDoesNotMatchRegularExpression('/->prepare\(|curl_init|fsockopen|stream_socket_client|https?:\/\//', $code);
        static::assertSame(1, preg_match_all('/file_put_contents\(/', $code), 'Only the explicit report file may be written');
        static::assertMatchesRegularExpression('/PHP_SAPI !== \'cli\'/', $code);
    }

    /**
     * The script without the generated data at its end.
     */
    private static function code(): string
    {
        $code = (string) file_get_contents(self::SCRIPT);

        return substr($code, 0, (int) strrpos($code, '__halt_compiler();'));
    }
}
