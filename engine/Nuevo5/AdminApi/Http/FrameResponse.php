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

namespace Nuevo5\AdminApi\Http;

use Symfony\Component\HttpFoundation\Response;

/**
 * Foreign HTML (a stored mail) as a document of its own, shown in a sandboxed frame of the backend. Unlike a document
 * written into the page (srcdoc), it does not inherit the Content-Security-Policy of the page and may show pictures of
 * other hosts. Everything else is forbidden: scripts, forms, links to other pages, frames, fonts and styles of others.
 */
final class FrameResponse extends Response
{
    public const POLICY = "sandbox; default-src 'none'; img-src 'self' data: https: http:; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'";

    public function __construct(string $html)
    {
        parent::__construct($html, self::HTTP_OK, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
