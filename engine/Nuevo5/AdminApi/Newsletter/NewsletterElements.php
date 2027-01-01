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

namespace Nuevo5\AdminApi\Newsletter;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Models\Newsletter\Container;

/**
 * Contents of a newsletter in their order: its text, articles and vouchers; everything else (e.g. of plugins) can only be
 * moved (docs/backend/newsletters.md). Stored as always: one row in s_campaigns_containers for each of them, with
 * s_campaigns_articles or s_campaigns_html. What is not changed is not written.
 *
 * The text itself has the fields "headline" and "content" of the newsletter.
 *
 * @phpstan-type ArticleEntry array{mode: string, number: string, name: string}
 * @phpstan-type Element array{id: int|null, type: 'text'}|array{id: int|null, type: 'articles', headline: string, articles: list<ArticleEntry>}|array{id: int|null, type: 'voucher', voucherId: int, headline: string, content: string}|array{id: int, type: 'other', kind: string}
 */
class NewsletterElements
{
    public const TEXT = 'text';

    public const ARTICLES = 'articles';

    public const VOUCHER = 'voucher';

    public const OTHER = 'other';

    /**
     * Elements of a new newsletter
     */
    public const NONE = [['id' => null, 'type' => self::TEXT]];

    /**
     * A chosen article, or one the shop chooses for each batch: any, of the latest, of the best sellers
     */
    public const FIXED = 'fix';

    public const MODES = [self::FIXED, 'random', 'new', 'top'];

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param int|null $textId container with the text of the newsletter
     *
     * @return list<Element>
     */
    public function load(int $newsletterId, ?int $textId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT c.id, c.type, c.value, c.description, h.headline, h.html FROM s_campaigns_containers c
             LEFT JOIN s_campaigns_html h ON h.id = (SELECT MIN(first.id) FROM s_campaigns_html first WHERE first.parentID = c.id)
             WHERE c.promotionID = ? ORDER BY c.position, c.id',
            [$newsletterId]
        );
        $articles = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT parentID, type, articleordernumber, name FROM s_campaigns_articles WHERE parentID IN (?) ORDER BY position, id',
            [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $articles[(int) $row['parentID']][] = ['mode' => (string) $row['type'], 'number' => (string) $row['articleordernumber'], 'name' => (string) $row['name']];
        }
        $elements = $textId === null ? self::NONE : [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $type = (string) $row['type'];
            $elements[] = match (true) {
                $id === $textId => ['id' => $id, 'type' => self::TEXT],
                $type === Container::TYPE_PRODUCTS => ['id' => $id, 'type' => self::ARTICLES, 'headline' => (string) $row['description'], 'articles' => $articles[$id] ?? []],
                $type === Container::TYPE_VOUCHER => ['id' => $id, 'type' => self::VOUCHER, 'voucherId' => (int) $row['value'], 'headline' => (string) $row['headline'], 'content' => (string) $row['html']],
                default => ['id' => $id, 'type' => self::OTHER, 'kind' => $type],
            };
        }

