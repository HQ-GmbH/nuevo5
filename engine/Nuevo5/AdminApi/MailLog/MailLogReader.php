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

namespace Nuevo5\AdminApi\MailLog;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;

/**
 * Reads mails of the mail log. The number of an order is only shown to users who may see orders.
 *
 * @phpstan-import-type MailLink from MailContent
 *
 * @phpstan-type MailAttachment array{name: string, source: string, available: bool}
 * @phpstan-type MailLogEntry array{id: int, sentAt: string|null, subject: string, sender: string, recipients: list<string>, templateId: int|null, template: string|null, shopId: int|null, shop: string|null, orderId: int|null, orderNumber: string|null}
 */
final class MailLogReader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly FilesystemOperator $documents,
        private readonly MediaServiceInterface $media,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $rows rows of s_mail_log with template, shop and order_number
     *
     * @return list<MailLogEntry>
     */
    public function entries(array $rows, AdminApiContext $context): array
    {
        $recipients = $this->recipients(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $orders = $context->isAllowed('order', 'read');

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'sentAt' => self::date($row['sent_at']),
            'subject' => (string) $row['subject'],
            'sender' => (string) $row['sender'],
            'recipients' => $recipients[(int) $row['id']] ?? [],
            'templateId' => $row['template'] !== null ? (int) $row['type_id'] : null,
            'template' => $row['template'] !== null ? (string) $row['template'] : null,
            'shopId' => $row['shop'] !== null ? (int) $row['shop_id'] : null,
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            'orderId' => $orders && $row['order_number'] !== null ? (int) $row['order_id'] : null,
            'orderNumber' => $orders && $row['order_number'] !== null ? (string) $row['order_number'] : null,
        ], $rows);
    }

    /**
     * @return array{id: int, sentAt: string|null, subject: string, sender: string, recipients: list<string>, templateId: int|null, template: string|null, shopId: int|null, shop: string|null, orderId: int|null, orderNumber: string|null, html: string|null, text: string|null, links: list<MailLink>, secretLinks: bool, attachments: list<MailAttachment>}
     */
    public function detail(int $id, AdminApiContext $context): array
    {
        $row = $this->row($id);
        $html = trim((string) $row['content_html']) !== '' ? (string) $row['content_html'] : null;
        $text = trim((string) $row['content_text']) !== '' ? (string) $row['content_text'] : null;

        return $this->entries([$row], $context)[0] + [
            'html' => $html !== null ? MailContent::html($html) : null,
            'text' => $text !== null ? mb_scrub(MailContent::text($text), 'UTF-8') : null,
            'links' => MailContent::links($html, $text),
            'secretLinks' => MailContent::hasSecret($html, $text),
            'attachments' => array_merge($this->orderDocuments($id), $this->templateFiles($row)),
        ];
    }

    public function html(int $id): string
    {
        return MailContent::html((string) $this->row($id)['content_html']);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT l.*, m.name AS template, s.name AS shop, o.ordernumber AS order_number
             FROM s_mail_log l
             LEFT JOIN s_core_config_mails m ON m.id = l.type_id
             LEFT JOIN s_core_shops s ON s.id = l.shop_id
             LEFT JOIN s_order o ON o.id = l.order_id
             WHERE l.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown mail.');
        }

        return $row;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<string>>
     */
    private function recipients(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.log_id, c.mail_address FROM s_mail_log_recipient r INNER JOIN s_mail_log_contact c ON c.id = r.contact_id WHERE r.log_id IN (?) ORDER BY c.mail_address',
            [$ids],
            [ArrayParameterType::INTEGER]
        );
        $recipients = [];
        foreach ($rows as $row) {
            $recipients[(int) $row['log_id']][] = (string) $row['mail_address'];
        }

        return $recipients;
    }

    /**
     * Documents of the order that were attached to this mail.
     *
     * @return list<MailAttachment>
     */
    private function orderDocuments(int $id): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.hash, t.name FROM s_mail_log_document l
             INNER JOIN s_order_documents d ON d.id = l.document_id
             LEFT JOIN s_core_documents t ON t.id = d.type
             WHERE l.log_id = ? ORDER BY d.id',
            [$id]
        );

        return array_map(fn (array $row): array => [
            'name' => $row['name'] . '.pdf',
            'source' => 'document',
            'available' => $this->documents->has(\sprintf('documents/%s.pdf', $row['hash'])),
        ], $rows);
    }

    /**
     * Files the template attaches today. The log does not keep those of the time of sending.
     *
     * @param array<string, mixed> $mail
     *
     * @return list<MailAttachment>
     */
    private function templateFiles(array $mail): array
    {
        if ($mail['type_id'] === null) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            "SELECT m.name, m.extension, m.path FROM s_core_config_mails_attachments a
             INNER JOIN s_media m ON m.id = a.mediaID
             WHERE a.mailID = :mail AND (a.shopID IS NULL OR a.shopID = :shop) ORDER BY a.id",
            ['mail' => (int) $mail['type_id'], 'shop' => $mail['shop_id'] !== null ? (int) $mail['shop_id'] : null]
        );

        return array_map(fn (array $row): array => [
            'name' => $row['name'] . '.' . $row['extension'],
            'source' => 'template',
            'available' => $this->media->has((string) $row['path']),
        ], $rows);
    }

    private static function date(mixed $value): ?string
    {
        $date = \is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value) : false;

        return $date !== false ? $date->format(\DATE_ATOM) : null;
    }
}
