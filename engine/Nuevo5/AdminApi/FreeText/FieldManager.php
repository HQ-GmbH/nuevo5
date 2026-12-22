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

namespace Nuevo5\AdminApi\FreeText;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeFieldMapper;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\AttributeBundle\Service\ConfigurationStruct;
use Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface;
use Shopware\Bundle\AttributeBundle\Service\TypeMappingInterface;

/**
 * Free text fields of the tables: reading, creating, changing, emptying and deleting them, with everything that belongs
 * to a field: the tables that share it, texts in other languages, translated values, generated models and caches.
 *
 * @phpstan-import-type Field from FieldInput
 * @phpstan-import-type Texts from FieldInput
 *
 * @phpstan-type Permissions array{edit: bool, rename: bool, changeType: bool, delete: bool}
 * @phpstan-type StoredField array{name: string, type: string, entity: string|null, options: list<array{value: string, label: string}>, label: string, helpText: string, supportText: string, position: int, displayInBackend: bool, translatable: bool, readOnly: bool, defaultValue: bool|float|int|string|null, kind: 'own'|'core'|'system', configured: bool, permissions: Permissions}
 * @phpstan-type TableImpact array{table: string, rows: int, values: int, lost: int, shortened: int, unfit: int}
 * @phpstan-type Usages list<array{type: string, count: int, effect: string, examples: list<array{id: int, label: string, description: string|null}>}>
 * @phpstan-type Impact array{rows: int, values: int, lost: int, shortened: int, unfit: int, translatedValues: int, tables: list<TableImpact>, options: list<array{value: string, count: int}>, usages: Usages, searchIndexRebuild: bool}
 * @phpstan-type Notices array{modelsGenerated: bool, searchIndexRebuild: bool}
 */
final class FieldManager
{
    /**
     * Created or configured in the free text field management
     */
    public const KIND_OWN = 'own';

    /**
     * Exists in every shop, e.g. attr1; free to use
     */
    public const KIND_CORE = 'core';

    /**
     * Belongs to a plugin or to the shop itself
     */
    public const KIND_SYSTEM = 'system';

    private const MAX_OPTION_COUNTS = 1000;

    private const SEARCH_INDEX_TABLES = ['s_articles_attributes'];

    /**
     * Search of the classic backend with Elasticsearch
     */
    private const BACKEND_SEARCH_INDEX_TABLES = ['s_articles_attributes', 's_order_attributes', 's_user_attributes'];

    public function __construct(
        private readonly Connection $connection,
        private readonly FieldTables $tables,
        private readonly CrudServiceInterface $crudService,
        private readonly TypeMappingInterface $typeMapping,
        private readonly FieldSchema $schema,
        private readonly FieldTexts $texts,
        private readonly FieldValueTranslations $valueTranslations,
        private readonly FieldUsages $usages,
        private readonly ModelRefresh $models,
        private readonly ContentRefresh $refresh,
        private readonly bool $searchIndex,
        private readonly bool $backendSearchIndex,
    ) {
    }

    /**
     * @return array<string, array{own: int, visible: int}> by table
     */
    public function counts(): array
    {
        $counts = [];
        foreach ($this->connection->fetchAllAssociative('SELECT table_name, SUM(custom) AS own, SUM(display_in_backend) AS visible FROM s_attribute_configuration GROUP BY table_name') as $row) {
            $counts[(string) $row['table_name']] = ['own' => (int) $row['own'], 'visible' => (int) $row['visible']];
        }

        return $counts;
    }

    /**
     * Without the ids; sorted as in the forms.
     *
     * @return list<StoredField>
     */
    public function fields(string $table): array
    {
        $fields = [];
        foreach ($this->crudService->getList($table) as $column) {
            if (!$this->tables->isFixed($table, (string) $column->getColumnName())) {
                $fields[] = $this->describe($table, $column);
            }
        }

        return $fields;
    }

    /**
     * @return StoredField
     */
    public function field(string $table, string $name): array
    {
        foreach ($this->fields($table) as $field) {
            if ($field['name'] === $name) {
                return $field;
            }
        }
        throw ProblemException::notFound('This table has no free text field with this name.');
    }

    /**
     * @param StoredField $field
     * @param list<int>   $locales
     *
     * @return array<int, Texts> by language
     */
    public function translations(string $table, array $field, array $locales): array
    {
        return $this->texts->read($table, $field['name'], self::baseTexts($field), $locales);
    }

