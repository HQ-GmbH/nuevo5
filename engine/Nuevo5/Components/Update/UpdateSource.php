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

namespace Nuevo5\Components\Update;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Shopware\Components\HttpClient\GuzzleFactory;
use Throwable;

/**
 * Fetches the list of the releases, the description of one and its package from GitHub (docs/backend/software-updates.md,
 * "Quelle"). Every address is built here, none is taken from an answer. Requests say nothing about the shop: no version,
 * no domain.
 */
class UpdateSource
{
    public const REPOSITORY = 'HQ-GmbH/nuevo5';

    /**
     * File with the description, next to the package
     */
    public const DESCRIPTION = 'update.json';

    private const RELEASES = 'https://api.github.com/repos/%s/releases?per_page=100&page=%d';
    private const FILE = 'https://github.com/%s/releases/download/%s/%s';

    /**
     * GitHub delivers the files of releases from a subdomain of githubusercontent.com, see https://api.github.com/meta
     */
    private const HOSTS = '/^(?:(?:api\.)?github\.com|[a-z0-9-]+\.githubusercontent\.com)$/D';

    private const MAX_PAGES = 10;
    private const MAX_LIST_BYTES = 16777216;
    private const MAX_DESCRIPTION_BYTES = 131072;
    private const CHUNK_BYTES = 8388608;
    private const BUFFER_BYTES = 262144;

    /**
     * @param array{enabled?: bool, repository?: mixed} $options as the operator has written them in config.php
     */
    public function __construct(
        private readonly GuzzleFactory $guzzleFactory,
        private readonly array $options,
    ) {
    }

    /**
     * The operator of the server can forbid updates from the backend.
     */
    public function isLocked(): bool
    {
        return ($this->options['enabled'] ?? true) !== true;
    }

    /**
     * Repository the shop asks, null if the one in config.php is not valid: there is no silent way back to the default.
     */
    public function repository(): ?string
    {
        $repository = $this->options['repository'] ?? self::REPOSITORY;

        return \is_string($repository) && preg_match('#^[A-Za-z0-9-]+/[A-Za-z0-9_][A-Za-z0-9._-]*$#D', $repository) === 1 ? $repository : null;
    }

    /**
     * One request for every 100 releases.
     *
     * @throws UpdateException
     *
     * @return list<Release>
     */
    public function releases(): array
    {
        $releases = [];
        for ($page = 1; $page <= self::MAX_PAGES; ++$page) {
            $response = $this->request(sprintf(self::RELEASES, $this->repository(), $page), 20, ['Accept' => 'application/vnd.github+json']);
            self::assertStatus($response, 200);
            $list = json_decode($this->body($response, self::MAX_LIST_BYTES), true, 16);
            if (!\is_array($list) || !array_is_list($list)) {
                throw new UpdateException(UpdateException::INVALID, 'The list of the releases cannot be read.');
            }
            foreach ($list as $data) {
                $release = Release::fromGitHub($data);
                if ($release !== null) {
                    $releases[] = $release;
                }
            }
            if (!str_contains($response->getHeaderLine('Link'), 'rel="next"')) {
                break;
            }
        }

        return $releases;
    }

    /**
     * @throws UpdateException
     */
    public function description(Release $release): string
    {
        $response = $this->request($this->file($release->version, self::DESCRIPTION), 20);
        self::assertStatus($response, 200);

        return $this->body($response, self::MAX_DESCRIPTION_BYTES);
    }

