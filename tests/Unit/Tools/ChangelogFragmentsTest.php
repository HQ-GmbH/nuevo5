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

use Nuevo5\Tools\Changelog\ChangelogFragments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/../../../tools/changelog/ChangelogFragments.php';

/**
 * Transferring the fragments of changelog.d/ (tools/changelog/transfer.php).
 */
class ChangelogFragmentsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    private const CHANGELOG = <<<'MD'
        # Changelog

        ## [Unreleased] – Stand 2026-12-20

        ### Hinzugefügt
        - old

        ### Geändert
        - changed

        ## [1.0]

        ### Behoben
        - released
        MD;

    private const FEATURES = <<<'MD'
        # Featureliste

        ## Backend

        | Funktion | Status | Zielgruppe | seit | Handbuch |
        |---|---|---|---|---|
        | One `a \| b` | umgesetzt | Betreiber | 2026 | [x](y) |
        | Two | in Arbeit | Betreiber | 2026 | [x](y) |

        Text.

        ## Entfernt
        MD;

    private const HANDBOOK = <<<'MD'
        # Handbuch

        ---

        ## 1. Betrieb

        ### Eins

        - one

        ```bash
        # no heading
        ### no heading
        ```

        <a id="zwei"></a>

        ### Zwei

        - two

        ---

        ## 2. Entwicklung

        ### Eins

        - other
        MD;

    /**
     * The fragments in the repository fit the current documents.
     */
    public function testFragmentsOfTheRepositoryAreValid(): void
    {
        $documents = [];
        foreach ([ChangelogFragments::CHANGELOG, ChangelogFragments::FEATURES, ChangelogFragments::HANDBOOK] as $file) {
            $documents[$file] = (string) file_get_contents(self::ROOT . '/' . $file);
        }
        $fragments = new ChangelogFragments($documents);
        static::assertSame($documents, $fragments->documents(), 'without fragments nothing changes');

        foreach (ChangelogFragments::files(self::ROOT . '/changelog.d') as $name => $file) {
            $fragments->apply($name, (string) file_get_contents($file));
        }
        static::assertFileExists(self::ROOT . '/changelog.d/README.md');
    }

    public function testExampleOfTheReadmeIsValid(): void
    {
        $readme = (string) file_get_contents(self::ROOT . '/changelog.d/README.md');
        static::assertSame(1, preg_match('/^````markdown\n(.*?)^````$/ms', $readme, $match));

        $fragments = self::fragments();
        $fragments->apply('example.md', str_replace(
            ['HANDBUCH: Betreiberinnen und Betreiber', 'HANDBUCH: Entwicklung und Betrieb'],
            ['HANDBUCH: Betrieb', 'HANDBUCH: Entwicklung'],
            $match[1]
        ));
        static::assertNotSame(self::fragments()->documents(), $fragments->documents());
    }

    public function testChangelogEntryGoesToTheTopOfItsSection(): void
    {
        $changelog = self::apply("## CHANGELOG: Hinzugefügt\n\n- **New**:\n  - detail\n\n## CHANGELOG: Behoben\n- fixed\n")[ChangelogFragments::CHANGELOG];

        static::assertStringContainsString("### Hinzugefügt\n- **New**:\n  - detail\n- old\n", $changelog);
        static::assertStringContainsString("- changed\n\n### Behoben\n- fixed\n\n## [1.0]\n", $changelog);
        static::assertStringContainsString("### Behoben\n- released\n", $changelog);
    }

    public function testFeatureRowIsAddedOrReplaced(): void
    {
        $features = self::apply("## FEATURELISTE: Backend\n<!-- ersetzt: One `a -->\n| One | entfernt | Betreiber | 2027 | – |\n| Three | geplant | Betreiber | – | – |\n")[ChangelogFragments::FEATURES];

        static::assertStringContainsString(
            "|---|---|---|---|---|\n| One | entfernt | Betreiber | 2027 | – |\n| Two | in Arbeit | Betreiber | 2026 | [x](y) |\n| Three | geplant | Betreiber | – | – |\n\nText.\n",
            $features
        );
    }

    public function testHandbookSectionIsAddedExtendedOrReplaced(): void
    {
        $handbook = self::apply("## HANDBUCH: Betrieb\n### Eins\n- more\n\n### Zwei\n<!-- ersetzt -->\n- new two\n\n### Drei\n- three\n")[ChangelogFragments::HANDBOOK];

        static::assertStringContainsString("### no heading\n```\n- more\n\n<a id=\"zwei\"></a>\n\n### Zwei\n\n- new two\n\n### Drei\n\n- three\n\n---\n\n## 2. Entwicklung\n\n### Eins\n\n- other\n", $handbook);
        static::assertStringNotContainsString("- two\n", $handbook);
    }

    #[DataProvider('invalidFragments')]
    public function testInvalidFragmentIsRejected(string $fragment, string $message, string $name = 'module.md'): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        self::fragments()->apply($name, $fragment);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2?: string}>
     */
    public static function invalidFragments(): iterable
    {
        yield 'file name' => ["## CHANGELOG: Behoben\n- x\n", 'use lower case letters', 'My Module.md'];
        yield 'empty' => ["# Title\n", 'no section'];
        yield 'text before the first section' => ["text\n\n## CHANGELOG: Behoben\n- x\n", 'text before the first section'];
        yield 'unknown document' => ["## ROADMAP: x\n- x\n", 'unknown section'];
        yield 'empty section' => ["## CHANGELOG: Behoben\n\n## CHANGELOG: Entfernt\n- x\n", 'is empty'];
        yield 'unknown changelog section' => ["## CHANGELOG: Neu\n- x\n", 'allowed are Hinzugefügt'];
        yield 'changelog without a list' => ["## CHANGELOG: Behoben\ntext\n", 'expected a list'];
        yield 'unknown area' => ["## FEATURELISTE: Neu\n| a | b | c | d | e |\n", 'has no section "Neu"'];
        yield 'missing column' => ["## FEATURELISTE: Backend\n| a | b | c | d |\n", 'five columns'];
        yield 'area without a table' => ["## FEATURELISTE: Entfernt\n| a | b | c | d | e |\n", 'has no table'];
        yield 'unknown row' => ["## FEATURELISTE: Backend\n<!-- ersetzt: Nine -->\n| a | b | c | d | e |\n", '0 rows start with "Nine"'];
        yield 'replacement without a row' => ["## FEATURELISTE: Backend\n<!-- ersetzt: Two -->\n", 'the new row'];
        yield 'handbook without a heading' => ["## HANDBUCH: Betrieb\n- x\n", 'expected "### <heading>"'];
        yield 'unknown chapter' => ["## HANDBUCH: Neu\n### x\n- x\n", 'has no section "Neu"'];
        yield 'handbook section without text' => ["## HANDBUCH: Betrieb\n### x\n", '"### x" is empty'];
        yield 'unknown handbook section' => ["## HANDBUCH: Betrieb\n### x\n<!-- ersetzt -->\n- x\n", 'cannot be replaced'];
    }

    private static function fragments(): ChangelogFragments
    {
        return new ChangelogFragments([
            ChangelogFragments::CHANGELOG => self::CHANGELOG,
            ChangelogFragments::FEATURES => self::FEATURES,
            ChangelogFragments::HANDBOOK => self::HANDBOOK,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private static function apply(string $fragment): array
    {
        $fragments = self::fragments();
        $fragments->apply('module.md', $fragment);

        return $fragments->documents();
    }
}
