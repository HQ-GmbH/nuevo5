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

use Closure;
use Doctrine\DBAL\Connection;
use Enlight_Components_Session_Namespace;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use Enlight_Template_Manager;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailPreviewEngine;
use Nuevo5\AdminApi\MailTemplate\MailPreviewSettings;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Shipping\SqlGuard;
use Nuevo5\AdminApi\Sql\SqlTrial;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Template\StoredTemplates;
use PDO;
use RuntimeException;
use sExport;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\Exception\ModelNotFoundException;
use Shopware\Models\Shop\Shop;
use Smarty_Internal_Template;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Throwable;

/**
 * Generates and previews product exports with the core module (sExport), so files, previews and the public address have
 * the same result.
 *
 * The module works in the name of the shop of the export and writes the customer group into the session. Here it gets a
 * session of its own, and the shop registered before is back afterwards.
 *
 * @phpstan-import-type Problem from SqlTrial
 * @phpstan-import-type TemplateError from MailTemplateError
 *
 * @phpstan-type Preview array{output: string|null, truncated: bool, articles: int, limited: bool, reason: string|null, templateError: TemplateError|null, sqlProblem: Problem|null, hiddenSettings: list<string>}
 */
class ExportEngine
{
    /**
     * Seconds of the trial of an own filter
     */
    public const TRIAL_SECONDS = 5;

    private const PREVIEW_SECONDS = 30;

    private const PREVIEW_ARTICLES = 10;

    private const PREVIEW_BYTES = 200000;

    private const LOCK = 'nuevo5_product_export_';

    /**
     * @param array<string, mixed> $dbConfig
     */
    public function __construct(
        private readonly Container $container,
        private readonly Connection $connection,
        private readonly MaintenanceShops $shops,
        private readonly string $cacheDir,
        private readonly array $dbConfig,
    ) {
    }

    /**
     * Generates the file the shop delivers. The old file stays until the new one is complete, also if this fails.
     *
     * @param callable(int, int): void $progress articles done and in total; may throw an ExportFailure to stop
     *
     * @return int number of articles
     */
    public function generate(int $id, callable $progress): int
    {
        if (!ShopLock::acquire($this->connection, self::LOCK . $id)) {
            throw new ProblemException(409, 'Conflict', 'This product export is being generated already.', extensions: ['code' => 'busy']);
        }
        $file = null;
        $before = null;
        try {
            $before = $this->row($id);
            $reason = self::obstacle($before);
            if ($reason !== null) {
                throw new ExportFailure($reason);
            }
            $file = $this->temporaryFile();
            $articles = $this->isolated($before, function (sExport $export) use ($file, $progress): int {
                $engine = clone $this->container->get('template');
                $this->prepare($export, $engine);

                return $this->render($export, $engine, $file, $progress);
            });
            $now = $this->row($id);
            if (self::signature($now) !== self::signature($before)) {
                throw new ExportFailure(ExportFailure::CHANGED);
            }
            $target = $this->path((string) $now['hash'], (string) $now['filename']);
            // As the core creates it; tempnam() gives the file to its owner only
            @chmod($file, 0666 & ~umask());
            if (!@rename($file, $target)) {
                throw new ExportFailure(ExportFailure::DIRECTORY);
            }

            return $articles;
        } catch (Throwable $exception) {
            if ($before !== null) {
                $this->restoreFacts($id, $before, $exception);
            }
            throw $exception;
        } finally {
            if ($file !== null && is_file($file)) {
                @unlink($file);
            }
            ShopLock::release($this->connection, self::LOCK . $id);
        }
    }

