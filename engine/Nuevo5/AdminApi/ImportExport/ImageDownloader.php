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

namespace Nuevo5\AdminApi\ImportExport;

use Closure;
use Nuevo5\Components\Http\PublicDownload;

/**
 * Downloads an image from an external address for the article import (decision of the project lead 2026-12-20:
 * only with the basic setting "nuevo5ArticleImportImageUrls", default off).
 *
 * No user name or password in the address, at most {@see self::MAX_REDIRECTS} redirects, time limits for connecting
 * and the whole download, a size limit; protection against requests into the network of the shop: {@see PublicDownload}.
 *
 * The caller checks the real type of the content (UploadContentType, as the upload).
 */
final class ImageDownloader
{
    public const MAX_REDIRECTS = 3;

    public const CONNECT_TIMEOUT = 5;

    public const TIMEOUT = 20;

    public const MAX_URL_LENGTH = PublicDownload::MAX_URL_LENGTH;

    private readonly PublicDownload $download;

    /**
     * @param (Closure(string): list<string>)|null $resolver addresses of a host name (tests); default: the resolver of
     *                                                       the system
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->download = new PublicDownload(
            $resolver,
            maxRedirects: self::MAX_REDIRECTS,
            connectTimeout: self::CONNECT_TIMEOUT,
            timeout: self::TIMEOUT,
            userAgent: 'nuevo5 article import',
            accept: 'image/*',
        );
    }

    /**
     * Error code for an address, or null: "image_url" (no http/https address, user name or password, too long).
     */
    public static function urlError(string $url): ?string
    {
        return PublicDownload::isUrl($url) ? null : 'image_url';
    }

    /**
     * Downloads $url into $target. Errors: "image_url", "image_host" (not resolvable or not public), "image_redirects",
     * "image_size", "image_download" (network, time limit, HTTP status other than 200).
     *
     * @return array{error: string}|array{url: string, contentType: string|null, size: int}
     */
    public function download(string $url, string $target, int $maxBytes): array
    {
        $result = $this->download->download($url, $target, $maxBytes);

        return isset($result['error']) ? ['error' => 'image_' . $result['error']] : $result;
    }
}
