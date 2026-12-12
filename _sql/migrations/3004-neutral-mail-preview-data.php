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
 * Sample data of the mail templates (s_core_config_mails.context) is used for the preview and the test mail
 * in the backend. The delivered sample data contained product image URLs on www.shopwaredemo.de, so the
 * preview loaded images from an external host, and the test company "shopware AG".
 *
 * The context is a serialized PHP array, so the values are replaced in the unserialized array and the array is
 * serialized again (a plain SQL REPLACE would break the string lengths). Only these exact values in the
 * delivered mail templates are changed; a context that was overwritten by a real mail stays untouched unless it
 * still contains exactly these values.
 */
class Migrations_Migration3004 extends AbstractMigration
{
    public const DEMO_IMAGE_URL = 'https://www.shopwaredemo.de/media/image/e3/46/f9/SW10153_200x200.jpg';

    /**
     * Placeholder image of the Responsive theme, relative to the shop root: no external host is loaded.
     */
    public const LOCAL_IMAGE_PATH = '/themes/Frontend/Responsive/frontend/_public/src/img/no-picture.jpg';

    public const DEMO_COMPANY = 'shopware AG';

    public const SAMPLE_COMPANY = 'Muster GmbH';

    public const MAIL_NAMES = [
        'sORDER',
        'sARTICLECOMMENT',
        'sORDERDOCUMENTS',
        'document_invoice',
        'document_delivery_note',
        'document_credit',
        'document_cancellation',
    ];

    public function up($modus)
    {
        $names = implode(', ', array_map([$this->connection, 'quote'], self::MAIL_NAMES));
        $statement = $this->connection->query(
            "SELECT id, context FROM s_core_config_mails WHERE `name` IN ($names) AND (context LIKE '%shopwaredemo.de%' OR context LIKE '%shopware AG%')"
        );
        if ($statement === false) {
            throw new RuntimeException('Could not read the mail templates.');
        }

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $context = self::neutralizeContext((string) $row['context']);
            if ($context === null) {
                continue;
            }

            $this->addSql(sprintf(
                'UPDATE s_core_config_mails SET context = %s WHERE id = %d AND context = %s',
                $this->connection->quote($context),
                (int) $row['id'],
                $this->connection->quote((string) $row['context'])
            ));
        }
    }

    /**
     * Returns the serialized context with neutral sample values, or null if nothing has to be changed.
     */
    public static function neutralizeContext(string $serialized): ?string
    {
        $context = @unserialize($serialized, ['allowed_classes' => false]);
        if (!\is_array($context)) {
            return null;
        }

        $neutral = self::neutralizeValues($context, '');
        if ($neutral === $context) {
            return null;
        }

        return serialize($neutral);
    }

    /**
     * @param array<mixed>|scalar|object|null $value
     * @param int|string                      $key
     *
     * @return array<mixed>|scalar|object|null
     */
    private static function neutralizeValues($value, $key)
    {
        if (\is_array($value)) {
            foreach ($value as $childKey => $child) {
                $value[$childKey] = self::neutralizeValues($child, $childKey);
            }

            return $value;
        }

        if (!\is_string($value)) {
            return $value;
        }

        if ($value === self::DEMO_COMPANY && \is_string($key) && substr($key, -7) === 'company') {
            return self::SAMPLE_COMPANY;
        }

        return str_replace(self::DEMO_IMAGE_URL, self::LOCAL_IMAGE_PATH, $value);
    }
}
