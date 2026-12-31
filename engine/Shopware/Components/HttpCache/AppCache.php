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

use Error;
use Exception;
use Nuevo5\Components\Http\ProxyHeaders;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Bundle\CookieBundle\CookieCollection;
use Shopware\Bundle\CookieBundle\CookieGroupCollection;
use Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler;
use Shopware\Bundle\CookieBundle\Structs\CookieGroupStruct;
use Shopware\Bundle\CookieBundle\Structs\CookieStruct;
use Shopware\Components\Privacy\CookieRemoveSubscriber;
use Shopware\Kernel;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpCache\Esi;
use Symfony\Component\HttpKernel\HttpCache\HttpCache;
use Symfony\Component\HttpKernel\HttpCache\StoreInterface;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Shopware Application
 *
 * <code>
 * $httpCacheApp = new Shopware\Components\HttpCache\AppCache($kernel);
 * $httpCacheApp->invalidate($request);
 * </code>
 */
class AppCache extends HttpCache
{
    /**
     * nuevo5: tells whether the page came from the store ("hit"), was stored now ("miss") or is not stored ("pass")
     */
    public const STATE_HEADER = 'X-Nuevo5-Cache';

    /**
     * Suffixes that web servers append to the entity tag when they compress the answer
     */
    private const COMPRESSION_SUFFIXES = '/-(?:gzip|br|zstd|deflate)(?="$|"\s*,)/';

    /**
     * @var HttpKernelInterface
     */
    protected $kernel;

    /**
     * @var string
     */
    protected $cacheDir;

    /**
     * @var array<string, mixed>
     */
    protected $options = [
        'purge_allowed_ips' => ['127.0.0.1', '::1'],
        'debug' => false,
        'cache_cookies' => ['shop', 'currency', 'x-cache-context-hash'],
    ];

    private bool $bypassed = false;

    private bool $forwarded = false;

    private bool $isBlock = false;

    private float $forwardedAt = 0.0;

    private ?Request $mainRequest = null;

    /**
     * @param HttpKernelInterface  $kernel  An HttpKernelInterface instance
     * @param array<string, mixed> $options
     */
    public function __construct(HttpKernelInterface $kernel, $options)
    {
        $this->kernel = $kernel;

        if (isset($options['cache_dir'])) {
            $this->cacheDir = $options['cache_dir'];
        }

        $this->options = array_merge($this->options, $options);

        parent::__construct(
            $kernel,
            $this->createStore(),
            $this->createEsi(),
            $this->options
        );
    }

    /**
     * Short circuit some URLs to early pass
     *
     * {@inheritdoc}
     *
     * @api
     */
    public function handle(Request $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $catch = true): Response
    {
        $this->checkSltCookie($request);
        ProxyHeaders::remember($request);

        $request->headers->set('Surrogate-Capability', 'shopware="ESI/1.0"');

        if (str_starts_with($request->getPathInfo(), '/backend/')) {
            return $this->pass($request, $catch);
        }

        if (stripos($request->getPathInfo(), '/widgets/index/refreshStatistic') === 0) {
            return $this->handleCookies($request, $this->pass($request, $catch));
        }

        if (str_starts_with($request->getPathInfo(), '/captcha/index/rand/')) {
            return $this->pass($request, $catch);
        }

        // nuevo5: the blocks of a page (ESI) come here as well while the page is being finished
        $isPage = $type === HttpKernelInterface::MAIN_REQUEST;
        if ($isPage) {
            $this->bypassed = false;
            $this->mainRequest = $request;
        }
        $this->isBlock = !$isPage;
        $response = parent::handle($request, $type, $catch);
        if ($isPage && $request->isMethodCacheable()) {
            $response->headers->set(self::STATE_HEADER, $this->getCacheState());
        }

        // nuevo5: a response the shop marked as not to be stored (e.g. the article preview of the backend) keeps no-store
        $noStore = $response->headers->hasCacheControlDirective('no-store');
        $response->headers->remove('cache-control');
        $response->headers->addCacheControlDirective('no-cache');

        if ($noStore || str_starts_with($request->getPathInfo(), '/account')) {
            $response->headers->addCacheControlDirective('no-store');
        }

        if (!$isPage) {
            // nuevo5: only the content of a block gets into the page, its headers and cookies are dropped
            return $response;
        }

        $response = $this->handleCookies($request, $response);

        $this->filterHttp2ServerPushHeader($request, $response);

        if (!$response->headers->hasCacheControlDirective('no-store')) {
            $this->answerRepeatedVisit($request, $response);
        }

        return $response;
    }

