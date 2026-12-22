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

namespace Nuevo5\AdminApi\ContentEntry;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\ContentType\EntryTranslations;
use Nuevo5\AdminApi\ContentType\TypeAddresses;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\RecordFieldChecker;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Api\Exception\CustomValidationException;

/**
 * Reads, saves and deletes the entries of a content type (docs/backend/content-entries.md).
 */
final class EntryManager
{
    public function __construct(
        private readonly Connection $connection,
        private readonly EntryRepositories $repositories,
        private readonly EntryCells $cells,
        private readonly RecordFieldChecker $records,
        private readonly EntryTranslations $translations,
        private readonly TypeAddresses $addresses,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * "classicFilled" names the fields without input that have a value.
     *
     * @return array<string, mixed>
     */
    public function detail(EntryType $type, int $id, string $origin, AdminApiContext $context): array
    {
        $row = $this->row($type, $id, false);
        $values = [];
        $filled = [];
        foreach ($type->fields as $name => $field) {
            if ($field->input() !== null) {
                $values[$name] = $field->toApi($row[$name] ?? null);
            } elseif (!EntryField::isEmpty($row[$name] ?? null)) {
                $filled[] = $field->name;
            }
        }

        return [
            'id' => $id,
            'label' => EntryCells::label($type, $id, $this->cells->of($type, [$row], false, $context)[0]),
            'values' => (object) $values,
            'classicFilled' => $filled,
            'addresses' => $type->showInFrontend ? $this->addresses->entry($type->name, $id, $origin) : [],
            'createdAt' => EntryList::time($row['created_at'] ?? null),
            'updatedAt' => EntryList::time($row['updated_at'] ?? null),
            'changed' => ChangeGuard::fingerprint($row),
        ];
    }

    /**
     * @param array<string, mixed> $body {"values": {...}}
     */
    public function create(EntryType $type, array $body, AdminApiContext $context): int
    {
        $data = $this->input($type, $body, [], $context);
        $id = $this->store($type, $data, null);
        $this->refresh($type, $id);

        return $id;
    }

    /**
     * Changes the values sent; everything else stays as it is stored, also fields only a plugin can read.
     *
     * @param array<string, mixed> $body {"values": {...}, "changed": "...", "force": false}
     */
    public function update(EntryType $type, int $id, array $body, AdminApiContext $context): void
    {
        $changed = $this->connection->transactional(function () use ($type, $id, $body, $context): bool {
            $row = $this->row($type, $id, true);
            $data = $this->input($type, ChangeGuard::check(ChangeGuard::fingerprint($row), $body), $row, $context);
            if (array_filter($data, static fn (mixed $value, string $name): bool => $value !== $row[$name], ARRAY_FILTER_USE_BOTH) === []) {
                return false;
            }
            $this->store($type, $data, $id);

            return true;
        });
        if ($changed) {
            $this->refresh($type, $id);
        }
    }

    /**
     * Deletes the entry with its translations and SEO addresses. The caller calls refresh() afterwards.
     *
     * @return bool false if there is no such entry
     */
    public function delete(EntryType $type, int $id, bool $force, AdminApiContext $context): bool
    {
        return $this->connection->transactional(function () use ($type, $id, $force, $context): bool {
            if ($this->find($type, $id, true) === null) {
                return false;
            }
            if ($this->usages->supports($type->recordType())) {
                $this->usages->assertDeletable($type->recordType(), $id, $force, $context);
            }
            $this->repositories->get($type)->delete($id);
            $this->translations->remove($type->table(), $id);
            $this->connection->delete('s_core_rewrite_urls', ['org_path' => TypeAddresses::entryTarget($type->name, $id)]);

            return true;
        });
    }

    /**
     * Pages with entries have no cache id, and any page can show them: shopping worlds, linked entries, articles.
     */
    public function refresh(EntryType $type, ?int $id = null): void
    {
        $this->refresh->everything();
        if ($id !== null) {
            $this->refresh->seo($type->recordType(), $id);
        }
    }

    public function label(EntryType $type, int $id, AdminApiContext $context): string
    {
        return EntryCells::label($type, $id, $this->cells->of($type, [$this->row($type, $id, false)], false, $context)[0]);
    }

    /**
     * Values of all fields for the table: the stored ones with those sent.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $row  stored row, [] for a new entry
     *
     * @return array<string, mixed>
     */
    private function input(EntryType $type, array $body, array $row, AdminApiContext $context): array
    {
        $values = $body['values'] ?? null;
        if (array_diff(array_keys($body), ['values']) !== [] || !\is_array($values) || ($values !== [] && array_is_list($values))) {
            throw ProblemException::badRequest('Send the values of the entry as object "values".');
        }
        $errors = [];
        foreach (array_diff(array_map(strval(...), array_keys($values)), array_keys($type->fields)) as $unknown) {
            $errors[] = ['field' => 'values.' . mb_substr($unknown, 0, 64), 'code' => 'unknown'];
        }
        $data = [];
        foreach ($type->fields as $name => $field) {
            $input = $field->input();
            $stored = $row[$name] ?? null;
            if ($input === null) {
                if (\array_key_exists($name, $values)) {
                    $errors[] = ['field' => 'values.' . $name, 'code' => 'readOnly'];
                } elseif ($field->required && EntryField::isEmpty($stored)) {
                    $errors[] = ['field' => 'values.' . $name, 'code' => 'classicRequired'];
                }
                $data[$name] = $row !== [] ? $stored : $field->toStored(null);
                continue;
            }
            $before = $field->toApi($stored);
            // A value that does not change stays valid and as it is stored; a missing one must be filled in
            $value = \array_key_exists($name, $values) ? $values[$name] : ($row === [] && $input['type'] === 'boolean' ? false : $before);
            if ($row !== [] && $value === $before && !($input['required'] && EntryField::isEmpty($before))) {
                $data[$name] = $stored;
                continue;
            }
            $result = $field->validate($value);
            $error = $result['error'] ?? $this->records->check($input, $result['value'], $before, $context);
            if ($error !== null) {
                $errors[] = ['field' => 'values.' . $name, 'code' => $error];
                continue;
            }
            $data[$name] = $field->toStored($result['value'] ?? null);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function store(EntryType $type, array $data, ?int $id): int
    {
        try {
            return $this->repositories->get($type)->save($data, $id);
        } catch (CustomValidationException $exception) {
            // E.g. of a plugin that decorates the repository
            throw new ProblemException(422, 'Unprocessable Content', $exception->getMessage(), 'about:blank', [], $exception, ['code' => 'refused']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(EntryType $type, int $id, bool $lock): array
    {
        return $this->find($type, $id, $lock) ?? throw ProblemException::notFound('Unknown entry.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function find(EntryType $type, int $id, bool $lock): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM `' . $type->table() . '` WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $type->row($row) : null;
    }
}
