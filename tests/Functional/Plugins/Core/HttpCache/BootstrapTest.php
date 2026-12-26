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

namespace Shopware\Tests\Functional\Plugins\Core\HttpCache;

use ArrayObject;
use Doctrine\DBAL\Connection;
use Enlight_Components_Session_Namespace;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Request_RequestTestCase;
use Enlight_Controller_Response_Response;
use Enlight_Controller_Response_ResponseTestCase;
use Nuevo5\Components\HttpCache\PersonalAnswer;
use Nuevo5\Components\HttpCache\PurgeTimes;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Bundle\AccountBundle\Service\StoreFrontCustomerGreetingServiceInterface;
use Shopware\Bundle\PluginInstallerBundle\Service\InstallerService;
use Shopware\Bundle\PluginInstallerBundle\Service\LegacyPluginInstaller;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Tax;
use Shopware\Components\CacheManager;
use Shopware\Components\Captcha\CaptchaValidator;
use Shopware\Components\HttpCache\CacheRouteGenerationService;
use Shopware\Components\HttpCache\CacheTimeServiceInterface;
use Shopware\Components\HttpCache\DefaultCacheTimeService;
use Shopware\Components\HttpCache\DefaultRouteService;
use Shopware\Components\HttpCache\DynamicCacheTimeService;
use Shopware\Components\Plugin\CachedConfigReader;
use Shopware\Components\Plugin\Configuration\ReaderInterface as ConfigurationReader;
use Shopware\Tests\Functional\Helper\Utils;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use ShopwarePlugins\HttpCache\CacheControl;
use Symfony\Component\Filesystem\Filesystem;

class BootstrapTest extends Enlight_Components_Test_Controller_TestCase
{
    use DatabaseTransactionBehaviour;

    private const BLOG_COMMENT = ['name' => 'N5 Name', 'eMail' => 'n5@example.org', 'headline' => 'N5 Titel', 'comment' => 'N5 Text', 'points' => '10'];

    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var InstallerService
     */
    private $pluginManager;

    /**
     * @var CacheManager
     */
    private $cacheManager;

    /**
     * Setting of the shop, restored after the test
     */
    private ?bool $optInVote = null;

    public function setUp(): void
    {
        Shopware()->Container()->reset(\Shopware\Bundle\PluginInstallerBundle\Service\InstallerService::class);
        Shopware()->Container()->reset('shopware_plugininstaller.plugin_manager');
        Shopware()->Container()->reset(LegacyPluginInstaller::class);
        Shopware()->Container()->reset('shopware_plugininstaller.legacy_plugin_installer');

        $this->connection = Shopware()->Container()->get(\Doctrine\DBAL\Connection::class);
        $this->pluginManager = Shopware()->Container()->get(\Shopware\Bundle\PluginInstallerBundle\Service\InstallerService::class);
        $this->cacheManager = Shopware()->Container()->get(\Shopware\Components\CacheManager::class);

        $plugin = $this->pluginManager->getPluginByName('HttpCache');

        $this->pluginManager->installPlugin($plugin);
        $this->pluginManager->activatePlugin($plugin);

        Shopware()->Container()->reset('plugins');

        Shopware()->Container()->load('plugins');

        parent::setUp();
    }

    protected function tearDown(): void
    {
        if ($this->optInVote !== null) {
            $this->setConfig('optinvote', $this->optInVote);
            Shopware()->Container()->reset('shopware.captcha.validator');
        }
        parent::tearDown();
    }

