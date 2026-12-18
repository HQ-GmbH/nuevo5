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

namespace Shopware\Tests\Unit\AdminApi;

use Nuevo5\AdminApi\Http\AdminPageHandler;
use Nuevo5\AdminApi\Routing\AdminPaths;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Page of the new backend: redirect, missing build, injected configuration and Content Security Policy.
 */
class AdminPageHandlerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-admin-page-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        if (is_file($this->directory . '/index.html')) {
            unlink($this->directory . '/index.html');
        }
        rmdir($this->directory);
    }

    public function testAdminPathWithoutSlashIsRedirected(): void
    {
        $response = $this->handler()->handle(self::request('/shop/admin'));

        static::assertSame(301, $response->getStatusCode());
        static::assertSame('/shop/admin/', $response->headers->get('Location'));
    }

    public function testMissingBuildAnswers503(): void
    {
        $response = $this->handler()->handle(self::request('/shop/admin/'));

        static::assertSame(503, $response->getStatusCode());
        static::assertStringContainsString('make admin-build', (string) $response->getContent());
        static::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
    }

    public function testWritingMethodIsRejected(): void
    {
        $this->writeIndex();
        $response = $this->handler()->handle(self::request('/shop/admin/orders', 'POST'));

        static::assertSame(405, $response->getStatusCode());
        static::assertSame('GET, HEAD', $response->headers->get('Allow'));
    }

    public function testPageContainsConfigurationNonceAndAssetPaths(): void
    {
        $this->writeIndex();
        $response = $this->handler()->handle(self::request('/shop/admin/orders/5'));
        $html = (string) $response->getContent();

        static::assertSame(200, $response->getStatusCode());
        static::assertStringNotContainsString('<!--nuevo5-admin-config-->', $html);
        static::assertStringContainsString('src="/shop/web/admin/assets/index.js"', $html);
        static::assertStringContainsString('href="/shop/web/admin/assets/index.css"', $html);

        static::assertSame(1, preg_match('#<script type="application/json" id="nuevo5-admin-config">(.*?)</script>#', $html, $config));
        static::assertSame(
            ['baseUrl' => '/shop', 'adminPath' => 'admin', 'apiPath' => 'admin-api', 'legacyBackendPath' => 'backend'],
            json_decode($config[1], true, 512, JSON_THROW_ON_ERROR)
        );

        static::assertSame(1, preg_match('#<meta name="csp-nonce" content="([A-Za-z0-9+/=]+)">#', $html, $nonce));
        $policy = (string) $response->headers->get('Content-Security-Policy');
        static::assertStringContainsString("style-src 'self' 'nonce-" . $nonce[1] . "'", $policy);
        static::assertStringContainsString("script-src 'self';", $policy);
        static::assertStringContainsString("frame-ancestors 'self'", $policy);
        static::assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        static::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testNonceChangesWithEveryResponse(): void
    {
        $this->writeIndex();
        $first = $this->handler()->handle(self::request('/shop/admin/'))->headers->get('Content-Security-Policy');
        $second = $this->handler()->handle(self::request('/shop/admin/'))->headers->get('Content-Security-Policy');

        static::assertNotSame($first, $second);
    }

    private function handler(): AdminPageHandler
    {
        return new AdminPageHandler($this->directory, new AdminPaths([]));
    }

    private function writeIndex(): void
    {
        file_put_contents($this->directory . '/index.html', '<!doctype html><html><head><!--nuevo5-admin-config-->'
            . '<script type="module" crossorigin src="./assets/index.js"></script>'
            . '<link rel="stylesheet" crossorigin href="./assets/index.css"></head><body><div id="app"></div></body></html>');
    }

    private static function request(string $uri, string $method = 'GET'): Request
    {
        return Request::create($uri, $method, [], [], [], [
            'SCRIPT_FILENAME' => '/var/www/shop/shopware.php',
            'SCRIPT_NAME' => '/shop/shopware.php',
        ]);
    }
}
