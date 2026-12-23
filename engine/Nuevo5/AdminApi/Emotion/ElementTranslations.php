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

namespace Nuevo5\AdminApi\Emotion;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TableTranslationType;
use Nuevo5\AdminApi\Translation\TranslationStorage;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationType;
use Shopware\Components\Model\ModelEntity;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Emotion\Data;
use Shopware\Models\Emotion\Element;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\Emotion\Library\Component;
use Shopware\Models\Emotion\Library\Field;
use Throwable;

/**
 * Translations of the elements of a shopping world for one shop. Not a registered type of /v1/translations: which
 * fields there are and what they accept depends on the kind of element, and the element belongs to a shopping world.
 *
 * Values are raw text as in the elements themselves. Keys nobody knows here always stay.
 *
 * @phpstan-type Stored array<string, array{fieldId: int, value: string|null}>
 * @phpstan-type TextField array{id: int, form: array<string, mixed>}
 */
final class ElementTranslations
{
    private readonly TranslationType $type;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly ComponentLibrary $components,
        private readonly EmotionInput $input,
        private readonly TranslationStore $store,
        private readonly EmotionRefresh $refresh,
    ) {
        $this->type = new TableTranslationType(
            $connection,
            'emotion-element',
            [['emotion', 'read']],
            [['emotion', 'update']],
            new TranslationStorage('emotionElement'),
            's_emotion_element',
            'id',
            []
        );
    }

    /**
     * @return array{shopId: int, changed: string|null, fields: list<array{name: string, fieldId: int, value: string|null, original: string|null, inherited: string|null}>}
     */
    public function read(int $emotionId, int $elementId, int $shopId, AdminApiContext $context): array
    {
        $componentId = $this->componentId($emotionId, $elementId);
        $fallbackId = $this->fallback($shopId);
        $translation = $this->store->read($this->type, $elementId, $shopId);
        $inherited = $fallbackId !== null ? $this->store->read($this->type, $elementId, $fallbackId)['values'] : [];
        $stored = $this->stored($elementId);

        $fields = [];
        foreach ($this->fields($this->component($componentId, $context)) as $name => $field) {
            $fields[] = [
                'name' => $name,
                'fieldId' => $stored[$name]['fieldId'] ?? $field['id'],
                'value' => self::text($translation['values'][$name] ?? null),
                'original' => self::text($stored[$name]['value'] ?? null),
                'inherited' => self::text($inherited[$name] ?? null),
            ];
        }

        return ['shopId' => $shopId, 'changed' => TranslationStore::changed($translation), 'fields' => $fields];
    }

    /**
     * Changes the fields in "values"; null or an empty text removes the translation of a field, unless
     * the empty text is what was read.
     *
     * @param array<string, mixed> $body
     */
    public function save(int $emotionId, int $elementId, int $shopId, array $body, AdminApiContext $context): void
    {
        $this->componentId($emotionId, $elementId);
        $this->fallback($shopId);
        // Checks the two properties; the comparison follows with the row locked
        $errors = array_map(
            static fn (int|string $name): array => ['field' => (string) $name, 'code' => 'unknown'],
            array_keys(array_diff_key(ChangeGuard::check(null, $body), ['values' => true]))
        );
        $sent = $body['values'] ?? [];
        if (!\is_array($sent) || ($sent !== [] && array_is_list($sent))) {
            $errors[] = ['field' => 'values', 'code' => 'type'];
            $sent = [];
        }
        $isSaved = $this->transactional(function () use ($emotionId, $elementId, $shopId, $body, $sent, $errors, $context): bool {
            // Nobody deletes the element or changes its values meanwhile
            $this->connection->fetchOne('SELECT id FROM s_emotion WHERE id = ? FOR UPDATE', [$emotionId]);
            $componentId = $this->componentId($emotionId, $elementId);
            $component = $this->component($componentId, $context);
            $fields = $this->fields($component);
            $values = $this->check($sent, $component, $fields, $this->store->read($this->type, $elementId, $shopId)['values'], $context, $errors);
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            if ($values === []) {
                return false;
            }
            $this->store->save($this->type, $elementId, $shopId, $values, [], static function (?string $changed) use ($body): void {
                ChangeGuard::check($changed, $body, 'The translation was changed in the meantime.');
            });
            $this->addMissingRows($emotionId, $elementId, $componentId, array_intersect_key($fields, array_filter($values, static fn (?string $value): bool => $value !== null)));

            return true;
        });
        if ($isSaved) {
            $this->refresh->renew([['emotions' => $this->refresh->pages($emotionId)['emotions'], 'categories' => []]]);
        }
    }

    /**
     * Values that change, by name of the field.
     *
     * @param array<array-key, mixed>                  $sent
     * @param array<string, mixed>|null                $component
     * @param array<string, TextField>                 $fields
     * @param array<array-key, mixed>                  $stored
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, string|null>
     */
    private function check(array $sent, ?array $component, array $fields, array $stored, AdminApiContext $context, array &$errors): array
    {
        $values = [];
        // The values of an element whose plugin is inactive can be seen, not changed
        $isActive = $component !== null && (!\is_array($component['plugin'] ?? null) || $component['plugin']['active'] === true);
        foreach ($sent as $name => $value) {
            $name = (string) $name;
            $before = self::text($stored[$name] ?? null);
            if (!isset($fields[$name])) {
                $errors[] = ['field' => 'values.' . $name, 'code' => 'unknown'];
                continue;
            }
            // Also a stored "false", which is read as an empty text and hides the original in the shop
            if ($value === $before) {
                continue;
            }
            if (\is_string($value) && trim($value) === '') {
                $value = null;
            }
            $result = $isActive ? ($value === null ? [null] : $this->input->translation($fields[$name]['form'], $value, $before, $context)) : 'readOnly';
            if (\is_string($result)) {
                $errors[] = ['field' => 'values.' . $name, 'code' => $result];
            } else {
                $values[$name] = $result[0] === '' ? null : $result[0];
            }
        }

        return $values;
    }

    /**
     * The shop translates only fields that have a row of their own.
     *
     * @param array<string, TextField> $fields
     */
    private function addMissingRows(int $emotionId, int $elementId, int $componentId, array $fields): void
    {
        $missing = array_diff_key($fields, $this->stored($elementId));
        foreach ($missing as $field) {
            $row = new Data();
            $row->setElement($this->reference(Element::class, $elementId));
            $row->setEmotion($this->reference(Emotion::class, $emotionId));
            $row->setComponent($this->reference(Component::class, $componentId));
            $row->setField($this->reference(Field::class, $field['id']));
            $row->setValue('');
            $this->models->persist($row);
        }
        if ($missing !== []) {
            $this->models->flush();
        }
    }

    /**
     * Fields with a text of their own in each language; lists and fields without a form are the same in all of them.
     *
     * @param array<string, mixed>|null $component
     *
     * @return array<string, TextField> by name
     */
    private function fields(?array $component): array
    {
        $fields = [];
        foreach ($component['fields'] ?? [] as $field) {
            if ($field['translatable'] === true && $field['form'] !== null && !EmotionValues::isJson((string) $field['valueType'])) {
                $fields[(string) $field['name']] ??= ['id' => (int) $field['id'], 'form' => $field['form']];
            }
        }

        return $fields;
    }

    /**
     * Null if the kind of element does not exist any more.
     *
     * @return array<string, mixed>|null
     */
    private function component(int $id, AdminApiContext $context): ?array
    {
        return array_column($this->components->all($context->getIdentity()->locale ?? null), null, 'id')[$id] ?? null;
    }

    /**
     * Original values by name of the field. The last row of a name applies, as in the shop.
     *
     * @return Stored
     */
    private function stored(int $elementId): array
    {
        $values = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT f.name, v.fieldID, v.value FROM s_emotion_element_value v INNER JOIN s_library_component_field f ON f.id = v.fieldID WHERE v.elementID = ? ORDER BY v.id',
            [$elementId]
        ) as $row) {
            $values[(string) $row['name']] = ['fieldId' => (int) $row['fieldID'], 'value' => self::text($row['value'])];
        }

        return $values;
    }

    private function componentId(int $emotionId, int $elementId): int
    {
        $id = $this->connection->fetchOne(
            'SELECT l.componentID FROM s_emotion_element l INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL WHERE l.id = ? AND e.id = ?',
            [$elementId, $emotionId]
        );

        return $id !== false ? (int) $id : throw ProblemException::notFound('Unknown element of the shopping world.');
    }

    /**
     * Shop whose translation applies where the given one has none. The default shop has the original.
     */
    private function fallback(int $shopId): ?int
    {
        $shop = $this->connection->fetchAssociative('SELECT `default`, fallback_id FROM s_core_shops WHERE id = ?', [$shopId]);
        if ($shop === false) {
            throw ProblemException::notFound('Unknown shop.');
        }
        if ((int) $shop['default'] === 1) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'default_shop']]);
        }

        return (int) $shop['fallback_id'] ?: null;
    }

    private static function text(mixed $value): ?string
    {
        return \is_scalar($value) ? (string) $value : null;
    }

    /**
     * @template T of ModelEntity
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function reference(string $class, int $id): ModelEntity
    {
        return $this->models->getReference($class, $id) ?? throw ProblemException::notFound('Unknown record.');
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
