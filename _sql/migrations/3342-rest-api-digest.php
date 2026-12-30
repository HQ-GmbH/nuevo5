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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * Basic setting "nuevo5RestApiDigest" in the form "Auth" (backend): whether the REST API accepts Digest besides Basic. Off
 * for new shops. On for existing shops, also those coming from Shopware 5, if a user has an API key, so that connected
 * programs go on working. Repeating the migration changes nothing.
 */
class Migrations_Migration3342 extends AbstractMigration
{
    public const SETTING = 'nuevo5RestApiDigest';

    public const LABEL_DE = 'Digest-Anmeldung an der REST-API erlauben';

    public const DESCRIPTION_DE = 'Nur einschalten, wenn ein angebundenes Programm sich sonst nicht anmelden kann, denn Digest nutzt ein veraltetes Verfahren (MD5). Empfohlen ist die Anmeldung mit Basic über HTTPS; sie funktioniert immer. Benutzername und API-Schlüssel bleiben gleich.';

    public const LABEL_EN = 'Allow Digest sign-in to the REST API';

    public const DESCRIPTION_EN = 'Switch this on only if a connected program cannot sign in otherwise, because Digest uses an outdated method (MD5). Recommended is Basic over HTTPS, which always works. User name and API key stay the same.';

    public function up($modus)
    {
        $setting = $this->connection->quote(self::SETTING);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT f.`id`, %1$s, %2$s, %3$s, %4$s, 'boolean', 0, 0, 0, NULL
FROM `s_core_config_forms` f
WHERE f.`name` = 'Auth'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_elements` e WHERE e.`name` = %1$s)
LIMIT 1
SQL,
            $setting,
            $modus === self::MODUS_INSTALL ? "'b:0;'" : "IF(EXISTS (SELECT 1 FROM `s_core_auth` a WHERE a.`apiKey` <> ''), 'b:1;', 'b:0;')",
            $this->connection->quote(self::LABEL_DE),
            $this->connection->quote(self::DESCRIPTION_DE)
        ));
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT e.`id`, l.`id`, %2$s, %3$s FROM `s_core_config_elements` e, `s_core_locales` l
WHERE e.`name` = %1$s AND l.`locale` = 'en_GB'
  AND NOT EXISTS (SELECT 1 FROM `s_core_config_element_translations` t WHERE t.`element_id` = e.`id` AND t.`locale_id` = l.`id`)
SQL,
            $setting,
            $this->connection->quote(self::LABEL_EN),
            $this->connection->quote(self::DESCRIPTION_EN)
        ));
    }
}
