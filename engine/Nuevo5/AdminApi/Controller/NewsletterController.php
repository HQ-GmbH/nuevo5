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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\MailTemplate\MailTestSender;
use Nuevo5\AdminApi\MailTemplate\RenderedMail;
use Nuevo5\AdminApi\Newsletter\NewsletterDetails;
use Nuevo5\AdminApi\Newsletter\NewsletterInput;
use Nuevo5\AdminApi\Newsletter\NewsletterPreview;
use Nuevo5\AdminApi\Newsletter\NewsletterWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Newsletter\NewsletterRecipients;
use Nuevo5\Components\Newsletter\NewsletterTracking;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Newsletters: list, contents, preview, test mail and release (docs/backend/newsletters.md). Privileges of the resource
 * "newslettermanager" as in the Ext JS backend. Recipients, groups and senders: {@see NewsletterRecipientController}.
 */
final class NewsletterController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly NewsletterDetails $details,
        private readonly NewsletterWriter $writer,
        private readonly NewsletterPreview $preview,
        private readonly NewsletterRecipients $recipients,
        private readonly NewsletterTracking $tracking,
        private readonly MailTestSender $sender,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'm.id', ListColumn::TYPE_INTEGER),
            new ListColumn('subject', 'm.subject', searchable: true),
            new ListColumn('status', NewsletterDetails::statusSql(), operators: ['eq', 'in']),
            new ListColumn('createdOn', 'm.datum', ListColumn::TYPE_DATE),
            new ListColumn('scheduledAt', 'm.timed_delivery', ListColumn::TYPE_DATETIME),
            new ListColumn('shopId', 'm.languageID', ListColumn::TYPE_INTEGER),
            new ListColumn('senderMail', 'm.sendermail', searchable: true),
            new ListColumn('recipients', 'm.recipients', ListColumn::TYPE_INTEGER),
            new ListColumn('read', 'm.`read`', ListColumn::TYPE_INTEGER),
            new ListColumn('clicked', 'm.clicked', ListColumn::TYPE_INTEGER),
            new ListColumn('published', '(m.publish = 1)', ListColumn::TYPE_BOOLEAN),
        ], '-id', 'm.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/newsletters/schema', methods: ['GET'], name: 'newsletters.schema', acl: 'newslettermanager:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/newsletters', methods: ['GET'], name: 'newsletters.list', acl: 'newslettermanager:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('newsletter', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('m.*', NewsletterDetails::statusSql() . ' AS state', 's.name AS shop')
            ->from('s_campaigns_mailings', 'm')
            ->leftJoin('m', 's_core_shops', 's', 's.id = m.languageID')
            ->where('m.status >= 0');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $orders = $this->details->orders(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $data = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $data[] = [
                'id' => $id,
                'subject' => (string) $row['subject'],
                'status' => (string) $row['state'],
                'createdOn' => NewsletterDetails::date($row['datum']),
                'scheduledAt' => NewsletterDetails::time($row['timed_delivery']),
                'shopId' => (int) $row['languageID'],
                'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
                'senderMail' => (string) $row['sendermail'],
                'recipients' => (int) $row['recipients'],
                'read' => (int) $row['read'],
                'clicked' => (int) $row['clicked'],
                'orders' => $orders[$id]['orders'] ?? 0,
                'revenue' => $orders[$id]['revenue'] ?? 0.0,
                'published' => (int) $row['publish'] === 1,
            ];
        }

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * Records to choose from and the values of a new newsletter.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/form-options', methods: ['GET'], name: 'newsletters.form_options', acl: 'newslettermanager:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        return [
            'templates' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT id, description FROM s_campaigns_templates ORDER BY id')
            ),
            'senders' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'email' => (string) $row['email'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative('SELECT id, email, name FROM s_campaigns_sender ORDER BY name, id')
            ),
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY description, id')
            ),
            'recipientGroups' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']],
                $this->connection->fetchAllAssociative('SELECT id, name FROM s_campaigns_groups ORDER BY name, id')
            ),
            'currency' => $this->connection->fetchOne('SELECT cu.currency FROM s_core_shops cs INNER JOIN s_core_currencies cu ON cu.id = cs.currency_id WHERE cs.`default` = 1 LIMIT 1') ?: null,
            'defaults' => $this->details->defaults(),
            'tracking' => $this->tracking->isEnabled(),
        ];
    }

    /**
     * How many people get a newsletter with this selection, each address once. "confirmedOnly" leaves out those without a
     * confirmed subscription, "excluded" is their number.
     *
     * @return array{total: int, unconfirmed: int, excluded: int}
     */
    #[AdminRoute(path: '/newsletters/recipient-count', methods: ['POST'], name: 'newsletters.recipients.check', acl: 'newslettermanager:read')]
    public function recipientCount(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $known = ['shopId', 'confirmedOnly', 'customerGroups', 'recipientGroups', 'customerStreams'];
        ['values' => $values, 'errors' => $errors] = NewsletterInput::check($body, false);
        foreach (array_diff(array_keys($values), $known) as $field) {
            $errors[] = ['field' => $field, 'code' => 'unknown'];
        }
        if (!isset($body['shopId'])) {
            $errors[] = ['field' => 'shopId', 'code' => 'required'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $this->recipients->count([
            'customerGroups' => $values['customerGroups'] ?? [],
            'recipientGroups' => $values['recipientGroups'] ?? [],
            'customerStreams' => $values['customerStreams'] ?? [],
        ], $values['shopId'] ?? 0, $values['confirmedOnly'] ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/{id}', methods: ['GET'], name: 'newsletters.detail', acl: 'newslettermanager:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->details->load(self::id($request));
    }

    #[AdminRoute(path: '/newsletters', methods: ['POST'], name: 'newsletters.create', acl: 'newslettermanager:write')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->details->load($this->writer->save(null, JsonBody::decode($request))), Response::HTTP_CREATED);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read; 409 if someone else saved in the meantime,
     * unless "force" is true, and while the newsletter is released.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/{id}', methods: ['PUT'], name: 'newsletters.update', acl: 'newslettermanager:write', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        return $this->details->load($this->writer->save(self::id($request), JsonBody::decode($request)));
    }

    #[AdminRoute(path: '/newsletters/{id}', methods: ['DELETE'], name: 'newsletters.delete', acl: 'newslettermanager:delete', requirements: self::ID)]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->writer->delete(self::id($request))) {
            throw ProblemException::notFound('Unknown newsletter.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * New draft with the same contents and recipients.
     */
    #[AdminRoute(path: '/newsletters/{id}/duplicate', methods: ['POST'], name: 'newsletters.duplicate', acl: 'newslettermanager:write', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->details->load($this->writer->duplicate(self::id($request))), Response::HTTP_CREATED);
    }

    /**
     * The newsletter as it is stored, with an invented recipient.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/{id}/preview', methods: ['GET'], name: 'newsletters.preview', acl: 'newslettermanager:read', requirements: self::ID)]
    public function preview(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request);

        return $this->preview->render($this->stored($id), $id)->toArray();
    }

    /**
     * With values that are not saved. It runs texts of the request, therefore the privilege to change newsletters.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/preview', methods: ['POST'], name: 'newsletters.draft.preview', acl: 'newslettermanager:write')]
    public function previewDraft(Request $request, AdminApiContext $context): array
    {
        [$fields, $id] = $this->draft(JsonBody::decode($request), ['id', 'values']);

        return $this->preview->render($fields, $id)->toArray();
    }

    /**
     * Sends the newsletter of the request to exactly one address.
     *
     * @return array{recipient: string, remaining: int}
     */
    #[AdminRoute(path: '/newsletters/test-mail', methods: ['POST'], name: 'newsletters.test_mail', acl: 'newslettermanager:write')]
    public function testMail(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $recipient = $body['recipient'] ?? null;
        if (!\is_string($recipient) || !MailTemplateInput::isAddress(trim($recipient))) {
            throw ProblemException::invalidFields([['field' => 'recipient', 'code' => $recipient === null || $recipient === '' ? 'required' : 'invalid']]);
        }
        $recipient = trim($recipient);
        [$fields, $id] = $this->draft($body, ['id', 'recipient', 'values']);
        $remaining = 0;
        $this->preview->render($fields, $id, function (RenderedMail $rendered) use ($recipient, $context, $request, &$remaining): void {
            if ($rendered->error !== null) {
                throw NewsletterWriter::templateProblem([$rendered->error]);
            }
            $remaining = $this->sender->reserve('Newsletter', $context, $request);
            $this->sender->send($rendered, $recipient);
        });

        return ['recipient' => $recipient, 'remaining' => $remaining];
    }

    /**
     * Releases the stored newsletter for sending; again after an error to go on. "changed" as when saving.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/{id}/release', methods: ['POST'], name: 'newsletters.release', acl: 'newslettermanager:write', requirements: self::ID)]
    public function release(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request);
        $this->writer->release($id, JsonBody::decode($request));

        return $this->details->load($id);
    }

    /**
     * Takes the release back. Who has the newsletter already does not get it again after the next release.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/newsletters/{id}/withdraw', methods: ['POST'], name: 'newsletters.withdraw', acl: 'newslettermanager:write', requirements: self::ID)]
    public function withdraw(Request $request, AdminApiContext $context): array
    {
        $id = self::id($request);
        $this->writer->withdraw($id);

        return $this->details->load($id);
    }

    private static function id(Request $request): int
    {
        return (int) $request->attributes->get('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_campaigns_mailings WHERE id = ? AND status >= 0', [$id]);

        return $row !== false ? $this->details->fields($row) : throw ProblemException::notFound('Unknown newsletter.');
    }

    /**
     * Fields for the preview: those of the request, for the others the stored ones or those of a new newsletter.
     *
     * @param array<string, mixed> $body
     * @param list<string>         $known
     *
     * @return array{0: array<string, mixed>, 1: int|null}
     */
    private function draft(array $body, array $known): array
    {
        $unknown = array_diff(array_keys($body), $known);
        if ($unknown !== []) {
            throw ProblemException::invalidFields(array_map(static fn (string $field): array => ['field' => $field, 'code' => 'unknown'], array_values($unknown)));
        }
        $id = $body['id'] ?? null;
        $sent = $body['values'] ?? [];
        if (($id !== null && (!\is_int($id) || $id < 1)) || !\is_array($sent) || ($sent !== [] && array_is_list($sent))) {
            throw ProblemException::badRequest('"id" must be a number and "values" an object.');
        }
        // Not filled in yet: shown without them
        $empty = array_filter($sent, static fn (mixed $value, int|string $field): bool => $value === '' && \in_array($field, NewsletterInput::REQUIRED, true), ARRAY_FILTER_USE_BOTH);
        ['values' => $values, 'errors' => $errors] = NewsletterInput::check(array_diff_key($sent, $empty), false);
        if ($errors !== []) {
            throw ProblemException::invalidFields(array_map(static fn (array $error): array => ['field' => 'values.' . $error['field'], 'code' => $error['code']], $errors));
        }

        return [$empty + $values + ($id !== null ? $this->stored($id) : $this->details->defaults()) + ['subject' => '', 'senderMail' => ''], $id];
    }
}
