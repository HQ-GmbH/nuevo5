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

namespace Nuevo5\AdminApi\Partner;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shop\ShopAddress;
use Nuevo5\AdminApi\Shop\ShopReader;

/**
 * Reads a partner in the form of the API.
 */
class PartnerDetails
{
    public const ATTRIBUTES = 's_emarketing_partner_attributes';

    /**
     * Net turnover of an order "o" without shipping costs, in the default currency of the shop
     */
    public const NET_AMOUNT = '((o.invoice_amount_net - o.invoice_shipping_net) / COALESCE(NULLIF(o.currencyFactor, 0), 1))';

    /**
     * Orders that do not count: carts that were not finished and cancelled orders
     */
    public const COUNTED = 'o.status NOT IN (-1, 4)';

    /**
     * Currency of the turnover: that of the default shop
     */
    public const CURRENCY = '(SELECT cu.currency FROM s_core_shops cs INNER JOIN s_core_currencies cu ON cu.id = cs.currency_id WHERE cs.`default` = 1 LIMIT 1)';

    /**
     * Column by field
     */
    private const TEXT_COLUMNS = [
        'company' => 'company', 'trackingCode' => 'idcode', 'contact' => 'contact', 'street' => 'street', 'zipCode' => 'zipcode', 'city' => 'city',
        'country' => 'country', 'phone' => 'phone', 'fax' => 'fax', 'email' => 'email', 'web' => 'web', 'profile' => 'profil',
    ];

    public function __construct(
        private readonly Connection $connection,
        private readonly AttributeForm $attributes,
        private readonly ShopReader $shops,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id, AdminApiContext $context): array
    {
        $row = $this->row($id);
        $fields = self::fields($row);

        return ['id' => $id] + $fields + [
            'date' => \is_string($row['datum']) && !str_starts_with($row['datum'], '0000') ? $row['datum'] : null,
            // With this code, cancelled ones as well: they lose the partner when the code changes
            'orderCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order o WHERE o.partnerID = ? AND o.status <> -1', [(string) $row['idcode']]),
            'links' => $this->links((string) $row['idcode']),
            'attributes' => (object) $this->attributes->values(self::ATTRIBUTES, $id, $this->attributeFields($context)),
            'changed' => $this->fingerprint($row),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function row(int $id, bool $lock = false): array
    {
        return $this->connection->fetchAssociative('SELECT * FROM s_emarketing_partner WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id])
            ?: throw ProblemException::notFound('Unknown partner.');
    }

    /**
     * Editable fields of a stored row.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, string|int|float|bool|null>
     */
    public static function fields(array $row): array
    {
        $fields = [];
        foreach (self::TEXT_COLUMNS as $name => $column) {
            $text = trim((string) $row[$column]);
            $fields[$name] = $text !== '' ? $text : null;
        }

        return $fields + [
            'active' => (int) $row['active'] === 1,
            'percent' => (float) $row['percent'],
            'cookieLifeTime' => (int) $row['cookielifetime'],
            'customerId' => (int) $row['userID'] > 0 ? (int) $row['userID'] : null,
        ];
    }

    /**
     * Value of "changed": the editable fields with the free text fields.
     *
     * @param array<string, mixed> $row
     */
    public function fingerprint(array $row): string
    {
        $attributes = $this->connection->fetchAssociative('SELECT * FROM ' . self::ATTRIBUTES . ' WHERE partnerID = ?', [(int) $row['id']]) ?: [];
        unset($attributes['id'], $attributes['partnerID']);

        // A missing row is the same as one without values
        return ChangeGuard::fingerprint(self::fields($row) + ['attributes' => array_filter($attributes, static fn (mixed $value): bool => $value !== null)]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attributeFields(AdminApiContext $context): array
    {
        return $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
    }

    /**
     * Address the partner uses, for every active shop with a host; the default shop first.
     *
     * @return list<array{shopId: int, shop: string, url: string}>
     */
    private function links(string $code): array
    {
        $shops = $this->shops->all();
        $links = [];
        foreach ($shops as $id => $shop) {
            $main = $shop->mainId !== null ? $shops[$shop->mainId] ?? null : null;
            $url = $shop->active && ($shop->mainId === null || $main?->active === true) ? ShopAddress::url($shop, $main) : null;
            if ($url !== null) {
                $link = ['shopId' => $id, 'shop' => $shop->name, 'url' => $url . '?sPartner=' . rawurlencode($code)];
                if ($shop->default) {
                    array_unshift($links, $link);
                } else {
                    $links[] = $link;
                }
            }
        }

        return $links;
    }
}
