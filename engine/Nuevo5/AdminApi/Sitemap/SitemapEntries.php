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

namespace Nuevo5\AdminApi\Sitemap;

use Closure;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Shopware\Bundle\SitemapBundle\Service\ConfigHandler;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Supplier;
use Shopware\Models\Blog\Blog;
use Shopware\Models\Category\Category;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\Site\Site;

/**
 * Own addresses and exclusions of the sitemap. Reads and writes through the service of the sitemap, so entries that
 * plugins add with their own handler (shopware.sitemap.config_handler) are shown, but not copied into the database.
 *
 * @phpstan-type CustomUrl array{url: string, priority: float, changeFrequency: string, lastModified: string|null, shopId: int|null, locked: bool}
 * @phpstan-type Exclusion array{type: string, resource: string, all: bool, recordIds: list<int>, shopId: int|null, locked: bool}
 */
final class SitemapEntries
{
    public const FREQUENCIES = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    /**
     * Type of the Admin API => name the filters of the sitemap use
     */
    public const TYPES = [
        'article' => Article::class,
        'category' => Category::class,
        'manufacturer' => Supplier::class,
        'blog-article' => Blog::class,
        'landing-page' => Emotion::class,
        'shop-page' => Site::class,
    ];

    /**
     * Resource of plugins or of an older version
     */
    private const OTHER = 'other';

    private const MAX_ROWS = 1000;

    private const MAX_RECORDS = 500;

    private const URL_LENGTH = 512;

    public function __construct(private readonly Connection $connection, private readonly ConfigHandler $config)
    {
    }

    /**
     * @return array{changed: string, items: list<CustomUrl>}
     */
    public function customUrls(): array
    {
        $rows = array_values($this->config->get(ConfigHandler::CUSTOM_URLS_KEY));

        return ['changed' => ChangeGuard::fingerprint($this->own($rows)), 'items' => array_map(static fn (array $row): array => [
            'url' => (string) $row['url'],
            'priority' => round((float) ($row['priority'] ?? 0.5), 1),
            'changeFrequency' => (string) ($row['changeFreq'] ?? 'weekly'),
            'lastModified' => self::time($row['lastMod'] ?? null),
            'shopId' => self::shopId($row),
            'locked' => !isset($row['id']),
        ], $rows)];
    }

