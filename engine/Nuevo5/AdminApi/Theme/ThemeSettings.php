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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Shopware\Components\Theme\Service;
use Shopware\Models\Theme\Settings;

/**
 * How the CSS and JavaScript of all themes are made, "Settings" of the classic theme manager.
 *
 * @phpstan-type SettingsData array{forceCompile: bool, createSourceMap: bool, compressCss: bool, compressJs: bool, reloadSnippets: bool, changed: string}
 */
class ThemeSettings
{
    private const FIELDS = ['forceCompile', 'createSourceMap', 'compressCss', 'compressJs', 'reloadSnippets'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Service $service,
    ) {
    }

    /**
     * @return SettingsData
     */
    public function read(): array
    {
        $settings = $this->service->getSystemConfiguration();
        $settings = $settings instanceof Settings ? [] : (array) $settings;
        $values = [
            'forceCompile' => (bool) ($settings['forceCompile'] ?? false),
            'createSourceMap' => (bool) ($settings['createSourceMap'] ?? false),
            'compressCss' => (bool) ($settings['compressCss'] ?? true),
            'compressJs' => (bool) ($settings['compressJs'] ?? true),
            'reloadSnippets' => (bool) ($settings['reloadSnippets'] ?? false),
        ];

        return $values + ['changed' => ChangeGuard::fingerprint($values)];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return SettingsData
     */
    public function save(array $body): array
    {
        $this->connection->transactional(function () use ($body): void {
            $this->connection->fetchOne('SELECT id FROM s_core_theme_settings ORDER BY id LIMIT 1 FOR UPDATE');
            $body = ChangeGuard::check($this->read()['changed'], $body, 'The settings were changed in the meantime.');
            $fields = new BodyFields($body, self::FIELDS);
            $values = [];
            foreach (self::FIELDS as $name) {
                $values[$name] = $fields->flag($name);
            }
            $fields->assertValid();
            $this->service->saveSystemConfiguration($values);
        });

        return $this->read();
    }
}
