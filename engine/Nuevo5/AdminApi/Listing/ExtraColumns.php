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

namespace Nuevo5\AdminApi\Listing;

use LogicException;
use Nuevo5\AdminApi\Controller\DashboardController;
use Nuevo5\AdminApi\Dashboard\QueryTimeLimit;
use Nuevo5\AdminApi\Dashboard\QueryTooSlowException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\PluginServices;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Nuevo5\PluginSdk\Listing\ExtraColumn;
use Nuevo5\PluginSdk\Listing\ListColumnProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Throwable;
use UnexpectedValueException;

/**
 * Columns of plugins in the lists of customers, orders and articles (docs/plugins/listen.md). The values are read after
 * the page of the list, with one call for each service whatever the number of rows, and only if the request names a
 * column ("with"). A plugin with a mistake only loses its values; an export stops instead of leaving cells empty.
 *
 * @phpstan-type Entry array{plugin: string, prefix: string, list: string, rights: list<array{0: string, 1: string}>, service: ListColumnProvider}
 * @phpstan-type Column array{id: string, plugin: string, prefix: string, column: ExtraColumn}
 */
final class ExtraColumns
{
    /**
     * Field of the rows with the values, by prefix and name
     */
    public const FIELD = 'ext';

    /**
     * Columns at the same time
     */
    public const MAX_COLUMNS = 10;

    /**
     * Fields of the rows with the id the plugins get. An article has a row for each variant.
     */
    private const LISTS = ['customers' => 'id', 'orders' => 'id', 'articles' => 'articleId'];

    private const KEY = '/^ext\.[A-Za-z0-9_-]{1,50}\.[A-Za-z][A-Za-z0-9_-]{0,39}$/D';

    /**
     * Limit for the queries of one service and for all services of a page
     */
    private const SERVICE_MILLISECONDS = 2000;
    private const ALL_MILLISECONDS = 4000;

    /**
     * Services by id
     *
     * @var array<string, Entry>|null
     */
    private ?array $entries = null;

