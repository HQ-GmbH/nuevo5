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

namespace Nuevo5\AdminApi\Newsletter;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Newsletter\NewsletterDeliveries;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Nuevo5\Components\Newsletter\NewsletterTracking;
use Shopware\Models\Newsletter\Container;

/**
 * Reads a newsletter in the form of the API. Its text is the first text container; all containers in their order:
 * {@see NewsletterElements}.
 *
 * @phpstan-import-type Selection from NewsletterRecipients
 * @phpstan-import-type Element from NewsletterElements
 */
class NewsletterDetails
{
    public const DRAFT = 'draft';

    /**
     * Withdrawn after some recipients had it already
     */
    public const PAUSED = 'paused';

    public const SCHEDULED = 'scheduled';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    /**
     * Orders that came by a link of a newsletter, without cancelled ones and carts that were not ordered
     */
    private const ORDERS = 'SELECT partnerID, COUNT(*) AS orders, SUM((invoice_amount_net - invoice_shipping_net) / IF(currencyFactor > 0, currencyFactor, 1)) AS revenue
        FROM s_order WHERE partnerID IN (?) AND status NOT IN (4, -1) GROUP BY partnerID';

    public function __construct(
        private readonly Connection $connection,
        private readonly NewsletterDeliveries $deliveries,
        private readonly NewsletterRuns $runs,
        private readonly NewsletterTracking $tracking,
        private readonly NewsletterElements $elements,
    ) {
    }

    /**
     * SQL of the status of a newsletter "m". In the column "status" 0 is a draft, 1 released and 2 finished; -1 marks
     * copies the Ext JS backend makes for its preview. The term is compared with the time of PHP, the clock of the
     * database may have another time zone.
     */
    public static function statusSql(): string
    {
        return \sprintf("(CASE WHEN m.status = 2 THEN 'sent'
            WHEN m.status = 1 AND m.timed_delivery > '%s' THEN 'scheduled'
            WHEN m.status = 1 THEN 'sending'
            WHEN EXISTS (SELECT 1 FROM " . NewsletterDeliveries::TABLE . " nd WHERE nd.newsletter_id = m.id) THEN 'paused'
            ELSE 'draft' END)", date('Y-m-d H:i:s'));
    }

    /**
     * @return array<string, mixed>
     */
    public function load(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT m.*, ' . self::statusSql() . ' AS state FROM s_campaigns_mailings m WHERE m.id = ? AND m.status >= 0', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown newsletter.');
        }
        $counts = $this->deliveries->counts($id);
        $isKnown = $row['state'] !== self::SENT || array_sum($counts) > 0;

        $fields = $this->fields($row);

        return ['id' => $id] + $fields + [
            'status' => (string) $row['state'],
            'createdOn' => self::date($row['datum']),
            'otherContents' => array_values(array_map(static fn (array $element): string => $element['kind'], array_filter($fields['elements'], static fn (array $element): bool => $element['type'] === NewsletterElements::OTHER))),
            'run' => $this->runs->latest($id),
            'statistics' => [
                'recipients' => (int) $row['recipients'],
                // Newsletters finished before the deliveries were recorded have no numbers
                'deliveries' => $isKnown ? $counts : null,
                'summedAt' => $this->deliveries->summedAt($id),
                'read' => (int) $row['read'],
                'clicked' => (int) $row['clicked'],
                'tracking' => $this->tracking->isEnabled(),
            ] + ($this->orders([$id])[$id] ?? ['orders' => 0, 'revenue' => 0.0]),
            'changed' => $this->fingerprint($row),
        ];
    }

    /**
     * Editable fields of a stored row.
     *
     * @param array<string, mixed> $row
     *
     * @return array{subject: string, headline: string, content: string, senderMail: string, senderName: string, plainText: bool, published: bool, templateId: int, shopId: int, customerGroup: string, scheduledAt: string|null, confirmedOnly: bool, customerGroups: list<string>, recipientGroups: list<int>, customerStreams: list<int>, elements: list<Element>}
     */
    public function fields(array $row): array
    {
        $text = $this->text((int) $row['id']);

        return [
            'subject' => (string) $row['subject'],
            'headline' => $text['headline'] ?? '',
            'content' => $text['html'] ?? '',
            'senderMail' => (string) $row['sendermail'],
            'senderName' => (string) $row['sendername'],
            'plainText' => (int) $row['plaintext'] === 1,
            'published' => (int) $row['publish'] === 1,
            'templateId' => (int) $row['templateID'],
            'shopId' => (int) $row['languageID'],
            'customerGroup' => (string) $row['customergroup'],
            'scheduledAt' => self::time($row['timed_delivery']),
            'confirmedOnly' => (int) $row[NewsletterRecipients::CONFIRMED_ONLY] === 1,
            'elements' => $this->elements->load((int) $row['id'], $text['id'] ?? null),
        ] + NewsletterRecipients::decode($row['groups']);
    }

    /**
     * Values of a new newsletter that were not sent.
     *
     * @return array{headline: string, content: string, senderName: string, plainText: bool, published: bool, templateId: int, shopId: int, customerGroup: string, scheduledAt: null, confirmedOnly: bool, elements: list<Element>}
     */
    public function defaults(): array
    {
        $shop = $this->connection->fetchAssociative('SELECT s.id, g.groupkey FROM s_core_shops s LEFT JOIN s_core_customergroups g ON g.id = s.customer_group_id WHERE s.`default` = 1 LIMIT 1');

        return [
            'headline' => '',
            'content' => '',
            'senderName' => '',
            'plainText' => false,
            'published' => false,
            'templateId' => (int) $this->connection->fetchOne('SELECT id FROM s_campaigns_templates ORDER BY id LIMIT 1'),
            'shopId' => (int) ($shop['id'] ?? 1),
            'customerGroup' => (string) ($shop['groupkey'] ?? 'EK'),
            'scheduledAt' => null,
            'confirmedOnly' => true,
            'elements' => NewsletterElements::NONE,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    public function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint($this->fields($row));
    }

    /**
     * Container with the text of the newsletter.
     *
     * @return array{id: int, headline: string, html: string}|null
     */
    public function text(int $id): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT c.id, h.headline, h.html FROM s_campaigns_containers c INNER JOIN s_campaigns_html h ON h.parentID = c.id
             WHERE c.promotionID = ? AND c.type = ? ORDER BY c.position, c.id LIMIT 1',
            [$id, Container::TYPE_TEXT]
        );

        return $row !== false ? ['id' => (int) $row['id'], 'headline' => (string) $row['headline'], 'html' => (string) $row['html']] : null;
    }

    /**
     * Orders and revenue (net, without shipping, in the standard currency) by id; missing without orders.
     *
     * @param list<int> $ids
     *
     * @return array<int, array{orders: int, revenue: float}>
     */
    public function orders(array $ids): array
    {
        $orders = [];
        if ($ids === []) {
            return $orders;
        }
        foreach ($this->connection->fetchAllAssociative(self::ORDERS, [array_map(static fn (int $id): string => 'sCampaign' . $id, $ids)], [ArrayParameterType::STRING]) as $row) {
            $orders[(int) substr((string) $row['partnerID'], \strlen('sCampaign'))] = ['orders' => (int) $row['orders'], 'revenue' => round((float) $row['revenue'], 2)];
        }

        return $orders;
    }

    public static function date(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? substr($value, 0, 10) : null;
    }

    public static function time(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000') ? $value : null;
    }
}