    /**
     * @param StoredField       $field
     * @param array<int, Texts> $translations
     */
    public static function fingerprint(array $field, array $translations): string
    {
        return ChangeGuard::fingerprint([
            'field' => $field,
            'translations' => array_map(static fn (int $locale, array $texts): array => [$locale, $texts], array_keys($translations), $translations),
        ]);
    }

    /**
     * What a change of the type, emptying or deleting would do.
     *
     * @return Impact
     */
    public function impact(string $table, string $name, ?string $type, ?string $entity, AdminApiContext $context): array
    {
        $field = $this->field($table, $name);

        $tables = [];
        foreach ($this->sharing($table, $name) as $shared) {
            // The tables can have different types, e.g. after a change by a plugin
            $own = $shared === $table ? $field : $this->field($shared, $name);
            $conversion = self::conversion($own, $type ?? $own['type'], $entity ?? ($type !== null ? $field : $own)['entity']);
            $count = $this->schema->count($shared, $name, [
                'values' => FieldConversion::filled($own['type']),
                'lost' => $conversion->lost(),
                'shortened' => $conversion->partlyLost(),
                'unfit' => $conversion->unfit ?? '0',
            ]);
            $tables[] = [
                'table' => $shared,
                'rows' => $count['rows'] ?? 0,
                'values' => $count['values'] ?? 0,
                'lost' => $count['lost'] ?? 0,
                'shortened' => $count['shortened'] ?? 0,
                'unfit' => $count['unfit'] ?? 0,
            ];
        }
        // The copies of translated values are no records of their own
        $records = array_filter($tables, static fn (array $row): bool => $row['table'] !== FieldTables::TRANSLATIONS);

        return [
            'rows' => (int) array_sum(array_column($records, 'rows')),
            'values' => (int) array_sum(array_column($records, 'values')),
            'lost' => (int) array_sum(array_column($tables, 'lost')),
            'shortened' => (int) array_sum(array_column($tables, 'shortened')),
            'unfit' => (int) array_sum(array_column($records, 'unfit')),
            'translatedValues' => $this->valueTranslations->count($this->sharing($table, $name), $name),
            'tables' => $tables,
            'options' => $field['type'] === TypeMappingInterface::TYPE_COMBOBOX ? $this->schema->valueCounts($table, $name, self::MAX_OPTION_COUNTS) : [],
            'usages' => $this->usages->find($this->sharing($table, $name), $name, $context),
            'searchIndexRebuild' => $this->needsSearchIndex($this->sharing($table, $name)),
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @param list<int>            $locales
     *
     * @return array{name: string, notices: Notices}
     */
    public function create(string $table, array $body, array $locales): array
    {
        return $this->schema->run(function () use ($table, $body, $locales): array {
            $tables = [$table, ...$this->tables->depending($table)];
            $input = FieldInput::read($body, null, $this->nextPosition($table), $this->taken($tables, null), $this->reservedNames(), $this->entities(), $locales);
            self::assertValid($input['errors']);
            $field = $input['field'];

            foreach ($tables as $shared) {
                $this->schema->create($shared, $field['name'], $field['type'], self::settings($field, true), $field['defaultValue']);
            }
            $this->connection->transactional(fn () => $this->writeTexts($tables, $field, $input['translations'] ?? [], $locales));

            return ['name' => $field['name'], 'notices' => $this->finish($tables, false)];
        });
    }

    /**
     * @param array<string, mixed> $body
     * @param string|null          $confirm name of the field, needed if values get lost
     * @param list<int>            $locales
     *
     * @return array{name: string, notices: Notices}
     */
    public function update(string $table, string $name, array $body, ?string $confirm, array $locales, AdminApiContext $context): array
    {
        return $this->schema->run(function () use ($table, $name, $body, $confirm, $locales, $context): array {
            $stored = $this->field($table, $name);
            self::assertEditable($stored);
            $translations = $this->translations($table, $stored, $locales);
            $body = ChangeGuard::check(self::fingerprint($stored, $translations), $body, 'The field was changed in the meantime.');

            $tables = $this->sharing($table, $name);
            // A shared table without the column gets it now, e.g. attr6 in the translations of the articles
            $missing = array_values(array_filter($this->tables->depending($table), fn (string $shared): bool => !$this->schema->hasColumn($shared, $name)));
            $all = [$table, ...$this->tables->depending($table)];
            $input = FieldInput::read($body, self::settingsOf($stored), $stored['position'], $this->taken($all, $name), $this->reservedNames(), $this->entities(), $locales);
            $field = $input['field'];
            $renamed = $field['name'] !== $name;
            $typeChanged = $field['type'] !== $stored['type'];
            if ($renamed && !$stored['permissions']['rename']) {
                $input['errors'][] = ['field' => 'name', 'code' => 'readOnly'];
            }
            if ($typeChanged && !$stored['permissions']['changeType']) {
                $input['errors'][] = ['field' => 'type', 'code' => 'readOnly'];
            }
            self::assertValid($input['errors']);
            if ($renamed) {
                $this->assertUnused($tables, $name, $context);
            }

            $settings = self::settings($field, $stored['kind'] === self::KIND_OWN);
            $conversions = [];
            $converted = false;
            foreach ($tables as $shared) {
                $own = $shared === $table ? $stored : $this->field($shared, $name);
                $conversions[$shared] = self::conversion($own, $field['type'], $field['entity']);
                $converted = $converted || $own['type'] !== $field['type'];
            }
            // Also without a new type: a table that shares the field can have another type and gets this one now
            if ($converted) {
                $impact = $this->impact($table, $name, $field['type'], $field['entity'], $context);
                if ($impact['lost'] + $impact['shortened'] > 0 && $confirm !== $name) {
                    throw self::confirmationRequired($impact);
                }
            }

            foreach ($tables as $shared) {
                $this->schema->change($shared, $name, $field['name'], $field['type'], $settings, $field['defaultValue'], $conversions[$shared]);
            }
            foreach ($missing as $shared) {
                $this->schema->create($shared, $field['name'], $field['type'], $settings, $field['defaultValue']);
            }
            // One transaction, because a failure takes back the columns only
            $this->connection->transactional(function () use ($renamed, $tables, $missing, $name, $field, $input, $translations, $locales): void {
                if ($renamed) {
                    foreach ($tables as $shared) {
                        $this->texts->rename($shared, $name, $field['name']);
                    }
                    $this->valueTranslations->rename($tables, $name, $field['name']);
                }
                // Not the tables where a plugin owns the field: their texts belong to the plugin
                $this->writeTexts([...$tables, ...$missing], $field, $input['translations'] ?? $translations, $locales);
            });
            if (!$renamed && !$converted && $missing === []) {
                return ['name' => $field['name'], 'notices' => ['modelsGenerated' => true, 'searchIndexRebuild' => false]];
            }

            return ['name' => $field['name'], 'notices' => $this->finish($all, true)];
        });
    }

    /**
     * Deletes the field in all tables that share it, with all values.
     *
     * @return Notices
     */
    public function delete(string $table, string $name, ?string $confirm, AdminApiContext $context): array
    {
        return $this->schema->run(function () use ($table, $name, $confirm, $context): array {
            $field = $this->field($table, $name);
            if (!$field['permissions']['delete']) {
                throw self::locked();
            }
            $tables = $this->sharing($table, $name);
            $this->assertUnused($tables, $name, $context);
            if ($confirm !== $name) {
                throw self::confirmationRequired($this->impact($table, $name, null, null, $context));
            }
            try {
                // The table of the request last: if one table fails, the field is still there and can be deleted again
                foreach (array_reverse($tables) as $shared) {
                    $this->schema->delete($shared, $name);
                }
            } finally {
                $notices = $this->finish($tables, true);
            }
            foreach ($tables as $shared) {
                $this->texts->remove($shared, $name);
            }
            $this->valueTranslations->remove($tables, $name);

            return $notices;
        });
    }

    /**
     * Empties the field for all records of the table and removes the translated values. Tables that share the field keep
     * their values: they belong to other records, e.g. to orders that are finished.
     *
     * @return Notices
     */
    public function reset(string $table, string $name, ?string $confirm, AdminApiContext $context): array
    {
        return $this->schema->run(function () use ($table, $name, $confirm, $context): array {
            self::assertEditable($this->field($table, $name));
            if ($confirm !== $name) {
                throw self::confirmationRequired($this->impact($table, $name, null, null, $context));
            }
            $tables = [$table];
            // Copies of the translated values of the articles
            if ($table === 's_articles_attributes' && $this->schema->hasColumn(FieldTables::TRANSLATIONS, $name)) {
                $this->schema->reset(FieldTables::TRANSLATIONS, $name);
            }
            $this->schema->reset($table, $name);
            $this->valueTranslations->remove($tables, $name);
            $this->refresh->everything();

            return ['modelsGenerated' => true, 'searchIndexRebuild' => $this->needsSearchIndex($tables)];
        });
    }

    public function generateModels(): bool
    {
        return $this->schema->run(fn (): bool => $this->models->refresh(array_map(strval(...), array_keys($this->tables->all()))));
    }

    /**
     * Words the AttributeBundle refuses as names of columns, in lower case.
     *
     * @return list<string>
     */
    public function reservedNames(): array
    {
        $words = include __DIR__ . '/../../../Shopware/Bundle/AttributeBundle/DependencyInjection/Resources/column_name_blacklist.php';

        return array_values(array_unique(array_map(static fn (mixed $word): string => strtolower((string) $word), (array) $words)));
    }

    /**
     * Place behind the last field of the forms.
     */
    public function nextPosition(string $table): int
    {
        return (int) $this->connection->fetchOne('SELECT COALESCE(MAX(position), 0) + 1 FROM s_attribute_configuration WHERE table_name = ?', [$table]);
    }

    /**
     * The forms read the texts by table and field, so every table that shares the field needs them.
     *
     * @param list<string>      $tables
     * @param Field             $field
     * @param array<int, Texts> $translations
     * @param list<int>         $locales
     */
    private function writeTexts(array $tables, array $field, array $translations, array $locales): void
    {
        foreach ($tables as $table) {
            if ($table !== FieldTables::TRANSLATIONS) {
                $this->texts->write($table, $field['name'], self::baseTexts($field), $translations, $locales);
            }
        }
    }

    /**
     * @param list<string> $tables
     *
     * @return Notices
     */
    private function finish(array $tables, bool $valuesChanged): array
    {
        $generated = $this->models->refresh(array_values(array_filter($tables, static fn (string $table): bool => $table !== FieldTables::TRANSLATIONS)));
        if ($valuesChanged) {
            $this->refresh->everything();
        }

        return ['modelsGenerated' => $generated, 'searchIndexRebuild' => $this->needsSearchIndex($tables)];
    }

    /**
     * Tables that have this field: the table itself first, then those that share it. A column that belongs to a plugin
     * there or is a fixed column is left alone.
     *
     * @return non-empty-list<string>
     */
    private function sharing(string $table, string $name): array
    {
        $tables = [$table];
        foreach ($this->tables->depending($table) as $shared) {
            if ($this->tables->isFixed($shared, $name) || !$this->schema->hasColumn($shared, $name)) {
                continue;
            }
            if ($shared === FieldTables::TRANSLATIONS || $this->field($shared, $name)['permissions']['edit']) {
                $tables[] = $shared;
            }
        }

        return $tables;
    }

    /**
     * Names no field of these tables may have.
     *
     * @param list<string> $tables
     *
     * @return list<string>
     */
    private function taken(array $tables, ?string $except): array
    {
        $taken = [];
        foreach ($tables as $table) {
            array_push($taken, ...array_filter($this->schema->columns($table), static fn (string $column): bool => $column !== $except));
            $model = $this->tables->modelName($table);
            if ($model !== null) {
                array_push($taken, $model, ...$this->models->recordNames((string) $this->tables->model($table)));
            }
        }

        return array_values(array_unique($taken));
    }

    /**
     * @return list<string>
     */
    private function entities(): array
    {
        return array_values(array_map(static fn (array $entity): string => (string) $entity['entity'], $this->typeMapping->getEntities()));
    }

    /**
     * @return StoredField
     */
    private function describe(string $table, ConfigurationStruct $column): array
    {
        $name = (string) $column->getColumnName();
        $type = strtolower((string) $column->getColumnType());
        $core = $this->tables->isCore($table, $name);
        $own = !$core && $column->isConfigured() && $column->isCustom();
        $editable = $core || $own;

        return [
            'name' => $name,
            'type' => \in_array($type, FieldInput::TYPES, true) ? $type : TypeMappingInterface::TYPE_STRING,
            // The settings of a new shop contain the text "NULL"
            'entity' => !\in_array($entity = ltrim((string) $column->getEntity(), '\\'), ['', 'NULL'], true) ? $entity : null,
            'options' => array_values(AttributeFieldMapper::options($column->getArrayStore())),
            'label' => (string) $column->getLabel(),
            'helpText' => (string) $column->getHelpText(),
            'supportText' => (string) $column->getSupportText(),
            'position' => (int) $column->getPosition(),
            'displayInBackend' => (bool) $column->displayInBackend(),
            'translatable' => (bool) $column->isTranslatable(),
            'readOnly' => (bool) $column->isReadonly(),
            'defaultValue' => FieldInput::storedDefault($type, $column->getDefaultValue()),
            'kind' => $core ? self::KIND_CORE : ($own ? self::KIND_OWN : self::KIND_SYSTEM),
            'configured' => (bool) $column->isConfigured(),
            'permissions' => ['edit' => $editable, 'rename' => $own, 'changeType' => $editable, 'delete' => $own],
        ];
    }

    /**
     * @param Field|StoredField $field
     *
     * @return array{label: string, helpText: string, supportText: string, options: list<array{value: string, label: string}>}
     */
    private static function baseTexts(array $field): array
    {
        return ['label' => $field['label'], 'helpText' => $field['helpText'], 'supportText' => $field['supportText'], 'options' => $field['options']];
    }

    /**
     * @param StoredField $field
     *
     * @return Field
     */
    private static function settingsOf(array $field): array
    {
        unset($field['kind'], $field['configured'], $field['permissions']);

        return $field;
    }

    /**
     * Settings as the AttributeBundle stores them.
     *
     * @param Field $field
     *
     * @return array<string, mixed>
     */
    private static function settings(array $field, bool $own): array
    {
        return [
            'label' => $field['label'],
            'helpText' => $field['helpText'],
            'supportText' => $field['supportText'],
            'position' => $field['position'],
            'displayInBackend' => $field['displayInBackend'],
            'translatable' => $field['translatable'],
            'readonly' => $field['readOnly'],
            'entity' => $field['entity'],
            'arrayStore' => $field['options'] !== []
                ? json_encode(array_map(static fn (array $option): array => ['key' => $option['value'], 'value' => $option['label']], $field['options']), \JSON_THROW_ON_ERROR)
                : null,
            // Marks fields created here; those of plugins and those every shop has do not have it
            'custom' => $own,
        ];
    }

    /**
     * @param StoredField $stored
     */
    private static function conversion(array $stored, string $type, ?string $entity): FieldConversion
    {
        return FieldConversion::between($stored['type'], $type, self::sameRecords($stored, $type, $entity));
    }

    /**
     * Values stay valid if both types select the same kind of record.
     *
     * @param StoredField $stored
     */
    private static function sameRecords(array $stored, string $type, ?string $entity): bool
    {
        $selections = [TypeMappingInterface::TYPE_SINGLE_SELECTION, TypeMappingInterface::TYPE_MULTI_SELECTION];

        return \in_array($stored['type'], $selections, true) && \in_array($type, $selections, true) && $stored['entity'] !== null && $stored['entity'] === $entity;
    }

    /**
     * @param list<string> $tables
     */
    private function needsSearchIndex(array $tables): bool
    {
        return ($this->searchIndex && array_intersect($tables, self::SEARCH_INDEX_TABLES) !== [])
            || ($this->backendSearchIndex && array_intersect($tables, self::BACKEND_SEARCH_INDEX_TABLES) !== []);
    }

    /**
     * @param list<string> $tables
     */
    private function assertUnused(array $tables, string $name, AdminApiContext $context): void
    {
        $usages = $this->usages->find($tables, $name, $context);
        if ($usages !== []) {
            throw new ProblemException(409, 'Conflict', 'The field is in use.', 'about:blank', [], null, ['code' => 'in_use', 'usages' => $usages, 'forceable' => false, 'suggestion' => null]);
        }
    }

    /**
     * @param StoredField $field
     */
    private static function assertEditable(array $field): void
    {
        if (!$field['permissions']['edit']) {
            throw self::locked();
        }
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     */
    private static function assertValid(array $errors): void
    {
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    private static function locked(): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'This field belongs to the shop or to a plugin.', 'about:blank', [], null, ['code' => 'field_locked']);
    }

    /**
     * @param Impact $impact
     */
    private static function confirmationRequired(array $impact): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'Stored values get lost. Repeat the request with the name of the field as "confirm".', 'about:blank', [], null, ['code' => 'confirmation_required', 'impact' => $impact]);
    }
}
