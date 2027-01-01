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

namespace Nuevo5\Components\Api;

use Closure;
use Nuevo5\Components\Http\PublicDownload;
use Shopware\Components\Api\Exception\CustomValidationException;

/**
 * Files that a client of the REST API names by an address: images, videos and downloads of articles, categories,
 * manufacturers and media.
 *
 * During such a request ({@see self::restrict()}) the shop loads them only from the internet, from the directories and
 * from the hosts of "nuevo5_api_files" in config.php. The same resources in the hands of the shop itself, of a plugin or
 * a command are not limited.
 */
final class ApiFileSource
{
    private const MAX_REDIRECTS = 10;
    private const CONNECT_TIMEOUT = 10;

    private bool $isRestricted = false;

    /**
     * @param array<mixed>                         $internalHosts "host:port" in the own network
     * @param array<mixed>                         $directories   absolute paths
     * @param array<mixed>                         $ftpHosts      names of FTP servers
     * @param (Closure(string): list<string>)|null $resolver      addresses of a host name, for tests
     */
    public function __construct(
        private readonly array $internalHosts,
        private readonly array $directories,
        private readonly array $ftpHosts,
        private readonly ?Closure $resolver = null,
    ) {
    }

    /**
     * @return bool the state before
     */
    public function restrict(bool $isRestricted): bool
    {
        $before = $this->isRestricted;
        $this->isRestricted = $isRestricted;

        return $before;
    }

    public function isRestricted(): bool
    {
        return $this->isRestricted;
    }

    /**
     * Whether the shop loads the file itself with {@see self::download()} instead of the functions of PHP.
     */
    public function isDownload(string $source): bool
    {
        return $this->isRestricted && preg_match('~^https?:~i', $source) === 1;
    }

    /**
     * @throws CustomValidationException if the file must not be loaded in this request
     */
    public function assertAllowed(string $source): void
    {
        if (!$this->isRestricted) {
            return;
        }
        $scheme = preg_match('~^([a-z][a-z0-9+.-]*):~i', $source, $match) === 1 ? strtolower($match[1]) : 'file';
        $isAllowed = match ($scheme) {
            // The host is checked with each request of the download
            'http', 'https' => PublicDownload::isUrl(self::encoded($source), true),
            'data' => true,
            'ftp', 'ftps' => \in_array(strtolower((string) parse_url($source, \PHP_URL_HOST)), $this->ftpHosts(), true),
            'file' => $this->isBelowDirectory(preg_replace('~^file://~i', '', $source) ?? ''),
            default => false,
        };
        if (!$isAllowed) {
            throw new CustomValidationException(sprintf('The file "%s" cannot be loaded. Allowed are web addresses in the internet and the sources of "nuevo5_api_files" in config.php.', $source));
        }
    }

    /**
     * @throws CustomValidationException
     */
    public function download(string $url, string $target): void
    {
        $download = new PublicDownload($this->resolver, $this->internalHosts, true, self::MAX_REDIRECTS, self::CONNECT_TIMEOUT, 0);
        $result = $download->download(self::encoded($url), $target);
        if (isset($result['error'])) {
            throw new CustomValidationException(sprintf('Could not open %s for reading: %s', $url, match ($result['error']) {
                'url' => 'no valid web address',
                'host' => 'the host cannot be resolved, belongs to an internal network or the port is not allowed, see "nuevo5_api_files" in config.php',
                'redirects' => 'too many redirects',
                default => 'the download failed',
            }));
        }
    }

    /**
     * Spaces in a path were accepted before.
     */
    private static function encoded(string $url): string
    {
        return str_replace(' ', '%20', trim($url));
    }

    /**
     * @return list<string>
     */
    private function ftpHosts(): array
    {
        return array_values(array_filter(array_map(
            static fn (mixed $host): string => \is_string($host) ? strtolower($host) : '',
            $this->ftpHosts
        ), static fn (string $host): bool => $host !== ''));
    }

    private function isBelowDirectory(string $path): bool
    {
        $file = $path !== '' && !str_contains($path, "\0") ? realpath($path) : false;
        if ($file === false || !is_file($file)) {
            return false;
        }
        foreach ($this->directories as $directory) {
            $directory = \is_string($directory) && $directory !== '' ? realpath($directory) : false;
            if ($directory !== false && str_starts_with($file, rtrim($directory, '/') . '/')) {
                return true;
            }
        }

        return false;
    }
}