    /**
     * @return string
     */
    public function getCacheDir()
    {
        return $this->cacheDir;
    }

    /**
     * Invalidates non-safe methods (like POST, PUT, and DELETE).
     *
     * @param bool $catch Whether to process exceptions
     *
     * @return Response A Response instance
     */
    protected function invalidate(Request $request, bool $catch = false): Response
    {
        if ($request->getMethod() !== 'BAN' && $request->getMethod() !== 'PURGE') {
            return parent::invalidate($request, $catch);
        }

        // Reject all non-authorized clients
        if (!$this->isPurgeRequestAllowed($request)) {
            return new Response('', 405);
        }

        $response = new Response();

        if ($request->getMethod() === 'BAN') {
            if ($request->headers->has('x-shopware-invalidates')) {
                $cacheId = $request->headers->get('x-shopware-invalidates');
                $result = $this->getStore()->purgeByHeader('x-shopware-cache-id', $cacheId);
            } else {
                $result = $this->getStore()->purgeAll();
            }

            if ($result) {
                $response->setStatusCode(Response::HTTP_OK, 'Banned');
            } else {
                $response->setStatusCode(Response::HTTP_OK, 'Not Banned');
            }
        } elseif ($request->getMethod() === 'PURGE') {
            if ($this->getStore()->purge($request->getUri())) {
                $response->setStatusCode(Response::HTTP_OK, 'Purged');
            } else {
                $response->setStatusCode(Response::HTTP_OK, 'Not purged');
            }
        }

        return $response;
    }

    /**
     * Lookups a Response from the cache for the given Request.
     *
     * {@inheritdoc}
     */
    protected function lookup(Request $request, bool $catch = false): Response
    {
        $this->forwarded = false;
        $response = parent::lookup($request, $catch);

        // nuevo5: if the response came from the store AND contains a matching no cache tag
        if (!$this->wasForwarded() && $this->containsNoCacheTag($request, $response)) {
            $response = $this->fetch($request);
            $this->bypassed = $this->bypassed || $request === $this->mainRequest;
        }

        if (!$this->options['debug']) {
            // Hide headers from client
            $response->headers->remove('x-shopware-allow-nocache');
            $response->headers->remove('x-shopware-cache-id');
        }

        return $response;
    }

    /**
     * @throws Exception
     */
    protected function store(Request $request, Response $response): void
    {
        // Not cache sites with nocache header
        if ($this->containsNoCacheTag($request, $response)) {
            return;
        }

        // nuevo5: something on the page changed while it was being created, it can still contain the former value. For a
        // cache server in front of the shop the plugin "HttpCache" decides this.
        $store = $this->getStore();
        if ($store instanceof Store && $store->wasPurgedSince($response, $this->forwardedAt)) {
            return;
        }

        parent::store($request, $response);

        // The same while it was being stored
        if ($store instanceof Store && $store->wasPurgedSince($response, $this->forwardedAt)) {
            $store->invalidate($request);
        }
    }

