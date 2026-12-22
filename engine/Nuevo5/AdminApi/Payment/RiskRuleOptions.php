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

namespace Nuevo5\AdminApi\Payment;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;

/**
 * Records and free text fields the values of risk rules name, each with the text for the user.
 *
 * @phpstan-type Option array{value: string, label: string}
 */
class RiskRuleOptions
{
    private const QUERIES = [
        RiskRule::CUSTOMER_GROUP => "SELECT groupkey, description FROM s_core_customergroups WHERE groupkey <> '' ORDER BY id",
        RiskRule::COUNTRY => "SELECT countryiso, countryname FROM s_core_countries WHERE countryiso <> '' ORDER BY active DESC, countryname",
        // The shop only knows active zones (sAdmin::sGetUserData)
        RiskRule::ZONE => 'SELECT name, name AS label FROM s_core_countries_areas WHERE active = 1 ORDER BY position, name',
        RiskRule::SHOP => 'SELECT id, name FROM s_core_shops ORDER BY main_id IS NOT NULL, position, name',
        RiskRule::CURRENCY => 'SELECT currency, name FROM s_core_currencies ORDER BY position, name',
    ];

    private const ATTRIBUTES = [
        RiskRule::ARTICLE_ATTRIBUTE => 's_articles_attributes',
        RiskRule::CUSTOMER_ATTRIBUTE => 's_user_attributes',
    ];

    /**
     * @var array<string, list<Option>>
     */
    private array $options = [];

    public function __construct(private readonly Connection $connection, private readonly CrudServiceInterface $attributes)
    {
    }

    /**
     * @return list<Option>
     */
    public function of(string $kind): array
    {
        return $this->options[$kind] ??= isset(self::ATTRIBUTES[$kind]) ? $this->columns(self::ATTRIBUTES[$kind]) : $this->records(self::QUERIES[$kind]);
    }

    public function label(string $kind, string $value): ?string
    {
        foreach ($this->of($kind) as $option) {
            if ($option['value'] === $value) {
                return $option['label'];
            }
        }

        return null;
    }

    public function category(string $id): ?string
    {
        $name = ctype_digit($id) ? $this->connection->fetchOne('SELECT description FROM s_categories WHERE id = ?', [(int) $id]) : false;

        return $name !== false ? (string) $name : null;
    }

    /**
     * @return list<Option>
     */
    private function records(string $query): array
    {
        $options = [];
        foreach ($this->connection->fetchAllKeyValue($query) as $value => $label) {
            $options[] = ['value' => (string) $value, 'label' => (string) $label !== '' ? (string) $label : (string) $value];
        }

        return $options;
    }

    /**
     * @return list<Option>
     */
    private function columns(string $table): array
    {
        $options = [];
        foreach ($this->attributes->getList($table) as $column) {
            if (!$column->isIdentifier()) {
                $name = (string) $column->getColumnName();
                $options[] = ['value' => $name, 'label' => (string) $column->getLabel() !== '' ? (string) $column->getLabel() : $name];
            }
        }

        return $options;
    }
}
