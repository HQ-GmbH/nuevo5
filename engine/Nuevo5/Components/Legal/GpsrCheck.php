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

namespace Nuevo5\Components\Legal;

use Doctrine\DBAL\Connection;

/**
 * Finds active articles whose manufacturer lacks the details required by Art. 19 of Regulation (EU) 2023/988
 * (GPSR): postal address and electronic address of the manufacturer and, if the manufacturer is not established in the
 * Union, name, address and electronic address of the responsible person. The name falls back to the manufacturer name.
 *
 * Only reports; nothing is blocked (docs/ROADMAP.md, phase R4).
 */
final class GpsrCheck
{
    public const FROM = 's_articles a
        LEFT JOIN s_articles_details d ON d.id = a.main_detail_id
        LEFT JOIN s_articles_supplier s ON s.id = a.supplierID
        LEFT JOIN s_articles_supplier_attributes sa ON sa.supplierID = s.id';

    public const NO_MANUFACTURER = 's.id IS NULL';

    public const NO_ADDRESS = "COALESCE(TRIM(sa.nuevo5_gpsr_address), '') = ''";

    public const NO_EMAIL = "COALESCE(TRIM(sa.nuevo5_gpsr_email), '') = ''";

    public const NO_RESPONSIBLE_PERSON = "(COALESCE(sa.nuevo5_gpsr_outside_eu, 0) = 1 AND (COALESCE(TRIM(sa.nuevo5_gpsr_rp_name), '') = '' OR COALESCE(TRIM(sa.nuevo5_gpsr_rp_address), '') = '' OR COALESCE(TRIM(sa.nuevo5_gpsr_rp_email), '') = ''))";

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * SQL condition: the article lacks at least one required detail.
     */
    public static function anyMissing(): string
    {
        return '(' . implode(' OR ', [self::NO_MANUFACTURER, self::NO_ADDRESS, self::NO_EMAIL, self::NO_RESPONSIBLE_PERSON]) . ')';
    }

    /**
     * True if the option "show manufacturer details" is on in any shop (or by default).
     */
    public function isActive(): bool
    {
        return $this->isSwitchedOn('nuevo5GpsrActive');
    }

    /**
     * True if a switch of the form "Rechtliche Produktinformationen" (e.g. "nuevo5GuaranteeLabelActive") is on in any
     * shop (or by default).
     */
    public function isSwitchedOn(string $element): bool
    {
        /** @var list<array{value: string|null, shop_value: string|null}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT e.value, v.value AS shop_value FROM s_core_config_elements e
             LEFT JOIN s_core_config_values v ON v.element_id = e.id
             WHERE e.name = ?',
            [$element]
        );
        foreach ($rows as $row) {
            $value = $row['shop_value'] ?? $row['value'];
            if (\is_string($value) && @unserialize($value, ['allowed_classes' => false]) === true) {
                return true;
            }
        }

        return false;
    }

    public function countArticles(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::FROM . ' WHERE a.active = 1 AND ' . self::anyMissing());
    }

    public function countManufacturers(): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COUNT(DISTINCT s.id) FROM ' . self::FROM . ' WHERE a.active = 1 AND s.id IS NOT NULL AND ' . self::anyMissing()
        );
    }

    /**
     * @return list<array{articleId: int, number: string|null, name: string, manufacturerId: int|null, manufacturer: string|null, missing: list<string>}>
     */
    public function findArticles(int $limit = 500): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT a.id, d.ordernumber, a.name, s.id AS supplier_id, s.name AS supplier_name,
                ' . self::NO_MANUFACTURER . ' AS no_manufacturer, ' . self::NO_ADDRESS . ' AS no_address,
                ' . self::NO_EMAIL . ' AS no_email, ' . self::NO_RESPONSIBLE_PERSON . ' AS no_rp
             FROM ' . self::FROM . ' WHERE a.active = 1 AND ' . self::anyMissing() . ' ORDER BY a.id LIMIT ' . max(1, $limit)
        );

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'articleId' => (int) $row['id'],
                'number' => $row['ordernumber'] !== null ? (string) $row['ordernumber'] : null,
                'name' => (string) $row['name'],
                'manufacturerId' => $row['supplier_id'] !== null ? (int) $row['supplier_id'] : null,
                'manufacturer' => $row['supplier_name'] !== null ? (string) $row['supplier_name'] : null,
                'missing' => self::missing($row),
            ];
        }

        return $result;
    }

    /**
     * Missing details of one article with the same conditions as the overview, also for inactive articles (the
     * article page shows the hint before the article goes online). Null for an unknown article.
     *
     * @return list<string>|null some of "manufacturer", "address", "email", "responsiblePerson"
     */
    public function missingForArticle(int $articleId): ?array
    {
        /** @var array<string, mixed>|false $row */
        $row = $this->connection->fetchAssociative(
            'SELECT ' . self::NO_MANUFACTURER . ' AS no_manufacturer, ' . self::NO_ADDRESS . ' AS no_address,
                ' . self::NO_EMAIL . ' AS no_email, ' . self::NO_RESPONSIBLE_PERSON . ' AS no_rp
             FROM ' . self::FROM . ' WHERE a.id = ?',
            [$articleId]
        );

        return $row === false ? null : self::missing($row);
    }

    /**
     * Names of the missing details of one row with the flags no_manufacturer, no_address, no_email, no_rp.
     *
     * @param array<string, mixed> $row
     *
     * @return list<string> some of "manufacturer", "address", "email", "responsiblePerson"
     */
    public static function missing(array $row): array
    {
        $missing = [];
        foreach (['no_manufacturer' => 'manufacturer', 'no_address' => 'address', 'no_email' => 'email', 'no_rp' => 'responsiblePerson'] as $flag => $name) {
            if ((int) ($row[$flag] ?? 0) === 1) {
                $missing[] = $name;
            }
        }

        return $missing;
    }
}
