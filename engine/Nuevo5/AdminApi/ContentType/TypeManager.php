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

namespace Nuevo5\AdminApi\ContentType;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\CacheCleaner;
use Nuevo5\AdminApi\Cache\SeoUrls;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Schema\SchemaChange;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\AdminApi\Usage\Usage;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\ContentTypeBundle\Services\TypeBuilder;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Type as TypeStruct;
use Throwable;

/**
 * Content types: reading, creating, changing, repairing and deleting them, with everything that belongs to a type: the
 * table of its entries, menu entry, rights, texts, translations, addresses and caches.
 *
 * Every change is worked out first (preview). A change that destroys values needs the confirmation of this preview,
 * which contains the numbers, and the password of the user.
 *
 * @phpstan-import-type Type from TypeDefinition
 * @phpstan-import-type Field from TypeDefinition
 * @phpstan-import-type Row from TypeStore
 * @phpstan-import-type FoundUsage from TypeUsages
 *
 * @phpstan-type Impact array{entries: int, added: list<array{name: string, label: string, type: string, column: string, toFill: int}>, changed: list<array{name: string, label: string, fromType: string, type: string, fromColumn: string, column: string, values: int, lost: int, shortened: int, toFill: int}>, removed: list<array{name: string, label: string, type: string, column: string, values: int}>, choices: list<array{name: string, label: string, values: list<array{value: string, count: int}>}>, translations: int, losesData: bool, confirm: string|null}
 * @phpstan-type Preview array{entries: int, added: list<array{name: string, label: string, type: string, column: string, toFill: int}>, changed: list<array{name: string, label: string, fromType: string, type: string, fromColumn: string, column: string, values: int, lost: int, shortened: int, toFill: int}>, removed: list<array{name: string, label: string, type: string, column: string, values: int}>, choices: list<array{name: string, label: string, values: list<array{value: string, count: int}>}>, translations: int, losesData: bool, confirm: string|null, urlExample: string|null, warnings: list<string>}
 * @phpstan-type Notices array{cachesCleared: bool, addressesWritten: bool, addressRunNeeded: bool, cleanedUp: bool}
 * @phpstan-type DeletePreview array{name: string, label: string, entries: int, translations: int, usages: list<FoundUsage>, forceable: bool, confirm: string}
 */
final class TypeManager
{
    public const STATE_OK = 'ok';
    public const STATE_MISSING = 'missing';
    public const STATE_DIFFERS = 'differs';

    private const MAX_CHOICE_VALUES = 20;

    private readonly SchemaChange $change;

