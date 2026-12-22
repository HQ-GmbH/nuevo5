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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Http\FrameResponse;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\MailLog\MailLogReader;
use Nuevo5\AdminApi\MailLog\MailLogSettings;
use Nuevo5\AdminApi\MailLog\MailResender;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Mail log: mails the shop has sent, sending them again, deleting and settings (docs/backend/mail-log.md). Privileges
 * of the resource "maillog" as in the Ext JS backend.
 */
final class MailLogController
{
    public const MAX_DELETE = 500;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly MailLogReader $reader,
        private readonly MailResender $resender,
        private readonly MailLogSettings $settings,
    ) {
    }

    /**
     * The content cannot be searched: with a filter, secrets in it could be guessed character by character.
     *
     * @param bool $orders the user may see orders
     */
    public static function definition(bool $orders = false): ListDefinition
    {
        return new ListDefinition(array_merge([
            new ListColumn('id', 'l.id', ListColumn::TYPE_INTEGER),
            new ListColumn('sentAt', 'l.sent_at', ListColumn::TYPE_DATETIME),
            new ListColumn('subject', 'l.subject', searchable: true, slowSort: true),
            new ListColumn('sender', 'l.sender', searchable: true, slowSort: true),
            new ListColumn('recipient', 'c.mail_address', sortable: false, searchable: true, exists: 'FROM s_mail_log_recipient r INNER JOIN s_mail_log_contact c ON c.id = r.contact_id WHERE r.log_id = l.id'),
            new ListColumn('templateId', 'l.type_id', ListColumn::TYPE_INTEGER, sortable: false),
            new ListColumn('template', 'm.name', slowSort: true),
            new ListColumn('shopId', 'l.shop_id', ListColumn::TYPE_INTEGER, sortable: false),
        ], $orders ? [
            new ListColumn('orderNumber', 'o.ordernumber', searchable: true, slowSort: true),
        ] : []), '-sentAt', 'l.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/mail-log/schema', methods: ['GET'], name: 'mail_log.schema', acl: 'maillog:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition($context->isAllowed('order', 'read'))->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/mail-log', methods: ['GET'], name: 'mail_log.list', acl: 'maillog:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('email-protokoll', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition($context->isAllowed('order', 'read'));
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('l.id', 'l.sent_at', 'l.subject', 'l.sender', 'l.type_id', 'm.name AS template', 'l.shop_id', 's.name AS shop', 'l.order_id', 'o.ordernumber AS order_number')
            ->from('s_mail_log', 'l')
            ->leftJoin('l', 's_core_config_mails', 'm', 'm.id = l.type_id')
            ->leftJoin('l', 's_core_shops', 's', 's.id = l.shop_id')
            ->leftJoin('l', 's_order', 'o', 'o.id = l.order_id');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result($this->reader->entries($rows, $context), $total, $query, $rows);
    }

    /**
     * The mail for display: links are text only, secrets in them are masked (docs/backend/mail-log.md).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-log/{id}', methods: ['GET'], name: 'mail_log.detail', acl: 'maillog:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->reader->detail((int) $request->attributes->get('id'), $context);
    }

    /**
     * The same HTML as a document for a sandboxed frame that may load pictures of other hosts. The page only opens it
     * after the user has agreed.
     */
    #[AdminRoute(path: '/mail-log/{id}/content', methods: ['GET'], name: 'mail_log.content', acl: 'maillog:read', requirements: self::ID)]
    public function content(Request $request, AdminApiContext $context): FrameResponse
    {
        return new FrameResponse($this->reader->html((int) $request->attributes->get('id')));
    }

    /**
     * Sends the mail again, to the addresses in "recipients".
     *
     * @return array{recipients: list<string>}
     */
    #[AdminRoute(path: '/mail-log/{id}/resend', methods: ['POST'], name: 'mail_log.resend', acl: 'maillog:resend', requirements: self::ID)]
    public function resend(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        foreach (array_keys($body) as $name) {
            if ($name !== 'recipients') {
                throw ProblemException::invalidFields([['field' => (string) $name, 'code' => 'unknown']]);
            }
        }

        return ['recipients' => $this->resender->send((int) $request->attributes->get('id'), $body['recipients'] ?? null)];
    }

    /**
     * Deletes mails from the log. An address no other mail was sent to is deleted as well.
     *
     * @return array{deleted: int}
     */
    #[AdminRoute(path: '/mail-log/delete', methods: ['POST'], name: 'mail_log.delete_many', acl: 'maillog:manage')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::ids(JsonBody::decode($request), self::MAX_DELETE);

        return ['deleted' => $this->connection->transactional(static function (Connection $connection) use ($ids): int {
            $contacts = $connection->fetchFirstColumn('SELECT DISTINCT contact_id FROM s_mail_log_recipient WHERE log_id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
            $deleted = (int) $connection->executeStatement('DELETE FROM s_mail_log WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]);
            if ($contacts !== []) {
                $connection->executeStatement(
                    'DELETE c FROM s_mail_log_contact c LEFT JOIN s_mail_log_recipient r ON r.contact_id = c.id WHERE c.id IN (?) AND r.contact_id IS NULL',
                    [$contacts],
                    [ArrayParameterType::INTEGER]
                );
            }

            return $deleted;
        })];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-log/settings', methods: ['GET'], name: 'mail_log.settings', acl: 'maillog:manage')]
    public function settings(Request $request, AdminApiContext $context): array
    {
        return $this->settings->load();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-log/settings', methods: ['PUT'], name: 'mail_log.update_settings', acl: 'maillog:manage')]
    public function updateSettings(Request $request, AdminApiContext $context): array
    {
        $this->settings->save(JsonBody::decode($request));

        return $this->settings->load();
    }
}
