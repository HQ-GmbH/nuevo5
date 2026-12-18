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
 * Verified purchases for product reviews (docs/ROADMAP.md, phase R8b, section 5b (3) UWG):
 * - s_articles_vote gets customer_id and order_id (foreign keys, set to NULL when the customer or the order is
 *   deleted) and verified_purchase (kept when the links are removed),
 * - table of used review tokens (one-time links in the rating reminder mail) and table for installation secrets,
 * - setting "who may write reviews" in the form "Artikelbewertungen" (per shop, default: everybody as before),
 * - option "verified" for the authenticity notice of R8 (migration 3030),
 * - one sentence about the verified links in the delivered rating reminder mail (only if unchanged by the operator).
 *
 * Existing reviews are not matched against orders (decision of the project lead, 2026-12-18).
 */
class Migrations_Migration3080 extends AbstractMigration
{
    public const MAIL_SENTENCE_DE = 'Hier finden Sie die Links zum Bewerten der von Ihnen gekauften Produkte.';

    public const MAIL_ADDITION_DE = ' Bewertungen über diese Links erhalten das Merkmal „Verifizierter Kauf“. Jeder Link gilt 30 Tage und einmal.';

    public const MAIL_SENTENCE_EN = 'Here you can find the links for rating the products you bought.';

    public const MAIL_ADDITION_EN = ' Reviews submitted via these links are marked as "Verified purchase". Each link is valid once for 30 days.';

