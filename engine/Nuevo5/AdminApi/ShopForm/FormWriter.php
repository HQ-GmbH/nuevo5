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

namespace Nuevo5\AdminApi\ShopForm;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationType;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use RuntimeException;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Form\Field;
use Shopware\Models\Form\Form;
use Throwable;

/**
 * Creates, changes, copies and deletes forms and their fields through the models, so that the listeners of the core and of
 * plugins run as with the forms module of the Ext JS backend.
 *
 * Every change locks the row of the form first, also a change of a field: names of fields are unique within the form, and
 * the mail of the form names them.
 */
final class FormWriter
{
    public const MAX_FIELDS = 100;

    /**
     * Texts of the mail in s_cms_support => key in the translation
     */
    private const MAIL_TEXTS = ['email_subject' => 'emailSubject', 'email_template' => 'emailTemplate'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly FormReader $forms,
        private readonly AttributeForm $attributes,
        private readonly DataPersisterInterface $attributePersister,
        private readonly UsageCheck $usages,
        private readonly TranslationStore $translations,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @param array<string, mixed> $body "fields": fields to begin with
     */
    public function create(array $body, AdminApiContext $context): int
    {
        $fields = $body['fields'] ?? [];
        unset($body['fields']);
        if (!\is_array($fields) || !array_is_list($fields) || \count($fields) > self::MAX_FIELDS) {
            throw ProblemException::badRequest(\sprintf('"fields" must be a list of at most %d fields.', self::MAX_FIELDS));
        }
        $id = $this->transactional(function () use ($body, $fields, $context): int {
            $checked = FormInput::check($body, null, $this->shopIds());
            $attributes = $this->attributes->validate($this->forms->attributeFields($context), $checked['attributes'], 'attributes.', FormInput::ATTRIBUTE_TABLE, 0, $context);
            $errors = [...$checked['errors'], ...$attributes['errors']];
            $used = [];
            $rows = [];
            foreach ($fields as $index => $field) {
                if (!\is_array($field)) {
                    $errors[] = ['field' => 'fields.' . $index, 'code' => 'type'];
                    continue;
                }
                $result = FieldInput::check($field, null, $used);
                foreach ($result['errors'] as $error) {
                    $errors[] = ['field' => 'fields.' . $index . '.' . $error['field'], 'code' => $error['code']];
                }
                $rows[] = $result['values'];
                array_push($used, ...Placeholders::names((string) ($result['values']['typ'] ?? 'text'), (string) ($result['values']['name'] ?? '')));
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }

            $form = new Form();
            // Not visible in the shop before someone says so
            self::apply($form, $checked['values'] + ['active' => false, 'shop_ids' => null]);
            foreach ($rows as $index => $row) {
                $form->addField($this->newField($row, $index + 1));
            }
            $this->models->persist($form);
            $this->models->flush();
            $id = (int) $form->getId();
            // Also creates the row of the free text fields if none are sent
            $this->attributes->persist(FormInput::ATTRIBUTE_TABLE, $id, $attributes['values']);

            return $id;
        });
        $this->renew($id);

        return $id;
    }

    /**
     * Changes the fields sent.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body, AdminApiContext $context): void
    {
        $this->transactional(function () use ($id, $body, $context): void {
            $stored = $this->lock($id);
            $body = ChangeGuard::check($this->forms->changed($stored), $body, 'The form was changed in the meantime.');
            $checked = FormInput::check($body, $stored, $this->shopIds());
            $attributes = $this->attributes->validate($this->forms->attributeFields($context), $checked['attributes'], 'attributes.', FormInput::ATTRIBUTE_TABLE, $id, $context);
            $errors = [...$checked['errors'], ...$attributes['errors']];
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            self::apply($this->model($id), $checked['values']);
            $this->models->flush();
            if ($attributes['values'] !== []) {
                $this->attributes->persist(FormInput::ATTRIBUTE_TABLE, $id, $attributes['values']);
            }
        });
        $this->renew($id);
    }

    /**
     * Copies the form with fields, free text fields and all translations.
     */
    public function duplicate(int $id, string $name): int
    {
        $name = trim($name);
        $checked = FormInput::check(['name' => $name], ['name' => ''], []);
        $errors = $name === '' ? [['field' => 'name', 'code' => 'required']] : $checked['errors'];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $copyId = $this->transactional(function () use ($id, $name): int {
            $row = $this->lock($id);
            $copy = new Form();
            self::apply($copy, ['name' => $name] + $row);
            $copy->setTicketTypeid((int) $row['ticket_typeID']);
            $copy->setIsocode((string) $row['isocode']);
            $fields = [];
            foreach ($this->forms->fieldRows($id) as $fieldRow) {
                $field = $this->newField($fieldRow, (int) $fieldRow['position']);
                $field->setTicketTask((string) $fieldRow['ticket_task']);
                $copy->addField($field);
                $fields[(int) $fieldRow['id']] = $field;
            }
            $this->models->persist($copy);
            $this->models->flush();
            $copyId = (int) $copy->getId();

            // cloneAttribute() copies the translations too, but only if the form has a row of its own
            if ($this->connection->fetchOne('SELECT 1 FROM s_cms_support_attributes WHERE cmsSupportID = ?', [$id]) !== false) {
                $this->attributePersister->cloneAttribute(FormInput::ATTRIBUTE_TABLE, $id, $copyId);
            } else {
                $this->attributes->persist(FormInput::ATTRIBUTE_TABLE, $copyId, []);
                $this->attributePersister->cloneAttributeTranslations(FormInput::ATTRIBUTE_TABLE, $id, $copyId);
            }
            // The copy has a name of its own; a translated one would hide it
            $this->copyTranslations($this->type('form'), $id, $copyId, ['name']);
            foreach ($fields as $fieldId => $field) {
                $this->copyTranslations($this->type('form-field'), $fieldId, (int) $field->getId(), []);
            }

            return $copyId;
        });
        $this->renew($copyId);

        return $copyId;
    }

    /**
     * 409 with the places that link to the form, unless $force is true.
     *
     * @return bool false: there is no such form
     */
    public function delete(int $id, bool $force, AdminApiContext $context): bool
    {
        $deleted = $this->transactional(function () use ($id, $force, $context): bool {
            if ($this->forms->row($id, true) === null) {
                return false;
            }
            $this->usages->assertDeletable('form', $id, $force, $context);
            foreach ($this->forms->fieldRows($id) as $field) {
                $this->translations->remove($this->type('form-field'), (int) $field['id']);
            }
            $this->translations->remove($this->type('form'), $id);
            $this->models->remove($this->model($id));
            $this->models->flush();

            return true;
        });
        if ($deleted) {
            $this->refresh->form($id);
        }

        return $deleted;
    }

    /**
     * @param array<string, mixed> $body
     */
    public function createField(int $formId, array $body): void
    {
        $this->transactional(function () use ($formId, $body): void {
            $this->lock($formId);
            $rows = $this->forms->fieldRows($formId);
            if (\count($rows) >= self::MAX_FIELDS) {
                throw new ProblemException(409, 'Conflict', \sprintf('A form can have at most %d fields.', self::MAX_FIELDS), 'about:blank', [], null, ['code' => 'too_many_fields']);
            }
            $checked = FieldInput::check($body, null, FormReader::inputNames($rows));
            if ($checked['errors'] !== []) {
                throw ProblemException::invalidFields($checked['errors']);
            }
            $field = $this->newField($checked['values'], 1 + max([0, ...array_map(static fn (array $row): int => (int) $row['position'], $rows)]));
            $field->setForm($this->model($formId));
            $this->models->persist($field);
            $this->flushField();
        });
        $this->refresh->form($formId);
    }

    /**
     * Changes the values sent. A new name breaks its placeholder in the mail; with "updatePlaceholders" the mail and its
     * translations get the new one.
     *
     * @param array<string, mixed> $body
     */
    public function updateField(int $formId, int $fieldId, array $body): void
    {
        $placeholders = $body['updatePlaceholders'] ?? false;
        if (!\is_bool($placeholders)) {
            throw ProblemException::badRequest('"updatePlaceholders" must be true or false.');
        }
        unset($body['updatePlaceholders']);
        $this->transactional(function () use ($formId, $fieldId, $body, $placeholders): void {
            $form = $this->lock($formId);
            $stored = null;
            $others = [];
            foreach ($this->forms->fieldRows($formId) as $row) {
                if ((int) $row['id'] === $fieldId) {
                    $stored = $row;
                } else {
                    $others[] = $row;
                }
            }
            if ($stored === null) {
                throw ProblemException::notFound('Unknown field.');
            }
            $body = ChangeGuard::check(FormReader::fieldChanged($stored), $body, 'The field was changed in the meantime.');
            $checked = FieldInput::check($body, $stored, FormReader::inputNames($others));
            if ($checked['errors'] !== []) {
                throw ProblemException::invalidFields($checked['errors']);
            }
            self::applyField($this->fieldModel($fieldId), $checked['values']);
            $this->flushField();
            if ($placeholders) {
                $after = $checked['values'] + $stored;
                $this->renamePlaceholders($form, $fieldId, Placeholders::names((string) $stored['typ'], (string) $stored['name']), Placeholders::names((string) $after['typ'], (string) $after['name']));
            }
        });
        $this->refresh->form($formId);
    }

    public function deleteField(int $formId, int $fieldId): void
    {
        $this->transactional(function () use ($formId, $fieldId): void {
            $this->lock($formId);
            if (!\in_array($fieldId, $this->fieldIds($formId), true)) {
                throw ProblemException::notFound('Unknown field.');
            }
            $this->translations->remove($this->type('form-field'), $fieldId);
            $this->models->remove($this->fieldModel($fieldId));
            $this->models->flush();
        });
        $this->refresh->form($formId);
    }

    /**
     * @param list<int> $fieldIds all fields of the form in the new order
     */
    public function sortFields(int $formId, array $fieldIds): void
    {
        $this->transactional(function () use ($formId, $fieldIds): void {
            $this->lock($formId);
            $current = $this->fieldIds($formId);
            if (\count($current) !== \count($fieldIds) || array_diff($current, $fieldIds) !== []) {
                // Someone else has added or removed a field
                throw new ProblemException(409, 'Conflict', 'The fields of the form were changed in the meantime.', 'about:blank', [], null, ['code' => 'fields_changed']);
            }
            foreach ($fieldIds as $index => $fieldId) {
                $this->fieldModel($fieldId)->setPosition($index + 1);
            }
            $this->models->flush();
        });
        $this->refresh->form($formId);
    }

    private function renew(int $id): void
    {
        $this->refresh->form($id);
        $this->refresh->seo('form', $id);
    }

    /**
     * @param array<string, mixed> $form   row
     * @param list<string>         $before names of the inputs
     * @param list<string>         $after
     */
    private function renamePlaceholders(array $form, int $fieldId, array $before, array $after): void
    {
        $names = [];
        foreach ($before as $index => $name) {
            if (isset($after[$index]) && $after[$index] !== $name) {
                $names[$name] = $after[$index];
            }
        }
        if ($names === []) {
            return;
        }
        $id = (int) $form['id'];
        self::apply($this->model($id), array_map(static fn (mixed $text): string => Placeholders::rename((string) $text, $names), array_intersect_key($form, self::MAIL_TEXTS)));
        $this->models->flush();

        $type = $this->type('form');
        $fieldType = $this->type('form-field');
        foreach ($this->translations->translatedShops($type, $id) as $shopId) {
            // In a shop with a translated name of the field the placeholder has that name
            if (($this->translations->read($fieldType, $fieldId, $shopId)['values']['name'] ?? '') !== '') {
                continue;
            }
            $stored = $this->translations->read($type, $id, $shopId)['values'];
            $changes = [];
            foreach (self::MAIL_TEXTS as $key) {
                $text = $stored[$key] ?? null;
                if (\is_string($text) && Placeholders::rename($text, $names) !== $text) {
                    $changes[$key] = Placeholders::rename($text, $names);
                }
            }
            if ($changes !== []) {
                $this->translations->save($type, $id, $shopId, $changes, [], static function (): void {
                });
            }
        }
    }

    /**
     * @param list<string> $without keys of the translation
     */
    private function copyTranslations(TranslationType $type, int $from, int $to, array $without): void
    {
        foreach ($this->translations->translatedShops($type, $from) as $shopId) {
            $values = array_diff_key($this->translations->read($type, $from, $shopId)['values'], array_flip($without));
            if ($values !== []) {
                $this->translations->save($type, $to, $shopId, $values, [], static function (): void {
                });
            }
        }
    }

    /**
     * @param array<string, string|int> $values by column
     */
    private function newField(array $values, int $position): Field
    {
        $field = new Field();
        self::applyField($field, $values + ['name' => '', 'label' => '', 'typ' => 'text', 'class' => '', 'value' => '', 'note' => '', 'error_msg' => '', 'required' => 0]);
        $field->setPosition($position);

        return $field;
    }

    /**
     * Names the database takes for equal, although they differ, e.g. an old name with an accent.
     */
    private function flushField(): void
    {
        try {
            $this->models->flush();
        } catch (UniqueConstraintViolationException) {
            throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
        }
    }

    /**
     * @return list<int>
     */
    private function fieldIds(int $formId): array
    {
        return array_map(static fn (array $row): int => (int) $row['id'], $this->forms->fieldRows($formId));
    }

    /**
     * @return list<int>
     */
    private function shopIds(): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops'));
    }