    /**
     * A block with the input of a form belongs to this one answer and is rendered with the page.
     */
    public function testInputOfAFormIsNoPartOfABlockAddress(): void
    {
        $page = function (array $post): string {
            $this->reset();
            $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');
            $this->Request()->setMethod('POST');
            $this->Request()->setPost($post);
            $this->dispatch('/blog/rating/?blogArticle=3');

            $body = $this->Response()->getBody();
            static::assertIsString($body);

            return $body;
        };
        $body = $page(['name' => 'N5 Name', 'headline' => 'N5 Titel', 'comment' => '', 'eMail' => 'n5@example.org', 'points' => '10']);
        static::assertStringContainsString('value="N5 Name"', $body);
        static::assertStringContainsString('has--error', $body);
        preg_match_all('/<esi:include src="([^"]*)"/', $body, $blocks);
        static::assertNotSame([], $blocks[1]);
        foreach ($blocks[1] as $address) {
            static::assertDoesNotMatchRegularExpression('/N5|n5(%40|@)example|formData/', $address);
        }
    }

    public function testResultOfABlogCommentIsPartOfThePage(): void
    {
        $this->optInVote = (bool) Shopware()->Config()->get('optinvote');
        $this->setConfig('optinvote', false);
        $captcha = static::createStub(CaptchaValidator::class);
        $captcha->method('validate')->willReturn(true);
        Shopware()->Container()->set('shopware.captcha.validator', $captcha);
        $this->connection->insert('s_core_optin', [
            'type' => 'swComment',
            'datum' => date('Y-m-d H:i:s'),
            'hash' => 'n5-blog-comment',
            'data' => serialize(self::BLOG_COMMENT),
        ]);
        $page = function (string $address, array $post = []): string {
            $this->reset();
            // The blog keeps its values for all templates of a request, here also for the next request
            Shopware()->Template()->clearAllAssign();
            $this->resetHttpCache(['cacheControllers' => "frontend/blog 100\r\n"]);
            $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');
            $this->Request()->setMethod($post === [] ? 'GET' : 'POST');
            $this->Request()->setPost($post);
            $this->dispatch($address);

            $body = $this->Response()->getBody();
            static::assertIsString($body);

            return $body;
        };
        $snippets = Shopware()->Snippets()->getNamespace('frontend/blog/comments');
        $success = (string) $snippets->get('BlogInfoSuccess');
        $failure = (string) $snippets->get('BlogInfoFailureFields');
        static::assertNotSame('', $success);
        static::assertNotSame('', $failure);
        $block = '/<esi:include src="[^"]*controller=blog/';

        $body = $page('/blog/rating/?blogArticle=3', self::BLOG_COMMENT);
        static::assertStringContainsString($success, $body);
        static::assertDoesNotMatchRegularExpression($block, $body);

        // Nothing entered at all
        $body = $page('/blog/rating/?blogArticle=3', ['name' => '', 'headline' => '', 'comment' => '', 'points' => '']);
        static::assertStringContainsString($failure, $body);
        static::assertStringNotContainsString($success, $body);

        // Link in the mail
        $body = $page('/blog/rating/?blogArticle=3&sConfirmation=n5-blog-comment');
        static::assertStringContainsString($success, $body);
        static::assertStringNotContainsString('public', (string) $this->getHeader('Cache-Control', $this->Response()));

        // Pages without a comment are stored as before, with the form as a block of its own
        foreach (['/blog/detail/?blogArticle=3', '/blog/rating/?blogArticle=3'] as $address) {
            $body = $page($address);
            static::assertStringNotContainsString($success, $body);
            static::assertMatchesRegularExpression($block, $body);
            static::assertStringContainsString('public', (string) $this->getHeader('Cache-Control', $this->Response()));
        }
        static::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_blog_comments WHERE headline = ?', [self::BLOG_COMMENT['headline']]));
    }

    /**
     * A block that fails stays empty, as with Varnish; whoever lets the shop throw errors wants to see them.
     */
    public function testAFailingBlockDoesNotStopThePage(): void
    {
        $setting = Shopware()->Front()->throwExceptions();
        foreach (['' => true, ' onerror="continue"' => false] as $attribute => $throwExceptions) {
            $this->reset();
            $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');
            Shopware()->Front()->throwExceptions($throwExceptions);
            try {
                $this->dispatch('/');
            } finally {
                Shopware()->Front()->throwExceptions($setting);
            }
            $body = $this->Response()->getBody();
            static::assertIsString($body);
            preg_match_all('#<esi:include src="[^"]*"([^>]*) />#', $body, $blocks);
            static::assertNotSame([], $blocks[1]);
            static::assertSame([$attribute], array_values(array_unique($blocks[1])));
        }
    }