    public function up($modus)
    {
        $this->addSql(<<<'SQL'
ALTER TABLE `s_articles_vote`
    ADD COLUMN `customer_id` INT(11) NULL DEFAULT NULL,
    ADD COLUMN `order_id` INT(11) NULL DEFAULT NULL,
    ADD COLUMN `verified_purchase` TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX `nuevo5_vote_customer` (`customer_id`),
    ADD INDEX `nuevo5_vote_order` (`order_id`),
    ADD INDEX `nuevo5_vote_verified` (`verified_purchase`),
    ADD CONSTRAINT `fk_nuevo5_vote_customer` FOREIGN KEY (`customer_id`) REFERENCES `s_user` (`id`) ON DELETE SET NULL ON UPDATE NO ACTION,
    ADD CONSTRAINT `fk_nuevo5_vote_order` FOREIGN KEY (`order_id`) REFERENCES `s_order` (`id`) ON DELETE SET NULL ON UPDATE NO ACTION
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_review_token_used` (
    `token_hash` CHAR(64) NOT NULL,
    `expires_at` DATETIME NOT NULL,
    `used_at` DATETIME NOT NULL,
    PRIMARY KEY (`token_hash`),
    KEY `expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addSql(<<<'SQL'
CREATE TABLE IF NOT EXISTS `s_nuevo5_secret` (
    `name` VARCHAR(64) NOT NULL,
    `value` VARCHAR(255) NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);

        $this->addRestrictionSetting();
        $this->addAuthenticityOption();
        $this->supplementMailTemplate();
    }

    private function addRestrictionSetting(): void
    {
        $this->addSql(<<<'SQL'
SET @formId = (SELECT id FROM s_core_config_forms WHERE name = 'Rating' LIMIT 1)
SQL);
        $options = serialize([
            'editable' => false,
            'store' => [
                ['all', 'Alle (auch Gäste)'],
                ['customers', 'Nur angemeldete Kunden'],
                ['buyers', 'Nur Käufer des Artikels'],
            ],
        ]);
        $this->addSql(sprintf(
            <<<'SQL'
INSERT INTO `s_core_config_elements` (`form_id`, `name`, `value`, `label`, `description`, `type`, `required`, `position`, `scope`, `options`)
SELECT @formId, 'nuevo5VoteRestriction', 's:3:"all";', 'Wer darf bewerten', %s, 'select', 0, 10, 1, %s
FROM DUAL WHERE @formId IS NOT NULL
SQL,
            $this->connection->quote('Alle: wie bisher, auch Gäste. Nur angemeldete Kunden: Gäste sehen einen Hinweis mit Link zur Anmeldung. Nur Käufer: angemeldete Kunden mit einer nicht stornierten Bestellung des Artikels (auch einer Variante). Über den Link der Erinnerungsmail dürfen Besteller in jedem Fall bewerten, auch ohne Kundenkonto. Bewertungen von Käufern erhalten immer das Merkmal „Verifizierter Kauf“.'),
            $this->connection->quote($options)
        ));
        $this->addSql(<<<'SQL'
SET @elementId = (SELECT id FROM s_core_config_elements WHERE name = 'nuevo5VoteRestriction' LIMIT 1)
SQL);
        $this->addSql(<<<'SQL'
INSERT INTO `s_core_config_element_translations` (`element_id`, `locale_id`, `label`, `description`)
SELECT @elementId, 2, 'Who may write reviews', 'All: as before, including guests. Logged-in customers only: guests see a notice with a link to the login. Buyers only: logged-in customers with a non-cancelled order of the article (or one of its variants). Via the link of the rating reminder mail, buyers may always write a review, even without customer account. Reviews of buyers are always marked as "Verified purchase".'
FROM DUAL WHERE @elementId IS NOT NULL
SQL);
    }

    /**
     * Adds the option "verified" to the authenticity notice of R8 (migration 3030), keeping the existing options.
     */
    private function addAuthenticityOption(): void
    {
        $options = serialize([
            'editable' => false,
            'store' => [
                ['none', 'Kein Hinweis anzeigen'],
                ['not_checked', 'Standardtext (Echtheit wird nicht geprüft)'],
                ['verified', 'Standardtext mit Kennzeichnung „Verifizierter Kauf“'],
                ['custom', 'Eigener Text'],
            ],
        ]);
        $this->addSql(sprintf(
            "UPDATE `s_core_config_elements` SET `options` = %s, `description` = %s WHERE `name` = 'nuevo5ReviewAuthenticityMode'",
            $this->connection->quote($options),
            $this->connection->quote('Hinweis nach § 5b Abs. 3 UWG, ob und wie die Echtheit der Kundenbewertungen sichergestellt wird. „Kennzeichnung Verifizierter Kauf“: sagt, dass nur gekennzeichnete Bewertungen nachweislich von Käufern stammen, die übrigen nicht geprüft sind und ältere Bewertungen kein Merkmal haben. „Eigener Text“ verwenden, wenn Bewertungen anders geprüft werden; der Text muss der tatsächlichen Praxis entsprechen.')
        ));
    }

    /**
     * Adds one sentence to the delivered rating reminder mail (sARTICLECOMMENT); templates changed by the operator
     * (dirty = 1) stay untouched. The links themselves carry the token without a template change (link_rating_tab).
     */
    private function supplementMailTemplate(): void
    {
        foreach (['content', 'contentHTML'] as $column) {
            $this->addSql(sprintf(
                "UPDATE `s_core_config_mails` SET `%s` = REPLACE(`%s`, %s, %s) WHERE `name` = 'sARTICLECOMMENT' AND (`dirty` = 0 OR `dirty` IS NULL) AND `%s` NOT LIKE %s",
                $column,
                $column,
                $this->connection->quote(self::MAIL_SENTENCE_DE),
                $this->connection->quote(self::MAIL_SENTENCE_DE . self::MAIL_ADDITION_DE),
                $column,
                $this->connection->quote('%Verifizierter Kauf%')
            ));
        }

        $statement = $this->connection->query(sprintf(
            "SELECT t.id, t.objectdata FROM s_core_translations t
             INNER JOIN s_core_config_mails m ON m.id = t.objectkey AND m.name = 'sARTICLECOMMENT'
             WHERE t.objecttype = 'config_mails' AND (t.dirty = 0 OR t.dirty IS NULL) AND t.objectdata LIKE %s",
            $this->connection->quote('%' . self::MAIL_SENTENCE_EN . '%')
        ));
        if ($statement === false) {
            return;
        }
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $data = unserialize((string) $row['objectdata'], ['allowed_classes' => false]);
            if (!\is_array($data)) {
                continue;
            }
            foreach ($data as $key => $value) {
                if (\is_string($value) && !str_contains($value, 'Verified purchase')) {
                    $data[$key] = str_replace(self::MAIL_SENTENCE_EN, self::MAIL_SENTENCE_EN . self::MAIL_ADDITION_EN, $value);
                }
            }
            $this->addSql(sprintf(
                'UPDATE s_core_translations SET objectdata = %s WHERE id = %d',
                $this->connection->quote(serialize($data)),
                (int) $row['id']
            ));
        }
    }
}
