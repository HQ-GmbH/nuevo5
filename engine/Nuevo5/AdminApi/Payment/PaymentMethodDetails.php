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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;

/**
 * Reads payment methods in the form of the API.
 *
 * @phpstan-import-type Surcharge from CountrySurcharges
 *
 * @phpstan-type Stored array{name: string, description: string, additionalDescription: string, active: bool, position: int, esdActive: bool, mobileInactive: bool, surcharge: float, debitPercent: float, countryIds: list<int>, shopIds: list<int>, countrySurcharges: list<Surcharge>, class: string, template: string, table: string, embedIFrame: string}
 * @phpstan-type Row array{pluginID: int|null, plugin: string|null, owner: 'core'|'own'|'plugin', action: string|null, surchargestring: string}
 */
class PaymentMethodDetails
{
    public const ATTRIBUTES = 's_core_paymentmeans_attributes';

    /**
     * Whose payment method it is, for the alias p: added by a plugin, by an administrator or part of nuevo5. New shops
     * have "sepa" with source 1, although it is part of nuevo5 and the shop looks it up by this name.
     */
    public const OWNER = "(CASE WHEN p.pluginID IS NOT NULL THEN 'plugin' WHEN p.source = 1 AND p.name <> 'sepa' THEN 'own' ELSE 'core' END)";

    /**
     * Active shipping methods the payment method p is chosen for. Without one it cannot be used for an order.
     */
    public const SHIPPING_METHODS = '(SELECT COUNT(DISTINCT d.id) FROM s_premium_dispatch_paymentmeans dp JOIN s_premium_dispatch d ON d.id = dp.dispatchID AND d.active = 1 WHERE dp.paymentID = p.id)';

    public const RISK_RULES = "(SELECT COUNT(*) FROM s_core_rulesets r WHERE r.paymentID = p.id AND r.rule1 <> '')";

    private const EXAMPLES = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributes,
        private readonly FallbackPayment $fallback,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id, AdminApiContext $context): array
    {
        ['fields' => $fields, 'row' => $row] = $this->stored($id);
        $attributes = $this->attributeValues($id, $context);
        $plugin = $row['owner'] === 'plugin';

        return ['id' => $id] + $fields + [
            'owner' => $row['owner'],
            'plugin' => $row['plugin'],
            'action' => (string) $row['action'],
            'lockedFields' => $plugin ? PaymentMethodInput::TECHNICAL : [],
            'deletable' => self::deletable($row),
            'fallbackShops' => $this->fallback->shops()[$id] ?? [],
            'shippingMethods' => [
                'count' => (int) $this->connection->fetchOne('SELECT ' . self::SHIPPING_METHODS . ' FROM s_core_paymentmeans p WHERE p.id = ?', [$id]),
                'examples' => array_map(strval(...), $this->connection->fetchFirstColumn(
                    'SELECT DISTINCT d.name FROM s_premium_dispatch_paymentmeans dp JOIN s_premium_dispatch d ON d.id = dp.dispatchID AND d.active = 1 WHERE dp.paymentID = ? ORDER BY d.name LIMIT ' . self::EXAMPLES,
                    [$id]
                )),
            ],
            'riskRuleCount' => (int) $this->connection->fetchOne('SELECT ' . self::RISK_RULES . ' FROM s_core_paymentmeans p WHERE p.id = ?', [$id]),
            'currency' => $this->currency(),
            'attributes' => (object) $attributes,
            'changed' => self::fingerprint($fields, $attributes),
        ];
    }

    /**
     * @return array{fields: Stored, row: Row}
     */
    public function stored(int $id, bool $lock = false): array
    {
        if ($lock && $this->connection->fetchOne('SELECT 1 FROM s_core_paymentmeans WHERE id = ? FOR UPDATE', [$id]) === false) {
            throw ProblemException::notFound('Unknown payment method.');
        }
        $row = $this->connection->fetchAssociative('SELECT p.*, c.label AS plugin, ' . self::OWNER . ' AS owner FROM s_core_paymentmeans p LEFT JOIN s_core_plugins c ON c.id = p.pluginID WHERE p.id = ?', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown payment method.');
        }
        $ids = fn (string $sql): array => array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$id]));

        return [
            'fields' => [
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'additionalDescription' => (string) $row['additionaldescription'],
                'active' => (int) $row['active'] === 1,
                'position' => (int) $row['position'],
                'esdActive' => (int) $row['esdactive'] === 1,
                'mobileInactive' => (int) $row['mobile_inactive'] === 1,
                'surcharge' => (float) $row['surcharge'],
                'debitPercent' => (float) $row['debit_percent'],
                'countryIds' => $ids('SELECT DISTINCT countryID FROM s_core_paymentmeans_countries WHERE paymentID = ? ORDER BY countryID'),
                'shopIds' => $ids('SELECT DISTINCT subshopID FROM s_core_paymentmeans_subshops WHERE paymentID = ? ORDER BY subshopID'),
                'countrySurcharges' => CountrySurcharges::parse((string) $row['surchargestring']),
                'class' => (string) $row['class'],
                'template' => (string) $row['template'],
                'table' => (string) $row['table'],
                'embedIFrame' => (string) $row['embediframe'],
            ],
            'row' => [
                'pluginID' => $row['pluginID'] !== null ? (int) $row['pluginID'] : null,
                'plugin' => $row['plugin'] !== null ? (string) $row['plugin'] : null,
                'owner' => match ($row['owner']) {
                    'plugin' => 'plugin',
                    'own' => 'own',
                    default => 'core',
                },
                'action' => $row['action'] !== null ? (string) $row['action'] : null,
                'surchargestring' => (string) $row['surchargestring'],
            ],
        ];
    }

    /**
     * Only payment methods an administrator has added; those of nuevo5 and of plugins can be switched off.
     *
     * @param Row $row
     */
    public static function deletable(array $row): bool
    {
        return $row['owner'] === 'own';
    }

    /**
     * @param Stored               $fields
     * @param array<string, mixed> $attributes
     */
    public static function fingerprint(array $fields, array $attributes): string
    {
        return ChangeGuard::fingerprint($fields + ['attributes' => $attributes]);
    }

    /**
     * @return array<string, mixed>
     */
    public function attributeValues(int $id, AdminApiContext $context): array
    {
        return $this->attributes->values(self::ATTRIBUTES, $id, $this->attributeFields($context));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * Currency of the surcharges; the shop converts them.
     */
    public function currency(): string
    {
        $code = $this->connection->fetchOne('SELECT currency FROM s_core_currencies ORDER BY standard DESC, position, id LIMIT 1');

        return \is_string($code) ? $code : 'EUR';
    }
}
