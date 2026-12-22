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

use Nuevo5\PluginMigration\Migration\PluginWriter;
use Nuevo5\PluginMigration\Plugin\PluginInfo;
use Nuevo5\PluginMigration\Plugin\PluginInfoReader;
use Nuevo5\PluginMigration\Report\Finding;
use Nuevo5\PluginMigration\Report\JsonRenderer;
use Nuevo5\PluginMigration\Report\TextRenderer;
use Nuevo5\PluginMigration\Rule\Outcome;
use Nuevo5\PluginMigration\Rule\RuleSet;
use Nuevo5\PluginMigration\Scanner\PluginScanner;
use PHPUnit\Framework\TestCase;

/**
 * Scans the fixture plugins under Fixtures/ and compares the findings with the expectation markers in their files.
 * Every rule must be covered by at least one marker, so a new rule cannot be added without a test case.
 */
class PluginScannerTest extends TestCase
{
    /**
     * Findings in files that cannot carry a marker (JSON, generated files).
     */
    private const EXTRA_EXPECTATIONS = [
        'N5FixtureLegacy/composer.json:7:plugin-composer-php',
        'N5FixtureLegacy/Components/Encoded.php:1:encoded-file',
        'N5FixtureLegacy/vendor/acme/lib/Encoded.php:1:encoded-file',
    ];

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

    public function testLegacyFixtureFindingsMatchMarkers(): void
    {
        $directory = $this->materialize('N5FixtureLegacy');
        $this->writeEncodedFiles($directory . '/N5FixtureLegacy');

        $report = PluginScanner::createDefault()->scan($directory);

        $expected = array_merge(
            array_map(static fn (string $entry): string => 'N5FixtureLegacy/' . $entry, FixturePlugin::expectations('N5FixtureLegacy')),
            self::EXTRA_EXPECTATIONS
        );
        sort($expected);
        $actual = array_map(static fn (Finding $finding): string => 'N5FixtureLegacy/' . $finding->file . ':' . $finding->line . ':' . $finding->rule->id, $report->findings);
        sort($actual);

        static::assertSame($expected, $actual);
        static::assertSame(Outcome::BLOCKED, $report->outcome());
        static::assertTrue($report->complete);
    }

    public function testEveryRuleIsCoveredByTheFixtures(): void
    {
        $covered = [];
        foreach (array_merge(FixturePlugin::expectations('N5FixtureLegacy'), self::EXTRA_EXPECTATIONS) as $entry) {
            $parts = explode(':', $entry);
            $covered[end($parts)] = true;
        }

        $missing = array_diff(array_keys(RuleSet::createDefault()->all()), array_keys($covered));

        static::assertSame([], array_values($missing), 'Rules without a fixture marker');
    }

    public function testCleanFixtureHasNoFindings(): void
    {
        $directory = $this->materialize('N5FixtureClean');

        $report = PluginScanner::createDefault()->scan($directory);

        static::assertSame([], array_map(static fn (Finding $finding): string => $finding->file . ':' . $finding->line . ':' . $finding->rule->id, $report->findings));
        static::assertSame(Outcome::WORKS, $report->outcome());
        static::assertSame('N5FixtureClean', $report->plugin->name);
        static::assertSame(PluginInfo::FORMAT_PLUGIN_XML, $report->plugin->format);
        static::assertSame('2.0.0', $report->plugin->version);
        static::assertTrue($report->plugin->openSource);
        static::assertFalse($report->plugin->requiresConsent());
        static::assertSame(['plugin.xml' => 'MIT', 'composer.json' => 'MIT'], $report->plugin->licenses);
    }

    public function testLegacyFixtureRequiresConsent(): void
    {
        $report = PluginScanner::createDefault()->scan($this->materialize('N5FixtureLegacy'));

        static::assertFalse($report->plugin->openSource);
        static::assertTrue($report->plugin->requiresConsent());
        static::assertSame('Testplugin Altbestand', $report->plugin->label);
    }

    public function testFindingsCarryDetailsAndDocumentation(): void
    {
        $report = PluginScanner::createDefault()->scan($this->materialize('N5FixtureLegacy'));

        $finding = $this->findingFor($report->findings, 'php-deprecated-functions', 'utf8_encode');
        static::assertSame('N5FixtureLegacy.php', $finding->file);
        static::assertSame('Veraltete PHP-Funktion: utf8_encode → veraltet seit PHP 8.3', $finding->message());
        static::assertSame("\$text = utf8_encode('x'); // expect: php-deprecated-functions", $finding->code);
        static::assertSame('docs/handbuch/STICHPUNKTE.md#plugin-migrationstool-regeln', $finding->rule->documentation());

        $maxVersion = $this->findingFor($report->findings, 'plugin-max-version', 'maxVersion 5.6.9');
        static::assertSame('plugin.xml', $maxVersion->file);

        $composer = $this->findingFor($report->findings, 'plugin-composer-php', 'php ^7.2');
        static::assertSame(Outcome::WORKS, $composer->outcome());
    }

