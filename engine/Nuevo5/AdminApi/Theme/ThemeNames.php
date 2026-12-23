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

use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Service;
use Shopware\Models\Shop\Template;

/**
 * Names of themes for people. The stored name can be the placeholder of a text snippet ("__theme_name__"), which
 * several themes have in common; never show s_core_templates.name directly.
 */
class ThemeNames
{
    public function __construct(private readonly ModelManager $models, private readonly Service $service)
    {
    }

    /**
     * In the language of the user; without the text snippet the name of the folder.
     */
    public function name(Template $theme): string
    {
        return self::readable(
            (string) $this->service->translateTheme($theme, ['name' => $theme->getName(), 'description' => '', 'author' => '', 'license' => ''])['name'],
            (string) $theme->getTemplate()
        );
    }

    public function byId(int $id): ?string
    {
        $theme = $this->models->find(Template::class, $id);

        return $theme instanceof Template ? $this->name($theme) : null;
    }

    /**
     * All themes, sorted by name.
     *
     * @return list<array{id: int, name: string, directory: string}>
     */
    public function all(): array
    {
        $themes = array_map(
            fn (Template $theme): array => ['id' => (int) $theme->getId(), 'name' => $this->name($theme), 'directory' => (string) $theme->getTemplate()],
            array_values($this->models->getRepository(Template::class)->findAll())
        );
        usort($themes, static fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['id']] <=> [mb_strtolower($b['name']), $b['id']]);

        return $themes;
    }

    /**
     * @param string $name      already translated
     * @param string $directory folder of the theme
     */
    public static function readable(string $name, string $directory): string
    {
        return $name === '' || (str_starts_with($name, '__') && str_ends_with($name, '__')) ? $directory : $name;
    }
}
