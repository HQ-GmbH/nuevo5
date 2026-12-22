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

namespace Nuevo5\AdminApi\ProductExport;

use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\ProductFeed\ProductFeed;
use Throwable;

/**
 * Saves, copies and deletes product exports through the model, so the Doctrine events of plugins run as before.
 *
 * The blocked records are written as SQL and only where they differ: an export can block thousands of articles, and the
 * model would load each of them.
 *
 * @phpstan-import-type Values from ExportInput
 * @phpstan-import-type Stored from ExportDetails
 */
class ExportWriter
{
    public const TYPE = 'product-export';

    /**
     * Tables of the single records by field
     */
    private const RECORDS = ['categoryId' => 's_categories', 'customerGroupId' => 's_core_customergroups', 'currencyId' => 's_core_currencies'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly DataPersisterInterface $attributePersister,
        private readonly ExportDetails $details,
        private readonly ExportEngine $engine,
        private readonly UsageCheck $usages,
    ) {
    }

    /**
     * Changes only the fields sent. The key of the address is never part of them.
     *
     * @param int|null             $id   null for a new product export
     * @param array<string, mixed> $body
     *
     * @return int id of the product export
     */
    public function save(?int $id, array $body, AdminApiContext $context): int
    {
        $ignore = $body['ignoreTemplateErrors'] ?? false;
        if (!\is_bool($ignore)) {
            throw ProblemException::badRequest('"ignoreTemplateErrors" must be true or false.');
        }
        unset($body['ignoreTemplateErrors']);

        return $this->transaction(fn (): array => $this->write($id, $body, $ignore, $context));
    }

    /**
     * Inactive copy with a key of its own, so the address of the original stays valid. The own filter is copied as
     * well, also if the user may not read it.
     */
    public function duplicate(int $id, string $name): int
    {
        return $this->transaction(function () use ($id, $name): array {
            $stored = $this->details->fields($this->details->row($id, true));
            $copyId = $this->store($this->create(), ['name' => $name, 'active' => false] + $stored);
            $this->attributePersister->cloneAttribute(ExportDetails::ATTRIBUTES, $id, $copyId);

            return [$copyId, []];
        });
    }

