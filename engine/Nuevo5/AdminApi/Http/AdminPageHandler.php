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

use Nuevo5\AdminApi\Routing\AdminPaths;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Delivers the page of the new backend (built from admin-app/ into web/admin/, docs/BACKEND-ARCHITEKTUR.md, C1b).
 *
 * Every path below "/<admin path>/" gets the same page (the Vue router takes over). The server inserts the
 * configured paths as JSON and a CSP nonce, and points the asset links to "<base URL>/web/admin/assets/",
 * which the web server delivers as static files.
 */
final class AdminPageHandler
{
    private const PLACEHOLDER = '<!--nuevo5-admin-config-->';

    public function __construct(
        private readonly string $buildDirectory,
        private readonly AdminPaths $paths,
    ) {
    }

    public function handle(Request $request): Response
    {
        $baseUrl = rtrim($request->getBaseUrl(), '/');
        if ($request->getPathInfo() === '/' . $this->paths->getAdminPath()) {
            return ResponseFactory::secure(new RedirectResponse($baseUrl . '/' . $this->paths->getAdminPath() . '/', 301));
        }
        if (!\in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            $response = new Response('', 405, ['Allow' => 'GET, HEAD']);

            return ResponseFactory::secure($response);
        }

        $file = $this->buildDirectory . '/index.html';
        $html = is_file($file) ? file_get_contents($file) : false;
        if ($html === false || !str_contains($html, self::PLACEHOLDER)) {
            $response = new Response(
                '<!doctype html><html lang="de"><meta charset="utf-8"><title>nuevo5</title>'
                . '<p>Das neue Backend ist auf diesem Server nicht gebaut (make admin-build). '
                . 'The new backend has not been built on this server.</p></html>',
                503,
                ['Content-Type' => 'text/html; charset=UTF-8', 'Retry-After' => '3600']
            );

            return ResponseFactory::secure($response);
        }

        $nonce = base64_encode(random_bytes(18));
        $config = json_encode([
            'baseUrl' => $baseUrl,
            'adminPath' => $this->paths->getAdminPath(),
            'apiPath' => $this->paths->getApiPath(),
            'legacyBackendPath' => 'backend',
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $html = str_replace(self::PLACEHOLDER, sprintf(
            '<meta name="csp-nonce" content="%s"><script type="application/json" id="nuevo5-admin-config">%s</script>',
            $nonce,
            $config
        ), $html);
        $assets = htmlspecialchars($baseUrl . '/web/admin/assets/', ENT_QUOTES);
        $html = str_replace(['"./assets/', "'./assets/"], ['"' . $assets, "'" . $assets], $html);

        $response = new Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
        ResponseFactory::secure($response);
        // The page itself may be framed by the own origin (compatibility mode, C1c) and needs its own policy.
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'nonce-" . $nonce . "'",
            "style-src-attr 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            "base-uri 'none'",
            "object-src 'none'",
        ]));

        return $response;
    }
}