    /**
     * Appends to $file until the package is complete or the time is over.
     *
     * @throws UpdateException
     *
     * @return int bytes the file has now
     */
    public function download(UpdateManifest $manifest, string $file, float $until): int
    {
        $url = $this->file($manifest->version, $manifest->package);
        $handle = @fopen($file, 'cb');
        if ($handle === false) {
            throw new UpdateException(UpdateException::NOT_WRITABLE, 'The package cannot be stored.');
        }
        try {
            fseek($handle, 0, \SEEK_END);
            $bytes = (int) ftell($handle);
            while ($bytes < $manifest->size) {
                $end = min($manifest->size, $bytes + self::CHUNK_BYTES) - 1;
                $response = $this->request($url, 120, ['Range' => sprintf('bytes=%d-%d', $bytes, $end)]);
                if ($response->getStatusCode() === 200) {
                    // The server only delivers whole files: start again and do not stop in between
                    ftruncate($handle, 0);
                    rewind($handle);
                    $bytes = 0;
                    $end = $manifest->size;
                } else {
                    self::assertStatus($response, 206);
                    if (!str_starts_with($response->getHeaderLine('Content-Range'), sprintf('bytes %d-', $bytes))) {
                        throw new UpdateException(UpdateException::UNREACHABLE, 'The server sent another part of the package.');
                    }
                }
                $received = $this->copy($response, $handle, $end - $bytes + 1, $response->getStatusCode() === 206 ? $until : null);
                if ($received === 0) {
                    throw new UpdateException(UpdateException::UNREACHABLE, 'The server sent an empty answer.');
                }
                $bytes += $received;
                if (microtime(true) >= $until) {
                    break;
                }
            }
        } finally {
            fclose($handle);
        }

        return $bytes;
    }

    private function file(string $version, string $name): string
    {
        return sprintf(self::FILE, $this->repository(), $version, $name);
    }

    /**
     * @throws UpdateException
     */
    private static function assertStatus(ResponseInterface $response, int $expected): void
    {
        $status = $response->getStatusCode();
        if ($status === 429 || ($status === 403 && ($response->getHeaderLine('X-RateLimit-Remaining') === '0' || $response->hasHeader('Retry-After')))) {
            throw new UpdateException(UpdateException::LIMITED, 'GitHub accepts no more requests from the address of this server for now.');
        }
        if ($status !== $expected) {
            throw new UpdateException(UpdateException::UNREACHABLE, sprintf('The server answered with status %d.', $status));
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function request(string $url, int $seconds, array $headers = []): ResponseInterface
    {
        try {
            return $this->guzzleFactory->createClient([
                'timeout' => $seconds,
                'connect_timeout' => 10,
                'read_timeout' => 30,
                'allow_redirects' => [
                    'max' => 5,
                    'protocols' => ['https'],
                    'referer' => false,
                    // Called before the redirect is followed
                    'on_redirect' => static function (RequestInterface $request, ResponseInterface $response, UriInterface $uri): void {
                        if (preg_match(self::HOSTS, strtolower($uri->getHost())) !== 1 || $uri->getPort() !== null) {
                            throw new UpdateException(UpdateException::UNREACHABLE, sprintf('Redirected to "%s", which is no server of GitHub.', $uri->getHost()));
                        }
                    },
                ],
                'http_errors' => false,
                'decode_content' => false,
                'stream' => true,
                'headers' => $headers + ['User-Agent' => 'nuevo5', 'Accept' => 'application/octet-stream'],
            ])->request('GET', $url);
        } catch (UpdateException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new UpdateException(UpdateException::UNREACHABLE, 'The server could not be reached: ' . $exception->getMessage(), $exception);
        }
    }

    private function body(ResponseInterface $response, int $limit): string
    {
        $content = '';
        try {
            $body = $response->getBody();
            while (!$body->eof() && \strlen($content) < $limit) {
                $content .= $body->read(min(self::BUFFER_BYTES, $limit - \strlen($content)));
            }
        } catch (Throwable $exception) {
            throw new UpdateException(UpdateException::UNREACHABLE, 'The answer broke off: ' . $exception->getMessage(), $exception);
        }

        return $content;
    }

    /**
     * What arrived before the connection broke off or the time was over is kept for the next attempt.
     *
     * @param resource   $handle
     * @param float|null $until  null: the server cannot go on in the middle, so the file has to come in one go
     */
    private function copy(ResponseInterface $response, $handle, int $limit, ?float $until): int
    {
        $received = 0;
        $body = $response->getBody();
        while ($received < $limit) {
            try {
                $chunk = $body->eof() ? '' : $body->read(min(self::BUFFER_BYTES, $limit - $received));
            } catch (Throwable) {
                $chunk = '';
            }
            if ($chunk === '') {
                break;
            }
            if (@fwrite($handle, $chunk) !== \strlen($chunk)) {
                throw new UpdateException(UpdateException::NOT_WRITABLE, 'The package cannot be written completely, maybe the disk is full.');
            }
            $received += \strlen($chunk);
            if ($until !== null && microtime(true) >= $until) {
                break;
            }
        }

        return $received;
    }
}
