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

namespace Nuevo5\Components\Webserver;

use Doctrine\DBAL\Connection;
use GuzzleHttp\ClientInterface;
use Shopware\Components\HttpClient\GuzzleFactory;
use Throwable;

/**
 * Self-test of the web server: requests paths that must never be delivered (source of the new backend, var/,
 * documents, version control, environment file, libraries) from the main shop, as a visitor would, and reports whether the
 * content arrives. Where no file exists to compare with, a probe file with a random token is written for the test
 * and removed afterwards. Also reports whether the theme compiler writes a public source map.
 *
 * Used by the module "System information" (tab "Server configuration") and the command nuevo5:webserver:check.
 * Requests go only to the host and base path of the main shop, with short timeouts and at most three redirects.
 */
class WebserverProtectionCheck
{
    public const GROUP = 'webserver';

    public const STATUS_OK = 'ok';
    public const STATUS_EXPOSED = 'error';
    public const STATUS_UNKNOWN = 'warning';

    /**
     * The shop is behind a password protection: neither an error nor a proof that the path is blocked.
     */
    public const STATUS_SKIPPED = 'skipped';

    private const TIMEOUT = 3.0;

    private const CONNECT_TIMEOUT = 2.0;

    /**
     * Output of the files webserver-probe.php
     */
    private const PHP_PROBE = 'nuevo5-php-file-delivered';

    private const PROBE_PREFIX = 'nuevo5-webserver-check-';

    /**
     * Paths that must answer without their content. "file": an existing file to compare with (skipped if missing);
     * "probe": a directory in which a probe file is written for the test, "optional": skipped if there is no such directory;
     * "pattern": the first file that matches; "needle": text to look for instead of the beginning of the file, because
     * PHP files would be executed.
     */
    private const PATHS = [
        ['key' => 'admin_app', 'file' => 'admin-app/package.json'],
        ['key' => 'var', 'probe' => 'var'],
        ['key' => 'documents', 'probe' => 'files/documents'],
        ['key' => 'vcs', 'file' => '.git/HEAD'],
        ['key' => 'env', 'file' => '.env'],
        ['key' => 'vendor', 'file' => 'vendor/composer/installed.json'],
        ['key' => 'core_php', 'file' => 'engine/Nuevo5/Components/Webserver/webserver-probe.php', 'needle' => self::PHP_PROBE],
        ['key' => 'updater_php', 'file' => 'recovery/update/src/webserver-probe.php', 'needle' => self::PHP_PROBE],
        ['key' => 'update_assets', 'probe' => 'update-assets', 'optional' => true],
        ['key' => 'plugin_docs', 'pattern' => 'custom/*/*/*.md'],
    ];

    /**
     * @var callable(): ClientInterface
     */
    private $clientFactory;

    /**
     * @param (callable(): ClientInterface)|null $clientFactory for tests; default: Guzzle with short timeouts
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly GuzzleFactory $guzzleFactory,
        private readonly string $rootDir,
        ?callable $clientFactory = null,
    ) {
        $this->clientFactory = $clientFactory ?? fn (): ClientInterface => $this->guzzleFactory->createClient([
            'timeout' => self::TIMEOUT,
            'connect_timeout' => self::CONNECT_TIMEOUT,
            'allow_redirects' => ['max' => 3, 'protocols' => ['http', 'https']],
            'http_errors' => false,
        ]);
    }

    /**
     * One result per path and one for the source map of the theme compiler.
     *
     * @return list<array{key: string, path: string, status: string, httpStatus: int|null, reason: string|null}>
     */
    public function run(): array
    {
        $baseUrl = $this->baseUrl();
        $results = [];
        $client = ($this->clientFactory)();
        foreach (self::PATHS as $definition) {
            $result = $this->checkPath($client, $baseUrl, $definition);
            if ($result !== null) {
                $results[] = $result;
            }
        }
        $results[] = $this->checkSourceMap();

        return $results;
    }

    /**
     * Base URL of the main shop, e.g. "https://shop.example/sub"; null without a main shop or host.
     */
    public function baseUrl(): ?string
    {
        $shop = $this->connection->fetchAssociative(
            'SELECT host, base_path, secure FROM s_core_shops WHERE `default` = 1 AND main_id IS NULL ORDER BY id LIMIT 1'
        );
        if ($shop === false || !\is_string($shop['host']) || trim($shop['host']) === '') {
            return null;
        }

        return ((int) $shop['secure'] === 1 ? 'https' : 'http') . '://' . trim($shop['host']) . rtrim((string) $shop['base_path'], '/');
    }

