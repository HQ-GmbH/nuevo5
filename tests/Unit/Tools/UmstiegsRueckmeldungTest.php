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

use Nuevo5\Umstieg\Assistant;
use Nuevo5\Umstieg\Console;
use Nuevo5\Umstieg\Pages;
use Nuevo5\Umstieg\State;
use Nuevo5\UmstiegsCheck\CheckData;
use Nuevo5\UmstiegsCheck\Checker;
use Nuevo5\UmstiegsCheck\Feedback;
use Nuevo5\UmstiegsCheck\Report;
use Nuevo5\UmstiegsCheck\Result;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;
use ReflectionMethod;
use Symfony\Component\Filesystem\Filesystem;

use function Nuevo5\UmstiegsCheck\writeNew;

use const Nuevo5\UmstiegsCheck\STATUS_ERROR;
use const Nuevo5\UmstiegsCheck\STATUS_WARNING;

// Both scripts only run when they are executed directly.
require_once __DIR__ . '/../../../tools/umstiegs-check/nuevo5-umstiegs-check.php';
require_once __DIR__ . '/../../../tools/umstieg/nuevo5-umstieg.php';

/**
 * Voluntary feedback on the migration: nothing of the shop may get into the file, whatever its names and texts are.
 */
class UmstiegsRueckmeldungTest extends TestCase
{
    private const CHECK = __DIR__ . '/../../../tools/umstiegs-check/nuevo5-umstiegs-check.php';
    private const FORMAT = __DIR__ . '/../../../docs/umstieg-rueckmeldung.md';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/geheimkunde_' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    /**
     * The real check of a shop where every name and text gives something away.
     */
    public function testNothingOfTheShopGetsIntoTheFile(): void
    {
        $report = $this->checkedShop();
        $all = (string) json_encode([array_map(static fn (Result $result): array => $result->toArray(), $report->getResults()), $report->plugins, $report->core]);
        static::assertStringContainsStringIgnoringCase('geheimkunde', $all, 'The report itself names the shop');

        $results = array_map(static fn (Result $result): array => $result->toArray() + ['title' => $result->title], $report->getResults());
        $text = Feedback::render($results, $report->plugins, $report->core, $report->versions, ['tool' => 'umstiegs-check', 'toolVersion' => '1.2.0', 'stage' => 'geprueft']);
        $data = $this->assertHarmless($text);

        static::assertSame(['eigenes Plugin 1', 'SwagTax', 'eigenes Plugin 2'], array_column($data['plugins'], 'name'));
        static::assertSame([null, '1.2.3', null], array_column($data['plugins'], 'version'));
        static::assertSame([true, true, false], array_column($data['plugins'], 'aktiv'));
        static::assertSame(['freigabe-zu-alt', 'php-bedingung', 'kern-namensraum', 'kern-dienste', 'in-config', 'dbal-fetch-methods', 'nuevo5-core-namespace'], $data['plugins'][0]['gruende']);
        static::assertSame('blockiert', $data['plugins'][0]['befund']);
        static::assertSame(['dateien-fehlen'], $data['plugins'][2]['gruende']);
        static::assertSame('5.7.20', $data['versionen']['shopware']);
        static::assertSame(1, $data['kerndateien']['zusaetzlich']);
        static::assertContains('datenbank-verbindung', $data['blocker']);
        static::assertContains('zweite-konfiguration', $data['blocker']);
        static::assertContains('kerndateien', $data['warnungen']);
        static::assertContains('plugins', $data['warnungen']);
    }