    /**
     * @return array{changed: string, items: list<Exclusion>}
     */
    public function exclusions(): array
    {
        $rows = array_values($this->config->get(ConfigHandler::EXCLUDED_URLS_KEY));

        return ['changed' => ChangeGuard::fingerprint($this->own($rows)), 'items' => self::joined(array_map(static function (array $row): array {
            $type = array_search(ltrim((string) $row['resource'], '\\'), self::TYPES, true);
            $ids = array_map(static fn (string $id): int => (int) trim($id), explode(',', (string) ($row['identifier'] ?? '')));

            return [
                'type' => $type === false ? self::OTHER : $type,
                'resource' => (string) $row['resource'],
                // An empty identifier or 0 excludes every record, also next to other ids
                'all' => \in_array(0, $ids, true),
                'recordIds' => \in_array(0, $ids, true) ? [] : array_values(array_unique($ids)),
                'shopId' => self::shopId($row),
                'locked' => !isset($row['id']) || $type === false,
            ];
        }, $rows))];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{changed: string, items: list<CustomUrl>}
     */
    public function saveCustomUrls(array $body): array
    {
        $this->save(ConfigHandler::CUSTOM_URLS_KEY, fn (): array => $this->customUrls(), $body, function (array $body): array {
            $fields = new BodyFields($body, ['items']);
            $items = $fields->rows('items', ['url', 'priority', 'changeFrequency', 'lastModified', 'shopId'], self::MAX_ROWS);
            $raw = \is_array($body['items'] ?? null) ? array_values(array_filter($body['items'], \is_array(...))) : [];
            $shops = $this->shopIds();
            $seen = [];
            $rows = [];
            foreach ($items as $index => $item) {
                $row = $raw[$index];
                $url = $item->text('url', self::URL_LENGTH);
                if ($url !== '' && (preg_match('~^https?://~i', $url) !== 1 || filter_var($url, \FILTER_VALIDATE_URL) === false)) {
                    $item->error('url', 'invalid');
                }
                $shopId = self::checkShop($item, $shops);
                $key = $shopId . ' ' . $url;
                if ($url !== '' && isset($seen[$key])) {
                    $item->error('url', 'duplicate');
                }
                $seen[$key] = true;
                if (!\in_array($row['changeFrequency'] ?? null, self::FREQUENCIES, true)) {
                    $item->error('changeFrequency', 'option');
                }
                $modified = $row['lastModified'] ?? null;
                if ($modified !== null && (!\is_string($modified) || self::time($modified) !== $modified)) {
                    $item->error('lastModified', 'type');
                }
                $rows[] = [
                    'url' => $url,
                    'priority' => $item->decimal('priority', 0.0, 1.0, 1),
                    'changeFreq' => $row['changeFrequency'] ?? null,
                    'lastMod' => $modified ?? date('Y-m-d H:i:s'),
                    'shopId' => $shopId,
                ];
            }
            $fields->assertValid(self::errors($items));

            return $rows;
        });

        return $this->customUrls();
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{changed: string, items: list<Exclusion>}
     */
    public function saveExclusions(array $body): array
    {
        $this->save(ConfigHandler::EXCLUDED_URLS_KEY, fn (): array => $this->exclusions(), $body, function (array $body): array {
            $fields = new BodyFields($body, ['items']);
            $items = $fields->rows('items', ['type', 'all', 'recordIds', 'shopId'], self::MAX_ROWS);
            $raw = \is_array($body['items'] ?? null) ? array_values(array_filter($body['items'], \is_array(...))) : [];
            $shops = $this->shopIds();
            $rows = [];
            foreach ($items as $index => $item) {
                $row = $raw[$index];
                $type = $row['type'] ?? null;
                if (!\is_string($type) || !isset(self::TYPES[$type])) {
                    $item->error('type', 'option');
                }
                $all = $item->flag('all');
                $ids = $row['recordIds'] ?? [];
                $error = self::recordError($ids, $all);
                if ($error !== null) {
                    $item->error('recordIds', $error);
                }
                $rows[] = [
                    'resource' => \is_string($type) ? self::TYPES[$type] ?? '' : '',
                    'identifier' => $all || $error !== null ? '' : implode(',', $ids),
                    'shopId' => self::checkShop($item, $shops),
                ];
            }
            $fields->assertValid(self::errors($items));

            // Entries for resources this page does not know stay as they are
            foreach ($this->own($this->config->get(ConfigHandler::EXCLUDED_URLS_KEY)) as $stored) {
                if (!\in_array(ltrim((string) $stored['resource'], '\\'), self::TYPES, true)) {
                    $rows[] = ['resource' => $stored['resource'], 'identifier' => $stored['identifier'], 'shopId' => $stored['shopId']];
                }
            }

            return $rows;
        });

        return $this->exclusions();
    }

    /**
     * Reading, comparing and writing in one transaction; the second of two users who save at the same time waits and
     * then gets the conflict. The shops are locked, because an empty list has no row that could be locked.
     *
     * @param Closure(): array{changed: string, items: list<array<string, mixed>>} $read
     * @param array<string, mixed>                                                 $body
     * @param Closure(array<string, mixed>): list<array<string, mixed>>            $check returns the rows to store
     */
    private function save(string $key, Closure $read, array $body, Closure $check): void
    {
        $this->connection->transactional(function () use ($key, $read, $body, $check): void {
            $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops ORDER BY id FOR UPDATE');
            $this->config->save([$key => $check(ChangeGuard::check($read()['changed'], $body, 'The list was changed in the meantime.'))]);
        });
    }

    /**
     * The classic module stores one row per record. Rows of the same kind and shop are one entry here, otherwise a long
     * list could neither be shown nor saved again.
     *
     * @param list<Exclusion> $items
     *
     * @return list<Exclusion>
     */
    private static function joined(array $items): array
    {
        $entries = [];
        $places = [];
        $recordIds = [];
        foreach ($items as $item) {
            $key = $item['type'] . ' ' . $item['shopId'];
            if ($item['locked'] || $item['all']) {
                $entries[] = $item;
                continue;
            }
            if (!isset($places[$key])) {
                $places[$key] = \count($entries);
                $entries[] = $item;
            }
            foreach ($item['recordIds'] as $id) {
                $recordIds[$places[$key]][$id] = $id;
            }
        }
        $result = [];
        foreach ($entries as $place => $entry) {
            foreach (isset($recordIds[$place]) ? array_chunk($recordIds[$place], self::MAX_RECORDS) : [$entry['recordIds']] as $ids) {
                $result[] = [
                    'type' => $entry['type'],
                    'resource' => $entry['resource'],
                    'all' => $entry['all'],
                    'recordIds' => $ids,
                    'shopId' => $entry['shopId'],
                    'locked' => $entry['locked'],
                ];
            }
        }

        return $result;
    }

    private static function recordError(mixed $ids, bool $all): ?string
    {
        if (!\is_array($ids) || !array_is_list($ids)) {
            return 'type';
        }
        if ($all) {
            return $ids === [] ? null : 'invalid';
        }
        if ($ids === []) {
            return 'required';
        }
        if (\count($ids) > self::MAX_RECORDS) {
            return 'too_many';
        }
        foreach ($ids as $id) {
            if (!\is_int($id) || $id < 1) {
                return 'type';
            }
        }

        return \count(array_unique($ids)) === \count($ids) ? null : 'duplicate';
    }

    /**
     * @param list<int> $shops
     */
    private static function checkShop(BodyFields $item, array $shops): ?int
    {
        $id = $item->id('shopId');
        if ($id !== null && !\in_array($id, $shops, true)) {
            $item->error('shopId', 'not_found');
        }

        return $id;
    }

    /**
     * @param list<BodyFields> $items
     *
     * @return list<array{field: string, code: string}>
     */
    private static function errors(array $items): array
    {
        return array_merge(...array_map(static fn (BodyFields $item): array => $item->errors(), $items));
    }

    /**
     * Entries of the database; those of other handlers have no id.
     *
     * @param array<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function own(array $rows): array
    {
        return array_values(array_filter($rows, static fn (array $row): bool => isset($row['id'])));
    }

    /**
     * @return list<int>
     */
    private function shopIds(): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops'));
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function shopId(array $row): ?int
    {
        $id = (int) ($row['shopId'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private static function time(mixed $value): ?string
    {
        $time = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value) : false;

        return $time === false || (int) $time->format('Y') < 1 ? null : $time->format('Y-m-d H:i:s');
    }
}
