<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Functional\AdminApi;

use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Routing\RouteLoader;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Symfony\Component\HttpFoundation\Response;

/**
 * A list instead of a text in the address ("limit[]=5") or a value that is not valid UTF-8 is a mistake of the client,
 * whatever the endpoint. Control characters are values like others.
 */
class QueryListsTest extends TestCase
{
    use AdminApiBehaviour;

    public function testListInsteadOfTextNamesTheParameter(): void
    {
        $this->signIn();
        foreach (['/v1/datev/exports/1/protocol' => 'format', '/v1/customers' => 'sort'] as $path => $name) {
            foreach ([$name . '[]=x', $name . '[a][b]=x'] as $query) {
                $response = $this->answer($path . '?' . $query);
                static::assertSame(422, $response->getStatusCode(), $path . '?' . $query . ': ' . $response->getContent());
                $problem = json_decode((string) $response->getContent(), true);
                static::assertSame([['field' => $name, 'code' => 'type']], $problem['errors']);
            }
        }
        // Filters are lists
        static::assertSame(200, $this->answer('/v1/customers?filter[id][gte]=1')->getStatusCode());
    }

    public function testInvalidEncodingNamesTheParameter(): void
    {
        $this->signIn();
        foreach (['q=%ff' => 'q', 'sort=%ff' => 'sort', 'filter[lastname]=a%c3' => 'filter', 'filter[%ff]=a' => 'filter', 'limit=%ed%a0%80' => 'limit'] as $query => $name) {
            $response = $this->answer('/v1/customers?' . $query);
            static::assertSame(422, $response->getStatusCode(), $query . ': ' . $response->getContent());
            static::assertSame([['field' => $name, 'code' => 'invalid']], json_decode((string) $response->getContent(), true)['errors']);
        }
        static::assertSame(200, $this->answer('/v1/customers?q=%c3%bc')->getStatusCode());
    }

    public function testNoEndpointFails(): void
    {
        $this->signIn();
        $failed = [];
        $requests = 0;
        foreach ($this->getContainer()->get(AdminApiHandler::class)->getRoutes()->all() as $name => $route) {
            if (!\in_array('GET', $route->getMethods(), true)) {
                continue;
            }
            $path = $this->fillPlaceholders($name, $route->getPath(), ['id' => '20270101-000000-0000000000000000']);
            foreach (RouteLoader::query($route) as $parameter) {
                foreach (['[]=x', '[a][b]=x', '=%ff', '=%00', '=a%01%0d%0a%1b%7f', '=%f0%9f%98%80', '=a%c2%85%e2%80%aeb.zip'] as $value) {
                    ++$requests;
                    $response = $this->answer($path . '?' . $parameter . $value);
                    if ($response->getStatusCode() >= 500) {
                        $failed[] = $path . '?' . $parameter . $value;
                    }
                }
            }
        }

        static::assertGreaterThan(200, $requests);
        static::assertSame([], $failed);
    }

    /**
     * The general rules of docs/admin-api/README.md describe these answers, not every endpoint.
     */
    private function answer(string $path): Response
    {
        return $this->getContainer()->get(AdminApiHandler::class)->handle($this->createRequest('GET', $path));
    }
}
