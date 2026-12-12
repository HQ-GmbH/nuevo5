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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Help links and legal notices in the backend:
 * - "Onlinehilfe aufrufen" pointed to the documentation of shopware AG (Shopware 5 pages no longer available);
 *   it now opens the help section of this project.
 * - Snippets with links to Shopware 5 documentation that returns HTTP 404 point to this project, links to the
 *   Shopware 5 developer documentation point to its public archive (shopware5/devdocs). Only snippets that were
 *   not edited by the shop operator (dirty = 0) are changed.
 * - Footer of the "About" dialog: copyright of shopware AG and of the contributors of this project.
 */
class Migrations_Migration3001 extends AbstractMigration
{
    public const PROJECT_HELP_URL = 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems';

    /**
     * Longest URLs first, so that more specific links are replaced before their prefixes.
     */
    private const LINK_REPLACEMENTS = [
        'https://docs.shopware.com/en/shopware-5-en/tutorials-and-faq/plugin-licenses-questions-and-answers' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/de/shopware-5-de/einstellungen/cache-performance-modul#http-cache' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/de/shopware-5-de/erste-schritte/shopware-account#shop-hinzufuegen' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/de/shopware-5-de/tutorials-und-faq/shopware-plugin-lizenzen-faq' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/en/shopware-5-en/settings/cache-performance-module#http-cache' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/en/shopware-5-en/first-steps/shopware-account#link-your-shop' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://developers.shopware.com/sysadmins-guide/shopware-5-performance-for-sysadmins/' => 'https://github.com/shopware5/devdocs/blob/main/source/sysadmins-guide/shopware-5-performance-for-sysadmins/index.md',
        'https://docs.shopware.com/de/shopware-5-de/einstellungen/cache-performance-modul' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/en/shopware-5-en/settings/cache-performance-module' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/de/shopware-5-de/einstellungen/plugin-manager' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/en/shopware-5-en/settings/plugin-manager' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://developers.shopware.com/designers-guide/backend-icons/' => 'https://github.com/shopware5/devdocs/tree/main/source/designers-guide/backend-icons',
        'https://docs.shopware.com/de/shopware-5-de' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
        'https://docs.shopware.com/en/shopware-5-en' => 'https://github.com/HQ-GmbH/nuevo5#fragen-und-probleme--questions-and-problems',
    ];

    /**
     * Only the core snippet namespaces that contain these links; plugin snippets stay untouched.
     */
    private const SNIPPET_NAMESPACES = [
        'backend/content_type_manager/main',
        'backend/first_run_wizard/main',
        'backend/performance/main',
        'backend/plugin_manager/exceptions',
        'backend/plugin_manager/translation',
    ];

    public function up($modus)
    {
        $this->addSql(sprintf(
            "UPDATE s_core_menu SET onclick = 'window.open(\\'%s\\')' WHERE `name` = 'Onlinehilfe aufrufen'",
            self::PROJECT_HELP_URL
        ));

        $namespaces = "'" . implode("', '", self::SNIPPET_NAMESPACES) . "'";
        foreach (self::LINK_REPLACEMENTS as $old => $new) {
            $this->addSql(sprintf(
                "UPDATE s_core_snippets SET `value` = REPLACE(`value`, '%s', '%s') WHERE `namespace` IN (%s) AND `value` LIKE '%%%s%%' AND (`dirty` = 0 OR `dirty` IS NULL)",
                $old,
                $new,
                $namespaces,
                $old
            ));
        }

        $footers = [
            'Copyright &copy; shopware AG. All rights reserved.' => '&copy; shopware AG and contributors &middot; Modifications &copy; HQ GmbH and contributors',
            'Copyright &copy; shopware AG. Alle Rechte reserviert.' => '&copy; shopware AG und Mitwirkende &middot; Änderungen &copy; HQ GmbH und Mitwirkende',
        ];
        foreach ($footers as $old => $new) {
            $this->addSql(sprintf(
                "UPDATE s_core_snippets SET `value` = '%s' WHERE `namespace` = 'backend/index/controller/main' AND `name` = 'about/footer' AND `value` = '%s' AND (`dirty` = 0 OR `dirty` IS NULL)",
                $new,
                $old
            ));
        }
    }
}
