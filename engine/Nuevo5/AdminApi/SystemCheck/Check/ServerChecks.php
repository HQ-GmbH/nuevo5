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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use DateTimeImmutable;
use Nuevo5\AdminApi\Performance\ProductionMode;
use Nuevo5\AdminApi\Performance\SystemChecks;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;
use Nuevo5\AdminApi\SystemInfo\ServerRequirements;
use Nuevo5\AdminApi\SystemInfo\SupportEnd;
use Nuevo5\Components\HttpCache\CacheServers;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadObstacle;
use Nuevo5\Components\SearchServer\SearchServer;
use Nuevo5\Components\SearchServer\SearchServerVersion;
use Nuevo5\Components\Webserver\CompressionCheck;
use Shopware_Components_Check_Path;
use Throwable;

/**
 * PHP, database, plugins, caches, compression, write permissions, disk space and search server.
 *
 * @phpstan-import-type Check from ServerRequirements
 */
final class ServerChecks implements SystemCheckProvider
{
    /**
     * Without these the shop does not work or breaks off in the middle of a task.
     */
    private const ESSENTIAL = ['php', 'mysql', 'mariadb', 'pdo', 'pdo_mysql', 'memory_limit'];

    /**
     * The shop writes here all the time. On hardened servers the other paths are read-only on purpose.
     */
    private const WRITTEN = '#^(?:var/log/|var/cache/|web/cache/|files/documents/|files/downloads/|media/)#';

    private const DISKS = ['.', 'var/cache', 'media', 'files'];

    private const LOW_SPACE = 1073741824;

    private const NO_SPACE = 209715200;

    /**
     * From this share of used keys on, new files hardly find room in OPcache.
     */
    private const FULL = 0.95;

