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

namespace Nuevo5\AdminApi\Snippet;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Snippet\Snippet;

/**
 * Reads, checks and saves single texts. Every text saved here is marked as changed by the shop ("dirty"): updates of
 * nuevo5 and of plugins then leave it alone.
 *
 * @phpstan-type Stored array{id: int, namespace: string, name: string, value: string, customized: bool}
 */
class SnippetWriter
{
    public const CREATED = 'created';
    public const CHANGED = 'changed';
    public const REMOVED = 'removed';
    public const UNCHANGED = 'unchanged';

    /**
     * Characters of namespace and name (columns of the table)
     */
    public const MAX_NAME = 255;

    public const MAX_TEXT = 100000;

    private ?bool $allCharacters = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly SnippetTextCheck $textCheck,
    ) {
    }

    /**
     * @return Stored|null
     */
    public function stored(string $namespace, string $name, int $shopId, int $localeId, bool $lock = false): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, namespace, name, value, dirty FROM s_core_snippets WHERE namespace = ? AND shopID = ? AND name = ? AND localeID = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$namespace, $shopId, $name, $localeId]
        );

        return $row === false ? null : [
            'id' => (int) $row['id'],
            'namespace' => (string) $row['namespace'],
            'name' => (string) $row['name'],
            'value' => (string) $row['value'],
            'customized' => (bool) $row['dirty'],
        ];
    }

    /**
     * Value of "changed" for a text; also for a set without a text of its own (null).
     */
    public static function fingerprint(?string $value): string
    {
        return ChangeGuard::fingerprint(['value' => $value]);
    }

    /**
     * What is wrong with a text, null if it can be saved. Codes: "characters" (cannot be stored in the table), "length",
     * "nested" ({@see self::nestedProblem()}) and those of {@see MailTemplateError}.
     */
    public function problem(string $field, string $namespace, string $name, string $text): string|MailTemplateError|null
    {
        if (mb_strlen($text) > self::MAX_TEXT) {
            return 'length';
        }
        if (!$this->isStorable($text)) {
            return 'characters';
        }
        if ($this->nestedProblem($namespace, $name, $text)) {
            return 'nested';
        }
        $error = $this->textCheck->check($field, $text);
        if ($error === null) {
            return null;
        }
        $known = $this->connection->fetchFirstColumn('SELECT value FROM s_core_snippets WHERE namespace = ? AND name = ?', [$namespace, $name]);

        return $this->textCheck->check($field, $text, array_values(array_map(static fn (mixed $value): string => (string) $value, $known)));
    }

    /**
     * The core replaces a snippet inside a text until none is left: a text that contains itself, also by way of other
     * texts, would keep every page with it busy without end. One without a name ends in an error.
     */
    private function nestedProblem(string $namespace, string $name, string $text): bool
    {
        if (\in_array('', array_column(SnippetTextCheck::nested($text), 'name'), true)) {
            return true;
        }
        $own = mb_strtolower($namespace . '|' . $name);
        $texts = [[$namespace, $text]];
        $seen = [];
        while ($texts !== []) {
            [$current, $value] = array_shift($texts);
            foreach (SnippetTextCheck::nested($value) as $nested) {
                $next = $nested['namespace'] ?? $current;
                $key = mb_strtolower($next . '|' . $nested['name']);
                if ($key === $own) {
                    return true;
                }
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                foreach ($this->connection->fetchFirstColumn('SELECT value FROM s_core_snippets WHERE namespace = ? AND name = ?', [$next, $nested['name']]) as $stored) {
                    $texts[] = [$next, (string) $stored];
                }
            }
        }

        return false;
    }

    /**
     * Error code of a namespace or name, null if it can be saved.
     */
    public function keyProblem(string $value, bool $namespace): ?string
    {
        return match (true) {
            $value === '' => 'required',
            mb_strlen($value) > self::MAX_NAME => 'length',
            !$this->isStorable($value) => 'characters',
            preg_match($namespace ? '~^[^\s/{}"\']+(?:/[^\s/{}"\']+)*$~uD' : '~^[^\x00-\x1F]+$~uD', $value) !== 1 => 'format',
            default => null,
        };
    }

    /**
     * Saves one text in the transaction of the caller; $stored is the locked row of {@see self::stored()}. Without a text
     * the set has no row, so that the default text applies again. Only the base texts may be empty, they are the last
     * ones the shop looks up.
     *
     * @param Stored|null $stored
     */
    public function save(?array $stored, string $namespace, string $name, int $shopId, int $localeId, ?string $value): string
    {
        $snippet = $stored !== null ? $this->models->find(Snippet::class, $stored['id']) : null;
        if ($value === null || ($value === '' && !SnippetSets::isBase($shopId, $localeId))) {
            if ($snippet === null) {
                return self::UNCHANGED;
            }
            $this->models->remove($snippet);
            $this->models->flush();

            return self::REMOVED;
        }
        if ($stored !== null && $stored['value'] === $value) {
            return self::UNCHANGED;
        }
        $created = $snippet === null;
        if ($snippet === null) {
            $snippet = new Snippet();
            $snippet->setNamespace($namespace);
            $snippet->setName($name);
            $snippet->setShopId($shopId);
            $snippet->setLocaleId($localeId);
            $this->models->persist($snippet);
        } else {
            $this->models->refresh($snippet);
        }
        $snippet->setValue($value);
        $snippet->setDirty(true);
        $this->models->flush();
        // Imports save thousands of texts
        $this->models->detach($snippet);

        return $created ? self::CREATED : self::CHANGED;
    }

    /**
     * The table comes with the character set "utf8" of MySQL: characters above U+FFFF, e.g. emojis, cannot be saved in it.
     */
    private function isStorable(string $text): bool
    {
        if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $text) !== 1) {
            return true;
        }

        return $this->allCharacters ??= $this->connection->fetchOne(
            "SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_core_snippets' AND COLUMN_NAME = 'value'"
        ) === 'utf8mb4';
    }
}