    /**
     * @param array<string, class-string> $fieldAlias parameter shopware.bundle.content_type.field_alias
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly TypeStore $store,
        private readonly FieldTypes $fieldTypes,
        private readonly TypeSchema $schema,
        private readonly TypeRegistration $registration,
        private readonly EntryTranslations $translations,
        private readonly TypeAddresses $addresses,
        private readonly TypeUsages $usages,
        private readonly TypeProvider $provider,
        private readonly PasswordConfirmation $password,
        private readonly CacheCleaner $caches,
        private readonly SeoUrls $seoUrls,
        private readonly LoggerInterface $logger,
        private readonly array $fieldAlias,
    ) {
        $this->change = new SchemaChange($connection, $logger, 'content_types');
    }

    /**
     * @return list<array{name: string, label: string, origin: string, plugin: string|null, menuIcon: string, showInFrontend: bool, fields: int, entries: int|null, tableState: string, menuId: int|null}>
     */
    public function all(): array
    {
        $rows = $this->store->all();
        $counts = $this->schema->counts(array_map(static fn (array $row): string => TypeSchema::table($row['name']), $rows));
        $types = [];
        foreach ($rows as $row) {
            $type = TypeDefinition::read($row['name'], $row['config']);
            $types[] = [
                'name' => $type['name'],
                'label' => $type['label'],
                'origin' => $row['source'] === null ? 'own' : 'plugin',
                'plugin' => $row['source'],
                'menuIcon' => $type['menuIcon'],
                'showInFrontend' => $type['showInFrontend'],
                'fields' => \count($type['fields']),
                'entries' => $counts[TypeSchema::table($row['name'])] ?? null,
                'tableState' => $this->tableState($type, array_column($rows, 'name'))['state'],
                'menuId' => $this->registration->menuId($type['name']),
            ];
        }

        return $types;
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $name, string $origin): array
    {
        $row = $this->store->get($name);
        $type = TypeDefinition::read($row['name'], $row['config']);
        $table = TypeSchema::table($row['name']);

        return $type + [
            'origin' => $row['source'] === null ? 'own' : 'plugin',
            'plugin' => $row['source'],
            'controller' => TypeRegistration::controller($row['name']),
            'entries' => $this->schema->counts([$table])[$table] ?? null,
            'table' => ['name' => $table] + $this->tableState($type, $this->store->names()),
            'addresses' => $type['showInFrontend'] ? $this->addresses->overview($row['name'], $origin) : [],
            'menuId' => $this->registration->menuId($row['name']),
            'changed' => self::fingerprint($row),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        $labels = [];
        foreach ($this->store->all() as $row) {
            $labels[$row['name']] = TypeDefinition::read($row['name'], $row['config'])['label'];
        }

        return [
            'fieldTypes' => array_map(static fn (FieldType $type): array => [
                'name' => $type->name,
                'kind' => $type->kind,
                'target' => $type->target,
                'contentType' => $type->type,
                'contentTypeLabel' => $type->type !== null ? $labels[$type->type] ?? $type->type : null,
                'multiple' => $type->multiple,
            ], $this->fieldTypes->all(array_map(strval(...), array_keys($labels)))),
            'menuParents' => $this->registration->menuParents(),
            'robots' => TypeInput::ROBOTS,
            'reservedFieldNames' => ReservedNames::fields(),
            'reservedNames' => ReservedNames::TYPES,
            'defaults' => ['menuIcon' => TypeDefinition::DEFAULT_ICON, 'menuPosition' => TypeDefinition::DEFAULT_POSITION, 'menuParent' => TypeDefinition::DEFAULT_PARENT, 'urlTemplate' => TypeDefinition::DEFAULT_URL, 'robots' => TypeDefinition::DEFAULT_ROBOTS],
        ];
    }

    /**
     * What saving would do to the table, without changing anything.
     *
     * @param array<array-key, mixed> $body
     * @param string|null             $name null for a new type
     *
     * @return Preview
     */
    public function preview(?string $name, array $body): array
    {
        $row = $name !== null ? $this->store->get($name) : null;
        if ($row !== null) {
            self::assertOwn($row);
        }
        $stored = $row !== null ? TypeDefinition::read($row['name'], $row['config']) : null;
        $type = $this->read($body, $stored);
        $plan = $this->plan($stored, $type);
        $impact = $this->impact($plan, $stored, $type);
        $this->assertFillable($plan, $impact, $type);

        $warnings = [];
        if ($type['showInFrontend']) {
            if (!str_contains($type['urlTemplate'], '$item')) {
                // Every entry would get the same address, and only the last one would keep it
                $warnings[] = 'same_address';
            }
            if ($this->addresses->isTaken($type['name'], $type['label'])) {
                $warnings[] = 'address_taken';
            }
        }

        return $impact + [
            'urlExample' => $type['showInFrontend'] ? $this->addresses->example($type, fn (): TypeStruct => $this->struct($type, $row['config'] ?? [])) : null,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array{name: string, notices: Notices}
     */
    public function create(array $body): array
    {
        return $this->change->run(function () use ($body): array {
            $type = $this->read($body, null);
            $config = TypeDefinition::write($type, []);
            $table = TypeSchema::table($type['name']);
            // Left over from an interrupted creation; read() has made sure that it is empty
            if ($this->schema->exists($table)) {
                $this->connection->executeStatement('DROP TABLE `' . $table . '`');
            }
            $this->schema->create($this->change, $table, $this->columns($type));
            $this->connection->transactional(function () use ($type, $config): void {
                $this->store->insert($type['name'], $type['label'], $config);
                $this->registration->write($type);
            });
            $this->change->commit();
            $cleanedUp = $this->attempt('texts', fn () => $this->registration->writeTexts(null, $type));

            return ['name' => $type['name'], 'notices' => $this->finish($type, $config, $cleanedUp, false)];
        });
    }

    /**
     * @param array<array-key, mixed> $body
     * @param string|null             $confirm of the preview, needed if values get lost
     *
     * @return array{name: string, notices: Notices}
     */
    public function update(string $name, array $body, ?string $confirm, AdminApiContext $context): array
    {
        return $this->change->run(function () use ($name, $body, $confirm, $context): array {
            $row = $this->store->get($name);
            self::assertOwn($row);
            $body = ChangeGuard::check(self::fingerprint($row), $body, 'The content type was changed in the meantime.');
            $stored = TypeDefinition::read($row['name'], $row['config']);
            $type = $this->read($body, $stored);
            $config = TypeDefinition::write($type, $row['config']);

            $plan = $this->plan($stored, $type);
            $impact = $this->impact($plan, $stored, $type);
            $this->assertFillable($plan, $impact, $type);
            $this->assertConfirmed($impact, $confirm, $context);

            $this->schema->apply($this->change, $plan, function () use ($row, $stored, $type, $config): void {
                $this->change->undo(fn () => $this->register($stored, $row['config']));
                $this->register($type, $config);
            });
            $cleanedUp = $this->attempt('texts', function () use ($stored, $type, $plan): void {
                $this->connection->transactional(function () use ($stored, $type, $plan): void {
                    $this->registration->writeTexts($stored, $type);
                    $this->translations->removeFields($plan->table, self::untranslated($plan));
                });
            });
            $entryAddresses = $type['showInFrontend'] && $impact['entries'] > 0
                && (!$stored['showInFrontend'] || $stored['urlTemplate'] !== $type['urlTemplate'] || $stored['label'] !== $type['label'] || $stored['titleField'] !== $type['titleField']);

            return ['name' => $type['name'], 'notices' => $this->finish($type, $config, $cleanedUp, $entryAddresses)];
        });
    }

    /**
     * @return DeletePreview
     */
    public function deletePreview(string $name, AdminApiContext $context): array
    {
        $row = $this->store->get($name);
        self::assertOwn($row);
        $table = TypeSchema::table($row['name']);
        $usages = $this->usages->find($row['name'], $context);
        $preview = [
            'name' => $row['name'],
            'label' => TypeDefinition::read($row['name'], $row['config'])['label'],
            'entries' => $this->schema->counts([$table])[$table] ?? 0,
            'translations' => $this->translations->count($table),
            'usages' => $usages,
            'forceable' => array_filter($usages, static fn (array $usage): bool => $usage['effect'] === Usage::EFFECT_BLOCKS) === [],
        ];

        return $preview + ['confirm' => self::token([
            'delete' => $row['name'],
            'entries' => $preview['entries'],
            'translations' => $preview['translations'],
            'usages' => array_map(static fn (array $usage): array => [$usage['type'], $usage['count']], $usages),
        ])];
    }

    /**
     * Deletes the type with all entries. Always needs the confirmation and the password.
     *
     * @return Notices
     */
    public function delete(string $name, ?string $confirm, AdminApiContext $context): array
    {
        return $this->change->run(function () use ($name, $confirm, $context): array {
            $preview = $this->deletePreview($name, $context);
            if (!$preview['forceable']) {
                throw new ProblemException(409, 'Conflict', 'Other content types link to this one.', 'about:blank', [], null, ['code' => 'in_use', 'usages' => $preview['usages'], 'forceable' => false, 'suggestion' => null]);
            }
            if ($confirm !== $preview['confirm']) {
                throw self::confirmationRequired($preview);
            }
            $this->password->require($context);

            $type = $preview['name'];
            $this->schema->putAside($this->change, $type);
            $this->connection->transactional(function () use ($type): void {
                $this->store->delete($type);
                $this->registration->remove($type);
                $this->translations->removeAll(TypeSchema::table($type));
            });
            // The type is gone. If only dropping the table fails, the next type of this name removes it.
            $this->change->commit();
            $cleanedUp = $this->attempt('table', fn () => $this->schema->dropDeleted($type));
            $this->provider->removeType($type);

            return ['cachesCleared' => $this->clearCaches(), 'addressesWritten' => true, 'addressRunNeeded' => false, 'cleanedUp' => $cleanedUp];
        });
    }

    /**
     * Brings table, menu entry and rights in line with the definition, after a change that was interrupted or made
     * directly in the database.
     *
     * @return array{name: string, notices: Notices}
     */
    public function repair(string $name, ?string $confirm, AdminApiContext $context): array
    {
        return $this->change->run(function () use ($name, $confirm, $context): array {
            $row = $this->store->get($name);
            self::assertOwn($row);
            $type = TypeDefinition::read($row['name'], $row['config']);
            $table = TypeSchema::table($row['name']);
            $columns = $this->columns($type);
            $translated = [];
            if (!$this->schema->exists($table) && !$this->schema->bringBack($row['name'])) {
                $this->schema->create($this->change, $table, $columns);
                $this->register($type, $row['config']);
                $this->change->commit();
            } else {
                $plan = $this->schema->plan($table, $columns, $columns, true);
                $impact = $this->impact($plan, $type, $type);
                $this->assertFillable($plan, $impact, $type);
                $this->assertConfirmed($impact, $confirm, $context);
                $this->schema->apply($this->change, $plan, fn () => $this->register($type, $row['config']));
                $translated = self::untranslated($plan);
            }
            $cleanedUp = $this->attempt('texts', function () use ($type, $table, $translated): void {
                $this->registration->writeTexts(null, $type);
                $this->translations->removeFields($table, $translated);
            });

            return ['name' => $type['name'], 'notices' => $this->finish($type, $row['config'], $cleanedUp, false)];
        });
    }

    /**
     * @param array<array-key, mixed> $body
     * @param Type|null               $stored
     *
     * @return Type
     */
    private function read(array $body, ?array $stored): array
    {
        $names = $this->store->names();
        $input = TypeInput::read($body, $stored, $this->fieldTypes, $names, array_column($this->registration->menuParents(), 'controller'));
        $type = $input['type'];
        $errors = $input['errors'];
        $invalid = array_column($errors, 'field');

        if ($stored === null && !\in_array('name', $invalid, true)) {
            $table = TypeSchema::table($type['name']);
            if (($this->schema->counts([$table])[$table] ?? 0) > 0) {
                // Entries of a type nobody knows any more: never overwrite them
                $errors[] = ['field' => 'name', 'code' => 'table_exists'];
            } elseif ($this->registration->hasResource($type['name'])) {
                $errors[] = ['field' => 'name', 'code' => 'taken'];
            }
        }
        if (!\in_array('label', $invalid, true) && $this->registration->isLabelTaken($type['label'], $type['menuParent'], $stored['name'] ?? null)) {
            $errors[] = ['field' => 'label', 'code' => 'taken'];
        }
        if ($stored !== null) {
            array_push($errors, ...$this->cycles($type, $stored));
        }
        if (!\in_array('urlTemplate', $invalid, true) && $type['urlTemplate'] !== ($stored['urlTemplate'] ?? TypeDefinition::DEFAULT_URL) && !$this->addresses->isValid($type['urlTemplate'])) {
            $errors[] = ['field' => 'urlTemplate', 'code' => 'syntax'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if (\strlen(TypeStore::encode(TypeDefinition::write($type, $stored !== null ? $this->store->get($stored['name'])['config'] : []))) > TypeStore::MAX_BYTES) {
            throw ProblemException::invalidFields([['field' => 'fields', 'code' => 'too_large']]);
        }

        return $type;
    }

    /**
     * The shop loads the linked entries of an entry, and theirs, and so on. Two entries that link to each other would
     * never end, so a new link must not lead back to this type.
     *
     * @param Type $type
     * @param Type $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function cycles(array $type, array $stored): array
    {
        $names = $this->store->names();
        $links = [];
        foreach ($this->store->all() as $row) {
            $links[$row['name']] = $this->linkedTypes(TypeDefinition::read($row['name'], $row['config']), $names);
        }
        $before = array_column($stored['fields'], 'type', 'name');
        $errors = [];
        foreach ($type['fields'] as $index => $field) {
            $target = $this->fieldTypes->get($field['type'], $names)->type;
            if ($target === null || ($before[$field['name']] ?? null) === $field['type']) {
                continue;
            }
            $seen = [];
            $open = [$target];
            while ($open !== []) {
                $next = array_pop($open);
                if ($next === $type['name']) {
                    $errors[] = ['field' => 'fields.' . $index . '.type', 'code' => 'cycle'];
                    break;
                }
                if (!isset($seen[$next])) {
                    $seen[$next] = true;
                    array_push($open, ...($links[$next] ?? []));
                }
            }
        }

        return $errors;
    }

    /**
     * @param Type         $type
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function linkedTypes(array $type, array $names): array
    {
        $linked = [];
        foreach ($type['fields'] as $field) {
            $target = $this->fieldTypes->get($field['type'], $names)->type;
            if ($target !== null) {
                $linked[] = $target;
            }
        }

        return $linked;
    }

    /**
     * @param Type $type
     *
     * @return list<FieldColumn>
     */
    private function columns(array $type): array
    {
        $names = $this->store->names();

        return array_map(fn (array $field): FieldColumn => new FieldColumn($field['name'], $field['label'], $this->fieldTypes->get($field['type'], $names), $field['required']), $type['fields']);
    }

    /**
     * @param Type|null $stored
     * @param Type      $type
     */
    private function plan(?array $stored, array $type): TablePlan
    {
        if ($stored === null) {
            // The whole table is new, whatever an interrupted creation has left
            return new TablePlan(TypeSchema::table($type['name']), $this->schema->declarations($this->columns($type)), [], [], [], []);
        }
        $table = TypeSchema::table($stored['name']);
        if (!$this->schema->exists($table)) {
            throw new ProblemException(409, 'Conflict', 'The table of the entries is missing. Repair the content type first.', 'about:blank', [], null, ['code' => 'table_missing']);
        }

        return $this->schema->plan($table, $this->columns($stored), $this->columns($type));
    }

    /**
     * @param Type|null $stored
     * @param Type      $type
     *
     * @return Impact
     */
    private function impact(TablePlan $plan, ?array $stored, array $type): array
    {
        $conditions = [];
        foreach ($plan->changed as $index => $changed) {
            $conversion = $changed['conversion'];
            $conditions['filled' . $index] = ['column' => $changed['current'], 'condition' => $conversion->filled];
            $conditions['lost' . $index] = ['column' => $changed['current'], 'condition' => $conversion->lost];
            $conditions['shortened' . $index] = ['column' => $changed['current'], 'condition' => $conversion->shortened];
        }
        foreach ($plan->removed as $index => $removed) {
            $conditions['removed' . $index] = ['column' => $removed['name'], 'condition' => $removed['filled']];
        }
        $counts = $stored !== null ? $this->schema->count($plan->table, $conditions) : ['rows' => 0];
        $entries = $counts['rows'];

        $changed = [];
        $isRequired = array_column($stored['fields'] ?? [], 'required', 'name');
        foreach ($plan->changed as $index => $item) {
            $field = $item['field'];
            $values = $counts['filled' . $index] ?? 0;
            $lost = $counts['lost' . $index] ?? 0;
            $mustFill = $field->required && $field->type->kind !== FieldType::KIND_BOOLEAN && (!($isRequired[$field->name] ?? false) || $lost > 0 || $item['becomesRequired']);
            $changed[] = [
                'name' => $field->name,
                'label' => $field->label,
                'fromType' => $item['fromType'],
                'type' => $field->type->name,
                'fromColumn' => $item['from'],
                'column' => $item['column'],
                'values' => $values,
                'lost' => $lost,
                'shortened' => $counts['shortened' . $index] ?? 0,
                'toFill' => $mustFill ? $entries - $values + $lost : 0,
            ];
        }
        $removed = [];
        foreach ($plan->removed as $index => $item) {
            $removed[] = ['name' => $item['name'], 'label' => $item['label'], 'type' => $item['type'], 'column' => $item['column'], 'values' => $counts['removed' . $index] ?? 0];
        }
        $translations = $this->translations->count($plan->table, self::untranslated($plan));

        $lossy = array_sum(array_column($changed, 'lost')) + array_sum(array_column($changed, 'shortened')) + array_sum(array_column($removed, 'values')) + $translations;

        return [
            'entries' => $entries,
            'added' => array_map(static fn (array $item): array => [
                'name' => $item['field']->name,
                'label' => $item['field']->label,
                'type' => $item['field']->type->name,
                'column' => $item['column'],
                'toFill' => $item['field']->required && $item['field']->type->kind !== FieldType::KIND_BOOLEAN ? $entries : 0,
            ], $plan->added),
            'changed' => $changed,
            'removed' => $removed,
            'choices' => $stored !== null ? $this->choices($plan, $stored, $type) : [],
            'translations' => $translations,
            'losesData' => $lossy > 0,
            'confirm' => $lossy > 0 ? self::token(['type' => $type['name'], 'changed' => $changed, 'removed' => $removed, 'translations' => $translations]) : null,
        ];
    }

    /**
     * Stored values that are no choice any more. They stay, but the form of the entry cannot show them.
     *
     * @param Type $stored
     * @param Type $type
     *
     * @return list<array{name: string, label: string, values: list<array{value: string, count: int}>}>
     */
    private function choices(TablePlan $plan, array $stored, array $type): array
    {
        $before = array_column($stored['fields'], null, 'name');
        $columns = [];
        foreach ($plan->changed as $changed) {
            if (!$changed['conversion']->keepsColumn()) {
                $columns[$changed['field']->name] = false;
            }
        }
        foreach ($plan->added as $added) {
            $columns[$added['field']->name] = false;
        }
        $choices = [];
        foreach ($type['fields'] as $field) {
            $old = $before[$field['name']] ?? null;
            if ($field['options'] === [] || $old === null || isset($columns[$field['name']]) || ($old['type'] === $field['type'] && $old['options'] === $field['options'])) {
                continue;
            }
            $values = array_diff_key($this->schema->values($plan->table, $field['name']), array_flip(array_column($field['options'], 'value')));
            if ($values !== []) {
                arsort($values);
                $choices[] = [
                    'name' => $field['name'],
                    'label' => $field['label'],
                    'values' => array_map(static fn (int|string $value, int $count): array => ['value' => (string) $value, 'count' => $count], \array_slice(array_keys($values), 0, self::MAX_CHOICE_VALUES), \array_slice(array_values($values), 0, self::MAX_CHOICE_VALUES)),
                ];
            }
        }

        return $choices;
    }

    /**
     * A date cannot be required while there are entries without one: the column has no "empty" value.
     *
     * @param Impact $impact
     * @param Type   $type
     */
    private function assertFillable(TablePlan $plan, array $impact, array $type): void
    {
        $toFill = array_column([...$impact['added'], ...$impact['changed']], 'toFill', 'name');
        $errors = [];
        foreach ([...array_column($plan->added, 'field'), ...array_column($plan->changed, 'field')] as $field) {
            if (($toFill[$field->name] ?? 0) > 0 && !TypeSchema::canBeEmpty($field->type)) {
                $errors[] = ['field' => 'fields.' . (int) array_search($field->name, array_column($type['fields'], 'name'), true) . '.required', 'code' => 'entries_empty'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    /**
     * @param Impact $impact
     */
    private function assertConfirmed(array $impact, ?string $confirm, AdminApiContext $context): void
    {
        if ($impact['confirm'] === null) {
            return;
        }
        if ($confirm !== $impact['confirm']) {
            throw self::confirmationRequired($impact);
        }
        $this->password->require($context);
    }

    /**
     * Fields whose translated values do not belong to them any more.
     *
     * @return list<string>
     */
    private static function untranslated(TablePlan $plan): array
    {
        $names = array_column($plan->removed, 'name');
        foreach ($plan->changed as $changed) {
            if (!$changed['conversion']->keepsColumn()) {
                $names[] = $changed['field']->name;
            }
        }

        return $names;
    }

    /**
     * @param Type         $type
     * @param list<string> $names
     *
     * @return array{state: string, differences: list<array{column: string, problem: string}>, restorable: bool}
     */
    private function tableState(array $type, array $names): array
    {
        $table = TypeSchema::table($type['name']);
        if (!$this->schema->exists($table)) {
            return ['state' => self::STATE_MISSING, 'differences' => [], 'restorable' => $this->schema->exists(TypeSchema::deletedTable($type['name']))];
        }
        $columns = array_map(fn (array $field): FieldColumn => new FieldColumn($field['name'], $field['label'], $this->fieldTypes->get($field['type'], $names), $field['required']), $type['fields']);
        $plan = $this->schema->plan($table, $columns, $columns, true);
        $differences = [];
        foreach ([...array_map(static fn (array $added): string => $added['field']->name, $plan->added), ...$plan->times] as $name) {
            $differences[] = ['column' => $name, 'problem' => 'missing'];
        }
        foreach ($plan->changed as $changed) {
            $differences[] = ['column' => $changed['current'], 'problem' => 'different'];
        }
        foreach ([...array_column($plan->removed, 'name'), ...$plan->leftovers] as $name) {
            $differences[] = ['column' => $name, 'problem' => 'unknown'];
        }

        return ['state' => $differences === [] ? self::STATE_OK : self::STATE_DIFFERS, 'differences' => $differences, 'restorable' => false];
    }

    /**
     * @param Type                    $type
     * @param array<array-key, mixed> $config
     */
    private function register(array $type, array $config): void
    {
        $this->connection->transactional(function () use ($type, $config): void {
            $this->store->update($type['name'], $type['label'], $config);
            $this->registration->write($type);
        });
    }

    /**
     * After the change is stored: a failure here is reported, but nothing is taken back.
     *
     * @param Type                    $type
     * @param array<array-key, mixed> $config
     *
     * @return Notices
     */
    private function finish(array $type, array $config, bool $cleanedUp, bool $entryAddresses): array
    {
        $this->provider->addType($type['name'], $this->struct($type, $config));
        $cleared = $this->clearCaches();
        // Last, because it registers the shops as resources of the running request
        $written = !$type['showInFrontend'] || $this->attempt('addresses', fn () => $this->seoUrls->writeContentTypeOverview(fn (): TypeStruct => $this->struct($type, $config)));

        return ['cachesCleared' => $cleared, 'addressesWritten' => $written, 'addressRunNeeded' => $entryAddresses, 'cleanedUp' => $cleanedUp];
    }

    /**
     * The container holds the definitions, so the generated classes go as well.
     */
    private function clearCaches(): bool
    {
        $result = null;
        $this->attempt('caches', function () use (&$result): void {
            $result = $this->caches->clear([CacheCleaner::CONFIG, CacheCleaner::HTTP, CacheCleaner::PROXY]);
        });

        return $result !== null && $result['failed'] === [];
    }

    /**
     * @param callable(): mixed $work
     */
    private function attempt(string $what, callable $work): bool
    {
        try {
            $work();

            return true;
        } catch (Throwable $exception) {
            $this->logger->error('A step after changing a content type failed.', ['step' => $what, 'exception' => $exception]);

            return false;
        }
    }

    /**
     * The type as the core knows it.
     *
     * @param Type                    $type
     * @param array<array-key, mixed> $config
     */
    private function struct(array $type, array $config): TypeStruct
    {
        /** @var array<string, class-string<\Shopware\Bundle\ContentTypeBundle\Field\FieldInterface>> $alias */
        $alias = $this->fieldAlias;

        return (new TypeBuilder($alias, array_flip($this->store->names())))->createType($type['name'], TypeDefinition::write($type, $config));
    }

    /**
     * @param Row $row
     */
    private static function assertOwn(array $row): void
    {
        if ($row['source'] !== null) {
            throw new ProblemException(409, 'Conflict', 'This content type belongs to a plugin, only the plugin can change it.', 'about:blank', [], null, ['code' => 'plugin_type', 'plugin' => $row['source']]);
        }
    }

    /**
     * @param Row $row
     */
    private static function fingerprint(array $row): string
    {
        return ChangeGuard::fingerprint(['source' => $row['source'], 'config' => $row['config']]);
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function token(array $values): string
    {
        return ChangeGuard::fingerprint($values);
    }

    /**
     * @param Impact|DeletePreview $impact
     */
    private static function confirmationRequired(array $impact): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'Stored values get lost. Show the user "impact" and repeat the request with its "confirm".', 'about:blank', [], null, ['code' => 'confirmation_required', 'impact' => $impact]);
    }
}