    /**
     * Start of the file with a few articles. Nothing is kept: the numbers the module saves and the given lists are
     * rolled back.
     *
     * @param array<string, mixed>     $row       columns of s_export, also with values that are not saved; "id" is 0 for a new one
     * @param array<string, list<int>> $lists     blocked records by field that differ from the stored ones
     * @param bool                     $ownFilter the own filter is new and not checked yet
     * @param bool                     $mayUseSql privilege "sqli"; without it nothing about the own filter is told
     *
     * @return Preview
     */
    public function preview(array $row, array $lists, bool $ownFilter, bool $mayUseSql): array
    {
        $result = ['output' => null, 'truncated' => false, 'articles' => 0, 'limited' => false, 'reason' => null, 'templateError' => null, 'sqlProblem' => null, 'hiddenSettings' => []];
        $problem = $ownFilter && trim((string) $row['own_filter']) !== '' ? SqlGuard::check((string) $row['own_filter']) : null;
        if ($problem !== null) {
            return ['reason' => ExportFailure::SQL, 'sqlProblem' => $problem] + $result;
        }
        $limit = min((int) $row['count_filter'] ?: self::PREVIEW_ARTICLES, self::PREVIEW_ARTICLES);
        $directory = sys_get_temp_dir() . '/nuevo5-export-' . bin2hex(random_bytes(8));
        $files = new Filesystem();
        $files->mkdir($directory . '/templates', 0700);
        $settings = new MailPreviewSettings(fn (string $name): mixed => $this->container->get('config')->get($name));
        $this->connection->beginTransaction();
        $this->limitTime(self::PREVIEW_SECONDS);
        try {
            foreach ($lists as $field => $ids) {
                [$table, $column] = ExportDetails::LISTS[$field];
                $this->connection->delete($table, ['feedID' => (int) $row['id']]);
                self::insert($this->connection, $table, $column, (int) $row['id'], $ids);
            }
            $result['articles'] = $this->isolated(['count_filter' => $limit] + $row, function (sExport $export) use ($directory, $settings, $mayUseSql): int {
                // A text nobody has saved yet runs with stricter rules, and leaves no compiled files behind
                $engine = MailPreviewEngine::create($this->container->get('template'), $settings);
                $engine->setCompileDir($directory . '/templates');
                $this->prepare($export, $engine);
                $engine->assign('sConfig', $settings);
                if (!$mayUseSql) {
                    $engine->assign('sSettings', ['own_filter' => ''] + $export->sSettings);
                }

                return $this->render($export, $engine, $directory . '/output', static function (): void {});
            });
            $result['limited'] = $result['articles'] >= $limit;
            $output = (string) file_get_contents($directory . '/output', false, null, 0, self::PREVIEW_BYTES + 1);
            $result['truncated'] = \strlen($output) > self::PREVIEW_BYTES;
            $result['output'] = self::readable(substr($output, 0, self::PREVIEW_BYTES), $result['truncated']);
        } catch (ExportFailure $failure) {
            $result['articles'] = 0;
            $result['reason'] = $failure->reason;
            $result['templateError'] = $failure->templateError?->toArray();
            $result['sqlProblem'] = $mayUseSql ? $failure->sqlProblem : null;
        } finally {
            $this->limitTime(null);
            $this->connection->rollBack();
            $files->remove($directory);
        }
        $result['hiddenSettings'] = $settings->hidden();

        return $result;
    }

    /**
     * Tries the own filter in the query of the export, before it is saved.
     *
     * @param array<string, mixed> $row columns of s_export with the own filter
     *
     * @return array{problem: Problem|null, matches: bool} matches: at least one article is found
     */
    public function tryFilter(array $row): array
    {
        $problem = SqlGuard::check((string) $row['own_filter']);
        if ($problem !== null) {
            return ['problem' => $problem, 'matches' => false];
        }
        $sql = $this->sql($row);
        if ($sql === null) {
            // Shop, currency or customer group are gone; the export names that itself
            return ['problem' => ['code' => 'settings', 'term' => null], 'matches' => false];
        }
        $connection = SqlTrial::connect($this->dbConfig, self::TRIAL_SECONDS);
        $run = static fn (string $query): bool => SqlTrial::inTime(self::TRIAL_SECONDS, static fn (): mixed => $connection->fetchOne($query)) !== false;
        try {
            return ['problem' => null, 'matches' => $run($sql)];
        } catch (Throwable $exception) {
            $problem = SqlTrial::problem($exception) ?? throw $exception;
            if ($problem['code'] === 'timeout') {
                try {
                    $run((string) $this->sql(['own_filter' => ''] + $row));
                } catch (Throwable $slow) {
                    if ((SqlTrial::problem($slow)['code'] ?? null) === 'timeout') {
                        // The catalogue is that large also without the filter
                        return ['problem' => null, 'matches' => true];
                    }
                }
            }

            return ['problem' => $problem, 'matches' => false];
        } finally {
            $connection->close();
        }
    }