    private function type(string $name): TranslationType
    {
        return $this->translationTypes->get($name) ?? throw new RuntimeException(\sprintf('The translation type "%s" is missing.', $name));
    }

    /**
     * @return array<string, mixed>
     */
    private function lock(int $id): array
    {
        return $this->forms->row($id, true) ?? throw ProblemException::notFound('Unknown form.');
    }

    private function model(int $id): Form
    {
        return $this->models->find(Form::class, $id) ?? throw ProblemException::notFound('Unknown form.');
    }

    private function fieldModel(int $id): Field
    {
        return $this->models->find(Field::class, $id) ?? throw ProblemException::notFound('Unknown field.');
    }

    /**
     * @param array<string, mixed> $values by column
     */
    private static function apply(Form $form, array $values): void
    {
        foreach ($values as $column => $value) {
            match ($column) {
                'name' => $form->setName((string) $value),
                'active' => $form->setActive((bool) $value),
                'email' => $form->setEmail((string) $value),
                'email_subject' => $form->setEmailSubject((string) $value),
                'email_template' => $form->setEmailTemplate((string) $value),
                'text' => $form->setText((string) $value),
                'text2' => $form->setText2((string) $value),
                'meta_title' => $form->setMetaTitle((string) $value),
                'meta_keywords' => $form->setMetaKeywords((string) $value),
                'meta_description' => $form->setMetaDescription((string) $value),
                'shop_ids' => $form->setShopIds($value),
                default => null,
            };
        }
    }

    /**
     * @param array<string, mixed> $values by column
     */
    private static function applyField(Field $field, array $values): void
    {
        foreach ($values as $column => $value) {
            match ($column) {
                'name' => $field->setName((string) $value),
                'label' => $field->setLabel((string) $value),
                'typ' => $field->setTyp((string) $value),
                'class' => $field->setClass((string) $value),
                'value' => $field->setValue((string) $value),
                'note' => $field->setNote((string) $value),
                'error_msg' => $field->setErrorMsg((string) $value),
                'required' => $field->setRequired((int) $value),
                default => null,
            };
        }
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }
}