    /**
     * @param array<string, mixed> $httpCache       parameter shopware.httpcache
     * @param array<string, mixed> $template        parameter shopware.template
     * @param array<string, mixed> $pluginMigration parameter shopware.plugin_migration
     */
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly ServerRequirements $requirements,
        private readonly SystemChecks $extensions,
        private readonly ProductionMode $productionMode,
        private readonly ShopSettings $settings,
        private readonly SupportEnd $support,
        private readonly PluginFindings $plugins,
        private readonly SearchServer $searchServer,
        private readonly array $httpCache,
        private readonly array $template,
        private readonly array $pluginMigration,
        private readonly string $rootDir,
        private readonly PluginLoadCheck $pluginLoadCheck,
        private readonly CacheServers $cacheServers,
        private readonly CompressionCheck $compressionCheck,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield $this->web('requirements', $this->requirements(...), listed: true);
        yield $this->web('support-php', fn (): iterable => $this->support->findings(SupportEnd::PHP, \PHP_VERSION, new DateTimeImmutable()));
        yield new ListCheck('support-database', SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, function (): iterable {
            [$product, $version] = $this->support->database();

            return $this->support->findings($product, $version, new DateTimeImmutable());
        });
        yield new ListCheck('plugins', SystemCheck::GROUP_SERVER, [['systeminfo', 'read'], ['pluginmanager', 'read']], $this->acknowledgements, $this->plugins->findings(...), listed: true);
        yield $this->web('clock', $this->clock(...));
        yield $this->web('upload-post', static function (): iterable {
            $upload = ini_parse_quantity((string) \ini_get('upload_max_filesize'));
            $post = ini_parse_quantity((string) \ini_get('post_max_size'));
            // 0 is unlimited
            if ($post > 0 && $post <= $upload) {
                yield CheckFinding::of('post_too_small', Severity::Warning, ['upload' => (string) \ini_get('upload_max_filesize'), 'post' => (string) \ini_get('post_max_size')]);
            }
        });
        yield $this->web('opcache', fn (): iterable => $this->extension('opcache'));
        yield $this->web('opcache-full', static fn (): iterable => self::opcacheUsage(\function_exists('opcache_get_status') ? @opcache_get_status(false) : false));
        yield $this->web('opcache-jit', function (): iterable {
            foreach ($this->requirements->read()['checks'] as $check) {
                if ($check['name'] === 'opcache.jit' && $check['status'] !== 'ok') {
                    yield CheckFinding::of('jit_on', Severity::Warning);
                }
            }
        });
        yield $this->web('apcu', fn (): iterable => $this->extension('apcu'));
        yield $this->web('http-cache', function (): iterable {
            $state = $this->productionMode->state();
            if (!$state['serverEnabled']) {
                yield CheckFinding::of('off_in_config', Severity::Warning);
            } elseif (!$state['active']) {
                yield CheckFinding::of('off', Severity::Warning);
            }
        });
        yield new ListCheck('cache-server', SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, fn (): iterable => self::cacheServers($this->cacheServers, !empty($this->httpCache['enabled'])));
        yield new ListCheck('text-compression', SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, fn (): iterable => self::compression($this->compressionCheck->run()));
        yield $this->web('http-cache-debug', fn (): iterable => self::flag(!empty($this->httpCache['debug']), 'debug_on'));
        yield $this->web('template-compile', fn (): iterable => self::flag(!empty($this->template['forceCompile']), 'always_compiled'));
        yield $this->web('paths-writable', $this->paths(...), listed: true);
        yield new ListCheck('disk-space', SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, $this->disks(...), listed: true);
        yield new ListCheck('maintenance-mode', SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, $this->maintenance(...), live: true, listed: true);
        yield new ListCheck('search-server', SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, fn (): iterable => self::searchServer($this->searchServer));
        yield $this->web('plugin-migration', fn (): iterable => self::flag(!empty($this->pluginMigration['enabled']), 'enabled'));
        // With the result of the last trial start: the plugin management warns because of it and points here
        yield $this->web('plugin-trial', fn (): iterable => self::pluginTrial($this->pluginLoadCheck->knownObstacle()));
        yield $this->web('plugin-trial-start', fn (): iterable => $this->pluginLoadCheck->obstacle() !== null
            ? [CheckFinding::of('impossible', Severity::Unknown)]
            : self::pluginTrial($this->pluginLoadCheck->diagnose()), onDemand: true);
    }

    /**
     * Hosting providers block processes on purpose, so that is only a hint.
     *
     * @return iterable<CheckFinding>
     */
    public static function pluginTrial(?PluginLoadObstacle $obstacle): iterable
    {
        if ($obstacle !== null) {
            $onPurpose = \in_array($obstacle->code, [PluginLoadObstacle::DISABLED, PluginLoadObstacle::FUNCTIONS_BLOCKED, PluginLoadObstacle::MISSING_EXTENSIONS], true);
            yield CheckFinding::of($obstacle->code, $onPurpose ? Severity::Hint : Severity::Warning, $obstacle->details);
        }
    }

    /**
     * @param array<string, mixed>|false $status opcache_get_status()
     *
     * @return iterable<CheckFinding>
     */
    public static function opcacheUsage(array|false $status): iterable
    {
        $statistics = \is_array($status) ? $status['opcache_statistics'] ?? null : null;
        if (!\is_array($status) || !\is_array($statistics)) {
            yield CheckFinding::of('no_status', Severity::Unknown);

            return;
        }
        $keys = (int) ($statistics['num_cached_keys'] ?? 0);
        $limit = (int) ($statistics['max_cached_keys'] ?? 0);
        if (!empty($status['cache_full'])) {
            yield CheckFinding::of('memory_full', Severity::Warning);
        } elseif ($limit > 0 && $keys >= self::FULL * $limit) {
            yield CheckFinding::of('keys_full', Severity::Warning, ['keys' => $keys, 'limit' => $limit]);
        }
    }

    /**
     * @param iterable<string, float|false> $free directory => free bytes, each disk once
     *
     * @return iterable<CheckFinding>
     */
    public static function space(iterable $free): iterable
    {
        foreach ($free as $directory => $bytes) {
            if ($bytes === false) {
                yield new CheckFinding('unknown-' . $directory, Severity::Unknown, 'no_answer', label: $directory);
            } elseif ($bytes < self::LOW_SPACE) {
                $critical = $bytes < self::NO_SPACE;
                yield new CheckFinding(
                    ($critical ? 'critical-' : 'low-') . $directory,
                    $critical ? Severity::Error : Severity::Warning,
                    $critical ? 'critical' : 'low',
                    label: $directory,
                    params: ['megabytes' => (int) floor($bytes / 1048576)]
                );
            }
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    public static function searchServer(SearchServer $searchServer): iterable
    {
        if (!$searchServer->isEnabled()) {
            return;
        }
        try {
            $version = $searchServer->version();
        } catch (Throwable) {
            yield CheckFinding::of('unreachable', Severity::Error);

            return;
        }
        $support = $version->support();
        if ($support !== SearchServerVersion::SUPPORT_RECOMMENDED) {
            yield new CheckFinding(
                // Marked as intended only for this server
                mb_substr($support . ' ' . $version->name() . ' ' . $version->number, 0, Acknowledgements::MAX_REASON),
                $support === SearchServerVersion::SUPPORT_NONE ? Severity::Warning : Severity::Hint,
                $support,
                params: ['server' => $version->name(), 'version' => $version->number]
            );
        }
        try {
            $oldIndex = $searchServer->hasOldProductIndex();
        } catch (Throwable) {
            return;
        }
        if ($oldIndex) {
            yield CheckFinding::of('old_index', Severity::Warning);
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    public static function cacheServers(CacheServers $cacheServers, bool $builtInCache): iterable
    {
        $varnish = false;
        foreach ($cacheServers->check() as $address => $answer) {
            $varnish = $varnish || $answer['varnish'];
            if ($answer['state'] !== CacheServers::OK) {
                $name = CacheServers::name($address);
                yield new CheckFinding(
                    mb_substr($answer['state'] . ' ' . $name, 0, Acknowledgements::MAX_REASON),
                    Severity::Error,
                    $answer['state'],
                    params: ['server' => $name, 'status' => $answer['status']]
                );
            }
        }
        if ($varnish && $builtInCache) {
            yield CheckFinding::of('two_caches', Severity::Warning);
        }
    }

    /**
     * @param array<string, string|null> $encodings CompressionCheck::run()
     *
     * @return iterable<CheckFinding>
     */
    public static function compression(array $encodings): iterable
    {
        $uncompressed = array_keys($encodings, CompressionCheck::NONE, true);
        if ($uncompressed !== []) {
            // A file that did not arrive is not a compressed one
            yield array_filter($encodings, static fn (?string $encoding): bool => !\in_array($encoding, [null, CompressionCheck::PASSWORD, CompressionCheck::NONE], true)) === []
                ? CheckFinding::of('uncompressed', Severity::Warning)
                : new CheckFinding('partly ' . $uncompressed[0], Severity::Warning, 'partly', params: ['type' => $uncompressed[0]]);
        } elseif (\in_array(CompressionCheck::PASSWORD, $encodings, true)) {
            yield CheckFinding::of('password', Severity::Unknown);
        } elseif (\in_array(null, $encodings, true)) {
            yield CheckFinding::of('not_checked', Severity::Unknown);
        } elseif (array_diff($encodings, [CompressionCheck::BROTLI]) !== []) {
            yield CheckFinding::of('no_brotli', Severity::Hint);
        }
    }

    /**
     * @param list<Check> $checks
     *
     * @return iterable<CheckFinding>
     */
    public static function unmetRequirements(array $checks): iterable
    {
        foreach ($checks as $check) {
            if ($check['status'] === 'ok' || $check['name'] === 'opcache.jit') {
                continue;
            }
            $tooNew = $check['maxVersion'] !== null && version_compare($check['version'], $check['required'], '>=');
            $severity = match (true) {
                // Wrongly reported for containers and some file systems, see Requirements::checkOpcache()
                $check['name'] === 'opcache.validate_root' => Severity::Hint,
                \in_array($check['name'], self::ESSENTIAL, true) && !$tooNew => Severity::Error,
                default => Severity::Warning,
            };
            yield new CheckFinding(
                mb_substr($check['name'], 0, Acknowledgements::MAX_REASON),
                $severity,
                $tooNew ? 'too_new' : 'not_met',
                label: $check['name'],
                params: ['name' => $check['name'], 'group' => $check['group'], 'required' => $check['required'], 'found' => $check['version'], 'newest' => (string) $check['maxVersion']]
            );
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function requirements(): iterable
    {
        yield from self::unmetRequirements($this->requirements->read()['checks']);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function clock(): iterable
    {
        $minutes = $this->requirements->read()['time']['differenceMinutes'];
        if ($minutes !== 0) {
            yield CheckFinding::of('different', Severity::Warning, ['minutes' => abs($minutes)]);
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function extension(string $name): iterable
    {
        foreach ($this->extensions->all() as $check) {
            if ($check['name'] === $name && $check['status'] !== SystemChecks::OK) {
                yield CheckFinding::of('missing', Severity::Warning);
            }
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function paths(): iterable
    {
        foreach ((new Shopware_Components_Check_Path())->setBasePath($this->rootDir)->toArray() as $path) {
            $name = (string) $path['name'];
            // A directory that does not exist yet is created when it is needed
            if ($path['result'] || !file_exists($this->rootDir . '/' . $name)) {
                continue;
            }
            $written = preg_match(self::WRITTEN, $name) === 1;
            yield new CheckFinding(mb_substr($name, 0, Acknowledgements::MAX_REASON), $written ? Severity::Error : Severity::Hint, $written ? 'locked' : 'locked_on_purpose', label: $name);
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function disks(): iterable
    {
        $free = [];
        $known = [];
        foreach (self::DISKS as $directory) {
            $path = $this->rootDir . '/' . $directory;
            $stat = @stat($path);
            if ($stat === false || isset($known[$stat['dev']])) {
                continue;
            }
            $known[$stat['dev']] = true;
            $free[$directory] = \function_exists('disk_free_space') ? @disk_free_space($path) : false;
        }

        return self::space($free);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function maintenance(): iterable
    {
        foreach ($this->settings->ofActiveShops('setoffline') as $shopId => $value) {
            if (!empty($value)) {
                yield new CheckFinding('closed', Severity::Warning, 'closed', $shopId, RecordLabels::SHOP);
            }
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private static function flag(bool $on, string $reason): iterable
    {
        return $on ? [CheckFinding::of($reason, Severity::Warning)] : [];
    }

    /**
     * @param callable(CheckContext): iterable<CheckFinding> $find
     */
    private function web(string $key, callable $find, bool $listed = false, bool $onDemand = false): ListCheck
    {
        return new ListCheck($key, SystemCheck::GROUP_SERVER, [['systeminfo', 'read']], $this->acknowledgements, $find(...), webOnly: true, onDemand: $onDemand, listed: $listed);
    }
}