    /**
     * New key: whoever has the old address gets nothing any more.
     */
    public function renewKey(int $id): void
    {
        $this->transaction(function () use ($id): array {
            $row = $this->details->row($id, true);
            $export = $this->model($id);
            $export->setHash(self::newKey());
            $export->setLastChange(new DateTime());
            $export->setCacheRefreshed('2000-01-01');
            $this->models->flush();

            return [$id, [$row]];
        });
    }

    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->transaction(function () use ($id, $force, $context): array {
            $row = $this->details->row($id, true);
            if ($this->usages->supports(self::TYPE)) {
                $this->usages->assertDeletable(self::TYPE, $id, $force, $context);
            }
            // The blocked records and the free text fields go with it
            $this->models->remove($this->model($id));
            $this->models->flush();
            $this->connection->delete(ExportRuns::TABLE, ['export_id' => $id]);

            return [$id, [$row]];
        });
    }

    /**
     * Values of a preview: the stored export (or a new one) with the changes sent, checked like those to save.
     *
     * @param array<string, mixed> $body
     *
     * @return array{row: array<string, mixed>, lists: array<string, list<int>>, ownFilter: bool}
     */
    public function draft(?int $id, array $body, AdminApiContext $context): array
    {
        $row = $id !== null ? $this->details->row($id) : ExportEngine::defaults();
        $stored = $id !== null ? $this->details->fields($row) : null;
        // Name and file name do not matter for the content, a new export may not have them yet
        unset($body['name'], $body['fileName']);
        ['values' => $values, 'errors' => $errors] = ExportInput::check($body + ($stored === null ? ['name' => '-', 'fileName' => '-'] : []), $stored, ExportDetails::mayUseSql($context));
        $errors = [...$errors, ...$this->recordErrors($values, $stored)];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        foreach (array_intersect_key($values, ExportDetails::FIELDS) as $field => $value) {
            $row[ExportDetails::FIELDS[$field][0]] = ExportDetails::toDatabase($field, $value);
        }
        /** @var array<string, list<int>> $lists */
        $lists = array_intersect_key($values, ExportDetails::LISTS);

        return ['row' => $row, 'lists' => $lists, 'ownFilter' => isset($values['ownFilter'])];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{int, list<array<string, mixed>>}
     */
    private function write(?int $id, array $body, bool $ignoreTemplateErrors, AdminApiContext $context): array
    {
        $row = $id !== null ? $this->details->row($id, true) : null;
        $stored = $row !== null ? $this->details->fields($row) : null;
        if ($id !== null && $stored !== null) {
            $body = ChangeGuard::check(ExportDetails::fingerprint($stored, $this->details->attributeValues($id, $context)), $body, 'The product export was changed in the meantime.');
        }
        $input = $body['attributes'] ?? [];
        unset($body['attributes']);
        $mayUseSql = ExportDetails::mayUseSql($context);
        ['values' => $values, 'errors' => $errors] = ExportInput::check($body, $stored, $mayUseSql);
        $attributes = $this->attributes->validate($this->details->attributeFields($context), $input, 'attributes.', ExportDetails::ATTRIBUTES, $id ?? 0, $context);
        $errors = [...$errors, ...$attributes['errors'], ...$this->recordErrors($values, $stored)];
        if ($errors === []) {
            $errors = $this->filterErrors($row ?? ExportEngine::defaults(), $values, $stored, $mayUseSql);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->assertTemplates($values, $stored, $ignoreTemplateErrors);

        if ($id === null || $values !== []) {
            $id = $this->store($id !== null ? $this->model($id) : $this->create(), $values, $stored);
        }
        if ($attributes['values'] !== []) {
            $this->attributes->persist(ExportDetails::ATTRIBUTES, $id, $attributes['values']);
        }

        return [$id, $row !== null && $values !== [] ? [$row] : []];
    }

    /**
     * @param Values      $values
     * @param Stored|null $stored
     */
    private function store(ProductFeed $export, array $values, ?array $stored = null): int
    {
        $data = [];
        foreach (array_intersect_key($values, ExportDetails::FIELDS) as $field => $value) {
            $data[ExportDetails::FIELDS[$field][1]] = ExportDetails::toDatabase($field, $value);
        }
        $export->fromArray($data);
        if ($stored === null || array_intersect(ExportDetails::TEMPLATES, array_keys($values)) !== []) {
            // Updates leave changed templates alone
            $export->setDirty(true);
        }
        $export->setLastChange(new DateTime());
        $export->setExpiry(new DateTime());
        // The next request generates the file again
        $export->setCacheRefreshed('2000-01-01');
        $this->models->persist($export);
        $this->models->flush();
        $id = (int) $export->getId();
        foreach (array_intersect_key(ExportDetails::LISTS, $values) as $field => [$table, $column]) {
            $ids = $values[$field] ?? [];
            $removed = array_values(array_diff($stored[$field] ?? [], $ids));
            foreach (array_chunk($removed, 500) as $chunk) {
                $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE feedID = ? AND ' . $column . ' IN (?)', [$id, $chunk], [1 => ArrayParameterType::INTEGER]);
            }
            ExportEngine::insert($this->connection, $table, $column, $id, array_values(array_diff($ids, $stored[$field] ?? [])));
        }

        return $id;
    }

    /**
     * Tries an own filter that is new or gets into use. Without the privilege "sqli" the user only learns that it fails.
     *
     * @param array<string, mixed> $row
     * @param Values               $values
     * @param Stored|null          $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function filterErrors(array $row, array $values, ?array $stored, bool $mayUseSql): array
    {
        $filter = \array_key_exists('ownFilter', $values) ? $values['ownFilter'] : $stored['ownFilter'] ?? null;
        if ($filter === null || (!isset($values['ownFilter']) && !($values['active'] ?? false))) {
            return [];
        }
        foreach (array_intersect_key($values, ExportDetails::FIELDS) as $field => $value) {
            $row[ExportDetails::FIELDS[$field][0]] = ExportDetails::toDatabase($field, $value);
        }
        $problem = $this->engine->tryFilter($row)['problem'];
        // A shop, currency or customer group that is gone is no fault of the filter
        if ($problem === null || $problem['code'] === 'settings') {
            return [];
        }

        return [$mayUseSql ? ['field' => 'ownFilter', 'code' => 'sql_' . $problem['code']] : ['field' => 'active', 'code' => 'sql_faulty']];
    }

    /**
     * 409 with code "template_error" if Smarty cannot process a template. A draft can be saved in spite of that, an
     * active export cannot.
     *
     * @param Values      $values
     * @param Stored|null $stored
     */
    private function assertTemplates(array $values, ?array $stored, bool $ignore): void
    {
        $active = $values['active'] ?? $stored['active'] ?? false;
        if ($ignore && !$active) {
            return;
        }
        $result = $values + ($stored ?? ExportDetails::DEFAULTS);
        $templates = [];
        foreach (ExportDetails::TEMPLATES as $field) {
            if (isset($values[$field]) || ($values['active'] ?? false)) {
                $templates[$field] = (string) $result[$field];
            }
        }
        $errors = $templates !== [] ? $this->engine->check($templates) : [];
        if ($errors !== []) {
            throw new ProblemException(409, 'Conflict', 'The shop could not generate a file with these templates.', extensions: [
                'code' => 'template_error',
                'templateErrors' => array_map(static fn (MailTemplateError $error): array => $error->toArray(), $errors),
                'ignorable' => !$active,
            ]);
        }
    }

    /**
     * @param Values      $values
     * @param Stored|null $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function recordErrors(array $values, ?array $stored): array
    {
        $errors = [];
        foreach (self::RECORDS as $field => $table) {
            if (isset($values[$field]) && !$this->exist($table, [$values[$field]])) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }
        if (isset($values['shopId'])) {
            $active = $this->connection->fetchOne('SELECT active FROM s_core_shops WHERE id = ?', [$values['shopId']]);
            if ((int) $active !== 1) {
                $errors[] = ['field' => 'shopId', 'code' => $active === false ? 'not_found' : 'inactive'];
            }
        }
        foreach (ExportDetails::LISTS as $field => [, , $table]) {
            if (!$this->exist($table, array_values(array_diff($values[$field] ?? [], $stored[$field] ?? [])))) {
                $errors[] = ['field' => $field, 'code' => 'not_found'];
            }
        }

        return $errors;
    }

    /**
     * @param list<int> $ids
     */
    private function exist(string $table, array $ids): bool
    {
        foreach (array_chunk($ids, 1000) as $chunk) {
            if ((int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $table . ' WHERE id IN (?)', [$chunk], [ArrayParameterType::INTEGER]) < \count($chunk)) {
                return false;
            }
        }

        return true;
    }

    private function create(): ProductFeed
    {
        $export = new ProductFeed();
        $data = [];
        foreach (ExportDetails::DEFAULTS as $field => $value) {
            $data[ExportDetails::FIELDS[$field][1]] = ExportDetails::toDatabase($field, $value);
        }
        $export->fromArray($data);
        $export->setHash(self::newKey());
        $export->setLastExport('2000-01-01');
        $export->setCountArticles(0);
        $export->setShow(1);

        return $export;
    }

    /**
     * Nobody can guess it, so the address is only known to whom it was given.
     */
    private static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }

    private function model(int $id): ProductFeed
    {
        $export = $this->models->find(ProductFeed::class, $id) ?? throw ProblemException::notFound('Unknown product export.');
        $this->models->refresh($export);

        return $export;
    }

    /**
     * @param callable(): array{int, list<array<string, mixed>>} $work id, and rows whose generated file is out of date
     */
    private function transaction(callable $work): int
    {
        $this->connection->beginTransaction();
        try {
            [$id, $outdated] = $work();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        } finally {
            $this->models->clear();
        }
        // Only now: if saving fails, the shop still needs the file
        foreach ($outdated as $row) {
            $this->engine->removeFile((string) $row['hash'], (string) $row['filename']);
        }

        return $id;
    }
}
