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

namespace Nuevo5\AdminApi\Emotion;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\TableUsageProvider;
use Nuevo5\AdminApi\Usage\UsageRule;

/**
 * Shopping worlds with a template: they need another one before the template can be deleted. Copies made for the
 * preview do not count.
 */
final class EmotionTemplateUsages
{
    public const TYPE = 'emotion-template';

    public static function create(Connection $connection): TableUsageProvider
    {
        return new TableUsageProvider($connection, self::TYPE, 's_emotion_templates', [
            new UsageRule('emotion', 'blocks', 'INNER JOIN s_emotion u ON u.template_id = r.id AND u.preview_id IS NULL', 'u.id', 'reassign'),
        ]);
    }
}