    /**
     * Checks the syntax of templates as the shop compiles them; nothing is run.
     *
     * @param array<string, string> $templates text by field: header, body, footer
     *
     * @return list<MailTemplateError>
     */
    public function check(array $templates): array
    {
        $row = ['languageID' => null] + self::defaults();

        return $this->isolated($row, function (sExport $export) use ($templates): array {
            $engine = clone $this->container->get('template');
            $this->prepare($export, $engine);
            $engine = StoredTemplates::engine($engine);
            $errors = [];
            foreach ($templates as $field => $text) {
                if ($text === '') {
                    continue;
                }
                try {
                    $template = $engine->createTemplate('eval:' . ($field === 'body' ? self::loop($text) : $text));
                    if ($template instanceof Smarty_Internal_Template) {
                        $template->loadCompiler();
                        $template->compiler->compileTemplateSource($template);
                    }
                } catch (Throwable $exception) {
                    $errors[] = MailTemplateError::fromThrowable($field, $exception);
                }
            }

            return $errors;
        });
    }

    /**
     * Why there is no file to generate.
     *
     * @param array<string, mixed> $row
     *
     * @return ExportFailure::INACTIVE|ExportFailure::LIVE|null
     */
    public static function obstacle(array $row): ?string
    {
        return (int) $row['active'] !== 1 ? ExportFailure::INACTIVE : ((int) $row['interval'] === ExportInput::LIVE ? ExportFailure::LIVE : null);
    }

    public function removeFile(string $hash, string $fileName): void
    {
        $path = $this->path($hash, $fileName);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Row of a new product export that is not saved yet.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $row = ['id' => 0, 'hash' => '', 'last_export' => '2000-01-01', 'count_articles' => 0];
        foreach (ExportDetails::DEFAULTS as $field => $value) {
            $row[ExportDetails::FIELDS[$field][0]] = ExportDetails::toDatabase($field, $value);
        }

        return $row;
    }

