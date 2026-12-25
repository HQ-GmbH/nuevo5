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
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace ShopwarePlugins\HttpCache;

use Enlight_Components_Session_Namespace as Session;
use Enlight_Controller_Request_Request as Request;
use Enlight_Controller_Response_Response as Response;
use Enlight_Event_EventManager;
use Nuevo5\Components\HttpCache\PersonalAnswer;
use Nuevo5\Components\Security\InstallationSecret;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Components\HttpCache\CacheRouteGenerationService;
use Shopware\Components\HttpCache\CacheTimeServiceInterface;
use Shopware\Components\HttpCache\DefaultRouteService;

class CacheControl
{
    public const AUTO_NO_CACHE_CONTROLLERS = [
        'frontend/checkout' => ['checkout'],
        'frontend/note' => ['checkout'],
        'frontend/detail' => ['detail'],
        'frontend/compare' => ['compare'],
    ];

    private const CONTEXT_COOKIE = 'x-cache-context-hash';

    /**
     * nuevo5: blocks that only differ for customers. For all other visitors they are stored as long as the page they
     * belong to; the value is the route whose cache time applies.
     */
    private const GUEST_BLOCKS = [
        // Shopping worlds of a category with worlds for certain customer streams
        'frontend/listing/layout' => ['frontend', 'listing', 'index'],
        // Comment form of a blog article
        'widgets/blog/form' => ['frontend', 'blog', 'index'],
    ];

    /**
     * @var Session
     */
    private $session;

    /**
     * @var array<string, mixed>
     */
    private $config;

    /**
     * @var Enlight_Event_EventManager
     */
    private $eventManager;

    /**
     * @var CacheTimeServiceInterface
     */
    private $cacheTimeService;

    /**
     * @var DefaultRouteService
     */
    private $defaultRouteService;