    /**
     * @param array{key: string, file?: string, probe?: string, pattern?: string, needle?: string, optional?: bool} $definition
     *
     * @return array{key: string, path: string, status: string, httpStatus: int|null, reason: string|null}|null
     */
    private function checkPath(ClientInterface $client, ?string $baseUrl, array $definition): ?array
    {
        $probe = null;
        if (isset($definition['pattern'])) {
            $files = glob($this->rootDir . '/' . $definition['pattern']) ?: [];
            if ($files === []) {
                return null;
            }
            $definition['file'] = substr($files[0], \strlen($this->rootDir) + 1);
        }
        if (!empty($definition['optional']) && !is_dir($this->rootDir . '/' . ($definition['probe'] ?? ''))) {
            return null;
        }
        if (isset($definition['file'])) {
            $path = $definition['file'];
            $content = @file_get_contents($this->rootDir . '/' . $path, false, null, 0, 4096);
            if (!\is_string($content) || trim($content) === '') {
                // nothing there that could be delivered
                return null;
            }
            $needle = $definition['needle'] ?? substr(trim($content), 0, 64);
        } else {
            $directory = (string) ($definition['probe'] ?? '');
            $needle = bin2hex(random_bytes(16));
            $path = $directory . '/' . self::PROBE_PREFIX . $needle . '.txt';
            if (!is_dir($this->rootDir . '/' . $directory) || @file_put_contents($this->rootDir . '/' . $path, $needle) === false) {
                return ['key' => $definition['key'], 'path' => '/' . $directory . '/', 'status' => self::STATUS_UNKNOWN, 'httpStatus' => null, 'reason' => 'probe'];
            }
            $probe = $this->rootDir . '/' . $path;
        }
        $shown = '/' . (isset($definition['probe']) ? $definition['probe'] . '/' : $path);

        try {
            if ($baseUrl === null) {
                return ['key' => $definition['key'], 'path' => $shown, 'status' => self::STATUS_UNKNOWN, 'httpStatus' => null, 'reason' => 'shop'];
            }
            try {
                $response = $client->request('GET', $baseUrl . '/' . implode('/', array_map('rawurlencode', explode('/', $path))), ['headers' => ['Accept' => '*/*']]);
            } catch (Throwable) {
                return ['key' => $definition['key'], 'path' => $shown, 'status' => self::STATUS_UNKNOWN, 'httpStatus' => null, 'reason' => 'request'];
            }
            $status = $response->getStatusCode();
            if ($status === 401) {
                return ['key' => $definition['key'], 'path' => $shown, 'status' => self::STATUS_SKIPPED, 'httpStatus' => $status, 'reason' => 'password'];
            }
            // A shop page with status 200 (e.g. "page not found" of the shop) is fine; only the content counts.
            $body = $status >= 200 && $status < 300 ? (string) $response->getBody()->read(65536) : '';
            $exposed = $body !== '' && str_contains($body, $needle);

            return [
                'key' => $definition['key'],
                'path' => $shown,
                'status' => $exposed ? self::STATUS_EXPOSED : self::STATUS_OK,
                'httpStatus' => $status,
                'reason' => $exposed ? 'exposed' : null,
            ];
        } finally {
            if ($probe !== null) {
                @unlink($probe);
            }
        }
    }

    /**
     * The theme compiler can write css.source.map into web/cache/ (theme settings, "create source map").
     *
     * @return array{key: string, path: string, status: string, httpStatus: int|null, reason: string|null}
     */
    private function checkSourceMap(): array
    {
        $enabled = $this->connection->fetchOne('SELECT compiler_create_source_map FROM s_core_theme_settings LIMIT 1');

        return [
            'key' => 'source_map',
            'path' => '/web/cache/css.source.map',
            'status' => (int) $enabled === 1 ? self::STATUS_UNKNOWN : self::STATUS_OK,
            'httpStatus' => null,
            'reason' => (int) $enabled === 1 ? 'source_map' : null,
        ];
    }
}
