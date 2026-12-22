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

namespace Nuevo5\AdminApi\Voucher;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Usage\Usage;
use Nuevo5\AdminApi\Usage\UsageProvider;
use Shopware\Models\Newsletter\Container;
use Shopware_Components_Config;

/**
 * What stands against deleting a voucher: codes customers have redeemed or received, codes being created and
 * newsletters that are not sent yet. Free codes are deleted with the voucher, and the birthday e-mail is no longer sent.
 */
final class VoucherUsages implements UsageProvider
{
    public function __construct(private readonly Connection $connection, private readonly Shopware_Components_Config $config)
    {
    }

    public function recordType(): string
    {
        return 'voucher';
    }

    public function usages(array $ids): array
    {
        $usages = [];
        $types = [ArrayParameterType::INTEGER];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT voucherID, SUM(cashed = 1) AS redeemed, SUM(cashed = 0 AND userID IS NULL) AS free, COUNT(*) AS number
             FROM s_emarketing_voucher_codes WHERE voucherID IN (?) GROUP BY voucherID',
            [$ids],
            $types
        ) as $row) {
            $id = (int) $row['voucherID'];
            $redeemed = (int) $row['redeemed'];
            $free = (int) $row['free'];
            $reserved = (int) $row['number'] - $redeemed - $free;
            $inCart = $free > 0 ? VoucherCodeRuns::countInCart($this->connection, $id) : 0;
            foreach ([
                ['voucher-code-redeemed', $redeemed, Usage::EFFECT_BLOCKS],
                ['voucher-code-reserved', $reserved + $inCart, Usage::EFFECT_BLOCKS],
                ['voucher-code-free', $free - $inCart, Usage::EFFECT_REMOVES],
            ] as [$type, $count, $effect]) {
                if ($count > 0) {
                    $usages[$id][] = new Usage($type, $count, $effect, suggestion: $effect === Usage::EFFECT_BLOCKS ? Usage::SUGGEST_DEACTIVATE : null);
                }
            }
        }
        foreach ($this->connection->fetchFirstColumn(
            'SELECT voucher_id FROM ' . VoucherCodeRuns::TABLE . " WHERE voucher_id IN (?) AND status IN ('creating', 'removing')",
            [$ids],
            $types
        ) as $id) {
            $usages[(int) $id][] = new Usage('voucher-code-run', 1, Usage::EFFECT_BLOCKS);
        }
        foreach ($this->birthdayVouchers($ids) as $id) {
            $usages[$id][] = new Usage('voucher-birthday-mail', 1, Usage::EFFECT_REMOVES);
        }
        // status 0 and 1: draft and released
        foreach ($this->connection->fetchAllAssociative(
            'SELECT c.value AS id, COUNT(DISTINCT m.id) AS number FROM s_campaigns_containers c INNER JOIN s_campaigns_mailings m ON m.id = c.promotionID
             WHERE c.type = ? AND m.status < 2 AND c.value IN (?) GROUP BY c.value',
            [Container::TYPE_VOUCHER, array_map(strval(...), $ids)],
            [1 => ArrayParameterType::STRING]
        ) as $row) {
            $usages[(int) $row['id']][] = new Usage('newsletter', (int) $row['number'], Usage::EFFECT_BLOCKS, suggestion: Usage::SUGGEST_REASSIGN);
        }

        return $usages;
    }

    /**
     * The voucher whose codes the shop sends with the birthday e-mail, found by its order number as the cron job does.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function birthdayVouchers(array $ids): array
    {
        if ($this->connection->fetchOne("SELECT 1 FROM s_crontab WHERE action = 'birthday' AND active = 1") === false) {
            return [];
        }

        return array_map(intval(...), $this->connection->fetchFirstColumn(
            'SELECT id FROM s_emarketing_vouchers WHERE modus = 1 AND ordercode = ? AND id IN (?)',
            [(string) $this->config->get('birthdayVoucher', 'birthday'), $ids],
            [1 => ArrayParameterType::INTEGER]
        ));
    }
}
