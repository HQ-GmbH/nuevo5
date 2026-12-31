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

use Psr\Http\Message\ResponseInterface;
use Shopware\Components\HttpClient\GuzzleFactory;
use Throwable;

/**
 * Fetches the signed description and the package. The addresses are only in config.php
 * ('nuevo5_update' => ['url' => …, 'preReleaseUrl' => …]): one for stable versions, one for betas and release candidates.
 * Requests say nothing about the shop: no version, no domain, no parameters.
 */
class UpdateSource
{
    private const CHUNK_BYTES = 8388608;
    private const BUFFER_BYTES = 262144;

    /**
     * @param array{enabled?: bool, url?: string|null, preReleaseUrl?: string|null} $options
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

    public function isConfigured(bool $preReleases = false): bool
    {
        return $this->url($preReleases) !== null;
    }

    /**
     * Name of the server, for the user to see before anything is fetched.
     */
    public function host(bool $preReleases = false): ?string
    {
        $url = $this->url($preReleases);

        return $url !== null ? strtolower((string) parse_url($url, \PHP_URL_HOST)) : null;
    }

    /**
     * @throws UpdateException
     */
    public function manifest(bool $preReleases = false): string
    {
        $url = $this->url($preReleases) ?? throw new UpdateException(UpdateException::UNREACHABLE, 'No address is configured.');
        $response = $this->request($url, 20);
        if ($response->getStatusCode() !== 200) {
            throw new UpdateException(UpdateException::UNREACHABLE, sprintf('The server answered with status %d.', $response->getStatusCode()));
        }

        return $this->body($response, SignedManifest::MAX_BYTES + 1);
    }

    /**
     * Appends to $file until the package is complete or the time is over. The package is next to the description.
     *
     * @throws UpdateException
     *
     * @return int bytes the file has now
     */
    public function download(UpdateManifest $manifest, string $file, float $until, bool $preReleases = false): int
    {
        $url = $this->url($preReleases) ?? throw new UpdateException(UpdateException::UNREACHABLE, 'No address is configured.');
        $url = substr($url, 0, (int) strrpos($url, '/') + 1) . $manifest->package;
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
                } elseif ($response->getStatusCode() !== 206 || !str_starts_with($response->getHeaderLine('Content-Range'), sprintf('bytes %d-', $bytes))) {
                    throw new UpdateException(UpdateException::UNREACHABLE, sprintf('The server answered with status %d.', $response->getStatusCode()));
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

    /**
     * There is no way from one address to the other: a missing one is a reason that is shown.
     */
    private function url(bool $preReleases): ?string
    {
        $url = $this->options[$preReleases ? 'preReleaseUrl' : 'url'] ?? null;
        $parts = \is_string($url) ? parse_url($url) : false;
        if (!\is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || !str_ends_with($parts['path'] ?? '', '.json')
        ) {
            return null;
        }

        return $url;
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
                'allow_redirects' => ['max' => 5, 'protocols' => ['https'], 'referer' => false],
                'http_errors' => false,
                'decode_content' => false,
                'stream' => true,
                'headers' => $headers + ['User-Agent' => 'nuevo5', 'Accept' => 'application/octet-stream, application/json;q=0.9'],
            ])->request('GET', $url);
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