    public function testCacheableRoute(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/index 100\r\n",
        ]);

        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/');

        static::assertSame(
            'max-age=100, public, s-maxage=100',
            $this->getHeader('Cache-Control', $response)
        );
    }

    public function testNotCacheableRoute(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/sitemap 500\r\n",
        ]);

        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/');

        $headers = array_column($response->getHeaders(), 'name');

        static::assertContains('Cache-Control', $headers);
        static::assertEquals('no-cache, private', $response->getHeader('cache-control'));
        static::assertNotContains('X-Shopware-Cache-Id', $headers);
    }

    public function testAdminSessionShouldNotBeCached(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/index 100\r\n",
        ]);

        Shopware()->Container()->get('session')->Admin = true;
        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/');

        $headers = array_column($response->getHeaders(), 'name');

        static::assertContains('Cache-Control', $headers);
        static::assertEquals('no-cache, private', $response->getHeader('cache-control'));
        static::assertNotContains('X-Shopware-Cache-Id', $headers);
        Shopware()->Container()->get('session')->Admin = false;
    }

    public function testNoCacheCookieForCacheableRoute(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/index 100\r\n",
            'noCacheControllers' => "frontend/index price\n",
        ]);

        $this->Request()->setCookie('nocache', 'price-1');
        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/');

        static::assertSame(
            'no-cache, private',
            $this->getHeader('Cache-Control', $response)
        );
    }

    public function testNoCacheCookieForCacheableRouteButWithOtherShop(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/index 100\r\n",
            'noCacheControllers' => "frontend/index price\n",
        ]);

        $this->Request()->setCookie('nocache', 'price-2');
        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/');

        static::assertSame(
            'max-age=100, public, s-maxage=100',
            $this->getHeader('Cache-Control', $response)
        );
    }

    /**
     * Each context (customer group, tax rules) has its own version of a page.
     */
    public function testPageIsStoredOnlyForItsOwnContext(): void
    {
        $this->resetHttpCache(['cacheControllers' => "frontend/index 100\r\n"]);
        $this->Request()->setCookie('x-cache-context-hash', 'another-context');
        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/');

        static::assertSame('no-cache, private', $this->getHeader('Cache-Control', $response));
        static::assertSame('', (string) $this->getCookie($response, 'x-cache-context-hash'));
    }

    /**
     * Stored for visitors without content of their own, not stored otherwise
     */
    #[DataProvider('provideAnswersForOneVisitor')]
    public function testAnswersForOneVisitorAreNotStored(string $address, string $route, string $state): void
    {
        foreach (['' => 'max-age=100, public, s-maxage=100', $state => 'no-cache, private'] as $case => $cacheControl) {
            $this->reset();
            $this->resetHttpCache(['cacheControllers' => $route . " 100\r\n"]);
            $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');
            $session = Shopware()->Container()->get('session');
            $this->prepareVisitor($case, $session);

            try {
                $response = $this->dispatch($address);
            } finally {
                Shopware()->Container()->reset('shopware_account.store_front_greeting_service');
                $session->offsetUnset('sUserId');
            }

            static::assertSame($cacheControl, $this->getHeader('Cache-Control', $response), $state);
        }
    }

    /**
     * @return iterable<int, array{string, string, string}>
     */
    public static function provideAnswersForOneVisitor(): iterable
    {
        yield ['/widgets/compare', 'widgets/compare', 'compare'];
        yield ['/widgets/checkout/info', 'widgets/checkout', 'notes'];
        yield ['/widgets/checkout/info', 'widgets/checkout', 'greeting'];
        yield ['/widgets/checkout/info', 'widgets/checkout', 'customer'];
        yield ['/blog/detail/?blogArticle=3', 'frontend/blog', 'customer'];
        yield ['/cat/?sCategory=14', 'frontend/listing', 'cookie'];
        yield ['/', 'frontend/index', 'late'];
    }

    /**
     * nuevo5: with a cache server in front of the shop: a change while the page is being created
     */
    public function testPageCreatedDuringAChangeIsNotStoredByACacheServer(): void
    {
        $directory = sys_get_temp_dir() . '/nuevo5-purge-' . bin2hex(random_bytes(4));
        $purgeTimes = new PurgeTimes($directory);
        Shopware()->Container()->reset(PurgeTimes::class);
        Shopware()->Container()->set(PurgeTimes::class, $purgeTimes);

        try {
            foreach (['' => 'public', 'http://127.0.0.1:1' => 'private'] as $proxy => $expected) {
                $this->reset();
                $this->resetHttpCache(['cacheControllers' => "frontend/listing 100\r\n", 'proxy' => $proxy]);
                $withProxy = static::createStub(ConfigurationReader::class);
                $withProxy->method('getByPluginName')->willReturn(['proxy' => $proxy]);
                Utils::hijackProperty(Shopware()->Plugins()->Core()->HttpCache()->Collection(), 'configReader', $withProxy);
                $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');
                $purgeTimes->note('c14');

                static::assertStringContainsString($expected, (string) $this->getHeader('Cache-Control', $this->dispatch('/cat/?sCategory=14')), (string) $proxy);
            }
        } finally {
            $this->reset();
            (new Filesystem())->remove($directory);
            Shopware()->Container()->reset(PurgeTimes::class);
        }
    }

    public function testAddArticleAddsCheckoutNoCacheCookie(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/index 100\r\n",
            'noCacheControllers' => "frontend/index price\n",
        ]);

        $this->Request()->setMethod('POST');
        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/checkout/ajaxAddArticleCart?sAdd=SW10178');

        static::assertSame('checkout-1', $this->getCookie($response, 'nocache'));
    }

    public function testMissingBlogArticleIsOnlyCachedIfItCannotAppear(): void
    {
        // Clock of PHP, as in the shop: the database may use another time zone
        $this->connection->update('s_blog', ['display_date' => date('Y-m-d H:i:s', strtotime('+10 minutes'))], ['id' => 3]);

        foreach ([3 => 'no-store, private', 999999 => 'max-age=100, public, s-maxage=100'] as $blogArticleId => $cacheControl) {
            $this->reset();
            $this->resetHttpCache([
                'cacheControllers' => "frontend/index 100\r\nfrontend/blog 100\r\n",
            ]);
            $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');
            $this->Front()->throwExceptions(false);
            // The subscriber remembers an error of an earlier request
            Utils::hijackProperty(Shopware()->Container()->get('errorsubscriber'), 'isInsideErrorHandlerLoop', false);

            $response = $this->dispatch('/blog/detail/?blogArticle=' . $blogArticleId);

            static::assertSame(404, $response->getHttpResponseCode(), 'Article ' . $blogArticleId);
            static::assertSame($cacheControl, $this->getHeader('Cache-Control', $response), 'Article ' . $blogArticleId);
        }
    }

    public function testPreviewOfAShoppingWorldIsNotCached(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL');
        $address = '/widgets/emotion/index/emotionId/' . $id . '/secret/n5secret';
        foreach (['max-age=100, public, s-maxage=100', 'no-store, private'] as $cacheControl) {
            $this->reset();
            $this->resetHttpCache(['cacheControllers' => "widgets/emotion 100\r\n"]);
            $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

            $response = $this->dispatch($address);

            $body = $response->getBody();
            static::assertIsString($body);
            static::assertStringContainsString('emotion--container', $body);
            static::assertSame($cacheControl, $this->getHeader('Cache-Control', $response));
            $this->connection->update('s_emotion', ['preview_id' => 987654321, 'preview_secret' => 'n5secret', 'modified' => date('Y-m-d H:i:s')], ['id' => $id]);
        }
    }

    /**
     * Blocks that only differ for customers are stored for all other visitors as long as their page.
     */
    public function testBlocksForCustomersAreCachedForGuests(): void
    {
        $session = Shopware()->Container()->get('session');
        foreach (['/listing/layout?sCategory=9' => ['frontend/listing 100', 'no-cache, private'], '/widgets/blog/form' => ['frontend/blog 100', 'private']] as $address => [$rule, $forCustomers]) {
            foreach (['guest' => true, 'customer' => false] as $visitor => $cached) {
                $this->reset();
                $this->resetHttpCache(['cacheControllers' => $rule . "\r\nfrontend/listing/layout 0\r\n", 'noCacheControllers' => '', 'admin' => 0]);
                $session->offsetSet('sUserGroup', $visitor === 'customer' ? 'EK' : null);
                $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

                $response = $this->dispatch($address);

                static::assertSame($cached ? 'max-age=100, public, s-maxage=100' : $forCustomers, $this->getHeader('Cache-Control', $response), $address . ' ' . $visitor);
                if ($cached) {
                    static::assertSame('slt', $this->getHeader('X-Shopware-Allow-Nocache', $response), $address);
                }
            }
        }
        $session->offsetUnset('sUserGroup');
    }

    /**
     * Each set of tax rules has its own version of the pages.
     */
    public function testTaxRulesArePartOfTheContext(): void
    {
        $container = Shopware()->Container();
        $session = $container->get('session');
        $contextService = $container->get(ContextServiceInterface::class);
        $context = $contextService->getShopContext();
        $rule = $context->getTaxRules();
        $rule = reset($rule);
        static::assertInstanceOf(Tax::class, $rule);
        $otherRule = clone $rule;
        $otherRule->setTax(5.0);
        $otherContext = static::createStub(ShopContextInterface::class);
        $otherContext->method('getTaxRules')->willReturn([$otherRule]);
        $otherContext->method('getShop')->willReturn($context->getShop());
        $otherContext->method('getCurrency')->willReturn($context->getCurrency());
        $otherContext->method('getCurrentCustomerGroup')->willReturn($context->getCurrentCustomerGroup());

        $cacheControl = new CacheControl(
            $session,
            ['admin' => 0],
            $container->get('events'),
            $container->get(DefaultRouteService::class),
            $container->get(CacheTimeServiceInterface::class),
            $container->get(CacheRouteGenerationService::class),
            $contextService
        );

        $session->offsetSet('sCountry', 23);
        $hashes = [];
        foreach ([$context, $otherContext] as $visitorContext) {
            $response = new Enlight_Controller_Response_ResponseTestCase();
            $cacheControl->setContextCacheKey(new Enlight_Controller_Request_RequestTestCase(), $visitorContext, $response);
            $hashes[] = (string) $this->getCookie($response, 'x-cache-context-hash');
        }
        $session->offsetUnset('sCountry');

        static::assertSame('', $hashes[0]);
        static::assertSame(40, \strlen($hashes[1]));
    }

    public function testClearBasketResetsNoCacheCookie(): void
    {
        $this->resetHttpCache([
            'cacheControllers' => "frontend/index 100\r\n",
            'noCacheControllers' => "frontend/index price\n",
        ]);

        $this->Request()->setMethod('POST');
        $this->Request()->setHeader('Surrogate-Capability', 'ESI/1.0');

        $response = $this->dispatch('/checkout/ajaxAddArticleCart?sAdd=SW10178');

        static::assertSame('checkout-1', $this->getCookie($response, 'nocache'));

        /** @var Enlight_Components_Session_Namespace $session */
        $session = Shopware()->Container()->get('session');
        $session->offsetSet('sBasketQuantity', 0);
        $this->connection->executeStatement('DELETE FROM s_order_basket');

        $response = $this->dispatch('/checkout/cart');
        static::assertSame('', $this->getCookie($response, 'nocache'));
        static::assertStringContainsString('no-store', (string) $this->getHeader('Cache-Control', $response));
    }

    private function prepareVisitor(string $state, Enlight_Components_Session_Namespace $session): void
    {
        switch ($state) {
            case 'compare':
                $sessionId = $session->get('sessionId');
                static::assertIsString($sessionId);
                $this->connection->insert('s_order_comparisons', ['sessionID' => $sessionId, 'articleID' => 178, 'articlename' => 'N5', 'datum' => '2026-12-23']);
                break;
            case 'notes':
                $this->connection->insert('s_order_notes', ['sUniqueID' => 'n5-notes', 'userID' => 0, 'articlename' => 'N5', 'articleID' => 178, 'ordernumber' => 'SW10178', 'datum' => '2026-12-23']);
                $this->Request()->setCookie('sUniqueID', 'n5-notes');
                break;
            case 'greeting':
                // Not through the session: the real service may still hold the session and settings of an earlier test
                $greeting = static::createStub(StoreFrontCustomerGreetingServiceInterface::class);
                $greeting->method('fetch')->willReturn(['firstname' => 'N5', 'lastname' => 'N5', 'accountmode' => 0]);
                Shopware()->Container()->set('shopware_account.store_front_greeting_service', $greeting);
                break;
            case 'customer':
                $session->offsetSet('sUserId', 1);
                break;
            case 'cookie':
                $this->Request()->setCookie('sSort', '3');
                break;
            case 'late':
                PersonalAnswer::mark($this->Request());
                break;
        }
    }

    private function getCookie(Enlight_Controller_Response_Response $response, $name)
    {
        $cookies = $response->getCookies();
        foreach ($cookies as $cookie) {
            if ($cookie['name'] === $name) {
                return $cookie['value'];
            }
        }

        return null;
    }

    private function resetHttpCache($overrideConfig): void
    {
        $configReader = static::createStub(CachedConfigReader::class);
        $configReader->method('getByPluginName')->willReturn($overrideConfig);

        $cacheRouteGeneration = Shopware()->Container()->get(\Shopware\Components\HttpCache\CacheRouteGenerationService::class);
        $defaultRouteService = new DefaultRouteService($configReader, $cacheRouteGeneration);
        $defaultCacheTimeService = new DefaultCacheTimeService($defaultRouteService);

        $invalidationDates = new ArrayObject(
            [
                Shopware()->Container()->get('shopware.http_cache.invalidation_date.listing_date_frontend'),
                Shopware()->Container()->get('shopware.http_cache.invalidation_date.listing_date'),
                Shopware()->Container()->get('shopware.http_cache.invalidation_date.blog_date'),
                Shopware()->Container()->get('shopware.http_cache.invalidation_date.blog_listing'),
                Shopware()->Container()->get('shopware.http_cache.invalidation_date.product_date'),
            ]
        );

        $cacheTimeService = new DynamicCacheTimeService(
            $cacheRouteGeneration,
            $defaultCacheTimeService,
            $invalidationDates
        );

        Shopware()->Container()->set(
            'http_cache.cache_control',
            new CacheControl(
                Shopware()->Container()->get('session'),
                $overrideConfig,
                Shopware()->Container()->get('events'),
                $defaultRouteService,
                $cacheTimeService,
                $cacheRouteGeneration
            )
        );

        $this->cacheManager->clearHttpCache();
        $this->cacheManager->clearConfigCache();
    }

    private function getHeader($name, Enlight_Controller_Response_Response $response)
    {
        foreach ($response->getHeaders() as $header) {
            if ($header['name'] === $name) {
                return $header['value'];
            }
        }

        return null;
    }
}