    /**
     * @param list<int> $ids
     */
    public static function insert(Connection $connection, string $table, string $column, int $exportId, array $ids): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            // A record can be listed already, e.g. because it was not shown as it no longer exists
            $connection->executeStatement(
                'INSERT IGNORE INTO ' . $table . ' (feedID, ' . $column . ') VALUES ' . implode(', ', array_map(static fn (int $id): string => '(' . $exportId . ', ' . $id . ')', $chunk))
            );
        }
    }

    /**
     * Query of the articles; null if a setting of the export is missing.
     *
     * @param array<string, mixed> $row
     */
    private function sql(array $row): ?string
    {
        try {
            return $this->isolated(['count_filter' => 1] + $row, static fn (sExport $export): string => $export->sCreateSql());
        } catch (ExportFailure) {
            return null;
        }
    }

    /**
     * @template T
     *
     * @param array<string, mixed> $row
     * @param Closure(sExport): T  $work
     *
     * @return T
     */
    private function isolated(array $row, Closure $work): mixed
    {
        $session = $this->container->initialized('session') ? $this->container->get('session') : null;
        $this->container->set('session', new Enlight_Components_Session_Namespace(new MockArraySessionStorage(), new AttributeBag('Shopware')));
        try {
            $shopId = (int) $row['languageID'] ?: (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');
            $result = $this->shops->in($shopId, function (Shop $shop) use ($row, $work): array {
                $export = clone $this->container->get('modules')->Export();
                \assert($export instanceof sExport);
                // The module sets up its Smarty; the one of the shop stays as it is
                $export->sSYSTEM = clone $export->sSYSTEM;
                $export->sFeedID = (int) $row['id'];
                $export->sHash = (string) $row['hash'];
                $export->throwErrors = true;
                try {
                    $export->initSettingsOf(['feedID' => $row['id']] + $row);
                } catch (ModelNotFoundException $exception) {
                    throw new ExportFailure(ExportFailure::SHOP, previous: $exception);
                } catch (RuntimeException $exception) {
                    throw new ExportFailure(ExportFailure::SETTINGS, previous: $exception);
                }
                if ($export->sCustomergroup === false || $export->sCurrency === false) {
                    throw new ExportFailure(ExportFailure::SETTINGS);
                }

                return [$work($export)];
            });
            if ($result === null) {
                throw new ExportFailure(ExportFailure::SHOP);
            }

            return $result[0];
        } finally {
            // Prices and texts of the shop registered before
            if ($this->container->initialized('shop')) {
                $this->container->get(ContextServiceInterface::class)->initializeContext();
            }
            if ($session !== null) {
                $this->container->set('session', $session);
            } else {
                $this->container->reset('session');
            }
        }
    }

    private function prepare(sExport $export, Enlight_Template_Manager $engine): void
    {
        $export->sSYSTEM->sSMARTY = $engine;
        $export->sSmarty = $engine;
        $export->sInitSmarty();
    }

    /**
     * Writes the file and names the part of the template that failed.
     *
     * @param callable(int, int): void $progress
     *
     * @return int number of articles
     */
    private function render(sExport $export, Enlight_Template_Manager $engine, string $file, callable $progress): int
    {
        $handle = @fopen($file, 'w');
        if ($handle === false) {
            throw new ExportFailure(ExportFailure::DIRECTORY);
        }
        $total = 0;
        $part = 'header';
        $events = $this->container->get('events');
        $listeners = [
            new Enlight_Event_Handler_Default('Shopware_Modules_Export_ExportResult_Filter', static function (Enlight_Event_EventArgs $arguments) use (&$total, &$part, $progress): void {
                $total = (int) $arguments->getReturn()->rowCount();
                $part = $total > 0 ? 'body' : 'footer';
                $progress(0, $total);
            }, 100000),
            new Enlight_Event_Handler_Default('Shopware_Modules_Export_ExportResult_Filter_Fixed', static function (Enlight_Event_EventArgs $arguments) use (&$total, &$part, $progress): void {
                $done = (int) $arguments->get('rowIndex');
                if ($done >= $total) {
                    // The footer follows without another event
                    $part = 'end';
                }
                $progress(max(0, $done - \count($arguments->getReturn())), $total);
            }, 100000),
        ];
        array_walk($listeners, static fn (Enlight_Event_Handler_Default $listener) => $events->registerListener($listener));
        $level = ob_get_level();
        // The core does not notice a full disk, and half a file must not replace the old one
        $previous = set_error_handler(static function (int $severity, string $message, string $source, int $line) use (&$previous): bool {
            if (str_starts_with($message, 'fwrite():')) {
                throw new ExportFailure(ExportFailure::DIRECTORY);
            }

            return $previous !== null && $previous($severity, $message, $source, $line) !== false;
        });
        try {
            $export->executeExport($handle);
        } catch (ExportFailure $failure) {
            throw $failure;
        } catch (Throwable $exception) {
            if ($part === 'header' && !$this->fails($engine, (string) $export->sSettings['header'])) {
                throw $exception;
            }
            if ($part === 'end') {
                $part = $this->fails($engine, (string) $export->sSettings['footer']) ? 'footer' : 'body';
            }
            if (SqlTrial::problem($exception) !== null) {
                // The message of the database names tables and parts of the query
                $exception = new RuntimeException('The database refused a query of this template. For shipping costs, check the own SQL of the shipping methods.', previous: $exception);
            }
            throw new ExportFailure(ExportFailure::TEMPLATE, MailTemplateError::fromThrowable($part, $exception));
        } finally {
            restore_error_handler();
            // Smarty leaves its buffer open if a template fails while it is running
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            array_walk($listeners, static fn (Enlight_Event_Handler_Default $listener) => $events->removeListener($listener));
            if (\is_resource($handle)) {
                fclose($handle);
            }
        }
        if ($export->queryError !== null) {
            throw new ExportFailure(ExportFailure::SQL, sqlProblem: SqlTrial::problem($export->queryError) ?? ['code' => 'other', 'term' => null], previous: $export->queryError);
        }
        $progress($total, $total);

        return $total;
    }

    private function fails(Enlight_Template_Manager $engine, string $template): bool
    {
        try {
            StoredTemplates::fetch($engine, $template);

            return false;
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * The body as the core runs it, with the same line numbers.
     */
    private static function loop(string $body): string
    {
        return '{foreach $sArticles as $sArticle}' . $body . '{/foreach}';
    }

    /**
     * The module saves date and number before the templates run, which would hide that there is no new file.
     *
     * @param array<string, mixed> $before
     */
    private function restoreFacts(int $id, array $before, Throwable $exception): void
    {
        $changed = $exception instanceof ExportFailure && $exception->reason === ExportFailure::CHANGED;
        $this->connection->update('s_export', [
            'last_export' => (string) $before['last_export'],
            'count_articles' => (int) $before['count_articles'],
            // Saved meanwhile: the next request generates again
            'cache_refreshed' => $changed ? '2000-01-01 00:00:00' : (\is_string($before['cache_refreshed']) ? $before['cache_refreshed'] : null),
        ], ['id' => $id]);
    }

    /**
     * What the file depends on, without the numbers the module saves.
     *
     * @param array<string, mixed> $row
     */
    private static function signature(array $row): string
    {
        return hash('sha256', serialize(array_diff_key($row, ['last_export' => 1, 'count_articles' => 1, 'cache_refreshed' => 1, 'dirty' => 1, 'name' => 1])));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_export WHERE id = ?', [$id]);

        return $row !== false ? $row : throw new ExportFailure(ExportFailure::MISSING);
    }

    private function temporaryFile(): string
    {
        if (!is_dir($this->cacheDir) && !@mkdir($this->cacheDir, 0777, true) && !is_dir($this->cacheDir)) {
            throw new ExportFailure(ExportFailure::DIRECTORY);
        }
        // Left behind by a worker that was ended; generated files have a "_" and an extension
        foreach (glob($this->cacheDir . 'new*') ?: [] as $old) {
            if (preg_match('/^new[A-Za-z0-9]{6}$/D', basename($old)) === 1 && (int) @filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }
        // tempnam() would go to the directory of the system without a warning
        $file = is_writable($this->cacheDir) ? tempnam($this->cacheDir, 'new') : false;

        return $file !== false ? $file : throw new ExportFailure(ExportFailure::DIRECTORY);
    }

    private function path(string $hash, string $fileName): string
    {
        return $this->cacheDir . basename($hash . '_' . $fileName);
    }

    private function limitTime(?int $seconds): void
    {
        $pdo = $this->connection->getNativeConnection();
        \assert($pdo instanceof PDO);
        $pdo->exec(SqlTrial::limit((string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION), $seconds));
    }

    /**
     * Text for the browser: without the byte order mark, lines in ISO-8859-1 converted. Formats can mix both.
     */
    private static function readable(string $output, bool $truncated): string
    {
        if ($truncated) {
            $end = strrpos($output, "\n");
            $output = $end !== false ? substr($output, 0, $end + 1) : mb_strcut($output, 0, \strlen($output) - 4, 'UTF-8');
        }
        if (str_starts_with($output, "\xEF\xBB\xBF")) {
            $output = substr($output, 3);
        }

        return implode("\n", array_map(
            static fn (string $line): string => mb_check_encoding($line, 'UTF-8') ? $line : mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1'),
            explode("\n", $output)
        ));
    }
}