    /**
     * @var CacheRouteGenerationService
     */
    private $cacheRouteGeneration;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        Session $session,
        array $config,
        Enlight_Event_EventManager $eventManager,
        DefaultRouteService $defaultRouteService,
        CacheTimeServiceInterface $cacheTimeService,
        CacheRouteGenerationService $cacheRouteGeneration,
        private readonly ?ContextServiceInterface $contextService = null,
        private readonly ?InstallationSecret $secret = null
    ) {
        $this->session = $session;
        $this->config = $config;
        $this->eventManager = $eventManager;
        $this->cacheTimeService = $cacheTimeService;
        $this->defaultRouteService = $defaultRouteService;
        $this->cacheRouteGeneration = $cacheRouteGeneration;
    }

    /**
     * Validates if the provided route should be cached
     *
     * @return bool
     */
    public function isCacheableRoute(Request $request)
    {
        $cacheTime = $this->getCacheTime($request);

        if ($cacheTime === null) {
            return false;
        }

        if (stripos($request->getPathInfo(), '/widgets/index/refreshStatistic') !== false) {
            return false;
        }

        if (strpos($request->getPathInfo(), '/captcha/index/rand/') !== false) {
            return false;
        }

        if ($this->session->get('Admin')) {
            return false;
        }

        return true;
    }

    /**
     * Returns the cache time for the provided request route
     *
     * @return int|null
     */
    public function getCacheTime(Request $request)
    {
        if ($this->isGuestBlock($request)) {
            [$module, $controller, $action] = self::GUEST_BLOCKS[$this->cacheRouteGeneration->getActionRoute($request)];
            $page = clone $request;
            $page->setModuleName($module);
            $page->setControllerName($controller);
            $page->setActionName($action);

            return $this->cacheTimeService->getCacheTime($page);
        }

        return $this->cacheTimeService->getCacheTime($request);
    }

    /**
     * Validates if the provided route should get the `private, no-cache` header
     *
     * @param int $shopId
     *
     * @return bool
     */
    public function useNoCacheControl(Request $request, Response $response, $shopId)
    {
        $cacheTime = $this->getCacheTime($request);

        if ($cacheTime === null) {
            return true;
        }

        if ($response->isRedirect()) {
            return true;
        }

        if ($this->hasMatchingNoCacheCookie($request, $shopId)) {
            return true;
        }

        if ($this->hasAllowedNoCacheParameter($request)) {
            return true;
        }

        if ($this->isForThisVisitorOnly($request, $response)) {
            return true;
        }

        $controller = $this->cacheRouteGeneration->getControllerRoute($request);

        return $controller === 'widgets/checkout' && (!empty($this->session->offsetGet('sBasketQuantity')) || !empty($this->session->offsetGet('sNotesQuantity')));
    }

    /**
     * nuevo5: whether a page or block must not be stored for others: a controller or plugin marked it
     * ({@see PersonalAnswer}), or its context (customer group, tax rules) belongs to another version of the page.
     */
    public function isForThisVisitorOnly(Request $request, Response $response): bool
    {
        if (PersonalAnswer::isMarked($request)) {
            return true;
        }

        foreach ($response->getCookies() as $cookie) {
            if ($cookie['name'] === self::CONTEXT_COOKIE) {
                return (string) $cookie['value'] !== (string) $request->getCookie(self::CONTEXT_COOKIE, '');
            }
        }

        return false;
    }

    /**
     * Returns array of nocache-tags for given $controllerName
     *
     * <code>
     * array (
     *     0 => 'detail-1',
     *     1 => 'checkout-1',
     * )
     * </code>
     *
     * @param int $shopId
     *
     * @return array<string>
     */
    public function getNoCacheTagsForRequest(Request $request, $shopId)
    {
        $tags = [];
        $autoAdmin = $this->config['admin'];

        if (!empty($autoAdmin)) {
            $tags[] = 'admin-' . $shopId;
        }

        // A returning customer is recognised by the cookie "slt" and gets the own version
        if ($this->isGuestBlock($request)) {
            $tags[] = 'slt';
        }

        $configuredNoCacheTags = $this->defaultRouteService->getDefaultNoCacheTags();
        $routeTags = $this->defaultRouteService->findRouteValue($request, $configuredNoCacheTags);

        if (!\is_array($routeTags)) {
            return $tags;
        }

        foreach ($routeTags as $tag) {
            if ($tag === 'slt') {
                $tags[] = 'slt';
            } else {
                $tags[] = $tag . '-' . $shopId;
            }
        }

        return $tags;
    }

    /**
     * Returns a list of tags which has to be added to the no cache cookie
     *
     * @return string[]
     */
    public function getTagsForNoCacheCookie(Request $request, ShopContextInterface $context)
    {
        $auto = $this->defaultRouteService->findRouteValue($request, self::AUTO_NO_CACHE_CONTROLLERS);

        $tags = [];
        if (\is_array($auto)) {
            $tags = $auto;
        }

        if (!empty($this->session->offsetGet('sBasketQuantity')) || !empty($this->session->offsetGet('sNotesQuantity'))) {
            $tags[] = 'checkout';
        }

        if ($request->getCookie('slt')) {
            $tags[] = 'slt';
        }

        if (strtolower($request->getModuleName()) === 'frontend' && !empty($this->session->Admin)) {
            // Set admin-cookie if admin session is present
            $tags[] = 'admin';
        }

        $action = $this->cacheRouteGeneration->getActionRoute($request);
        if ($action === 'frontend/account/logout') {
            $tags[] = '';
        }

        return $tags;
    }

    /**
     * Returns a list of tags which has to be deleted from the no cache cookie
     *
     * @return string[]
     */
    public function getRemovableCacheTags(Request $request, ShopContextInterface $context)
    {
        $action = $this->cacheRouteGeneration->getActionRoute($request);

        $tags = [];
        if (empty($this->session->offsetGet('sBasketQuantity')) && empty($this->session->offsetGet('sNotesQuantity'))) {
            $tags[] = 'checkout';
        }

        if ($action === 'frontend/compare/delete_all') {
            $tags[] = 'compare';
        }

        if (!$request->getCookie('slt')) {
            $tags[] = 'slt';
        }

        return $tags;
    }

    /**
     * Defines if the provided route should add the nocache parameter for the generated esi url
     *
     * @param string $targetName
     *
     * @return bool
     */
    public function useNoCacheParameterForEsi(Request $request, $targetName)
    {
        $tags = $this->defaultRouteService->getDefaultNoCacheTags();

        $autoNoCacheControls = $this->defaultRouteService->findRouteValue($request, self::AUTO_NO_CACHE_CONTROLLERS);

        return isset($autoNoCacheControls, $tags[$targetName])
            && \is_array($autoNoCacheControls) && !empty(array_intersect($autoNoCacheControls, $tags[$targetName]));
    }

    /**
     * @return void
     */
    public function setContextCacheKey(Request $request, ShopContextInterface $context, Response $response)
    {
        // not logged in => reset global context cookie
        if (!$this->session->offsetGet('sUserGroup') && !$this->hasOwnTaxRules($context)) {
            $this->resetCookies($request, $response);

            return;
        }

        $this->setContextCookie($request, $context, $response);
    }

    /**
     * @param int $shopId
     *
     * @return bool
     */
    private function hasMatchingNoCacheCookie(Request $request, $shopId)
    {
        $routeTags = $this->getNoCacheTagsForRequest($request, $shopId);

        $cookieTags = $this->getNoCacheTagsFromCookie($request);

        // Has cookie tag?
        return !empty(array_intersect($routeTags, $cookieTags));
    }

    /**
     * Returns array of nocache-tags in the request cookie
     *
     * <code>
     * array (
     *     0 => 'detail-1',
     *     1 => 'checkout-1',
     * )
     * </code>
     *
     * @return array<string>
     */
    private function getNoCacheTagsFromCookie(Request $request)
    {
        $noCacheCookie = $request->getCookie('nocache', false);

        if ($noCacheCookie === false) {
            return [];
        }

        $noCacheTags = explode(',', $noCacheCookie);

        return array_map('trim', $noCacheTags);
    }

    /**
     * Validates if the provided request is a cacheable route which should not be cached if a specify tag is set
     * and the request contains the nocache parameter as get parameter
     */
    private function hasAllowedNoCacheParameter(Request $request): bool
    {
        $configuredRoutes = $this->defaultRouteService->getDefaultNoCacheTags();
        $tag = $this->defaultRouteService->findRouteValue($request, $configuredRoutes);

        return isset($tag) && $request->getQuery('nocache') !== null;
    }

    private function isGuestBlock(Request $request): bool
    {
        return isset(self::GUEST_BLOCKS[$this->cacheRouteGeneration->getActionRoute($request)])
            && !$request->getCookie('slt')
            && !$this->session->offsetGet('sUserGroup')
            && !$this->session->offsetGet('sUserId')
            && !$this->session->offsetGet('auto-user')
            // Entries of a form that was sent
            && !$request->getParam('formData')
            && !$request->getParam('errorFlags');
    }

    /**
     * Visitors without login whose tax rules are not the default ones of the shop have their own version of the pages.
     */
    private function hasOwnTaxRules(ShopContextInterface $context): bool
    {
        if ($this->contextService === null
            || (!$this->session->offsetGet('sCountry') && !$this->session->offsetGet('sArea') && !$this->session->offsetGet('sState'))
        ) {
            return false;
        }

        $default = $this->contextService->createShopContext(
            $context->getShop()->getId(),
            $context->getCurrency()->getId(),
            $context->getCurrentCustomerGroup()->getKey()
        );

        return json_encode($default->getTaxRules()) !== json_encode($context->getTaxRules());
    }

    private function resetCookies(Request $request, Response $response): void
    {
        $response->setCookie(self::CONTEXT_COOKIE, null, strtotime('-1 Year'), $request->getBasePath() . '/');
    }

    private function setContextCookie(Request $request, ShopContextInterface $context, Response $response): void
    {
        $hash = json_encode($context->getTaxRules()) . json_encode($context->getCurrentCustomerGroup());
        if (!$this->session->offsetGet('sUserGroup')) {
            $hash .= 'guest';
        }

        $hash = $this->eventManager->filter('Shopware_Plugins_HttpCache_ContextCookieValue', $hash, [
            'shopContext' => $context,
            'session' => $this->session,
            'request' => $request,
            'response' => $response,
        ]);

        $response->setCookie(self::CONTEXT_COOKIE, $this->secret === null ? sha1($hash) : hash_hmac('sha1', $hash, $this->secret->get('http_cache_context')), 0, $request->getBasePath() . '/', null, $request->isSecure());
    }
}