    /**
     * @param PluginServices<ListColumnProvider> $services
     */
    public function __construct(
        private readonly PluginServices $services,
        private readonly ServiceClasses $classes,
        private readonly ExtensionRegistry $extensions,
        private readonly QueryTimeLimit $limit,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Columns of a list the user may see, for its schema.
     *
     * @return list<array{key: string, label: string, type: string, plugin: string, visible: bool}>
     */
    public function describe(string $list, AdminApiContext $context): array
    {
        $columns = [];
        foreach ($this->columns($list, $context, DashboardController::language($context)) as $key => ['plugin' => $plugin, 'column' => $column]) {
            $columns[] = ['key' => $key, 'label' => $column->label, 'type' => $column->type, 'plugin' => $plugin, 'visible' => $column->visible];
        }

        return $columns;
    }

    /**
     * Adds the values of the columns the request names in "with" to the rows of a page. Without it nothing changes and
     * no plugin is asked.
     *
     * @param array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}} $result answer of the list
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null, missingColumns?: list<string>, extensionErrors?: list<string>}}
     */
    public function add(string $list, array $result, Request $request, AdminApiContext $context): array
    {
        $keys = self::keys($request->query->all()['with'] ?? null);
        if ($keys === []) {
            return $result;
        }
        $export = $request->attributes->get(ListDefinition::ATTR_EXPORT) === true;
        $language = DashboardController::language($context);
        $known = $this->columns($list, $context, $language);
        $columns = array_intersect_key($known, array_flip($keys));
        $missing = array_values(array_diff($keys, array_keys($columns)));
        if ($export && $missing !== []) {
            throw self::exportFailed(\sprintf('The list has no column "%s" any more, or the right for it is missing.', $missing[0]));
        }

        $services = [];
        $empty = [];
        foreach ($columns as ['id' => $id, 'prefix' => $prefix, 'column' => $column]) {
            $services[$id][$column->name] = $column;
            $empty[$prefix][$column->name] = null;
        }
        $field = self::LISTS[$list];
        $ids = [];
        foreach ($result['data'] as $row) {
            $ids[(int) $row[$field]] = true;
        }
        $values = [];
        $failed = [];
        $start = hrtime(true);
        foreach ($ids !== [] ? $services : [] as $id => $ofService) {
            ['plugin' => $plugin, 'prefix' => $prefix] = $this->entries()[$id];
            $left = self::ALL_MILLISECONDS - intdiv((int) (hrtime(true) - $start), 1_000_000);
            $read = $this->read($id, $ofService, array_keys($ids), $language, min($left, self::SERVICE_MILLISECONDS));
            if ($read === null) {
                if ($export) {
                    throw self::exportFailed(\sprintf('The columns of the plugin %s could not be read.', $plugin));
                }
                $failed[$plugin] = true;
                continue;
            }
            foreach ($read as $recordId => $cells) {
                $values[$recordId][$prefix] = $cells + ($values[$recordId][$prefix] ?? []);
            }
        }

        if ($empty !== []) {
            foreach ($result['data'] as $index => $row) {
                $result['data'][$index][self::FIELD] = array_replace_recursive($empty, $values[(int) $row[$field]] ?? []);
            }
        }
        if ($missing !== []) {
            $result['meta']['missingColumns'] = $missing;
        }
        if ($failed !== []) {
            $result['meta']['extensionErrors'] = array_map(strval(...), array_keys($failed));
        }

        return $result;
    }

    /**
     * Asks every service for its columns, so that mistakes are in the log: trial start and check command.
     */
    public function check(): void
    {
        foreach (['de', 'en'] as $language) {
            $keys = [];
            foreach ($this->entries() as $id => ['plugin' => $plugin, 'prefix' => $prefix, 'list' => $list, 'service' => $service]) {
                foreach ($this->columnsOf($id, $language) as $column) {
                    $key = $list . '.' . $prefix . '.' . $column->name;
                    if (isset($keys[$key])) {
                        $this->report($plugin, $service, self::duplicate($column));
                    }
                    $keys[$key] = true;
                }
            }
        }
    }

    /**
     * @param array<string, ExtraColumn> $columns by name
     * @param list<int>                  $ids
     *
     * @return array<int, array<string, string|int|float|bool|null>>|null null if the values cannot be read
     */
    private function read(string $id, array $columns, array $ids, string $language, int $milliseconds): ?array
    {
        ['plugin' => $plugin, 'service' => $service] = $this->entries()[$id];
        try {
            if ($milliseconds <= 0) {
                throw new QueryTooSlowException();
            }
            $names = array_map(strval(...), array_keys($columns));
            $rows = $this->limit->run($milliseconds, static fn (): array => $service->values($ids, $names, $language));
            $values = [];
            foreach (array_intersect_key($rows, array_flip($ids)) as $recordId => $row) {
                foreach (array_intersect_key($row, $columns) as $name => $value) {
                    $values[$recordId][$name] = self::value($columns[$name], $value);
                }
            }

            return $values;
        } catch (QueryTooSlowException) {
            // Always the same text, so that the log has it only once an hour
            $this->logger->warning(\sprintf('Plugin %s: the columns of %s stay empty because reading them took too long.', $plugin, $service::class), ['plugin' => $plugin]);
        } catch (Throwable $exception) {
            $this->logger->error(\sprintf('Plugin %s: the columns of %s stay empty. %s', $plugin, $service::class, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);
        }

        return null;
    }

    /**
     * Columns of a list the user may see, by key.
     *
     * @return array<string, Column>
     */
    private function columns(string $list, AdminApiContext $context, string $language): array
    {
        $columns = [];
        foreach ($this->entries() as $id => ['plugin' => $plugin, 'prefix' => $prefix, 'list' => $ofList, 'rights' => $rights, 'service' => $service]) {
            if ($ofList !== $list || !RegisteredRights::isAllowed($context, $rights)) {
                continue;
            }
            foreach ($this->columnsOf($id, $language) as $column) {
                $key = self::FIELD . '.' . $prefix . '.' . $column->name;
                if (isset($columns[$key])) {
                    $this->report($plugin, $service, self::duplicate($column));
                    continue;
                }
                $columns[$key] = ['id' => $id, 'plugin' => $plugin, 'prefix' => $prefix, 'column' => $column];
            }
        }

        return $columns;
    }

    /**
     * @return list<ExtraColumn>
     */
    private function columnsOf(string $id, string $language): array
    {
        ['plugin' => $plugin, 'service' => $service] = $this->entries()[$id];
        try {
            $columns = [];
            foreach ($service->columns($language) as $column) {
                if (!$column instanceof ExtraColumn) {
                    throw new LogicException('columns() must return ' . ExtraColumn::class . '.');
                }
                $columns[] = $column;
            }

            return $columns;
        } catch (Throwable $exception) {
            $this->report($plugin, $service, $exception);

            return [];
        }
    }

    /**
     * @return array<string, Entry>
     */
    private function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }
        $entries = [];
        foreach ($this->services as $id => $service) {
            $plugin = (string) $this->classes->plugin($id);
            try {
                $list = $service->list();
                if (!isset(self::LISTS[$list])) {
                    throw new LogicException(\sprintf('The list must be one of %s.', implode(', ', array_keys(self::LISTS))));
                }
                $rights = $service->rights();
                RegisteredRights::validate($service::class, $rights, false);
                // A plugin without extension.json has no prefix, its technical name is unique as well
                $prefix = $this->extensions->manifest($plugin)->prefix ?? $plugin;
                if (preg_match(self::KEY, self::FIELD . '.' . $prefix . '.x') !== 1) {
                    throw new LogicException('The plugin needs a prefix in Resources/admin/extension.json.');
                }
                $entries[$id] = ['plugin' => $plugin, 'prefix' => $prefix, 'list' => $list, 'rights' => $rights, 'service' => $service];
            } catch (Throwable $exception) {
                $this->report($plugin, $service, $exception);
            }
        }

        return $this->entries = $entries;
    }

