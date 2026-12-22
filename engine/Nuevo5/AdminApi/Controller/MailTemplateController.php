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
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\MailTemplateInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\MailTemplate\MailTemplateRenderer;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Attachment;
use Shopware\Models\Mail\Mail;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Mail templates: list, texts, copies and deleting (docs/backend/mail-templates.md). Privileges of the resource "mail"
 * as in the Ext JS backend.
 *
 * The shop finds its own templates by their name, so only templates of the type "user" can be renamed and deleted.
 */
final class MailTemplateController
{
    public const ATTRIBUTES = 's_core_config_mails_attributes';
    public const TRANSLATION = 'config_mails';

    private const MAX_DELETE = 100;
    private const DOCUMENT_PREFIX = 'document_';
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Columns the fingerprint for "changed" consists of. "context" changes with every mail sent.
     */
    private const COLUMNS = 'id, stateId, name, frommail, fromname, subject, content, contentHTML, ishtml, dirty, mailtype';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly DataPersisterInterface $attributePersister,
        private readonly UsageCheck $usages,
        private readonly Shopware_Components_Translation $translation,
        private readonly OrderLabels $labels,
        private readonly MailTemplateRenderer $renderer,
    ) {
    }

    /**
     * All templates, by group and name. A shop has some dozens, so there are no pages.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates', methods: ['GET'], name: 'mail_templates.list', acl: 'mail:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $items = [];
        $names = $this->names($context);
        foreach ($this->connection->fetchAllAssociative(
            'SELECT m.id, m.name, m.subject, m.ishtml, m.dirty, m.mailtype, m.stateId AS state, s.`group` AS state_group,
                (SELECT COUNT(*) FROM s_core_config_mails_attachments a WHERE a.mailID = m.id) AS attachments
             FROM s_core_config_mails m
             LEFT JOIN s_core_states s ON s.id = m.stateId
             ORDER BY s.position, m.name, m.id'
        ) as $row) {
            $items[] = [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'group' => self::group((int) $row['mailtype'], $row['state_group']),
                'label' => self::label($row, $names),
                'subject' => (string) $row['subject'],
                'isHtml' => (bool) $row['ishtml'],
                'edited' => (bool) $row['dirty'],
                'attachments' => (int) $row['attachments'],
                'deletable' => (int) $row['mailtype'] === Mail::MAILTYPE_USER,
            ];
        }

        return ['data' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}', methods: ['GET'], name: 'mail_templates.detail', acl: 'mail:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    #[AdminRoute(path: '/mail-templates', methods: ['POST'], name: 'mail_templates.create', acl: 'mail:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = $this->save(null, JsonBody::decode($request), $context);

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read. Texts Smarty cannot process are only saved with
     * "ignoreTemplateErrors", since the shop would not send the mail.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}', methods: ['PUT'], name: 'mail_templates.update', acl: 'mail:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->save($id, JsonBody::decode($request), $context);

        return $this->load($id, $context);
    }

    /**
     * Copies a template, also one of the shop, as an own template with attachments, free text fields and translations.
     */
    #[AdminRoute(path: '/mail-templates/{id}/duplicate', methods: ['POST'], name: 'mail_templates.duplicate', acl: 'mail:create', requirements: self::ID)]
    public function duplicate(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        if ($body !== []) {
            throw ProblemException::badRequest('Send an empty object.');
        }
        $source = $this->find($id);

        $this->connection->beginTransaction();
        try {
            $copy = new Mail();
            $copy->setName($this->copyName((string) $source->getName()));
            $copy->setMailtype(Mail::MAILTYPE_USER);
            $copy->setFromMail($source->getFromMail());
            $copy->setFromName($source->getFromName());
            $copy->setSubject($source->getSubject());
            $copy->setContent($source->getContent());
            $copy->setContentHtml($source->getContentHtml());
            $copy->setIsHtml($source->isHtml());
            $copy->setDirty(true);
            // Tells which variables the texts may use; the source may have the data of a customer
            $copy->setContext($this->renderer->context($source));
            $this->models->persist($copy);
            foreach ($source->getAttachments() as $attachment) {
                $medium = $attachment->getMedia();
                if ($medium !== null) {
                    $this->models->persist(new Attachment($copy, $medium, $attachment->getShop()));
                }
            }
            $this->models->flush();
            $newId = (int) $copy->getId();

            // cloneAttribute() copies the translations too, but only if the template has a row of its own
            if ($this->connection->fetchOne('SELECT 1 FROM ' . self::ATTRIBUTES . ' WHERE mailID = ?', [$id]) !== false) {
                $this->attributePersister->cloneAttribute(self::ATTRIBUTES, $id, $newId);
            } else {
                $this->attributePersister->cloneAttributeTranslations(self::ATTRIBUTES, $id, $newId);
            }
            foreach ($this->connection->fetchFirstColumn(
                'SELECT objectlanguage FROM s_core_translations WHERE objecttype = ? AND objectkey = ?',
                [self::TRANSLATION, $id]
            ) as $shopId) {
                $this->translation->write((int) $shopId, self::TRANSLATION, $newId, $this->translation->read((int) $shopId, self::TRANSLATION, $id));
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }

        return ResponseFactory::json($this->load($newId, $context), 201);
    }

    /**
     * "force" also deletes with usages that do not block deleting; the core has none, plugins may add some.
     */
    #[AdminRoute(path: '/mail-templates/{id}', methods: ['DELETE'], name: 'mail_templates.delete', acl: 'mail:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        if (!$this->remove((int) $request->attributes->get('id'), QueryValue::flag($request, 'force') === true, $context)) {
            throw ProblemException::notFound('Unknown mail template.');
        }

        return ResponseFactory::noContent();
    }

    /**
     * Every template is checked and deleted on its own.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/delete', methods: ['POST'], name: 'mail_templates.delete_many', acl: 'mail:delete')]
    public function deleteMany(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        if (array_diff(array_keys($body), ['ids']) !== []) {
            throw ProblemException::badRequest('Only "ids" is known.');
        }
        $result = ['deleted' => [], 'notFound' => [], 'refused' => []];
        foreach (JsonBody::ids($body, self::MAX_DELETE) as $id) {
            try {
                $result[$this->remove($id, false, $context) ? 'deleted' : 'notFound'][] = $id;
            } catch (ProblemException $exception) {
                $problem = $exception->toArray();
                if (!\is_string($problem['code'] ?? null)) {
                    throw $exception;
                }
                $result['refused'][] = [
                    'id' => $id,
                    'name' => (string) $this->connection->fetchOne('SELECT name FROM s_core_config_mails WHERE id = ?', [$id]),
                    'code' => $problem['code'],
                ];
            }
        }

        return $result;
    }

    private function remove(int $id, bool $force, AdminApiContext $context): bool
    {
        $this->connection->beginTransaction();
        try {
            $type = $this->connection->fetchOne('SELECT mailtype FROM s_core_config_mails WHERE id = ? FOR UPDATE', [$id]);
            if ($type === false) {
                $this->connection->rollBack();

                return false;
            }
            if ((int) $type !== Mail::MAILTYPE_USER) {
                throw new ProblemException(409, 'Conflict', 'The shop needs this template; only own templates can be deleted.', 'about:blank', [], null, ['code' => 'not_deletable']);
            }
            $this->usages->assertDeletable('mail-template', $id, $force, $context);
            $this->models->remove($this->find($id));
            $this->models->flush();
            // The Ext JS backend left these rows behind
            $this->translation->delete(null, self::TRANSLATION, $id);
            $this->translation->delete(null, self::ATTRIBUTES, $id);
            $this->connection->commit();

            return true;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function save(?int $id, array $body, AdminApiContext $context): int
    {
        $ignoreErrors = $body['ignoreTemplateErrors'] ?? false;
        if (!\is_bool($ignoreErrors)) {
            throw ProblemException::badRequest('"ignoreTemplateErrors" must be true or false.');
        }
        unset($body['ignoreTemplateErrors']);

        $this->connection->beginTransaction();
        try {
            $stored = null;
            $mail = null;
            if ($id !== null) {
                $stored = $this->connection->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM s_core_config_mails WHERE id = ? FOR UPDATE', [$id]);
                if ($stored === false) {
                    throw ProblemException::notFound('Unknown mail template.');
                }
                $body = ChangeGuard::check($this->fingerprint($stored), $body, 'The mail template was changed in the meantime.');
                $mail = $this->find($id);
            }

            $isOwn = $stored === null || (int) $stored['mailtype'] === Mail::MAILTYPE_USER;
            $checked = MailTemplateInput::check($body, $id === null ? ['name', 'subject'] : [], $isOwn);
            $fields = $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
            $attributes = $this->attributes->validate($fields, $checked['attributes'], 'attributes.', self::ATTRIBUTES, $id ?? 0, $context);
            $values = $checked['values'];
            $errors = [...$checked['errors'], ...$attributes['errors'], ...$this->conflicts($id, $values, $stored)];
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            if (!$ignoreErrors) {
                $this->assertSyntax($values, $mail);
            }

            if ($mail === null) {
                $mail = new Mail();
                $mail->setMailtype(Mail::MAILTYPE_USER);
                $mail->setContext([]);
                $this->models->persist($mail);
            }
            foreach ($values as $field => $value) {
                match ($field) {
                    'name' => $mail->setName((string) $value),
                    'fromMail' => $mail->setFromMail((string) $value),
                    'fromName' => $mail->setFromName((string) $value),
                    'subject' => $mail->setSubject((string) $value),
                    'content' => $mail->setContent((string) $value),
                    'contentHtml' => $mail->setContentHtml((string) $value),
                    'isHtml' => $mail->setIsHtml((bool) $value),
                    default => null,
                };
            }
            // Updates of the shop leave edited templates alone
            $mail->setDirty(true);
            $this->models->flush();
            $id = (int) $mail->getId();
            if ($stored !== null && isset($values['name']) && $values['name'] !== $stored['name']) {
                // Cron jobs know the template by its name only
                $this->connection->update('s_crontab', ['inform_template' => (string) $values['name']], ['inform_template' => $stored['name']]);
            }
            if ($attributes['values'] !== []) {
                $this->attributes->persist(self::ATTRIBUTES, $id, $attributes['values']);
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }

        return $id;
    }

    /**
     * Checks that need the stored template or other templates.
     *
     * @param array<string, string|bool> $values
     * @param array<string, mixed>|null  $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function conflicts(?int $id, array $values, ?array $stored): array
    {
        $errors = [];
        if (isset($values['name']) && $this->connection->fetchOne('SELECT 1 FROM s_core_config_mails WHERE name = ? AND id <> ?', [$values['name'], $id ?? 0]) !== false) {
            $errors[] = ['field' => 'name', 'code' => 'taken'];
        }
        if (isset($values['isHtml']) || isset($values['contentHtml'])) {
            $isHtml = $values['isHtml'] ?? (bool) ($stored['ishtml'] ?? false);
            $html = $values['contentHtml'] ?? (string) ($stored['contentHTML'] ?? '');
            // Recipients would get an empty mail
            if ($isHtml && trim((string) $html) === '') {
                $errors[] = ['field' => 'contentHtml', 'code' => 'required'];
            }
        }

        foreach ($values as $field => $value) {
            if (\is_string($value) && preg_match('/[\x{10000}-\x{10FFFF}]/u', $value) === 1 && !$this->storesAllCharacters()) {
                $errors[] = ['field' => $field, 'code' => 'characters'];
            }
        }

        return $errors;
    }

    /**
     * The table comes with the character set "utf8" of MySQL, in which emojis would become question marks without an
     * error.
     */
    private function storesAllCharacters(): bool
    {
        return $this->connection->fetchOne(
            "SELECT CHARACTER_SET_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_core_config_mails' AND COLUMN_NAME = 'subject'"
        ) === 'utf8mb4';
    }

    /**
     * @param array<string, string|bool> $values
     */
    private function assertSyntax(array $values, ?Mail $mail): void
    {
        $texts = [];
        foreach ($values as $field => $value) {
            if ($field !== 'name' && \is_string($value)) {
                $texts[$field] = $value;
            }
        }
        $errors = $this->renderer->check($texts, $mail);
        if ($errors !== []) {
            throw new ProblemException(409, 'Conflict', 'The shop could not send a mail with these texts.', 'about:blank', [], null, [
                'code' => 'template_error',
                'templateErrors' => array_map(static fn (MailTemplateError $error): array => $error->toArray(), $errors),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative('SELECT ' . self::COLUMNS . ' FROM s_core_config_mails WHERE id = ?', [$id]);
        if ($row === false) {
            throw ProblemException::notFound('Unknown mail template.');
        }
        $group = $row['stateId'] !== null ? $this->connection->fetchOne('SELECT `group` FROM s_core_states WHERE id = ?', [$row['stateId']]) : null;
        $fields = $this->attributes->describe(self::ATTRIBUTES, $context->getIdentity()->locale ?? null)['fields'];
        $own = (int) $row['mailtype'] === Mail::MAILTYPE_USER;

        return [
            'id' => $id,
            'name' => (string) $row['name'],
            'group' => self::group((int) $row['mailtype'], $group),
            'label' => self::label(['name' => $row['name'], 'state' => $row['stateId'], 'state_group' => $group], $this->names($context)),
            'fromMail' => (string) $row['frommail'],
            'fromName' => (string) $row['fromname'],
            'subject' => (string) $row['subject'],
            'content' => (string) $row['content'],
            'contentHtml' => (string) $row['contentHTML'],
            'isHtml' => (bool) $row['ishtml'],
            'edited' => (bool) $row['dirty'],
            'nameEditable' => $own,
            'deletable' => $own,
            'attributes' => (object) $this->attributes->values(self::ATTRIBUTES, $id, $fields),
            'changed' => $this->fingerprint($row),
        ];
    }

    /**
     * @param array<string, mixed> $row columns of COLUMNS
     */
    private function fingerprint(array $row): string
    {
        $attributes = $this->connection->fetchAssociative('SELECT * FROM ' . self::ATTRIBUTES . ' WHERE mailID = ?', [$row['id']]) ?: [];
        unset($attributes['id'], $attributes['mailID'], $row['dirty']);

        return ChangeGuard::fingerprint(array_map(
            static fn (mixed $value): ?string => $value !== null ? (string) $value : null,
            $row + array_filter($attributes, static fn (mixed $value): bool => $value !== null)
        ));
    }

    /**
     * The stored state; the shop or another request may have changed a template that is already loaded.
     */
    private function find(int $id): Mail
    {
        $mail = $this->models->find(Mail::class, $id);
        if (!$mail instanceof Mail) {
            throw ProblemException::notFound('Unknown mail template.');
        }
        $this->models->refresh($mail);

        return $mail;
    }

    private function copyName(string $name): string
    {
        for ($number = 1; $number < 1000; ++$number) {
            $suffix = $number === 1 ? ' (Kopie)' : ' (Kopie ' . $number . ')';
            $candidate = mb_substr($name, 0, 255 - mb_strlen($suffix)) . $suffix;
            if ($this->connection->fetchOne('SELECT 1 FROM s_core_config_mails WHERE name = ?', [$candidate]) === false) {
                return $candidate;
            }
        }

        throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
    }

    /**
     * Names of states and document types in the language of the user.
     *
     * @return array{states: array{state: array<int, string>, payment: array<int, string>}, documents: array<string, string>, default: string}
     */
    private function names(AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);
        $documents = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, `key` FROM s_core_documents WHERE `key` IS NOT NULL') as $row) {
            $documents[(string) $row['key']] = $labels->name('documents', (int) $row['id'], (string) $row['name']);
        }

        return ['states' => $labels->states(), 'documents' => $documents, 'default' => $labels->defaultMailTemplate()];
    }

    /**
     * Name of the state or document type; null for templates that are known by their name.
     *
     * @param array<string, mixed>                                                                                                            $row   name, state, state_group
     * @param array{states: array{state: array<int, string>, payment: array<int, string>}, documents: array<string, string>, default: string} $names
     */
    private static function label(array $row, array $names): ?string
    {
        $name = (string) $row['name'];
        if ($row['state'] !== null) {
            return $names['states'][$row['state_group'] === 'payment' ? 'payment' : 'state'][(int) $row['state']] ?? null;
        }
        if ($name === 'sORDERDOCUMENTS') {
            return $names['default'];
        }

        return str_starts_with($name, self::DOCUMENT_PREFIX) ? $names['documents'][substr($name, \strlen(self::DOCUMENT_PREFIX))] ?? null : null;
    }

    /**
     * @return 'orderStatus'|'paymentStatus'|'document'|'user'|'system'
     */
    private static function group(int $type, mixed $stateGroup): string
    {
        return match (true) {
            $type === Mail::MAILTYPE_STATE => $stateGroup === 'payment' ? 'paymentStatus' : 'orderStatus',
            $type === Mail::MAILTYPE_DOCUMENT => 'document',
            $type === Mail::MAILTYPE_USER => 'user',
            default => 'system',
        };
    }
}
