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

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use Shopware\Components\HttpClient\GuzzleFactory;

/**
 * Requests a style sheet and a script of the shop as a browser does and reports how they arrive.
 *
 * Only files that come with the shop, only from the address of the main shop and without following redirects, so that no
 * other host is ever asked. The web server delivers them itself, no PHP process has to be free for the answer.
 */
class CompressionCheck
{
    public const NONE = 'none';

    public const BROTLI = 'br';

    /**
     * The web server or a server in front of it asks for a password.
     */
    public const PASSWORD = 'password';

    private const TIMEOUT = 2.0;

    private const CONNECT_TIMEOUT = 1.0;

    /**
     * Two types, because servers have a list of the types they compress. A few kilobytes each, because some servers leave
     * out very small files.
     */
    private const FILES = [
        'CSS' => ['engine/Library/TinyMce/themes/advanced/skins/default/dialog.css', 'css'],
        'JavaScript' => ['themes/Frontend/Responsive/frontend/_public/src/js/jquery.storage-manager.js', 'javascript'],
    ];

    public function __construct(
        private readonly WebserverProtectionCheck $webserver,
        private readonly GuzzleFactory $guzzleFactory,
    ) {
    }

    /**
     * @return array<string, string|null> kind of file => value of "Content-Encoding", NONE, PASSWORD, or null if the file
     *                                    did not arrive (no address, no answer, a redirect or another page)
     */
    public function run(): array
    {
        $results = array_fill_keys(array_keys(self::FILES), null);
        $baseUrl = $this->webserver->baseUrl();
        if ($baseUrl === null) {
            return $results;
        }
        $client = $this->guzzleFactory->createClient([
            RequestOptions::TIMEOUT => self::TIMEOUT,
            RequestOptions::CONNECT_TIMEOUT => self::CONNECT_TIMEOUT,
            RequestOptions::ALLOW_REDIRECTS => false,
            RequestOptions::HTTP_ERRORS => false,
            // Guzzle would remove the header that is to be read
            RequestOptions::DECODE_CONTENT => false,
        ]);
        foreach (self::FILES as $kind => [$path, $contentType]) {
            try {
                $response = $client->request('GET', $baseUrl . '/' . $path, [RequestOptions::HEADERS => ['Accept' => '*/*', 'Accept-Encoding' => 'gzip, deflate, br']]);
            } catch (GuzzleException) {
                // The second file would only take as long again
                break;
            }
            $encoding = strtolower(trim($response->getHeaderLine('Content-Encoding')));
            $results[$kind] = match (true) {
                $response->getStatusCode() === 401 => self::PASSWORD,
                // A login or maintenance page instead of the file says nothing about files
                $response->getStatusCode() !== 200, !str_contains(strtolower($response->getHeaderLine('Content-Type')), $contentType) => null,
                $encoding === '', $encoding === 'identity' => self::NONE,
                default => $encoding,
            };
        }

        return $results;
    }
}
