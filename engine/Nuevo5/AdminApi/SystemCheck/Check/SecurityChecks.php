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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;
use Nuevo5\Components\Config\Secret\SecretConversion;
use Nuevo5\Components\Http\ProxyHeaders;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use Symfony\Component\HttpFoundation\Request;

/**
 * Settings, files and accounts that could let strangers in. The results name neither passwords nor their kind, no keys
 * and no absolute paths.
 */
final class SecurityChecks implements SystemCheckProvider
{
    private const RIGHT = ['systeminfo', 'security'];

    private const MAX_LEFTOVERS = 20;

    private const UNUSED = '-180 days';

    private const COMMON_NAMES = ['demo', 'admin', 'test'];

    private const STRONG_HASHES = ['bcrypt', 'argon2i', 'argon2id'];

    private const BROKEN_HASHES = ['md5', 'legacybackendmd5'];

    /**
     * @param array<string, mixed> $front parameter shopware.front
     * @param array<string, mixed> $csrf  parameter shopware.csrfprotection
     */
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly Connection $connection,
        private readonly WebserverProtectionCheck $webserver,
        private readonly CronStatus $cronStatus,
        private readonly FileChecks $files,
        private readonly array $front,
        private readonly array $csrf,
        private readonly bool $debug,
        private readonly string $environment,
        private readonly SecretConversion $secrets,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield $this->check('debug-mode', function (): iterable {
            if ($this->debug || $this->environment !== 'production') {
                yield CheckFinding::of('on', Severity::Error);
            }
        }, webOnly: true, acknowledgeable: false);
        yield $this->check('error-details', function (): iterable {
            foreach (['showException' => 'shown', 'throwExceptions' => 'thrown'] as $option => $reason) {
                if (!empty($this->front[$option])) {
                    yield CheckFinding::of($reason, Severity::Error);
                }
            }
        }, webOnly: true);
        yield $this->check('error-display', static fn (): iterable => self::errorDisplay((string) \ini_get('display_errors'), implode('', (array) get_cfg_var('display_errors'))), webOnly: true);
        yield $this->check('error-log', static function (): iterable {
            if (!filter_var(\ini_get('log_errors'), \FILTER_VALIDATE_BOOLEAN)) {
                yield CheckFinding::of('off', Severity::Warning);
            }
        }, webOnly: true);
        yield $this->check('csrf', function (): iterable {
            foreach (['frontend', 'backend'] as $area) {
                if (empty($this->csrf[$area])) {
                    yield CheckFinding::of($area, Severity::Error);
                }
            }
        }, webOnly: true);
        yield $this->check('https-shop', function (): iterable {
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 AND main_id IS NULL AND secure = 0 ORDER BY id') as $id) {
                yield new CheckFinding('no_https', Severity::Error, 'no_https', (int) $id, RecordLabels::SHOP);
            }
        }, listed: true);
        yield $this->check('https-backend', self::httpsBackend(...), webOnly: true);
        yield $this->check('trusted-headers', static function (CheckContext $context): iterable {
            yield from self::trustedHeaders(Request::getTrustedProxies(), Request::getTrustedHeaderSet());
            yield from self::forwardedHost($context);
        }, webOnly: true);
        yield $this->check('config-permissions', $this->files->configPermissions(...), listed: true);
        yield $this->check('stored-secrets', $this->storedSecrets(...), webOnly: true, listed: true);
        yield $this->check('code-permissions', $this->files->codePermissions(...), listed: true);
        yield $this->check('leftover-files', $this->files->leftovers(...), listed: true, maxFindings: self::MAX_LEFTOVERS);
        yield $this->check('webserver-paths', $this->webserverPaths(...), onDemand: true, listed: true, acknowledgeable: false);
        yield $this->check('user-accounts', $this->users(...), listed: true, rights: [['usermanager', 'read']]);
        yield $this->check('access-tokens', $this->tokens(...), listed: true, rights: [['usermanager', 'read']]);
        yield $this->check('cron-url', function (): iterable {
            if (!$this->cronStatus->read()['urlProtected']) {
                yield CheckFinding::of('open', Severity::Warning);
            }
        });
        yield $this->check('rest-api-digest', function (): iterable {
            // The REST API knows no shop: value of the first one, else the default
            $value = $this->connection->fetchOne("SELECT COALESCE(v.value, e.value) FROM s_core_config_elements e LEFT JOIN s_core_config_values v ON v.element_id = e.id AND v.shop_id = 1 WHERE e.name = 'nuevo5RestApiDigest'");
            if (\is_string($value) && @unserialize($value, ['allowed_classes' => false])) {
                yield CheckFinding::of('on', Severity::Hint);
            }
        });
    }

    /**
     * @param string $current value in this request: the shop switches the display off itself
     * @param string $server  value of php.ini: valid until the shop has started
     *
     * @return iterable<CheckFinding>
     */
    public static function errorDisplay(string $current, string $server): iterable
    {
        if (self::isShown($current)) {
            yield CheckFinding::of('on', Severity::Error);
        } elseif (self::isShown($server)) {
            yield CheckFinding::of('on_at_start', Severity::Hint);
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    public static function httpsBackend(CheckContext $context): iterable
    {
        $request = $context->request;
        if ($request === null || $request->isSecure()) {
            return;
        }
        $host = $request->getHost();
        $sent = ProxyHeaders::of($request);
        if (\in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($host, '.localhost')) {
            yield CheckFinding::of('local', Severity::Hint);
        } elseif ($sent->protocol === 'https') {
            yield CheckFinding::of('proxy', Severity::Warning);
        } elseif ($sent->forwardedProtocol === 'https') {
            // "trustedproxies" alone is not enough, the shop does not read "Forwarded" by default
            yield CheckFinding::of('proxy_forwarded', Severity::Warning);
        } else {
            yield CheckFinding::of('no_https', Severity::Error);
        }
    }

    /**
     * A server in front of the shop usually sets either "Forwarded" or the X-Forwarded headers.
     *
     * @param array<string> $proxies   "trustedproxies" of config.php
     * @param int           $headerSet "trustedheaderset" of config.php
     *
     * @return iterable<CheckFinding>
     */
    public static function trustedHeaders(array $proxies, int $headerSet): iterable
    {
        if ($proxies !== [] && ($headerSet & Request::HEADER_FORWARDED) !== 0 && ($headerSet & ~Request::HEADER_FORWARDED) !== 0) {
            yield CheckFinding::of('all', Severity::Warning);
        }
    }

    /**
     * The server in front of the shop names another host than the one it calls, and the shop does not listen to it; or
     * the shop knows no such server at all.
     *
     * @return iterable<CheckFinding>
     */
    public static function forwardedHost(CheckContext $context): iterable
    {
        if ($context->request === null) {
            return;
        }
        $sent = ProxyHeaders::of($context->request);
        if ($sent->host !== null && !$sent->isHostTrusted && $sent->host !== strtolower((string) $context->request->server->get('HTTP_HOST'))) {
            yield CheckFinding::of('host', Severity::Warning);
        } elseif ($sent->isProxyUnknown) {
            yield CheckFinding::of('no_entry', Severity::Warning);
        }
    }

    private static function isShown(string $value): bool
    {
        // "stderr" goes to the log of the web server
        return !\in_array(strtolower($value), ['', '0', 'off', 'no', 'false', 'stderr'], true);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function webserverPaths(): iterable
    {
        foreach ($this->webserver->run() as $result) {
            [$severity, $code] = match (true) {
                $result['status'] === WebserverProtectionCheck::STATUS_OK => [Severity::Ok, ''],
                $result['status'] === WebserverProtectionCheck::STATUS_EXPOSED => [Severity::Error, 'exposed'],
                $result['reason'] === 'probe' => [Severity::Unknown, 'no_probe'],
                $result['reason'] === 'source_map' => [Severity::Warning, 'source_map'],
                $result['status'] === WebserverProtectionCheck::STATUS_SKIPPED => [Severity::Unknown, 'password'],
                default => [Severity::Unknown, 'not_checked'],
            };
            if ($severity !== Severity::Ok) {
                yield new CheckFinding($result['key'], $severity, $code, label: $result['path']);
            }
        }
    }

    /**
     * Whether passwords and keys in the database are encrypted and can be read. Names the settings, never their values.
     *
     * @return iterable<CheckFinding>
     */
    private function storedSecrets(): iterable
    {
        $status = $this->secrets->status();
        foreach ($status->unreadable as $secret) {
            yield new CheckFinding('lost-' . sha1($secret->place()), Severity::Error, 'unreadable', label: mb_substr(mb_scrub($secret->label(), 'UTF-8'), 0, 255));
        }
        if (!$status->enabled) {
            yield CheckFinding::of('off', Severity::Hint);
        } elseif ($status->problem !== null) {
            yield CheckFinding::of($status->problem, Severity::Error);
        } elseif ($status->keyId === null) {
            // A lost key is named above; a new one would not help
            if ($status->missing === []) {
                yield CheckFinding::of('no_key', Severity::Warning);
            }
        } elseif ($status->plain !== []) {
            yield CheckFinding::of('plain', Severity::Warning, count: \count($status->plain));
        } elseif ($status->old > 0) {
            yield CheckFinding::of('old_key', Severity::Hint, count: $status->old);
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function users(CheckContext $context): iterable
    {
        $limit = $context->now->modify(self::UNUSED)->format('Y-m-d H:i:s');
        foreach ($this->connection->fetchAllAssociative("SELECT id, LOWER(username) AS username, LOWER(encoder) AS encoder, lastlogin, COALESCE(apiKey, '') <> '' AS has_key FROM s_core_auth WHERE active = 1 ORDER BY id") as $user) {
            $id = (int) $user['id'];
            if (\in_array($user['username'], self::COMMON_NAMES, true)) {
                yield new CheckFinding('default_name', Severity::Warning, 'default_name', $id, RecordLabels::USER);
            }
            if (!\in_array($user['encoder'], self::STRONG_HASHES, true)) {
                yield new CheckFinding('weak_hash', \in_array($user['encoder'], self::BROKEN_HASHES, true) ? Severity::Error : Severity::Warning, 'weak_hash', $id, RecordLabels::USER);
            }
            // Users of an integration never sign in to the backend
            if ((int) $user['has_key'] === 1) {
                continue;
            }
            if ($user['lastlogin'] === null) {
                yield new CheckFinding('never_used', Severity::Hint, 'never_used', $id, RecordLabels::USER);
            } elseif ($user['lastlogin'] < $limit) {
                yield new CheckFinding('inactive', Severity::Warning, 'inactive', $id, RecordLabels::USER);
            }
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function tokens(CheckContext $context): iterable
    {
        $now = $context->now->format('Y-m-d H:i:s');
        $limit = $context->now->modify(self::UNUSED)->format('Y-m-d H:i:s');
        foreach ($this->connection->fetchAllAssociative('SELECT id, expires_at, COALESCE(last_used_at, created_at) AS used_at FROM s_nuevo5_admin_api_token WHERE revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?) ORDER BY id', [$now]) as $token) {
            if ($token['expires_at'] === null) {
                yield new CheckFinding('no_expiry', Severity::Warning, 'no_expiry', (int) $token['id'], RecordLabels::TOKEN);
            }
            if ($token['used_at'] < $limit) {
                yield new CheckFinding('unused', Severity::Warning, 'unused', (int) $token['id'], RecordLabels::TOKEN);
            }
        }
    }

    /**
     * @param callable(CheckContext): iterable<CheckFinding> $find
     * @param list<array{0: string, 1: string}>              $rights further rights
     */
    private function check(string $key, callable $find, bool $webOnly = false, bool $onDemand = false, bool $listed = false, bool $acknowledgeable = true, array $rights = [], int $maxFindings = \PHP_INT_MAX): ListCheck
    {
        return new ListCheck($key, SystemCheck::GROUP_SECURITY, [self::RIGHT, ...$rights], $this->acknowledgements, $find(...), $webOnly, false, $onDemand, $listed, $acknowledgeable, $maxFindings);
    }
}
