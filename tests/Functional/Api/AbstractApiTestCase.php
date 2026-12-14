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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Api;

use Enlight_Components_Test_TestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use Shopware\Kernel;
use Symfony\Component\DomCrawler\Crawler;

abstract class AbstractApiTestCase extends TestCase
{
    /**
     * @var HttpKernelBrowser
     */
    protected $client;

    private int $errorHandlerCount = 0;

    protected function setUp(): void
    {
        /** @var Kernel $kernel */
        $kernel = Shopware()->Container()->get('kernel');
        $this->client = new HttpKernelBrowser($kernel);

        Shopware()->Db()->query('UPDATE s_core_auth SET apiKey = "demo" WHERE username LIKE "demo"');
        Shopware()->Models()->clear();
    }

    /**
     * Requests through the kernel register the error handler of the shop; see Enlight_Components_Test_TestCase.
     */
    #[Before]
    public function countErrorHandlersBeforeTest(): void
    {
        $this->errorHandlerCount = Enlight_Components_Test_TestCase::countErrorHandlers();
    }

    #[After]
    public function removeShopErrorHandlersAfterTest(): void
    {
        Enlight_Components_Test_TestCase::removeShopErrorHandlers($this->errorHandlerCount);
    }

    /**
     * @param array<string, mixed>                   $parameters
     * @param array<array<string, mixed>|mixed>|null $content
     * @param array<string, mixed>                   $files
     */
    public function authenticatedApiRequest(
        string $method,
        string $url,
        array $parameters = [],
        ?array $content = null,
        array $files = []
    ): Crawler {
        $authHeader = 'Basic ' . base64_encode('demo:demo');
        $headers = [
            'HTTP_Authorization' => $authHeader,
            'Content-Type' => 'application/json',
        ];

        return $this->client->request($method, $url, $parameters, $files, $headers, $content ? json_encode($content, JSON_THROW_ON_ERROR) : null);
    }
}
