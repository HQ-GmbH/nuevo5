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

namespace Nuevo5\Components\Newsletter;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * Who gets a newsletter. The selection is stored as serialized PHP in s_campaigns_mailings.groups:
 * [customer group key => [...], ...], [recipient group id => [...], ...], [customer stream id => [...], ...]. The inner
 * values are numbers of the Ext JS backend without a meaning for sending.
 *
 * Customer groups count only customers of the shop of the newsletter, recipient groups and customer streams all.
 * Everybody needs an entry in s_campaigns_mailaddresses, which is removed when unsubscribing.
 *
 * @phpstan-type Selection array{customerGroups: list<string>, recipientGroups: list<int>, customerStreams: list<int>}
 */
class NewsletterRecipients
{
    /**
     * Column of s_campaigns_mailings: leave out addresses without a confirmed subscription
     */
    public const CONFIRMED_ONLY = 'nuevo5_confirmed_only';

    private const CONFIRMED = 'sc.double_optin_confirmed IS NOT NULL';

    private const FROM = 'FROM s_campaigns_mailaddresses sc
        LEFT JOIN s_user su ON sc.email = su.email
        LEFT JOIN s_customer_streams_mapping mapping ON mapping.customer_id = su.id';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return Selection
     */
    public static function decode(mixed $stored): array
    {
        $groups = \is_string($stored) && $stored !== '' ? @unserialize($stored, ['allowed_classes' => false]) : null;
        $keys = static fn (int $part): array => \is_array($groups) && \is_array($groups[$part] ?? null) ? array_keys($groups[$part]) : [];
        $ids = static fn (int $part): array => array_values(array_filter(array_map(intval(...), $keys($part)), static fn (int $id): bool => $id > 0));

        return ['customerGroups' => array_map(strval(...), $keys(0)), 'recipientGroups' => $ids(1), 'customerStreams' => $ids(2)];
    }

    /**
     * @param Selection $selection
     */
    public static function encode(array $selection): string
    {
        return serialize(array_map(
            static fn (array $keys): array => array_fill_keys($keys, ['0']),
            [$selection['customerGroups'], $selection['recipientGroups'], $selection['customerStreams']]
        ));
    }

    /**
     * Addresses that have not got the newsletter yet, each once. None if nobody knows any more who has it.
     *
     * @param Selection $selection
     * @param bool      $confirmedOnly leave out addresses without a confirmed subscription
     *
     * @return list<string>
     */
    public function open(int $newsletterId, array $selection, int $shopId, int $limit, bool $confirmedOnly = false): array
    {
        if ($selection === ['customerGroups' => [], 'recipientGroups' => [], 'customerStreams' => []]) {
            return [];
        }
        [$condition, $params, $types] = $this->condition($selection, $shopId);

        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT sc.email ' . self::FROM . ' WHERE sc.lastmailing != ? AND ' . $condition . ($confirmedOnly ? ' AND ' . self::CONFIRMED : '') . '
             AND NOT EXISTS (SELECT 1 FROM ' . NewsletterDeliveries::TABLE . ' d WHERE d.newsletter_id = ? AND d.email_hash = ' . \sprintf(NewsletterDeliveries::HASH, 'sc.email') . ')
             AND NOT EXISTS (SELECT 1 FROM ' . NewsletterDeliveries::SUMS . ' s WHERE s.newsletter_id = ?)
             GROUP BY sc.email LIMIT ' . max(1, $limit),
            [$newsletterId, ...$params, $newsletterId, $newsletterId],
            [ParameterType::INTEGER, ...$types, ParameterType::INTEGER, ParameterType::INTEGER]
        ));
    }

    /**
     * Number of addresses that get the newsletter, how many of them have not confirmed their subscription by e-mail, and
     * how many of the selection are left out for this reason.
     *
     * @param Selection $selection
     *
     * @return array{total: int, unconfirmed: int, excluded: int}
     */
    public function count(array $selection, int $shopId, bool $confirmedOnly = false): array
    {
        [$condition, $params, $types] = $this->condition($selection, $shopId);
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(DISTINCT sc.email) AS total, COUNT(DISTINCT IF(' . self::CONFIRMED . ', sc.email, NULL)) AS confirmed ' . self::FROM . ' WHERE ' . $condition,
            $params,
            $types
        );
        $total = (int) ($row['total'] ?? 0);

        $confirmed = (int) ($row['confirmed'] ?? 0);

        return $confirmedOnly
            ? ['total' => $confirmed, 'unconfirmed' => 0, 'excluded' => $total - $confirmed]
            : ['total' => $total, 'unconfirmed' => $total - $confirmed, 'excluded' => 0];
    }

    /**
     * @param Selection $selection
     *
     * @return array{0: string, 1: list<mixed>, 2: list<ArrayParameterType|ParameterType>}
     */
    private function condition(array $selection, int $shopId): array
    {
        $parts = [];
        $params = [];
        $types = [];
        if ($selection['customerGroups'] !== []) {
            $parts[] = '(su.language = ? AND su.customergroup IN (?))';
            array_push($params, (string) $shopId, $selection['customerGroups']);
            array_push($types, ParameterType::STRING, ArrayParameterType::STRING);
        }
        if ($selection['recipientGroups'] !== []) {
            $parts[] = 'sc.groupID IN (?)';
            $params[] = $selection['recipientGroups'];
            $types[] = ArrayParameterType::INTEGER;
        }
        if ($selection['customerStreams'] !== []) {
            $parts[] = 'mapping.stream_id IN (?)';
            $params[] = $selection['customerStreams'];
            $types[] = ArrayParameterType::INTEGER;
        }

        return ['(' . ($parts !== [] ? implode(' OR ', $parts) : '1 = 2') . ')', $params, $types];
    }
}
