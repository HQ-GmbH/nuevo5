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
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Usage\Usage;

/**
 * Where a content type is used. The usages of single entries belong to the entries.
 *
 * @phpstan-type FoundUsage array{type: string, count: int, effect: string, examples: list<array{id: int, label: string, description: string|null}>}
 */
final class TypeUsages
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TypeStore $store,
        private readonly TypeRegistration $registration,
        private readonly EntityTypeRegistry $entityTypes,
    ) {
    }

    /**
     * @return list<FoundUsage> those that prevent deleting first
     */
    public function find(string $name, AdminApiContext $context): array
    {
        $emotions = array_map(intval(...), $this->connection->fetchFirstColumn(
            "SELECT DISTINCT e.id FROM s_library_component_field f INNER JOIN s_library_component c ON c.id = f.componentID INNER JOIN s_emotion_element_value v ON v.fieldID = f.id
             INNER JOIN s_emotion_element l ON l.id = v.elementID
             INNER JOIN s_emotion e ON e.id = l.emotionID AND e.preview_id IS NULL
             WHERE c.x_type = 'emotion-components-content-type' AND f.name = 'content_type' AND v.value = ? ORDER BY e.id",
            [$name]
        ));
        $columns = $this->connection->fetchAllAssociative('SELECT id, label, column_name, table_name FROM s_attribute_configuration WHERE entity = ? ORDER BY id', [$name]);

        return array_values(array_filter([
            $this->linking($name),
            self::usage('emotion', \count($emotions), Usage::EFFECT_BREAKS, $this->resolve('emotion', $emotions, $context)),
            self::usage('free-text-field', \count($columns), Usage::EFFECT_BREAKS, array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'label' => ((string) $row['label']) ?: (string) $row['column_name'], 'description' => (string) $row['table_name']],
                $columns
            )),
            $this->roles($name, $context),
        ]));
    }

    /**
     * Content types with a field that links to entries of this type.
     *
     * @return FoundUsage|null
     */
    private function linking(string $name): ?array
    {
        $examples = [];
        foreach ($this->store->all() as $row) {
            if ($row['name'] === $name) {
                continue;
            }
            $type = TypeDefinition::read($row['name'], $row['config']);
            foreach ($type['fields'] as $field) {
                if (\in_array($field['type'], [$name . FieldTypes::SINGLE, $name . FieldTypes::LIST], true)) {
                    $examples[] = ['id' => $row['id'], 'label' => $type['label'], 'description' => $field['label']];
                    break;
                }
            }
        }

        return self::usage('content-type', \count($examples), Usage::EFFECT_BLOCKS, $examples);
    }

    /**
     * @return FoundUsage|null
     */
    private function roles(string $name, AdminApiContext $context): ?array
    {
        $roles = $this->registration->roles($name);

        return self::usage('role', \count($roles), Usage::EFFECT_REMOVES, $this->resolve('role', $roles, $context));
    }

    /**
     * Names of records the user may read.
     *
     * @param list<int> $ids
     *
     * @return list<array{id: int, label: string, description: string|null}>
     */
    private function resolve(string $entity, array $ids, AdminApiContext $context): array
    {
        $type = $this->entityTypes->get($entity);
        if ($ids === [] || $type === null || !RegisteredRights::isAllowed($context, $type->rights())) {
            return [];
        }
        $examples = [];
        foreach ($type->resolve(\array_slice($ids, 0, Usage::MAX_EXAMPLES), 'id') as $item) {
            $examples[] = ['id' => $item->id, 'label' => $item->label, 'description' => $item->description];
        }

        return $examples;
    }

    /**
     * @param list<array{id: int, label: string, description: string|null}> $examples
     *
     * @return FoundUsage|null
     */
    private static function usage(string $type, int $count, string $effect, array $examples): ?array
    {
        return $count > 0 ? ['type' => $type, 'count' => $count, 'effect' => $effect, 'examples' => \array_slice($examples, 0, Usage::MAX_EXAMPLES)] : null;
    }
}