        return $elements;
    }

    /**
     * What NewsletterElementInput cannot know: records that do not exist and contents that would get lost. Those the
     * newsletter has already stay valid.
     *
     * @param list<Element> $elements
     * @param list<Element> $stored
     *
     * @return list<array{field: string, code: string}>
     */
    public function errors(array $elements, array $stored): array
    {
        $errors = [];
        $before = self::byId($stored);
        $numbers = [];
        foreach ($elements as $index => $element) {
            $field = 'elements.' . $index;
            $old = $element['id'] !== null ? $before[$element['id']] ?? null : null;
            if ($element['id'] !== null && ($old === null || $old['type'] !== $element['type'])) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            } elseif ($element['type'] === self::VOUCHER && $element['voucherId'] !== ($old['voucherId'] ?? 0)
                && $this->connection->fetchOne('SELECT 1 FROM s_emarketing_vouchers WHERE id = ? AND modus = 1', [$element['voucherId']]) === false) {
                $errors[] = ['field' => $field . '.voucherId', 'code' => 'not_found'];
            } elseif ($element['type'] === self::ARTICLES) {
                $known = array_map(static fn (array $article): string => $article['mode'] . ':' . $article['number'], $old['articles'] ?? []);
                foreach ($element['articles'] as $article) {
                    if (\in_array($article['mode'] . ':' . $article['number'], $known, true)) {
                        continue;
                    }
                    if (!\in_array($article['mode'], self::MODES, true)) {
                        $errors[] = ['field' => $field . '.articles', 'code' => 'invalid'];
                    } elseif ($article['mode'] === self::FIXED) {
                        $numbers[$field . '.articles'][] = $article['number'];
                    }
                }
            }
        }
        $names = $this->names(array_merge(...array_values($numbers)));
        foreach ($numbers as $field => $new) {
            if (array_diff(array_map(mb_strtolower(...), $new), array_keys($names)) !== []) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }
        // Only here they could be changed again, or not at all
        $kept = array_column($elements, 'id');
        foreach ($stored as $element) {
            if ($element['type'] === self::OTHER && !\in_array($element['id'], $kept, true)) {
                $errors[] = ['field' => 'elements', 'code' => 'incomplete'];
                break;
            }
        }
        // The mails have one code (the variable $sVoucher)
        if (self::count($elements, self::VOUCHER) > max(1, self::count($stored, self::VOUCHER))) {
            $errors[] = ['field' => 'elements', 'code' => 'one_voucher'];
        }

        return $errors;
    }

    /**
     * Writes what differs from the stored elements, in the transaction of the caller.
     *
     * @param list<Element> $elements checked ones
     * @param list<Element> $stored   with the text, which has a container by now
     */
    public function store(int $newsletterId, array $elements, array $stored): void
    {
        $before = self::byId($stored);
        $textId = null;
        foreach ($stored as $element) {
            $textId = $element['type'] === self::TEXT ? $element['id'] : $textId;
        }
        $order = [];
        foreach ($elements as $element) {
            $order[] = match ($element['type']) {
                self::TEXT => $textId,
                self::OTHER => $element['id'],
                default => $element['id'] !== null && self::isSame($element, $before[$element['id']]) ? $element['id'] : $this->write($newsletterId, $element),
            };
        }
        $order = array_values(array_filter($order));
        foreach (array_diff(array_keys($before), $order) as $id) {
            foreach (['s_campaigns_articles', 's_campaigns_html'] as $table) {
                $this->connection->delete($table, ['parentID' => $id]);
            }
            $this->connection->delete('s_campaigns_containers', ['id' => $id, 'promotionID' => $newsletterId]);
        }
        if ($order !== array_keys($before)) {
            foreach ($order as $index => $id) {
                $this->connection->update('s_campaigns_containers', ['position' => $index + 1], ['id' => $id, 'promotionID' => $newsletterId]);
            }
        }
    }

    /**
     * Why the voucher of a newsletter could not be sent, null if everything is fine.
     *
     * @param list<Element> $elements
     * @param int           $recipients who do not have the newsletter yet
     *
     * @return 'voucher_invalid'|'voucher_codes'|null
     */
    public function voucherProblem(array $elements, int $shopId, ?string $scheduledAt, int $recipients): ?string
    {
        $id = self::voucherId($elements);
        if ($id === null) {
            return null;
        }
        $day = substr(max((string) $scheduledAt, date('Y-m-d H:i:s')), 0, 10);
        if ($this->connection->fetchOne(
            'SELECT 1 FROM s_emarketing_vouchers WHERE id = ? AND modus = 1 AND COALESCE(subshopID, 0) IN (0, ?) AND (valid_from IS NULL OR valid_from <= ?) AND (valid_to IS NULL OR valid_to >= ?)',
            [$id, $shopId, $day, $day]
        ) === false) {
            return 'voucher_invalid';
        }

        // As Shopware_Controllers_Backend_Newsletter::getVoucherCode()
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_emarketing_voucher_codes WHERE voucherID = ? AND userID IS NULL AND cashed = 0', [$id]) < $recipients ? 'voucher_codes' : null;
    }

    /**
     * Voucher whose codes are sent, null without one.
     *
     * @param list<Element> $elements
     */
    public static function voucherId(array $elements): ?int
    {
        $first = null;
        foreach ($elements as $element) {
            // The mails take the oldest one if a plugin added several
            if ($element['type'] === self::VOUCHER && ($first === null || ($element['id'] ?? PHP_INT_MAX) < ($first['id'] ?? PHP_INT_MAX))) {
                $first = $element;
            }
        }

        return $first !== null ? $first['voucherId'] : null;
    }

    /**
     * Smarty texts of the elements by the name of their field.
     *
     * @param list<Element> $elements
     *
     * @return array<string, string>
     */
    public static function texts(array $elements): array
    {
        $texts = [];
        foreach ($elements as $index => $element) {
            foreach (['headline', 'content'] as $name) {
                if (isset($element[$name])) {
                    $texts['elements.' . $index . '.' . $name] = $element[$name];
                }
            }
        }

        return $texts;
    }

    /**
     * Names are only shown, so they make no difference.
     *
     * @param Element $one
     * @param Element $other
     */
    public static function isSame(array $one, array $other): bool
    {
        $plain = static fn (array $element): array => isset($element['articles'])
            ? ['articles' => array_map(static fn (array $article): array => [$article['mode'], $article['number']], $element['articles'])] + $element
            : $element;

        // Not strict: the order of the keys does not matter
        return $plain($one) == $plain($other);
    }

    /**
     * @param array{id: int|null, type: 'articles', headline: string, articles: list<ArticleEntry>}|array{id: int|null, type: 'voucher', voucherId: int, headline: string, content: string} $element
     */
    private function write(int $newsletterId, array $element): int
    {
        $values = $element['type'] === self::ARTICLES
            ? ['type' => Container::TYPE_PRODUCTS, 'description' => $element['headline']]
            : ['type' => Container::TYPE_VOUCHER, 'value' => (string) $element['voucherId']];
        $id = $element['id'];
        if ($id === null) {
            $this->connection->insert('s_campaigns_containers', $values + ['promotionID' => $newsletterId, 'value' => '', 'description' => '', 'position' => 0]);
            $id = (int) $this->connection->lastInsertId();
        } else {
            $this->connection->update('s_campaigns_containers', $values, ['id' => $id, 'promotionID' => $newsletterId]);
        }
        if ($element['type'] === self::VOUCHER) {
            $text = ['headline' => $element['headline'], 'html' => $element['content']];
            // An update without a difference counts no row
            if ($this->connection->fetchOne('SELECT 1 FROM s_campaigns_html WHERE parentID = ?', [$id]) === false) {
                $this->connection->insert('s_campaigns_html', $text + ['parentID' => $id, 'image' => '', 'link' => '', 'alignment' => 'left']);
            } else {
                $this->connection->update('s_campaigns_html', $text, ['parentID' => $id]);
            }

            return $id;
        }

        $stored = $this->connection->fetchAllKeyValue("SELECT CONCAT(type, ':', articleordernumber), name FROM s_campaigns_articles WHERE parentID = ?", [$id]);
        $this->connection->delete('s_campaigns_articles', ['parentID' => $id]);
        $names = $this->names(array_column($element['articles'], 'number'));
        foreach ($element['articles'] as $index => $article) {
            $this->connection->insert('s_campaigns_articles', [
                'parentID' => $id,
                'articleordernumber' => $article['number'],
                'name' => mb_substr((string) ($names[mb_strtolower($article['number'])] ?? $stored[$article['mode'] . ':' . $article['number']] ?? ''), 0, 255),
                'type' => $article['mode'],
                'position' => $index + 1,
            ]);
        }

        return $id;
    }

    /**
     * @param array<string> $numbers
     *
     * @return array<array-key, string> name by number in lower case, only of articles that exist
     */
    private function names(array $numbers): array
    {
        $names = [];
        foreach ($this->connection->fetchAllKeyValue(
            'SELECT d.ordernumber, a.name FROM s_articles_details d INNER JOIN s_articles a ON a.id = d.articleID WHERE d.ordernumber IN (?)',
            [array_values(array_filter($numbers, static fn (string $number): bool => $number !== ''))],
            [ArrayParameterType::STRING]
        ) as $number => $name) {
            $names[mb_strtolower((string) $number)] = (string) $name;
        }

        return $names;
    }

    /**
     * @param list<Element> $elements
     *
     * @return array<int, Element>
     */
    private static function byId(array $elements): array
    {
        $result = [];
        foreach ($elements as $element) {
            if ($element['id'] !== null) {
                $result[$element['id']] = $element;
            }
        }

        return $result;
    }

    /**
     * @param list<Element> $elements
     */
    private static function count(array $elements, string $type): int
    {
        return \count(array_filter($elements, static fn (array $element): bool => $element['type'] === $type));
    }
}