    /**
     * Even values that never come from the check, such as a changed state of the assistant.
     */
    public function testUnexpectedValuesAreDropped(): void
    {
        $bad = 'Geheimkunde GmbH https://geheimkunde.example/srv/geheimkunde max@geheimkunde.example';
        $entry = ['name' => 'SwagTax ' . $bad, 'label' => $bad, 'version' => $bad, 'author' => $bad, 'active' => $bad, 'outcome' => $bad, 'license' => $bad, 'reasons' => [$bad], 'codes' => [$bad, ['x'], 'mpdf']];
        $text = Feedback::render(
            [['status' => STATUS_WARNING, 'title' => $bad], ['status' => STATUS_ERROR, 'title' => 'Plugin ' . $bad], ['status' => $bad, 'title' => $bad], ['status' => STATUS_ERROR, 'title' => "PHP 8.4 auf der Kommandozeile\n"], $bad],
            [$entry, ['name' => 'SwagTax', 'version' => '4930123456789'] + $entry, $bad, []],
            ['changed' => [$bad, $bad], 'missing' => $bad],
            ['shopware' => $bad, 'php' => '8.2.10-geheimkunde', 'databaseType' => $bad, 'database' => '10.11.6-MariaDB-geheimkunde'],
            ['tool' => $bad, 'toolVersion' => $bad, 'stage' => $bad, 'target' => '1.0.0-geheimkunde', 'phpNew' => $bad, 'obstacles' => [$bad, 'nicht-beschreibbar'], 'outcome' => $bad]
        );
        $data = $this->assertHarmless($text);
        static::assertSame(['eigenes Plugin 1', 'SwagTax', 'eigenes Plugin 2'], array_column($data['plugins'], 'name'));
        static::assertSame([null, null, null], array_column($data['plugins'], 'version'));
        static::assertSame(['mpdf'], $data['plugins'][0]['gruende']);
        static::assertSame(['geaendert' => 2, 'fehlend' => 0, 'zusaetzlich' => 0], $data['kerndateien']);
        static::assertSame(['shopware' => null, 'php' => '8.2.10', 'php_neu' => null, 'datenbank' => null, 'datenbank_version' => '10.11.6', 'nuevo5' => null], $data['versionen']);
        static::assertSame(['sonstiges'], $data['warnungen']);
        static::assertSame(['plugins', 'sonstiges', 'nicht-beschreibbar'], $data['blocker']);
        static::assertSame('', $data['ergebnis']);
    }

    #[DataProvider('versions')]
    public function testVersionsAreDigitsOnly(mixed $version, ?string $expected): void
    {
        static::assertSame($expected, Feedback::version($version));
    }

    /**
     * @return iterable<array{mixed, string|null}>
     */
    public static function versions(): iterable
    {
        yield ['1.2.3', '1.2.3'];
        yield ['v2.0', '2.0'];
        yield ['1.2.3.4', '1.2.3.4'];
        yield ['1.2.3-kunde', '1.2.3'];
        yield ['1.2.3.4.5', null];
        yield ['0301234567', null];
        yield ['kunde 1.2.3', null];
        yield ['', null];
        yield [['1.0'], null];
        yield [null, null];
    }

    /**
     * Every warning and error of the check has an identifier; without one it would only count as "sonstiges".
     */
    public function testEveryFindingHasAnIdentifier(): void
    {
        $code = (string) file_get_contents(self::CHECK);
        $code = substr($code, 0, (int) strrpos($code, '__halt_compiler();'));
        static::assertGreaterThan(20, preg_match_all('/->add\(\s*\'[^\']+\',\s*(?:STATUS_WARNING|STATUS_ERROR|\$\w+),\s*\'([^\']+)\'/', $code, $matches));
        foreach (array_diff($matches[1], ['Plugin ', 'PHP ']) as $title) {
            static::assertArrayHasKey($title, Feedback::CODES);
        }
        preg_match_all('/\$codes\[\] = \'([^\']+)\'/', $code, $matches);
        static::assertEqualsCanonicalizing(Feedback::REASONS, array_merge(['dateien-fehlen'], $matches[1]));
    }

    public function testTextsOfTheOperatorAreKeptAndShortened(): void
    {
        $text = Feedback::render(null, null, null, null, ['outcome' => 'problem', 'problem' => " Zeile 1\r\n\"Zeile\" 2\x00\x1b ", 'success' => str_repeat('ü', Feedback::MAX_TEXT + 5)]);
        $data = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        static::assertSame('problem', $data['ergebnis']);
        static::assertSame("Zeile 1\n\"Zeile\" 2", $data['problem']);
        static::assertSame(str_repeat('ü', Feedback::MAX_TEXT), $data['erfolg']);
        static::assertSame([], $data['plugins']);
        static::assertNull($data['kerndateien']);
        static::assertSame('', json_decode(Feedback::render(null, null, null, null, ['problem' => "\xff\xfe"]), true)['problem']);
    }

