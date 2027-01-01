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

namespace Shopware\Tests\Functional\Traits;

use Doctrine\DBAL\Connection;

/**
 * For tests of the nuevo5 demo data beside the old ones of the CI (_sql/demo).
 */
trait OldDemoDataBehaviour
{
    /**
     * Two old shopping worlds name a blog post that does not exist (ID 17). Depending on the tests before, the post of
     * the nuevo5 demo data gets this ID and would be in use. To be called in a transaction.
     */
    private static function deleteSelectionOfMissingBlogPost(Connection $connection): void
    {
        $connection->executeStatement("DELETE v FROM s_emotion_element_value v INNER JOIN s_library_component_field f ON f.id = v.fieldID WHERE f.name = 'blog_entry_selection'");
    }
}
