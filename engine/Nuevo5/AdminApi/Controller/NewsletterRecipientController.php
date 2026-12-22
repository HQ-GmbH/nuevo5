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
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Newsletter\NewsletterDetails;
use Nuevo5\AdminApi\Newsletter\RecipientGroupUsages;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Newsletter\Address;
use Shopware\Models\Newsletter\Group;
use Shopware\Models\Newsletter\Sender;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Recipients of newsletters with their groups, and senders (docs/backend/newsletters.md).
 */
final class NewsletterRecipientController
{
    public const MAX_DELETE = 500;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const MAX_EMAIL = 90;

    /**
     * Name of a customer, otherwise the one given with the subscription
     */
    private const NAME = "COALESCE((SELECT CONCAT_WS(' ', u.firstname, u.lastname) FROM s_user u WHERE u.email = a.email AND u.accountmode = 0 LIMIT 1),
        (SELECT CONCAT_WS(' ', d.firstname, d.lastname) FROM s_campaigns_maildata d WHERE d.email = a.email AND d.groupID = a.groupID LIMIT 1))";

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly UsageCheck $usages,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'a.id', ListColumn::TYPE_INTEGER),
            new ListColumn('email', 'a.email', searchable: true),
            new ListColumn('groupId', 'a.groupID', ListColumn::TYPE_INTEGER),
            new ListColumn('isCustomer', '(a.customer = 1)', ListColumn::TYPE_BOOLEAN, slowSort: true),
            new ListColumn('confirmed', '(a.double_optin_confirmed IS NOT NULL)', ListColumn::TYPE_BOOLEAN, slowSort: true),
            new ListColumn('confirmedAt', 'a.double_optin_confirmed', ListColumn::TYPE_DATETIME, slowSort: true),
            new ListColumn('addedAt', 'a.added', ListColumn::TYPE_DATETIME, slowSort: true),
            new ListColumn('lastNewsletterId', 'a.lastmailing', ListColumn::TYPE_INTEGER),
        ], '-id', 'a.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/newsletters/recipients/schema', methods: ['GET'], name: 'newsletters.recipients.schema', acl: 'newslettermanager:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/newsletters/recipients', methods: ['GET'], name: 'newsletters.recipients.list', acl: 'newslettermanager:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('newsletter-empfaenger', personalData: true)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select('a.*', 'g.name AS group_name', 'm.subject AS last_subject', self::NAME . ' AS name', '(SELECT MIN(u.id) FROM s_user u WHERE u.email = a.email AND u.accountmode = 0) AS customer_id')
            ->from('s_campaigns_mailaddresses', 'a')
            ->leftJoin('a', 's_campaigns_groups', 'g', 'g.id = a.groupID')
            ->leftJoin('a', 's_campaigns_mailings', 'm', 'm.id = a.lastmailing');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(self::recipient(...), $rows), $total, $query, $rows);
    }

    /**
     * A recipient added by hand. There is no proof of a consent, so the entry stays marked as not confirmed.
     */
    #[AdminRoute(path: '/newsletters/recipients', methods: ['POST'], name: 'newsletters.recipients.create', acl: 'newslettermanager:write')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $email = \is_string($body['email'] ?? null) ? trim($body['email']) : '';
        $groupId = $body['groupId'] ?? null;
        $errors = $this->unknown($body, ['email', 'groupId']);
        if ($email === '') {
            $errors[] = ['field' => 'email', 'code' => 'required'];
        } elseif (mb_strlen($email) > self::MAX_EMAIL) {
            $errors[] = ['field' => 'email', 'code' => 'length'];
        } elseif (!MailTemplateInput::isAddress($email)) {
            $errors[] = ['field' => 'email', 'code' => 'invalid'];
        }
        $errors = [...$errors, ...$this->groupErrors($groupId)];
        if ($errors === [] && $this->isListed($email, (int) $groupId)) {
            $errors[] = ['field' => 'email', 'code' => 'taken'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $address = new Address();
        $address->setEmail($email);
        $address->setGroupId((int) $groupId);
        $address->setIsCustomer(false);
        $this->models->persist($address);
        $this->models->flush();

        return ResponseFactory::json($this->loadRecipient((int) $address->getId()), Response::HTTP_CREATED);
    }

    /**
     * Moves recipients to another group. Registered customers have no group and stay as they are.
     *
     * @return array{moved: list<int>, skipped: list<int>}
     */
    #[AdminRoute(path: '/newsletters/recipients/move', methods: ['POST'], name: 'newsletters.recipients.move', acl: 'newslettermanager:write')]
    public function move(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $ids = JsonBody::ids($body, self::MAX_DELETE);
        $groupId = $body['groupId'] ?? null;
        $errors = [...$this->unknown($body, ['ids', 'groupId']), ...$this->groupErrors($groupId)];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $moved = [];
        $this->connection->beginTransaction();
        try {
            foreach ($this->connection->fetchAllAssociative('SELECT id, email, groupID, customer FROM s_campaigns_mailaddresses WHERE id IN (?) FOR UPDATE', [$ids], [ArrayParameterType::INTEGER]) as $row) {
                // In the other group already: the address would be there twice
                if ((int) $row['customer'] === 1 || $this->isListed((string) $row['email'], (int) $groupId)) {
                    continue;
                }
                $this->connection->update('s_campaigns_mailaddresses', ['groupID' => (int) $groupId], ['id' => (int) $row['id']]);
                // The name given with the subscription; there may be one for the other group from an earlier time
                $this->connection->executeStatement('UPDATE IGNORE s_campaigns_maildata SET groupID = ? WHERE email = ? AND groupID = ?', [$groupId, $row['email'], $row['groupID']]);
                $moved[] = (int) $row['id'];
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ['moved' => $moved, 'skipped' => array_values(array_diff($ids, $moved))];
    }

    /**
     * Removes recipients with the data given with the subscription. Accounts of customers stay.
     *
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    #[AdminRoute(path: '/newsletters/recipients/delete', methods: ['POST'], name: 'newsletters.recipients.delete_many', acl: 'newslettermanager:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $ids = JsonBody::ids(JsonBody::decode($request), self::MAX_DELETE);
        $deleted = [];
        $this->connection->beginTransaction();
        try {
            foreach ($ids as $id) {
                $address = $this->models->find(Address::class, $id);
                if (!$address instanceof Address) {
                    continue;
                }
                $deleted[] = $id;
                $this->connection->delete('s_campaigns_maildata', ['email' => $address->getEmail(), 'groupID' => $address->getGroupId()]);
                $this->models->remove($address);
            }
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }

        return ['deleted' => $deleted, 'notFound' => array_values(array_diff($ids, $deleted))];
    }

    /**
     * @return array{data: list<array{id: int, name: string, recipients: int}>}
     */
    #[AdminRoute(path: '/newsletters/groups', methods: ['GET'], name: 'newsletters.groups.list', acl: 'newslettermanager:read')]
    public function groups(Request $request, AdminApiContext $context): array
    {
        return ['data' => array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'recipients' => (int) $row['recipients']],
            $this->connection->fetchAllAssociative('SELECT g.id, g.name, (SELECT COUNT(*) FROM s_campaigns_mailaddresses a WHERE a.groupID = g.id) AS recipients FROM s_campaigns_groups g ORDER BY g.name, g.id')
        )];
    }

    #[AdminRoute(path: '/newsletters/groups', methods: ['POST'], name: 'newsletters.groups.create', acl: 'newslettermanager:write')]
    public function createGroup(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->saveGroup(new Group(), $request), Response::HTTP_CREATED);
    }

    /**
     * @return array{id: int, name: string}
     */
    #[AdminRoute(path: '/newsletters/groups/{id}', methods: ['PUT'], name: 'newsletters.groups.update', acl: 'newslettermanager:write', requirements: self::ID)]
    public function updateGroup(Request $request, AdminApiContext $context): array
    {
        $group = $this->models->find(Group::class, (int) $request->attributes->get('id'));

        return $group instanceof Group ? $this->saveGroup($group, $request) : throw ProblemException::notFound('Unknown group.');
    }

    /**
     * 409 with the usages while the group has recipients, an unsent newsletter goes to it or new subscriptions end there.
     */
    #[AdminRoute(path: '/newsletters/groups/{id}', methods: ['DELETE'], name: 'newsletters.groups.delete', acl: 'newslettermanager:delete', requirements: self::ID)]
    public function deleteGroup(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->connection->beginTransaction();
        try {
            $this->connection->fetchOne('SELECT 1 FROM s_campaigns_groups WHERE id = ? FOR UPDATE', [$id]);
            $group = $this->models->find(Group::class, $id);
            if (!$group instanceof Group) {
                throw ProblemException::notFound('Unknown group.');
            }
            $this->usages->assertDeletable(RecipientGroupUsages::TYPE, $id, false, $context);
            $this->models->remove($group);
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ResponseFactory::noContent();
    }

    /**
     * @return array{data: list<array{id: int, email: string, name: string}>}
     */
    #[AdminRoute(path: '/newsletters/senders', methods: ['GET'], name: 'newsletters.senders.list', acl: 'newslettermanager:read')]
    public function senders(Request $request, AdminApiContext $context): array
    {
        return ['data' => array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'email' => (string) $row['email'], 'name' => (string) $row['name']],
            $this->connection->fetchAllAssociative('SELECT id, email, name FROM s_campaigns_sender ORDER BY name, id')
        )];
    }

    #[AdminRoute(path: '/newsletters/senders', methods: ['POST'], name: 'newsletters.senders.create', acl: 'newslettermanager:write')]
    public function createSender(Request $request, AdminApiContext $context): Response
    {
        return ResponseFactory::json($this->saveSender(null, $request), Response::HTTP_CREATED);
    }

    /**
     * Newsletters keep the sender they were saved with.
     *
     * @return array{id: int, email: string, name: string}
     */
    #[AdminRoute(path: '/newsletters/senders/{id}', methods: ['PUT'], name: 'newsletters.senders.update', acl: 'newslettermanager:write', requirements: self::ID)]
    public function updateSender(Request $request, AdminApiContext $context): array
    {
        return $this->saveSender((int) $request->attributes->get('id'), $request);
    }

    #[AdminRoute(path: '/newsletters/senders/{id}', methods: ['DELETE'], name: 'newsletters.senders.delete', acl: 'newslettermanager:delete', requirements: self::ID)]
    public function deleteSender(Request $request, AdminApiContext $context): Response
    {
        $this->models->remove($this->sender($request));
        $this->models->flush();

        return ResponseFactory::noContent();
    }

    private function sender(Request $request): Sender
    {
        $sender = $this->models->find(Sender::class, (int) $request->attributes->get('id'));

        return $sender instanceof Sender ? $sender : throw ProblemException::notFound('Unknown sender.');
    }

    /**
     * @return array{id: int, name: string}
     */
    private function saveGroup(Group $group, Request $request): array
    {
        $body = JsonBody::decode($request);
        $name = self::line($body['name'] ?? null);
        $errors = [...$this->unknown($body, ['name']), ...self::lineErrors('name', $name)];
        if ($errors === [] && $this->connection->fetchOne('SELECT 1 FROM s_campaigns_groups WHERE name = ? AND id <> ? LIMIT 1', [$name, (int) $group->getId()]) !== false) {
            $errors[] = ['field' => 'name', 'code' => 'taken'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $group->setName((string) $name);
        $this->models->persist($group);
        $this->models->flush();

        return ['id' => (int) $group->getId(), 'name' => (string) $name];
    }

    /**
     * @return array{id: int, email: string, name: string}
     */
    private function saveSender(?int $id, Request $request): array
    {
        $sender = $id !== null ? $this->sender($request) : new Sender();
        $body = JsonBody::decode($request);
        $name = self::line($body['name'] ?? null);
        $email = self::line($body['email'] ?? null);
        $errors = [...$this->unknown($body, ['email', 'name']), ...self::lineErrors('email', $email), ...self::lineErrors('name', $name)];
        if ((string) $email !== '' && !MailTemplateInput::isAddress((string) $email)) {
            $errors[] = ['field' => 'email', 'code' => 'invalid'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $sender->setName((string) $name);
        $sender->setEmail((string) $email);
        $this->models->persist($sender);
        $this->models->flush();

        return ['id' => $id ?? (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_campaigns_sender WHERE email = ? AND name = ?', [$email, $name]), 'email' => (string) $email, 'name' => (string) $name];
    }

    private static function line(mixed $value): ?string
    {
        return \is_string($value) ? trim($value) : null;
    }

    /**
     * @return list<array{field: string, code: string}>
     */
    private static function lineErrors(string $field, ?string $value): array
    {
        $code = match (true) {
            $value === null || $value === '' => 'required',
            mb_strlen($value) > 255 => 'length',
            preg_match('/[\r\n\x00]/', $value) === 1 => 'invalid',
            !TranslationStore::isStorable($value) => 'characters',
            default => null,
        };

        return $code !== null ? [['field' => $field, 'code' => $code]] : [];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     *
     * @return list<array{field: string, code: string}>
     */
    private function unknown(array $body, array $known): array
    {
        return array_map(static fn (string $field): array => ['field' => $field, 'code' => 'unknown'], array_values(array_diff(array_keys($body), $known)));
    }

    /**
     * @return list<array{field: string, code: string}>
     */
    private function groupErrors(mixed $groupId): array
    {
        if (!\is_int($groupId) || $groupId < 1) {
            return [['field' => 'groupId', 'code' => 'required']];
        }

        return $this->connection->fetchOne('SELECT 1 FROM s_campaigns_groups WHERE id = ?', [$groupId]) === false ? [['field' => 'groupId', 'code' => 'not_found']] : [];
    }

    private function isListed(string $email, int $groupId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM s_campaigns_mailaddresses WHERE email = ? AND groupID = ? LIMIT 1', [$email, $groupId]) !== false;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadRecipient(int $id): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT a.*, g.name AS group_name, NULL AS last_subject, ' . self::NAME . ' AS name, (SELECT MIN(u.id) FROM s_user u WHERE u.email = a.email AND u.accountmode = 0) AS customer_id
             FROM s_campaigns_mailaddresses a LEFT JOIN s_campaigns_groups g ON g.id = a.groupID WHERE a.id = ?',
            [$id]
        );

        return self::recipient($row ?: throw ProblemException::notFound('Unknown recipient.'));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function recipient(array $row): array
    {
        $confirmedAt = NewsletterDetails::time($row['double_optin_confirmed']);

        return [
            'id' => (int) $row['id'],
            'email' => (string) $row['email'],
            'name' => trim((string) $row['name']) !== '' ? trim((string) $row['name']) : null,
            'isCustomer' => (int) $row['customer'] === 1,
            'customerId' => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
            'groupId' => (int) $row['groupID'] > 0 ? (int) $row['groupID'] : null,
            'group' => $row['group_name'] !== null ? (string) $row['group_name'] : null,
            'confirmed' => $confirmedAt !== null,
            'confirmedAt' => $confirmedAt,
            'addedAt' => NewsletterDetails::time($row['added']),
            'lastNewsletterId' => (int) $row['lastmailing'] > 0 ? (int) $row['lastmailing'] : null,
            'lastNewsletter' => $row['last_subject'] !== null ? (string) $row['last_subject'] : null,
        ];
    }
}