    /**
     * The test suite of a plugin does not run in the shop: findings there do not decide about the plugin.
     */
    public function testFindingsInTheTestSuiteDoNotBlock(): void
    {
        $directory = $this->materialize('N5FixtureClean');
        $root = $directory . '/N5FixtureClean';
        mkdir($root . '/tests');
        mkdir($root . '/Components');
        file_put_contents($root . '/tests/Helper.php', "<?php\neach([]);\n");

        $report = PluginScanner::createDefault()->scan($directory);
        static::assertSame(Outcome::WORKS, $report->outcome());
        $finding = $this->findingFor($report->findings, 'php-removed-functions', 'each');
        static::assertStringEndsWith('(nur Testsuite des Plugins, nicht im Shop)', $finding->message());

        file_put_contents($root . '/Components/Helper.php', "<?php\neach([]);\n");
        static::assertSame(Outcome::BLOCKED, PluginScanner::createDefault()->scan($directory)->outcome());
    }

    /**
     * ZIP files of a Git host have a top folder like "<Name>-master"; the folder of a plugin must have its name.
     */
    public function testPluginNameComesFromTheMainClass(): void
    {
        $directory = $this->materialize('N5FixtureClean');
        rename($directory . '/N5FixtureClean', $directory . '/N5FixtureClean-master');

        static::assertSame('N5FixtureClean', PluginScanner::createDefault()->scan($directory)->plugin->name);
        $target = $directory . '/out';
        $source = $directory . '/N5FixtureClean-master';
        static::assertSame($target . '/N5FixtureClean', (new PluginWriter())->write($source, $target, []));

        // Without a main class the folder name stays
        unlink($source . '/N5FixtureClean.php');
        static::assertSame('N5FixtureClean-master', PluginInfoReader::pluginName($source));
    }

    /**
     * nuevo5 creates some removed class names as alias, partly on first use only: Composer does not know them.
     */
    public function testAliasesOfNuevo5AreNotReportedAsMissing(): void
    {
        $directory = $this->materialize('N5FixtureClean');
        file_put_contents($directory . '/N5FixtureClean/Uses.php', "<?php\n\$mode = \\Doctrine\\DBAL\\FetchMode::ASSOCIATIVE;\n");

        static::assertSame([], PluginScanner::createDefault()->scan($directory)->ruleIds());
    }

    public function testLibrariesOfThePluginAreNotReportedAsMissing(): void
    {
        $directory = $this->materialize('N5FixtureClean');
        $root = $directory . '/N5FixtureClean';
        file_put_contents($root . '/Uses.php', "<?php\nnew \\Symfony\\Component\\Fixture\\Removed();\n");
        static::assertSame(['library-class-missing'], PluginScanner::createDefault()->scan($directory)->ruleIds());

        mkdir($root . '/vendor');
        file_put_contents($root . '/vendor/autoload.php', "<?php\n");
        static::assertSame([], PluginScanner::createDefault()->scan($directory)->ruleIds());
    }

