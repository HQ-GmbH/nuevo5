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

namespace Nuevo5\AdminApi\Theme;

use DirectoryIterator;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\QueryBuilder;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\Service;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Throwable;

/**
 * Themes and the shops that use them (docs/backend/shop-themes.md). Reading changes nothing: new directories are only
 * reported, ThemeFileManager::refresh() registers them.
 *
 * @phpstan-type ThemeUse array{shopId: int, shopName: string, kind: string}
 * @phpstan-type ThemeRow array{id: int, key: string, name: string, description: string, author: string, license: string, parentId: int|null, parentName: string|null, bundled: bool, plugin: string|null, directory: string|null, available: bool, supported: bool, configurable: bool, hasImage: bool, usedBy: list<ThemeUse>, childNames: list<string>, deletable: bool}
 * @phpstan-type ShopRow array{id: int, name: string, active: bool, default: bool, themeId: int|null, documentThemeId: int|null, changed: string}
 */
class ThemeCatalog
{
    /**
     * Part of nuevo5: an update writes them again, and other themes extend them
     */
    public const BUNDLED = ['Bare', 'Responsive', 'Nuevo5'];

    public const IMAGE = 'preview.png';

    /**
     * Older template versions cannot be displayed any more
     */
    private const VERSION = 3;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Service $service,
        private readonly PathResolver $paths,
        private readonly Enlight_Event_EventManager $events,
        private readonly string $rootDirectory,
    ) {
    }

    /**
     * @return list<ThemeRow>
     */
    public function themes(): array
    {
        $shop = $this->models->find(Shop::class, (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1'));
        $activeId = $shop?->getTemplate()?->getId();
        $data = [];
        foreach ($this->query()->getQuery()->getArrayResult() as $row) {
            $template = $this->models->find(Template::class, (int) $row['id']);
            if (!$template instanceof Template) {
                continue;
            }
            // As the classic list passes it to the plugins
            $row['path'] = $this->directory($template);
            $row['enabled'] = $row['id'] === $activeId;
            $data[] = $this->service->translateTheme($template, $row);
        }
        $listing = $this->events->filter('Shopware_Theme_Listing_Loaded', ['success' => true, 'data' => $data, 'total' => \count($data)], ['shop' => $shop]);

        $uses = $this->uses();
        $names = [];
        $children = [];
        foreach ($listing['data'] as $row) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
        foreach ($listing['data'] as $row) {
            if ($row['parentId'] !== null) {
                $children[(int) $row['parentId']][] = (string) $row['name'];
            }
        }

        $themes = [];
        foreach ($listing['data'] as $row) {
            $template = $this->models->find(Template::class, (int) $row['id']);
            if ($template instanceof Template) {
                $themes[] = $this->present($template, $row, $names, $uses[(int) $row['id']] ?? [], $children[(int) $row['id']] ?? []);
            }
        }

        return $themes;
    }

    /**
     * @return ThemeRow
     */
    public function theme(int $id): array
    {
        foreach ($this->themes() as $theme) {
            if ($theme['id'] === $id) {
                return $theme;
            }
        }
        throw self::unknown();
    }

    /**
     * Main shops; a language shop always has the theme of its main shop.
     *
     * @return list<ShopRow>
     */
    public function shops(): array
    {
        $shops = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT id, name, active, `default`, template_id, document_template_id FROM s_core_shops WHERE main_id IS NULL ORDER BY `default` DESC, position, id'
        ) as $row) {
            $themeId = $row['template_id'] !== null ? (int) $row['template_id'] : null;
            $shops[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'active' => (bool) $row['active'],
                'default' => (bool) $row['default'],
                'themeId' => $themeId,
                'documentThemeId' => $row['document_template_id'] !== null ? (int) $row['document_template_id'] : null,
                'changed' => self::assignmentFingerprint($themeId),
            ];
        }

        return $shops;
    }

    public static function assignmentFingerprint(?int $themeId): string
    {
        return ChangeGuard::fingerprint(['template_id' => $themeId]);
    }

    /**
     * Directories with a Theme.php the shop does not know yet.
     *
     * @return list<string>
     */
    public function unregistered(): array
    {
        $directory = $this->paths->getFrontendThemeDirectory();
        if (!is_dir($directory)) {
            return [];
        }
        $known = array_map('strtolower', array_map('strval', $this->connection->fetchFirstColumn('SELECT template FROM s_core_templates')));
        $names = [];
        foreach (new DirectoryIterator($directory) as $entry) {
            $name = $entry->getFilename();
            if (!$entry->isDot() && $entry->isDir() && !str_starts_with($name, '.')
                && is_file($entry->getPathname() . '/Theme.php') && !\in_array(strtolower($name), $known, true)
            ) {
                $names[] = $name;
            }
        }
        sort($names);

        return $names;
    }

    public function template(int $id): Template
    {
        $template = $this->models->find(Template::class, $id);

        return $template instanceof Template ? $template : throw self::unknown();
    }

    /**
     * A theme that can be used: supported version and its files are there.
     */
    public function usable(int $id): Template
    {
        $template = $this->template($id);
        if ((int) $template->getVersion() !== self::VERSION) {
            throw ThemeProblem::conflict('theme_unsupported', 'This template was made for an older version and cannot be displayed.');
        }
        if (!$this->isAvailable($template)) {
            throw ThemeProblem::conflict('theme_missing', 'The files of the theme are missing.', ['themes' => [(string) $template->getTemplate()]]);
        }

        return $template;
    }

    /**
     * Themes whose files are missing although a shop uses them. The installer would delete their entries with all
     * settings.
     *
     * @return list<string>
     */
    public function missingInUse(): array
    {
        $names = [];
        $uses = $this->uses();
        /** @var Template $template */
        foreach ($this->models->getRepository(Template::class)->findBy(['version' => self::VERSION, 'pluginId' => null], ['template' => 'ASC']) as $template) {
            if (!$this->isAvailable($template) && ($uses[(int) $template->getId()] ?? []) !== []) {
                $names[] = (string) $template->getTemplate();
            }
        }

        return $names;
    }

    /**
     * Uses by main shops, also as theme of the documents; an entry of a language shop has no effect.
     *
     * @return array<int, list<ThemeUse>> by the id of the theme
     */
    public function uses(): array
    {
        $uses = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, template_id, document_template_id FROM s_core_shops WHERE main_id IS NULL ORDER BY `default` DESC, position, id') as $shop) {
            foreach (['storefront' => 'template_id', 'documents' => 'document_template_id'] as $kind => $column) {
                if ($shop[$column] !== null) {
                    $uses[(int) $shop[$column]][] = ['shopId' => (int) $shop['id'], 'shopName' => (string) $shop['name'], 'kind' => $kind];
                }
            }
        }

        return $uses;
    }

    /**
     * Active main shops that show the given theme or one that extends it.
     *
     * @return list<int>
     */
    public function shopsShowing(int $themeId): array
    {
        $parents = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, parent_id FROM s_core_templates') as $row) {
            $parents[(int) $row['id']] = $row['parent_id'] !== null ? (int) $row['parent_id'] : null;
        }
        $shopIds = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, template_id FROM s_core_shops WHERE active = 1 AND main_id IS NULL AND template_id IS NOT NULL ORDER BY `default` DESC, position, id') as $shop) {
            $current = (int) $shop['template_id'];
            for ($depth = 0; $depth <= \count($parents); ++$depth) {
                if ($current === $themeId) {
                    $shopIds[] = (int) $shop['id'];
                    break;
                }
                $current = $parents[$current] ?? null;
                if ($current === null) {
                    break;
                }
            }
        }

        return $shopIds;
    }

    /**
     * Full path, null if the plugin of the theme is gone.
     */
    public function directory(Template $template): ?string
    {
        try {
            return $this->paths->getDirectory($template);
        } catch (Throwable) {
            return null;
        }
    }

    public function isAvailable(Template $template): bool
    {
        $directory = $this->directory($template);

        return $directory !== null && is_file($directory . '/Theme.php');
    }

    public static function isBundled(string $key): bool
    {
        return \in_array(strtolower($key), array_map('strtolower', self::BUNDLED), true);
    }

    /**
     * The query of the classic list, so that plugins can change it as before.
     */
    private function query(): QueryBuilder
    {
        $builder = $this->models->createQueryBuilder();
        $fields = ['id', 'template', 'name', 'description', 'author', 'license', 'esi', 'style', 'emotion', 'version', 'pluginId', 'parentId'];
        $builder->select(array_map(static fn (string $field): string => \sprintf('template.%1$s as %1$s', $field), $fields))
            ->from(Template::class, 'template')
            ->addSelect('COUNT(elements.id) as hasConfig')
            ->leftJoin('template.elements', 'elements')
            ->orderBy('template.version', 'DESC')
            ->addOrderBy('template.name')
            ->groupBy('template.id');

        return $this->events->filter('Shopware_Theme_Listing_Query_Created', $builder);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, string>   $names
     * @param list<ThemeUse>       $uses
     * @param list<string>         $children
     *
     * @return ThemeRow
     */
    private function present(Template $template, array $row, array $names, array $uses, array $children): array
    {
        $key = (string) $template->getTemplate();
        $directory = $this->directory($template);
        $plugin = $template->getPlugin();
        $parentId = $row['parentId'] !== null ? (int) $row['parentId'] : null;
        $bundled = $plugin === null && self::isBundled($key);

        return [
            'id' => (int) $row['id'],
            'key' => $key,
            'name' => (string) $row['name'],
            'description' => (string) ($row['description'] ?? ''),
            'author' => (string) ($row['author'] ?? ''),
            'license' => (string) ($row['license'] ?? ''),
            'parentId' => $parentId,
            'parentName' => $parentId !== null ? $names[$parentId] ?? null : null,
            'bundled' => $bundled,
            'plugin' => $plugin !== null ? (string) ($plugin->getLabel() ?: $plugin->getName()) : null,
            'directory' => $directory !== null ? $this->relative($directory) : null,
            'available' => $directory !== null && is_file($directory . '/Theme.php'),
            'supported' => (int) $row['version'] === self::VERSION,
            'configurable' => (int) ($row['hasConfig'] ?? 0) > 0,
            'hasImage' => $directory !== null && is_file($directory . '/' . self::IMAGE),
            'usedBy' => $uses,
            'childNames' => $children,
            'deletable' => !$bundled && $plugin === null && $uses === [] && $children === [],
        ];
    }

    /**
     * Path below the installation; of a directory outside only the name.
     */
    private function relative(string $directory): string
    {
        $directory = (string) preg_replace('#[/\\\\]+#', '/', $directory);
        $root = rtrim(str_replace('\\', '/', $this->rootDirectory), '/') . '/';

        return str_starts_with($directory, $root) ? substr($directory, \strlen($root)) : basename($directory);
    }

    private static function unknown(): ProblemException
    {
        return ProblemException::notFound('Unknown theme.');
    }
}