    /**
     * Checks whether or not the response header contains
     * a no-cache header that matches one in the request cookie
     *
     * @return bool
     */
    protected function containsNoCacheTag(Request $request, Response $response)
    {
        // Not cache sites with nocache header
        if (!$response->headers->has('x-shopware-allow-nocache')
            || !$request->cookies->has('nocache')) {
            return false;
        }

        $cacheTag = $response->headers->get('x-shopware-allow-nocache') ?? '';
        $cacheTag = explode(', ', $cacheTag);
        // nuevo5: compares whole tags, "checkout-1" is not "checkout-10"
        $noCacheCookie = array_map('trim', explode(',', (string) $request->cookies->get('nocache')));

        return array_intersect($cacheTag, $noCacheCookie) !== [];
    }

    /**
     * Forwards the Request to the backend and returns the Response.
     *
     * @param Request  $request A Request instance
     * @param bool     $raw     Whether to catch exceptions or not
     * @param Response $entry   A Response instance (the stale entry if present, null otherwise)
     *
     * @return Response A Response instance
     */
    protected function forward(Request $request, bool $raw = false, ?Response $entry = null): Response
    {
        $this->forwarded = true;
        $this->forwardedAt = microtime(true);
        /** @var Kernel $kernel */
        $kernel = $this->getKernel();
        // nuevo5: the page of the new backend needs no container (Kernel::handle)
        if ($kernel->isAdminPageRequest($request)) {
            return parent::forward($request, $raw, $entry);
        }
        $kernel->bootFor($request);

        $container = $kernel->getContainer();
        $container->set('httpcache', $this);

        $outputLevel = ob_get_level();
        try {
            return parent::forward($request, $raw, $entry);
        } catch (Error $error) {
            if (!$this->isBlock) {
                throw $error;
            }
            // nuevo5: a block is only left out of its page for an exception, not for an error of PHP such as a TypeError
            while (ob_get_level() > $outputLevel) {
                ob_end_clean();
            }
            $logger = $container->get('corelogger');
            if ($logger instanceof LoggerInterface) {
                $logger->error((string) $error);
            }

            throw new RuntimeException($error->getMessage(), 0, $error);
        }
    }

    /**
     * @return Esi
     */
    protected function createEsi()
    {
        return new Esi();
    }

    /**
     * @return StoreInterface
     */
    protected function createStore()
    {
        if (isset($this->options['storeClass'])) {
            /** @var class-string<StoreInterface> $class */
            $class = $this->options['storeClass'];

            return new $class($this->options, $this->kernel);
        }

        return new Store(
            $this->cacheDir ?: ($this->kernel->getCacheDir() . '/http_cache'),
            $this->options['cache_cookies'],
            $this->options['lookup_optimization'],
            $this->options['ignored_url_parameters']
        );
    }

    /**
     * Checks if current purge request is allowed.
     *
     * @return bool
     */
    protected function isPurgeRequestAllowed(Request $request)
    {
        if ($request->server->has('SERVER_ADDR') && $request->server->get('SERVER_ADDR') === $request->getClientIp()) {
            return true;
        }

        $clientIp = $request->getClientIp();
        if (!\is_string($clientIp)) {
            return true;
        }

        return $this->isPurgeIPAllowed($clientIp);
    }

    /**
     * Checks if $ip is allowed for Http PURGE requests
     *
     * @param string $ip
     *
     * @return bool
     */
    protected function isPurgeIPAllowed($ip)
    {
        $allowedIps = array_fill_keys($this->getPurgeAllowedIPs(), true);

        return isset($allowedIps[$ip]);
    }

    /**
     * Returns an array of allowed IPs for Http PURGE requests.
     *
     * @return array<string>
     */
    protected function getPurgeAllowedIPs()
    {
        return $this->options['purge_allowed_ips'];
    }

    /**
     * Whether the main page came from the store, without its blocks (ESI)
     */
    private function getCacheState(): string
    {
        $traces = $this->getTraces();
        $traces = $traces === [] ? [] : reset($traces);

        if (!$this->bypassed && array_intersect($traces, ['fresh', 'valid', 'stale-while-revalidate', 'stale-if-error']) !== []) {
            return 'hit';
        }

        return !$this->bypassed && \in_array('store', $traces, true) ? 'miss' : 'pass';
    }

