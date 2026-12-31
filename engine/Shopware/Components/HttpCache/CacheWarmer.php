<?php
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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\HttpCache;

use Doctrine\DBAL\Connection;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use Nuevo5\AdminApi\Maintenance\ForeignRedirectException;
use Nuevo5\AdminApi\Maintenance\PageRequests;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use Shopware\Components\ContainerAwareEventManager;
use Shopware\Components\HttpClient\GuzzleFactory;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Routing\Context;

/**
 * Shopware Application
 *
 * Warm up the cache with direct http calls using the SEO URLs
 */
class CacheWarmer
{
    public const ARTICLE_PATH = 'sViewport=detail&sArticle';
    public const CATEGORY_PATH = 'sViewport=cat&sCategory';
    public const BlOG_PATH = 'sViewport=blog';
    public const SUPPLIER_PATH = 'sViewport=listing&sAction=manufacturer&sSupplier=';
    public const CUSTOM_PATH = 'sViewport=custom&sCustom';
    public const EMOTION_LANDING_PAGE_PATH = 'sViewport=campaign';

    private const CONNECT_SECONDS = 5;
    private const SECONDS = 60;

    /**
     * @var Connection connection
     */
    protected $connection;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var ClientInterface
     */
    private $guzzleClient;

    /**
     * @var ContainerAwareEventManager
     */
    private $eventManager;

    public function __construct(
        LoggerInterface $logger,
        GuzzleFactory $guzzleFactory,
        ModelManager $modelManager,
        ContainerAwareEventManager $eventManager
    ) {
        $this->connection = $modelManager->getConnection();
        $this->logger = $logger;
        $this->guzzleClient = $guzzleFactory->createClient();
        $this->eventManager = $eventManager;
    }

    /**
     * Calls every URL given with the specific context
     *
     * @param string[] $urls
     * @param int      $concurrentRequests
     */
    public function warmUpUrls($urls, Context $context, $concurrentRequests = 1)
    {
        $shopId = $context->getShopId();

        $guzzleConfig = [];
        if (!empty($this->getMainShopId($shopId))) {
            $guzzleConfig['Cookie'] = 'shop=' . $shopId;
        }

        $requests = [];
        foreach ($urls as $url) {
            $requests[] = new Request('GET', $url, $guzzleConfig);
        }

        $events = $this->eventManager;
        $hosts = $this->getOwnHosts($urls);

        $pool = new Pool(
            $this->guzzleClient,
            $requests,
            [
                'concurrency' => $concurrentRequests,
                'options' => [
                    RequestOptions::CONNECT_TIMEOUT => self::CONNECT_SECONDS,
                    RequestOptions::TIMEOUT => self::SECONDS,
                    RequestOptions::ALLOW_REDIRECTS => [
                        'max' => 5,
                        'protocols' => ['http', 'https'],
                        'on_redirect' => static function (RequestInterface $request, ResponseInterface $response, UriInterface $uri) use ($hosts): void {
                            if (!PageRequests::isOwn($uri, $hosts)) {
                                throw new ForeignRedirectException('The page redirects to another host.');
                            }
                        },
                    ],
                ],
                'rejected' => function ($reason) use ($shopId, $events) {
                    if ($reason instanceof ForeignRedirectException) {
                        // e.g. a category with an external link: the shop has answered, there is nothing else to warm up
                        return;
                    }
                    $events->notify('Shopware_Components_CacheWarmer_ErrorOccured');
                    $this->logger->warning(
                        'Warm up http-cache error with shopId ' . $shopId . ' ' . $reason
                    );
                },
            ]
        );

        $pool->promise()->wait();
    }

    /**
     * Hosts of the given pages and of all shops, lower case and without port.
     *
     * @param string[] $urls
     *
     * @return list<string>
     */
    private function getOwnHosts(array $urls): array
    {
        $hosts = array_map(static fn (string $url): string => (string) parse_url($url, PHP_URL_HOST), $urls);
        foreach ($this->connection->fetchAllAssociative('SELECT host, hosts FROM s_core_shops') as $row) {
            array_push($hosts, (string) $row['host'], ...explode("\n", (string) $row['hosts']));
        }
        $hosts = array_map(static fn (string $host): string => strtolower((string) preg_replace('/:\d+$/', '', trim($host))), $hosts);

        return array_values(array_unique(array_filter($hosts, static fn (string $host): bool => $host !== '')));
    }

    private function getMainShopId($shopId)
    {
        return $this->connection->fetchOne(
            'SELECT main_id FROM s_core_shops WHERE active = 1 AND id = :id',
            ['id' => (int) $shopId]
        );
    }
}