    public function testFileStaysBelowItsLimit(): void
    {
        $reasons = array_merge(Feedback::REASONS, array_column(CheckData::rules(), 'id'));
        usort($reasons, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));
        $plugin = ['name' => 'X', 'version' => '1.0', 'active' => false, 'outcome' => 'geht nach Anpassung', 'codes' => $reasons];
        $text = Feedback::render([], array_fill(0, Feedback::MAX_PLUGINS + 7, $plugin), null, null, ['problem' => str_repeat('"', 3000), 'success' => str_repeat('😀', 3000)]);
        static::assertLessThan(Feedback::MAX_BYTES, \strlen($text));
        $data = json_decode($text, true);
        static::assertCount(Feedback::MAX_PLUGINS, $data['plugins']);
        static::assertCount(Feedback::MAX_REASONS, $data['plugins'][0]['gruende']);
        static::assertSame(7, $data['weitere_plugins']);
    }

    public function testExistingFilesAreNotOverwritten(): void
    {
        $file = $this->root . '/r.json';
        static::assertTrue(writeNew($file, 'new', 'Datei'));
        exec(sprintf('%s %s --shop=%s --ohne-groesse --json --rueckmeldung=%s 2>&1', escapeshellarg(\PHP_BINARY), escapeshellarg(self::CHECK), escapeshellarg($this->root), escapeshellarg($file)), $output);
        static::assertStringEqualsFile($file, 'new');
        static::assertStringContainsString('nicht überschrieben', implode("\n", $output));
    }

    public function testCheckWritesAndShowsTheFile(): void
    {
        $file = $this->root . '/r.json';
        $command = sprintf('%s %s --shop=%s --ohne-groesse --json --rueckmeldung=%s', escapeshellarg(\PHP_BINARY), escapeshellarg(self::CHECK), escapeshellarg($this->root), escapeshellarg($file));
        exec($command . ' 2>' . escapeshellarg($this->root . '/err'), $output);
        static::assertIsArray(json_decode(implode("\n", $output), true), 'STDOUT is still the report');
        $text = (string) file_get_contents($file);
        $data = $this->assertHarmless($text);
        static::assertSame(['shop-verzeichnis'], $data['blocker']);
        static::assertStringContainsString($text, (string) file_get_contents($this->root . '/err'));
    }

    public function testAssistantShowsAndSavesTheFeedback(): void
    {
        $assistant = $this->assistant();
        $data = $this->assertHarmless($assistant->feedback('blockiert'));
        static::assertSame('umstiegs-assistent', $data['werkzeug']['name']);
        static::assertSame('geprueft', $data['stand']);
        static::assertSame('blockiert', $data['ergebnis']);
        static::assertSame('1.0.0-beta.1', $data['versionen']['nuevo5']);
        static::assertSame('MariaDB', $data['versionen']['datenbank']);
        static::assertContains('speicherplatz-sicherung', $data['blocker']);

        $file = $this->root . '/rueckmeldung.json';
        file_put_contents($this->root . '/shopware.php', '');
        ob_start();
        $first = (new Console($assistant))->run(['rueckmeldung', '--datei=' . $file]);
        $output = (string) ob_get_clean();
        static::assertSame(0, $first);
        static::assertStringContainsString((string) file_get_contents($file), $output);
        $this->assertHarmless((string) file_get_contents($file));
    }

    public function testFeedbackIsOfferedWhereTheMigrationGotStuck(): void
    {
        $assistant = $this->assistant();
        $hint = new ReflectionMethod(Console::class, 'feedbackHintAfterFailure');
        ob_start();
        $hint->invoke(new Console($assistant), 'pruefen');
        static::assertSame('', (string) ob_get_clean());
        ob_start();
        $hint->invoke(new Console($assistant), 'umstieg');
        static::assertStringContainsString('nuevo5-umstieg.php rueckmeldung', (string) ob_get_clean());
        ob_start();
        $hint->invoke(new Console(new Assistant($this->root . '/unchecked')), 'umstieg');
        static::assertSame('', (string) ob_get_clean(), 'Without a check there is nothing to report');

        $assistant->state()->data['phase'] = 'forward';
        ob_start();
        (new ReflectionMethod(Pages::class, 'problem'))->invoke(new Pages($assistant), 'Test');
        static::assertStringContainsString('Rückmeldung ansehen', (string) ob_get_clean());
    }

    public function testCancellingIsConfirmed(): void
    {
        $assistant = $this->assistant();
        $page = new ReflectionMethod(Pages::class, 'startPage');
        ob_start();
        $page->invoke(new Pages($assistant));
        static::assertStringNotContainsString('Abgebrochen', (string) ob_get_clean());
        $assistant->state()->data['phase'] = 'cancelled';
        ob_start();
        $page->invoke(new Pages($assistant));
        $html = (string) ob_get_clean();
        static::assertStringContainsString('Der Shop ist wieder offen', $html);
        static::assertStringContainsString('Rückmeldung ansehen', $html);
    }

    public function testAssistantNamesTheStage(): void
    {
        $assistant = $this->assistant();
        $state = $assistant->state();
        foreach (['forward' => 'vorbereitung', 'updating' => 'updater', 'back' => 'rueckweg', 'returned' => 'zurueck', 'cancelled' => 'abgebrochen'] as $phase => $stage) {
            $state->data['phase'] = $phase;
            static::assertSame($stage, json_decode($assistant->feedback(), true)['stand']);
        }
        $state->data['phase'] = 'updating';
        (new Filesystem())->dumpFile($this->root . '/engine/Nuevo5/Components/Update/Nuevo5Version.php', '');
        $data = json_decode($assistant->feedback(), true);
        static::assertSame('umgestellt', $data['stand']);
        static::assertSame(Feedback::version(\PHP_VERSION), $data['versionen']['php_neu']);
    }

    public function testAssistantPageShowsTheFileBeforeTheDownload(): void
    {
        $post = $_POST;
        $_POST = ['outcome' => 'problem', 'problem' => '<b>Text</b>'];
        try {
            ob_start();
            (new ReflectionMethod(Pages::class, 'feedbackPage'))->invoke(new Pages($this->assistant()));
        } finally {
            $html = (string) ob_get_clean();
            $_POST = $post;
        }
        static::assertStringNotContainsString('<b>Text</b>', $html);
        static::assertStringContainsString('value="problem" checked', $html);
        static::assertMatchesRegularExpression('#<pre[^>]*>(.+)</pre>#s', $html);
        preg_match('#<pre[^>]*>(.+)</pre>#s', $html, $match);
        $data = json_decode(html_entity_decode($match[1] ?? ''), true);
        static::assertSame('<b>Text</b>', $data['problem']);
        static::assertLessThan(strpos($html, 'Datei herunterladen'), strpos($html, '<pre'));
    }

    /**
     * The page that reads the file is written after this description.
     */
    public function testDescriptionMatchesTheFormat(): void
    {
        $description = (string) file_get_contents(self::FORMAT);
        $codes = array_merge(array_values(Feedback::CODES), Feedback::ASSISTANT_CODES, [Feedback::CODE_PLUGIN, Feedback::CODE_PHP, Feedback::CODE_OTHER], Feedback::REASONS, Feedback::OUTCOMES, Feedback::STAGES, Feedback::TOOLS, [Feedback::FORMAT, (string) Feedback::MAX_BYTES, (string) Feedback::MAX_TEXT, (string) Feedback::MAX_PLUGINS, (string) Feedback::MAX_REASONS]);
        foreach (array_merge($codes, array_keys(json_decode(Feedback::render(null, null, [], null, []), true))) as $code) {
            static::assertStringContainsString('`' . $code . '`', $description);
        }
    }

    /**
     * Every text in the file is one of the fixed ones, a version or a number of an own plugin.
     *
     * @return array<string, mixed>
     */
    private function assertHarmless(string $text): array
    {
        static::assertStringNotContainsStringIgnoringCase('geheim', $text);
        static::assertStringNotContainsString($this->root, $text);
        $data = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
        static::assertIsArray($data);
        $fixed = array_merge(
            [Feedback::FORMAT, '', (new ReflectionClassConstant(Feedback::class, 'NOTE'))->getValue(), 'MySQL', 'MariaDB', 'geht', 'geht nach Anpassung', 'blockiert', Feedback::CODE_PLUGIN, Feedback::CODE_PHP, Feedback::CODE_OTHER],
            array_values(Feedback::CODES),
            Feedback::ASSISTANT_CODES,
            Feedback::REASONS,
            Feedback::OUTCOMES,
            Feedback::STAGES,
            Feedback::TOOLS,
            Feedback::KNOWN_PLUGINS,
            array_column(CheckData::rules(), 'id')
        );
        array_walk_recursive($data, static function (mixed $value) use ($fixed): void {
            if (\is_string($value) && !\in_array($value, $fixed, true)) {
                static::assertMatchesRegularExpression('/^(?:\d{1,4}(?:\.\d{1,4}){0,3}(?:-(?:alpha|beta|rc)(?:\.\d+)?)?|eigenes Plugin \d+)$/D', $value);
            }
        });

        return $data;
    }

    private function checkedShop(): Report
    {
        $files = new Filesystem();
        $plugin = 'custom/plugins/GeheimkundeShop/';
        foreach ([
            'shopware.php' => '<?php',
            'config_production.php' => '<?php return [];',
            // The socket does not exist: the message of the failed connection names it
            'config.php' => "<?php \$x = __DIR__ . '/custom/plugins/GeheimkundeShop/a.php'; return ['db' => ['username' => 'geheimuser', 'password' => 'geheim', 'dbname' => 'geheimdb', 'host' => 'localhost', 'socket' => '/geheim/mysql.sock']];",
            'engine/Shopware/Kernel.php' => "<?php return ['version' => '5.7.20'];",
            'engine/Shopware/Geheimkunde.php' => '<?php',
            $plugin . 'plugin.xml' => '<?xml version="1.0"?><plugin><label>Geheimkunde</label><version>1.0.0</version><author>Geheimagentur</author><license>Geheim</license><compatibility minVersion="5.2.0" maxVersion="5.6.0"/></plugin>',
            $plugin . 'composer.json' => '{"name": "geheimkunde/shop", "require": {"php": "^7.4"}}',
            $plugin . 'Resources/services.xml' => '<?xml version="1.0"?><container><services><service id="shopware_storefront.list_product_service" class="Geheimkunde\A"/></services></container>',
            $plugin . 'Geheim.php' => "<?php\n" . 'namespace Shopware\Components\Geheimkunde; use Doctrine\DBAL\Connection; class Geheim { public function __construct(Connection $db) { $this->db = $db; } public function b() { return $this->db->fetchColumn(\'SELECT geheim\'); } }',
            'custom/plugins/SwagTax/SwagTax.php' => '<?php namespace SwagTax; class SwagTax {}',
        ] as $path => $content) {
            $files->dumpFile($this->root . '/' . $path, $content);
        }
        $report = new Report();
        $checker = new Checker($this->root, $report, false);
        $checker->run();
        $checkPlugin = new ReflectionMethod($checker, 'checkPlugin');
        foreach ([['GeheimkundeShop', '1.0.0', 1], ['SwagTax', '1.2.3-geheimkunde', 1], ['GeheimkundeAlt', '2.0', 0]] as [$name, $version, $active]) {
            $checkPlugin->invoke($checker, ['name' => $name, 'label' => 'Geheimkunde GmbH', 'namespace' => 'ShopwarePlugins', 'source' => '', 'version' => $version, 'author' => 'Geheimagentur', 'active' => $active]);
        }

        return $report;
    }

    private function assistant(): Assistant
    {
        $assistant = new Assistant($this->root);
        $assistant->state = State::create($this->root);
        $assistant->state->data = [
            'package' => ['file' => 'nuevo5-geheimkunde.zip', 'version' => '1.0.0-beta.1'],
            'check' => [['section' => 'Shop', 'status' => STATUS_ERROR, 'title' => 'Shopware-Version', 'message' => 'Geheimkunde', 'advice' => 'geheim', 'details' => [$this->root]]],
            'plugins' => [['name' => 'Geheimkunde', 'label' => 'Geheimkunde', 'version' => '1.0-geheim', 'author' => 'Geheim', 'active' => true, 'outcome' => 'blockiert', 'license' => 'Geheim', 'disable' => true, 'reasons' => ['Geheim'], 'codes' => ['mpdf']]],
            'core' => ['changed' => ['engine/Shopware/Geheimkunde.php'], 'missing' => [], 'added' => []],
            'versions' => ['shopware' => '5.7.20', 'php' => '7.4.33', 'databaseType' => 'MariaDB', 'database' => '10.11.6'],
            'space' => ['free' => 1.0, 'needed' => 2.0, 'media' => 0.0],
            'shop' => 'geheimer-pfad',
            'notes' => ['Geheimkunde'],
        ] + $assistant->state->data;
        $assistant->state->save();
        // Written by the check of the package
        copy(self::CHECK, $assistant->state->directory . '/check.php');
        file_put_contents($assistant->state->directory . '/paket.txt', "shopware.php\n");

        return $assistant;
    }
}
