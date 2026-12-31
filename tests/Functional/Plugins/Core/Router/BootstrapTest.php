<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-26; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Plugins\Core\Router;

use Doctrine\DBAL\Connection;
use Enlight_Controller_EventArgs;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_ResponseTestCase;
use Nuevo5\Components\Http\ProxyHeaders;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response;

class BootstrapTest extends TestCase
{
    use ContainerTrait;

    public function testOnRouteShutdown(): void
    {
        $pluginBootstrap = $this->getContainer()->get('plugins')->Core()->Router();

        $request = new Enlight_Controller_Request_RequestTestCase();
        $request->setRequestUri('shopware.php///www.test.de');
        $response = new Enlight_Controller_Response_ResponseTestCase();
        $args = new Enlight_Controller_EventArgs([
            'request' => $request,
            'response' => $response,
        ]);
        $pluginBootstrap->onRouteShutdown($args);

        static::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode());
        static::assertSame('shopware.php/www.test.de', $response->getHeader('location'));
    }

    /**
     * The host named by a server in front of the shop counts only if the settings know this server.
     */
    public function testForwardedHostOfKnownServers(): void
    {
        $forwarded = SymfonyRequest::HEADER_X_FORWARDED_FOR | SymfonyRequest::HEADER_X_FORWARDED_HOST;
        $proxies = SymfonyRequest::getTrustedProxies();
        $headers = SymfonyRequest::getTrustedHeaderSet();
        $shopHost = (string) $this->getContainer()->get('shop')->getHost();
        try {
            foreach ([
                'known server' => [['192.0.2.10'], $forwarded, $shopHost],
                'no server' => [[], $forwarded, 'intern.example'],
                'other server' => [['192.0.2.11'], $forwarded, 'intern.example'],
                'header not named' => [['192.0.2.10'], SymfonyRequest::HEADER_X_FORWARDED_FOR, 'intern.example'],
            ] as $case => [$trusted, $set, $expected]) {
                SymfonyRequest::setTrustedProxies($trusted, $set);
                $request = new Enlight_Controller_Request_RequestTestCase();
                $request->server->set('REMOTE_ADDR', '192.0.2.10');
                $request->setHttpHost('intern.example');
                $request->headers->set('X-Forwarded-Host', $shopHost);
                $request->server->set('HTTP_X_FORWARDED_HOST', $shopHost);
                $request->setRequestUri('/');
                $this->getContainer()->get('plugins')->Core()->Router()->onRouteStartup(new Enlight_Controller_EventArgs([
                    'request' => $request,
                    'response' => new Enlight_Controller_Response_ResponseTestCase(),
                ]));

                static::assertSame($expected, $request->getHttpHost(), $case);
            }
        } finally {
            // @phpstan-ignore argument.type (the value Symfony itself has returned)
            SymfonyRequest::setTrustedProxies($proxies, $headers);
        }
    }

    /**
     * A redirect to the address the browser already uses would never end.
     */
    public function testNoRedirectToTheAddressOfTheBrowser(): void
    {
        $shopHost = (string) $this->getContainer()->get('shop')->getHost();
        foreach ([
            'browser uses the address of the shop' => [$shopHost, false],
            'the same in capital letters' => [strtoupper($shopHost), false],
            'browser uses another address' => ['www.other.example', true],
            'no server in front' => [null, true],
        ] as $case => [$forwardedHost, $isRedirect]) {
            $browser = SymfonyRequest::create('http://intern.example/', server: $forwardedHost !== null ? ['HTTP_X_FORWARDED_HOST' => $forwardedHost] : []);
            // The HTTP cache remembers the header and removes it
            ProxyHeaders::remember($browser);
            $request = new Enlight_Controller_Request_RequestTestCase();
            ProxyHeaders::copy($browser, $request);
            $request->setHttpHost('intern.example');
            $request->setRequestUri('/');
            $response = new Enlight_Controller_Response_ResponseTestCase();
            $this->getContainer()->get('plugins')->Core()->Router()->onRouteShutdown(new Enlight_Controller_EventArgs(['request' => $request, 'response' => $response]));

            static::assertSame($isRedirect, $response->isRedirection(), $case);
            static::assertSame('intern.example', $request->getHttpHost(), $case);
        }
    }

    /**
     * An old address behind "/shopware.php/" leads to the current one with a single redirect.
     */
    public function testOldAddressIsRedirectedOnce(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $current = (string) $connection->fetchOne("SELECT path FROM s_core_rewrite_urls WHERE org_path = 'sViewport=detail&sArticle=6' AND subshopID = 1 AND main = 1");
        static::assertNotSame('', $current);
        $connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=detail&sArticle=6', 'path' => 'alte-adresse-test/', 'main' => 0, 'subshopID' => 1]);

        $addresses = [
            '/shopware.php/alte-adresse-test/?x=1' => '/' . $current . '?x=1',
            '/shopware.php/' . $current => '/' . $current,
            '/shopware.php/gibt-es-nicht' => '/gibt-es-nicht',
        ];
        try {
            foreach ($addresses as $address => $target) {
                $request = new Enlight_Controller_Request_RequestTestCase();
                $request->setHttpHost((string) $this->getContainer()->get('shop')->getHost());
                $request->setRequestUri($address);
                $request->setPathInfo((string) parse_url($address, PHP_URL_PATH));
                $response = new Enlight_Controller_Response_ResponseTestCase();
                $this->getContainer()->get('plugins')->Core()->Router()->onRouteShutdown(new Enlight_Controller_EventArgs(['request' => $request, 'response' => $response]));

                static::assertSame(Response::HTTP_MOVED_PERMANENTLY, $response->getStatusCode(), $address);
                static::assertStringEndsWith(strtolower($target), strtolower((string) $response->getHeader('location')), $address);
            }
        } finally {
            $connection->delete('s_core_rewrite_urls', ['path' => 'alte-adresse-test/']);
        }
    }
}