    public function testJsonAndTextReport(): void
    {
        $report = PluginScanner::createDefault()->scan($this->materialize('N5FixtureLegacy'));

        $json = json_decode((new JsonRenderer())->render($report), true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($json);
        static::assertSame(1, $json['formatVersion']);
        static::assertSame('blocked', $json['outcome']);
        static::assertSame('blockiert', $json['outcomeLabel']);
        static::assertSame('N5FixtureLegacy', $json['plugin']['name']);
        static::assertTrue($json['plugin']['requiresConsent']);
        static::assertCount(\count($report->findings), $json['findings']);
        static::assertCount(array_sum($json['counts']), $json['findings']);
        $first = $json['findings'][0];
        static::assertSame(['rule', 'title', 'step', 'severity', 'outcome', 'file', 'line', 'subject', 'message', 'hint', 'documentation', 'fixable', 'code'], array_keys($first));

        $text = (new TextRenderer())->render($report);
        static::assertStringContainsString('Plugin: N5FixtureLegacy 1.0.0', $text);
        static::assertStringContainsString('Ergebnis: blockiert', $text);
        static::assertStringContainsString('Anpassen nur mit schriftlicher Zustimmung des Herstellers', $text);
        static::assertStringContainsString('Zeile 7 [blockiert] PHP php-parse-error', $text);
    }

    public function testSymbolicLinksAreNotFollowed(): void
    {
        $outside = FixturePlugin::createTemporaryDirectory();
        $this->directories[] = $outside;
        file_put_contents($outside . '/Secret.php', "<?php\neach([]);\n");
        $directory = $this->materialize('N5FixtureClean');
        $root = $directory . '/N5FixtureClean';
        if (!@symlink($outside . '/Secret.php', $root . '/Linked.php') || !@symlink($outside, $root . '/LinkedDir')) {
            static::markTestSkipped('Symbolic links are not available.');
        }

        $report = PluginScanner::createDefault()->scan($directory);

        static::assertSame([], $report->findings);
        static::assertArrayHasKey('Linked.php', $report->skipped);
        static::assertArrayHasKey('LinkedDir', $report->skipped);
    }

    public function testFileLimitsMakeTheScanIncomplete(): void
    {
        $directory = $this->materialize('N5FixtureClean');
        $root = $directory . '/N5FixtureClean';
        file_put_contents($root . '/Large.php', "<?php\n" . str_repeat('// padding' . "\n", 300) . "each([]);\n");

        $report = (new PluginScanner(RuleSet::createDefault(), require __DIR__ . '/../../../engine/Nuevo5/PluginMigration/Resources/types.php', 3, 2048))->scan($directory);

        static::assertFalse($report->complete);
        static::assertSame(3, $report->filesScanned);
        static::assertSame(Outcome::BLOCKED, $report->outcome());

        $report = (new PluginScanner(RuleSet::createDefault(), require __DIR__ . '/../../../engine/Nuevo5/PluginMigration/Resources/types.php', 100, 2048))->scan($directory);

        static::assertTrue($report->complete);
        static::assertSame('größer als 2 KB (nicht geprüft)', $report->skipped['Large.php'] ?? null);
        static::assertSame([], $report->findings);
    }

    public function testHiddenDirectoriesAreSkipped(): void
    {
        $directory = $this->materialize('N5FixtureClean');
        mkdir($directory . '/N5FixtureClean/.git');
        file_put_contents($directory . '/N5FixtureClean/.git/hook.php', "<?php\neach([]);\n");

        $report = PluginScanner::createDefault()->scan($directory);

        static::assertSame([], $report->findings);
        static::assertArrayHasKey('.git/', $report->skipped);
    }

    public function testLegacyPluginWithPluginJson(): void
    {
        $directory = FixturePlugin::createTemporaryDirectory();
        $this->directories[] = $directory;
        $root = $directory . '/Frontend/N5FixtureJson';
        mkdir($root, 0700, true);
        file_put_contents($root . '/Bootstrap.php', "<?php\nclass Shopware_Plugins_Frontend_N5FixtureJson_Bootstrap extends Shopware_Components_Plugin_Bootstrap\n{\n}\n");
        file_put_contents($root . '/plugin.json', json_encode([
            'label' => ['de' => 'Testplugin JSON'],
            'license' => 'GPL-3.0-or-later',
            'currentVersion' => '1.2.3',
            'compatibility' => ['minimumVersion' => '5.0.0', 'maximumVersion' => '5.5.99'],
        ], \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR));

        $report = PluginScanner::createDefault()->scan($directory);

        static::assertSame('N5FixtureJson', $report->plugin->name);
        static::assertSame(PluginInfo::FORMAT_LEGACY, $report->plugin->format);
        static::assertSame('1.2.3', $report->plugin->version);
        static::assertTrue($report->plugin->openSource);
        static::assertSame(['plugin.json:7:plugin-max-version'], array_map(static fn (Finding $finding): string => $finding->file . ':' . $finding->line . ':' . $finding->rule->id, $report->findings));
    }

    private function materialize(string $name): string
    {
        $directory = FixturePlugin::materialize($name);
        $this->directories[] = $directory;

        return $directory;
    }

    /**
     * Writes files that look like the start of encoded PHP files (marker strings only, no real encoded code).
     */
    private function writeEncodedFiles(string $root): void
    {
        file_put_contents($root . '/Components/Encoded.php', "<?php //0046a\nif(!extension_loaded('ionCube Loader')){die('fixture');}\n");
        file_put_contents($root . '/vendor/acme/lib/Encoded.php', "<?php\n// fixture: sg_load('...');\n");
    }

    /**
     * @param list<Finding> $findings
     */
    private function findingFor(array $findings, string $rule, string $subject): Finding
    {
        foreach ($findings as $finding) {
            if ($finding->rule->id === $rule && $finding->subject === $subject) {
                return $finding;
            }
        }
        static::fail(\sprintf('No finding of %s for %s', $rule, $subject));
    }
}
