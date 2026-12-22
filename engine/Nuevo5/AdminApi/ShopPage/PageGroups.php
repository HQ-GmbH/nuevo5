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

namespace Nuevo5\AdminApi\ShopPage;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Site\Group;
use Throwable;

/**
 * Groups of the shop pages: each one is a menu of the shop, e.g. a column of the footer (docs/backend/shop-pages.md).
 *
 * Pages name their groups by key in s_cms_static.grouping ("left|bottom"), so a changed or deleted key is replaced there
 * as a whole and never as a part of another key.
 */
final class PageGroups
{
    /**
     * Pages without another group go here, as in the Ext JS backend. It always exists and keeps its key.
     */
    public const DISABLED = 'disabled';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @return list<array{id: int, name: string, key: string, active: bool, mappingId: int|null, shopIds: list<int>, protected: bool}>
     */
    public function all(bool $lock = false): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, name, `key`, active, mapping_id FROM s_cms_static_groups ORDER BY id' . ($lock ? ' FOR UPDATE' : ''));
        $shops = [];
        foreach ($this->connection->fetchAllAssociative('SELECT p.group_id, p.shop_id FROM s_core_shop_pages p INNER JOIN s_core_shops s ON s.id = p.shop_id ORDER BY p.shop_id') as $row) {
            $shops[(int) $row['group_id']][] = (int) $row['shop_id'];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'key' => (string) $row['key'],
            'active' => (int) $row['active'] === 1,
            'mappingId' => (int) $row['mapping_id'] > 0 ? (int) $row['mapping_id'] : null,
            'shopIds' => $shops[(int) $row['id']] ?? [],
            'protected' => $row['key'] === self::DISABLED,
        ], $rows);
    }

    /**
     * Groups with the number of their pages.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $pages = [];
        foreach ($this->connection->fetchFirstColumn('SELECT `grouping` FROM s_cms_static') as $grouping) {
            foreach (PageInput::keys((string) $grouping) as $key) {
                $pages[$key] = ($pages[$key] ?? 0) + 1;
            }
        }

        return array_map(
            static fn (array $group): array => $group + ['pages' => $pages[$group['key']] ?? 0, 'changed' => ChangeGuard::fingerprint($group)],
            $this->all()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id): array
    {
        foreach ($this->list() as $group) {
            if ($group['id'] === $id) {
                return $group;
            }
        }
        throw ProblemException::notFound('Unknown page group.');
    }

    /**
     * Ids of the groups named in a page.
     *
     * @param list<array<string, mixed>> $groups from all()
     *
     * @return list<int>
     */
    public static function idsOf(string $grouping, array $groups): array
    {
        $keys = PageInput::keys($grouping);

        return array_values(array_map(
            static fn (array $group): int => (int) $group['id'],
            array_filter($groups, static fn (array $group): bool => \in_array($group['key'], $keys, true))
        ));
    }

    /**
     * @param array<string, mixed> $body
     */
    public function create(array $body): int
    {
        $id = $this->transactional(function () use ($body): int {
            $values = $this->check($body, null, $this->all(true));
            $group = new Group();
            $group->setActive(true);
            $this->apply($group, $values);
            $this->models->persist($group);
            $this->models->flush();
            $this->saveShops((int) $group->getId(), $values['shopIds'] ?? []);

            return (int) $group->getId();
        });
        $this->refresh->everything();

        return $id;
    }

    /**
     * Pages follow a changed key.
     *
     * @param array<string, mixed> $body
     * @param Closure(): void      $assertMayRename throws if the user may not change a key
     */
    public function update(int $id, array $body, Closure $assertMayRename): void
    {
        $this->transactional(function () use ($id, $body, $assertMayRename): void {
            $groups = $this->all(true);
            $stored = self::find($id, $groups);
            $body = ChangeGuard::check(ChangeGuard::fingerprint($stored), $body, 'The page group was changed in the meantime.');
            $values = $this->check($body, $stored, $groups);
            $key = $values['key'] ?? $stored['key'];
            if ($key !== $stored['key']) {
                $assertMayRename();
            }
            $group = $this->model($id);
            $this->apply($group, $values);
            $this->models->flush();
            if ($key !== $stored['key']) {
                $this->replaceKey((string) $stored['key'], (string) $key);
            }
            if (\array_key_exists('shopIds', $values)) {
                $this->saveShops($id, $values['shopIds']);
            }
        });
        $this->refresh->everything();
    }

    /**
     * Pages keep their other groups; without any they go to the group "disabled".
     */
    public function delete(int $id): void
    {
        $this->transactional(function () use ($id): void {
            $stored = self::find($id, $this->all(true));
            if ($stored['protected']) {
                throw new ProblemException(409, 'Conflict', 'This page group is needed for pages without a group.', 'about:blank', [], null, ['code' => 'protected']);
            }
            $this->replaceKey((string) $stored['key'], null);
            // The shop ignores a replacement for a group that does not exist; the models would fail on it
            $this->connection->executeStatement('UPDATE s_cms_static_groups SET mapping_id = NULL WHERE mapping_id = ?', [$id]);
            $this->models->remove($this->model($id));
            $this->models->flush();
            $this->connection->executeStatement('DELETE FROM s_core_shop_pages WHERE group_id = ?', [$id]);
        });
        $this->refresh->everything();
    }

    /**
     * Replaces one key in the groups of a page, null removes it. Pure, for the tests.
     */
    public static function replaceInGrouping(string $grouping, string $old, ?string $new): string
    {
        $keys = [];
        foreach (PageInput::keys($grouping) as $key) {
            $key = $key === $old ? $new : $key;
            if ($key !== null && !\in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys === [] ? self::DISABLED : implode('|', $keys);
    }

    private function replaceKey(string $old, ?string $new): void
    {
        foreach ($this->connection->fetchAllAssociative('SELECT id, `grouping` FROM s_cms_static WHERE LOCATE(?, `grouping`) > 0 FOR UPDATE', [$old]) as $page) {
            if (\in_array($old, PageInput::keys((string) $page['grouping']), true)) {
                $grouping = self::replaceInGrouping((string) $page['grouping'], $old, $new);
                if (mb_strlen($grouping) > 255) {
                    throw ProblemException::invalidFields([['field' => 'key', 'code' => 'length']]);
                }
                $this->connection->executeStatement('UPDATE s_cms_static SET `grouping` = ? WHERE id = ?', [$grouping, (int) $page['id']]);
            }
        }
    }

    /**
     * @param array<string, mixed>       $body
     * @param array<string, mixed>|null  $stored
     * @param list<array<string, mixed>> $groups
     *
     * @return array<string, mixed>
     */
    private function check(array $body, ?array $stored, array $groups): array
    {
        $shops = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops'));
        ['values' => $values, 'errors' => $errors] = GroupInput::check($body, $stored, $groups, $shops);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $values
     */
    private function apply(Group $group, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'name' => $group->setName((string) $value),
                'key' => $group->setKey((string) $value),
                'active' => $group->setActive((bool) $value),
                'mappingId' => $group->setMapping($value !== null ? $this->model((int) $value) : null),
                default => null,
            };
        }
    }

    /**
     * @param list<int> $shopIds
     */
    private function saveShops(int $id, array $shopIds): void
    {
        $this->connection->executeStatement('DELETE FROM s_core_shop_pages WHERE group_id = ?', [$id]);
        foreach ($shopIds as $shopId) {
            $this->connection->insert('s_core_shop_pages', ['shop_id' => $shopId, 'group_id' => $id]);
        }
    }

    private function model(int $id): Group
    {
        return $this->models->find(Group::class, $id) ?? throw ProblemException::notFound('Unknown page group.');
    }

    /**
     * @param list<array<string, mixed>> $groups
     *
     * @return array<string, mixed>
     */
    private static function find(int $id, array $groups): array
    {
        foreach ($groups as $group) {
            if ($group['id'] === $id) {
                return $group;
            }
        }
        throw ProblemException::notFound('Unknown page group.');
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }
}