    private function report(string $plugin, ListColumnProvider $service, Throwable $exception): void
    {
        $this->logger->error(\sprintf('Plugin %s: the columns of %s are left out. %s', $plugin, $service::class, $exception->getMessage()), ['plugin' => $plugin, 'exception' => $exception]);
    }

    private static function duplicate(ExtraColumn $column): LogicException
    {
        return new LogicException(\sprintf('The column "%s" exists twice.', $column->name));
    }

    /**
     * @return list<string>
     */
    private static function keys(mixed $with): array
    {
        if ($with === null || $with === '') {
            return [];
        }
        $keys = \is_string($with) ? array_values(array_unique(explode(',', $with))) : [];
        if ($keys === [] || \count($keys) > self::MAX_COLUMNS || array_filter($keys, static fn (string $key): bool => preg_match(self::KEY, $key) !== 1) !== []) {
            throw ProblemException::badRequest(\sprintf('"with" must be a comma-separated list of at most %d keys of "extensionColumns" of the list schema.', self::MAX_COLUMNS));
        }

        return $keys;
    }

    /**
     * Value in the type of its column. The database answers numbers as text as well.
     */
    private static function value(ExtraColumn $column, mixed $value): string|int|float|bool|null
    {
        if ($value === null) {
            return null;
        }
        $text = \is_scalar($value) ? (string) $value : null;
        $result = $text === null ? null : match ($column->type) {
            ExtraColumn::TYPE_TEXT => mb_scrub($text, 'UTF-8'),
            ExtraColumn::TYPE_INTEGER => filter_var($text, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
            ExtraColumn::TYPE_DECIMAL, ExtraColumn::TYPE_MONEY => is_numeric($text) && is_finite((float) $text) ? (float) $text : null,
            ExtraColumn::TYPE_BOOLEAN => match ($text) {
                '', '0' => false,
                '1' => true,
                default => null,
            },
            default => self::date($text, $column->type === ExtraColumn::TYPE_DATETIME),
        };
        if ($result === null) {
            // Without the value, it may be personal
            throw new UnexpectedValueException(\sprintf('A value of the column "%s" does not fit the type "%s".', $column->name, $column->type));
        }

        // Empty dates of the database are no date
        return $result === '' && $column->type !== ExtraColumn::TYPE_TEXT ? null : $result;
    }

    /**
     * Date as the lists of the core answer it, empty for an empty one, null for a text that is no date.
     */
    private static function date(string $text, bool $withTime): ?string
    {
        if ($text === '' || str_starts_with($text, '0000-00-00')) {
            return '';
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}/', $text) === 1 ? date_create_immutable($text) : false;

        return $date === false ? null : $date->format($withTime ? DATE_ATOM : 'Y-m-d');
    }

    private static function exportFailed(string $detail): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, 'about:blank', [], null, ['code' => 'plugin_columns']);
    }
}