    /**
     * The browser asks again for every visit ("no-cache"), but gets the page only if it changed. The entity tag is made
     * of the finished page including its blocks, so another basket, login, price or currency leads to another tag.
     */
    private function answerRepeatedVisit(Request $request, Response $response): void
    {
        $content = $response->getContent();
        if ($response->getStatusCode() !== Response::HTTP_OK || !$request->isMethod('GET') || !\is_string($content) || $content === '') {
            return;
        }

        if ($response->getEtag() === null) {
            // Weak: the web server may compress the page. The tag only tells versions of a page apart, a cryptographic hash
            // took up to 30 % of the time of a page from the cache.
            $response->setEtag(hash('xxh128', $content), true);
        }

        $validators = new Request();
        $validators->headers->set('If-None-Match', preg_replace(self::COMPRESSION_SUFFIXES, '', (string) $request->headers->get('If-None-Match')));
        $response->isNotModified($validators);
    }

    /**
     * Whether the shop itself answered since the start of lookup()
     *
     * @phpstan-impure
     */
    private function wasForwarded(): bool
    {
        return $this->forwarded;
    }

    private function checkSltCookie(Request $request): void
    {
        if (!$request->cookies->has('slt')) {
            return;
        }

        $noCache = $request->cookies->get('nocache', '');

        $noCache = array_filter(explode(', ', $noCache));
        if (\in_array('slt', $noCache, true)) {
            return;
        }

        $noCache[] = 'slt';
        $request->cookies->set('nocache', implode(', ', $noCache));
    }

    private function filterHttp2ServerPushHeader(Request $request, Response $response): void
    {
        /* We do not want to push the assets with every request, only for new visitors. We therefore check
           for an existing session-cookie, which would indicate that this isn't the first client request. */
        foreach ($request->cookies->keys() as $cookieName) {
            if (str_starts_with($cookieName, 'session-')) {
                $response->headers->remove('link');

                return;
            }
        }
    }

    private function handleCookies(Request $request, Response $response): Response
    {
        $response = $this->removeCookies($request, $response);

        $response->headers->remove(CookieRemoveHandler::COOKIE_CONFIG_KEY);
        $response->headers->remove(CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY);

        return $response;
    }

    private function removeCookies(Request $request, Response $response): Response
    {
        $allowCookie = (int) $request->cookies->get('allowCookie');

        if ($allowCookie === 1) {
            return $response;
        }

        // nuevo5: without cookies there is nothing to remove, the list of allowed ones is not needed
        if ($request->cookies->count() === 0 && $response->headers->getCookies() === []) {
            return $response;
        }

        $responseHeaders = $response->headers;
        $cookieResponseHeader = $responseHeaders->get(CookieRemoveHandler::COOKIE_CONFIG_KEY);
        if (!\is_string($cookieResponseHeader)) {
            return $response;
        }

        $cookieConfig = json_decode($cookieResponseHeader, true);

        if ($cookieConfig['cookieNoteMode'] === CookieRemoveSubscriber::COOKIE_MODE_ALL) {
            return $response;
        }

        $cookieGroupResponseHeader = $responseHeaders->get(CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY);
        if (!\is_string($cookieGroupResponseHeader)) {
            return $response;
        }

        $cookieGroupCollection = unserialize(base64_decode($cookieGroupResponseHeader),
            [
                'allowed_classes' => [
                    CookieGroupCollection::class,
                    CookieCollection::class,
                    CookieGroupStruct::class,
                    CookieStruct::class,
                ],
            ]
        );

        $cookieRemoveHandler = new CookieRemoveHandler($cookieGroupCollection);
        $cookieRemoveHandler->removeCookiesFromPreferences($request, $response);

        return $response;
    }
}
