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
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Theme\Service;

/**
 * Gives a main shop another theme. The design is compiled before the shop changes over; if that fails, the shop keeps
 * its theme.
 */
class ThemeAssignment
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ThemeCatalog $catalog,
        private readonly Service $service,
        private readonly ThemeChange $change,
    ) {
    }

    /**
     * @param array<string, mixed> $body {"themeId": 5, "changed": "…", "force": false}
     *
     * @return array{compiledShopIds: list<int>, cachesCleared: bool}
     */
    public function assign(int $shopId, array $body): array
    {
        return $this->change->run(function () use ($shopId, $body): array {
            $shop = $this->connection->fetchAssociative('SELECT main_id, active, template_id FROM s_core_shops WHERE id = ? FOR UPDATE', [$shopId]);
            if ($shop === false) {
                throw ProblemException::notFound('Unknown shop.');
            }
            if ($shop['main_id'] !== null) {
                throw ThemeProblem::conflict('language_shop', 'A language shop has the theme of its main shop.', ['mainShopId' => (int) $shop['main_id']]);
            }
            $current = $shop['template_id'] !== null ? (int) $shop['template_id'] : null;
            $body = ChangeGuard::check(ThemeCatalog::assignmentFingerprint($current), $body, 'The theme of the shop was changed in the meantime.');
            $fields = new BodyFields($body, ['themeId']);
            $themeId = $fields->id('themeId', true);
            $fields->assertValid();
            \assert($themeId !== null);
            // Nobody can delete the theme until this is saved
            $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE id = ? FOR UPDATE', [$themeId]);
            $this->catalog->usable($themeId);

            $this->service->assignShopTemplate($shopId, $themeId);

            // An inactive shop has no visitors who would wait
            return (bool) $shop['active'] ? [$shopId] : [];
        });
    }
}
