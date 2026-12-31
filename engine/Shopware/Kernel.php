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
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware;

use Enlight_Controller_Front;
use Enlight_Controller_Request_RequestHttp as EnlightRequest;
use Exception;
use LogicException;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Http\AdminPageHandler;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\CoreRoutesPass;
use Nuevo5\Components\Autoload\DeferredFiles;
use Nuevo5\Components\Cache\CacheDirectory;
use Nuevo5\Components\Cache\CacheFingerprint;
use Nuevo5\Components\DependencyInjection\Compiler\ControllerServiceArgumentsTagPass;
use Nuevo5\Components\DependencyInjection\ContainerCache;
use Nuevo5\Components\Http\ProxyHeaders;
use Nuevo5\Components\Newsletter\OneClickUnsubscribe;
use Nuevo5\PluginSdk\Internal\ChangeCollector;
use Nuevo5\PluginSdk\Internal\ChangeDispatcher;
use Nuevo5\PluginSdk\Internal\OutdatedPluginPass;
use Nuevo5\PluginSdk\Internal\PluginServiceClassPass;
use PDO;
use RuntimeException;
use Shopware;
use Shopware\Bundle\AccountBundle\AccountBundle;
use Shopware\Bundle\AttributeBundle\AttributeBundle;
use Shopware\Bundle\AttributeBundle\DependencyInjection\Compiler\StaticResourcesCompilerPass;
use Shopware\Bundle\ContentTypeBundle\ContentTypeBundle;
use Shopware\Bundle\ContentTypeBundle\DependencyInjection\RegisterDynamicController;
use Shopware\Bundle\ContentTypeBundle\DependencyInjection\RegisterFieldsCompilerPass;
use Shopware\Bundle\ContentTypeBundle\DependencyInjection\RegisterTypeRepositories;
use Shopware\Bundle\ControllerBundle\ControllerBundle;
use Shopware\Bundle\ControllerBundle\DependencyInjection\Compiler\ControllerCompilerPass;
use Shopware\Bundle\ControllerBundle\DependencyInjection\Compiler\RegisterControllerCompilerPass;
use Shopware\Bundle\CookieBundle\CookieBundle;
use Shopware\Bundle\CustomerSearchBundleDBAL\CustomerSearchBundleDBALBundle;
use Shopware\Bundle\EmotionBundle\EmotionBundle;
use Shopware\Bundle\EsBackendBundle\EsBackendBundle;
use Shopware\Bundle\ESIndexingBundle\DependencyInjection\CompilerPass\VersionCompilerPass;
use Shopware\Bundle\ESIndexingBundle\ESIndexingBundle;
use Shopware\Bundle\FormBundle\DependencyInjection\CompilerPass\AddConstraintValidatorsPass;
use Shopware\Bundle\FormBundle\FormBundle;
use Shopware\Bundle\MailBundle\MailBundle;
use Shopware\Bundle\MediaBundle\MediaBundle;
use Shopware\Bundle\OrderBundle\OrderBundle;
use Shopware\Bundle\PluginInstallerBundle\PluginInstallerBundle;
use Shopware\Bundle\PluginInstallerBundle\Service\PluginInitializer;
use Shopware\Bundle\SearchBundle\SearchBundle;
use Shopware\Bundle\SearchBundleDBAL\DependencyInjection\Compiler\DBALHandlerCompilerPass;
use Shopware\Bundle\SearchBundleDBAL\SearchBundleDBAL;
use Shopware\Bundle\SearchBundleES\DependencyInjection\Compiler\ESHandlerCompilerPass;
use Shopware\Bundle\SearchBundleES\SearchBundleES;
use Shopware\Bundle\SitemapBundle\SitemapBundle;
use Shopware\Bundle\StaticContentBundle\StaticContentBundle;
use Shopware\Bundle\StoreFrontBundle\StoreFrontBundle;
use Shopware\Components\ConfigLoader;
use Shopware\Components\DependencyInjection\Compiler\ConfigureApiResourcesPass;
use Shopware\Components\DependencyInjection\Compiler\ConfigureContainerAwareCommands;
use Shopware\Components\DependencyInjection\Compiler\DoctrineEventSubscriberCompilerPass;
use Shopware\Components\DependencyInjection\Compiler\EventListenerCompilerPass;
use Shopware\Components\DependencyInjection\Compiler\EventSubscriberCompilerPass;
use Shopware\Components\DependencyInjection\Compiler\LegacyApiResourcesPass;
use Shopware\Components\DependencyInjection\Compiler\PluginLoggerCompilerPass;
use Shopware\Components\DependencyInjection\Compiler\PluginResourceCompilerPass;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\DependencyInjection\LegacyPhpDumper;
use Shopware\Components\Logger;
use Shopware\Components\Plugin;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\Console\DependencyInjection\AddConsoleCommandPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Dumper\XmlDumper;
use Symfony\Component\DependencyInjection\Loader\XmlFileLoader;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Form\DependencyInjection\FormPass;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\DependencyInjection\MergeExtensionConfigurationPass;
use Symfony\Component\HttpKernel\DependencyInjection\RegisterControllerArgumentLocatorsPass;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Kernel as SymfonyKernel;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Middleware class between the old Shopware bootstrap mechanism
 * and the Symfony Kernel handling
 */
class Kernel extends SymfonyKernel
{
    /**
     * nuevo5: how often the container is generated and loaded if the cache is cleared at the same time
     */
    private const CONTAINER_ATTEMPTS = 5;

    /**
     * Shopware Version definition. Is being replaced by the correct release information in release packages.
     * Is available in the DIC as parameter 'shopware.release.*' or a Struct containing all the parameters below.
     */
    protected $release = [
        'version' => '___VERSION___',
        'version_text' => '___VERSION_TEXT___',
        'revision' => '___REVISION___',
    ];

    /**
     * @var Shopware
     */
    protected $shopware;

    /**
     * Contains the merged shopware configuration
     *
     * @var array
     */
    protected $config;

    /**
     * @var array<string, string>
     */
    private $activePlugins = [];

    /**
     * @var string
     */
    private $pluginHash;

    /**
     * @var PDO
     */
    private $connection;

    /**
     * nuevo5: third-party plugins are not loaded, see bootWithoutPlugins()
     */
    private bool $withoutPlugins = false;

    private bool $bundlesInitialized = false;

    /**
     * @param string $environment
     * @param bool   $debug
     *
     * @throws Exception
     */
    public function __construct($environment, $debug)
    {
        parent::__construct($environment, $debug);

        if ($debug) {
            $this->startTime = microtime(true);
        }

        // nuevo5: the bundles are created when they are needed (getBundles), a page from the HTTP cache needs none
        $this->initializeConfig();

        if (!empty($this->config['phpsettings'])) {
            $this->setPhpSettings($this->config['phpsettings']);
        }

        if ($trustedProxies = $this->config['trustedproxies']) {
            SymfonyRequest::setTrustedProxies($trustedProxies, $this->config['trustedheaderset']);
        }
    }

    /**
     * This wraps Shopware:run execution and does not execute
     * the default dispatching process from symfony.
     * Therefore:
     * Arguments are currently ignored. No dispatcher, no response handling.
     * Shopware instance returns currently the rendered response directly.
     *
     * {@inheritdoc}
     */
    public function handle(SymfonyRequest $request, int $type = HttpKernelInterface::MAIN_REQUEST, bool $catch = true): SymfonyResponse
    {
        if ($this->booted === false) {
            // nuevo5: the page of the new backend needs no container, so it opens even if a plugin stops the shop
            $adminPage = $type === HttpKernelInterface::MAIN_REQUEST ? $this->adminPage($request) : null;
            if ($adminPage !== null) {
                return $adminPage;
            }
            $this->bootFor($request);
        }

        /** @var Enlight_Controller_Front $front */
        $front = $this->getContainer()->get('front');

        // nuevo5: Admin API and page of the new backend bypass Enlight (docs/BACKEND-ARCHITEKTUR.md)
        if ($front->Request() === null && $type === HttpKernelInterface::MAIN_REQUEST) {
            $adminPaths = $this->getContainer()->get(AdminPaths::class);
            if ($adminPaths->isApiRequest($request->getPathInfo())) {
                $request->overrideGlobals();

                return $this->getContainer()->get(AdminApiHandler::class)->handle($request);
            }
            if ($adminPaths->isAdminRequest($request->getPathInfo())) {
                return $this->getContainer()->get(AdminPageHandler::class)->handle($request);
            }
        }

        $enlightRequest = $this->transformSymfonyRequestToEnlightRequest($request);

        // nuevo5: unsubscribing with one click in the mail program (RFC 8058) needs neither session nor cookies
        if ($front->Request() === null && $type === HttpKernelInterface::MAIN_REQUEST && OneClickUnsubscribe::isCall($request)) {
            $front->setRequest($enlightRequest);

            return $this->getContainer()->get(OneClickUnsubscribe::class)->handle($enlightRequest);
        }

        if ($front->Request() === null) {
            $front->setRequest($enlightRequest);
            $response = $front->dispatch();
        } else {
            $dispatcher = clone $front->Dispatcher();
            $response = clone $front->Response();

            $response->clearHeaders()
                ->clearBody();

            $response->setStatusCode(SymfonyResponse::HTTP_OK);
            $enlightRequest->setDispatched();
            try {
                $dispatcher->dispatch($enlightRequest, $response);
            } catch (Exception $exception) {
                // nuevo5: a block of a page (ESI). The page appears without it, and the error handler of the front controller
                // does not take part here.
                $this->getContainer()->get('corelogger')->error((string) $exception);

                throw $exception;
            }
        }

        $response->prepare($request);

        return $response;
    }

    /**
     * @return EnlightRequest
     */
    public function transformSymfonyRequestToEnlightRequest(SymfonyRequest $request)
    {
        // Overwrite superglobals with state of the SymfonyRequest
        $request->overrideGlobals();

        $enlightRequest = EnlightRequest::createFromGlobals();
        $enlightRequest->setContent($request->getContent());
        $enlightRequest->setFiles($request->files->all());
        ProxyHeaders::copy($request, $enlightRequest);

        return $enlightRequest;
    }

    /**
     * nuevo5: true for the page of the new backend, which handle() answers without booting.
     */
    public function isAdminPageRequest(SymfonyRequest $request): bool
    {
        return $this->adminPaths()->isAdminRequest($request->getPathInfo());
    }

    /**
     * nuevo5: boots for one request. Paths below "<Admin API>/v1/plugin-rescue" run without third-party plugins, so
     * that a plugin that stops the shop can still be switched off (docs/backend/plugin-management.md).
     */
    public function bootFor(SymfonyRequest $request): void
    {
        if ($this->booted) {
            return;
        }
        $paths = $this->adminPaths();
        if ($paths->isApiRequest($request->getPathInfo())
            && preg_match('#^/v1/plugin-rescue(?:/|$)#', $paths->stripApiPrefix($request->getPathInfo())) === 1
        ) {
            $this->withoutPlugins = true;
        }
        $this->boot();
    }

    /**
     * nuevo5: boots without any code of third-party plugins, neither from custom/ nor from Community/ and Local/.
     */
    public function bootWithoutPlugins(): void
    {
        if ($this->booted) {
            throw new LogicException('The kernel is already booted.');
        }
        $this->withoutPlugins = true;
        $this->boot();
    }

    /**
     * nuevo5: true if this kernel runs without third-party plugins.
     */
    public function isWithoutPlugins(): bool
    {
        return $this->withoutPlugins;
    }

    /**
     * Boots the Shopware and Symfony DI container
     *
     * @param bool $skipDatabase
     *
     * @throws Exception
     */
    public function boot($skipDatabase = false): void
    {
        if ($this->booted) {
            return;
        }

        DeferredFiles::load();
        $this->initializeBundles();
        // nuevo5: plugins can bring older versions of Monolog and psr/log, those of the shop have to be loaded first
        class_exists(Logger::class);

        if (!$skipDatabase) {
            $dbConn = $this->config['db'];
            $this->connection = Components\DependencyInjection\Bridge\Db::createPDO($dbConn);
            $this->initializePlugins();
        }

        $this->initializeContainer();
        $this->initializeShopware();

        foreach ($this->getBundles() as $bundle) {
            $bundle->setContainer($this->container);

            if ((!$bundle instanceof Plugin) || $bundle->isActive()) {
                $bundle->boot();
            }

            if (!$bundle instanceof Plugin) {
                continue;
            }

            if (!$bundle->isActive()) {
                continue;
            }

            $this->getContainer()->get('events')->addSubscriber($bundle);
        }

        $this->booted = true;
    }

    /**
     * {@inheritdoc}
     */
    public function getBundles(): array
    {
        $this->initializeBundles();

        return parent::getBundles();
    }

    /**
     * {@inheritdoc}
     */
    public function getBundle(string $name): BundleInterface
    {
        $this->initializeBundles();

        return parent::getBundle($name);
    }

    /**
     * @return Plugin[]
     */
    public function getPlugins()
    {
        return array_filter($this->getBundles(), function (BundleInterface $bundle) {
            return $bundle instanceof Plugin;
        });
    }

    /**
     * Sets the php settings from the config
     *
     * @param string $prefix
     */
    public function setPhpSettings(array $settings, $prefix = '')
    {
        foreach ($settings as $key => $value) {
            $key = empty($prefix) ? $key : $prefix . $key;
            if (\is_scalar($value)) {
                ini_set($key, (string) $value);
            } elseif (\is_array($value)) {
                $this->setPhpSettings($value, $key . '.');
            }
        }
    }

    /**
     * @return bool
     */
    public function isHttpCacheEnabled()
    {
        $config = $this->getHttpCacheConfig();

        return isset($config['enabled']) && $config['enabled'];
    }

    /**
     * @return bool
     */
    public function isElasticSearchEnabled()
    {
        $config = $this->getElasticSearchConfig();

        return isset($config['enabled']) && $config['enabled'];
    }

    /**
     * Gets the environment.
     *
     * @return string The current environment
     */
    public function getEnvironment(): string
    {
        return $this->environment;
    }

    /**
     * Checks if debug mode is enabled.
     *
     * @return bool true if debug mode is enabled, false otherwise
     *
     * @api
     */
    public function isDebug(): bool
    {
        return $this->debug;
    }

    /**
     * @return string
     */
    public function getRootDir()
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return $this->getRootDir() . '/var/cache/' . $this->environment . '_' . $this->release['revision'];
    }

    /**
     * Gets the log directory.
     *
     * @return string The log directory
     */
    public function getLogDir(): string
    {
        return $this->getRootDir() . '/var/log';
    }

    public function addResources(ContainerBuilder $container)
    {
        $files = [
            '/config.php',
            '/config_dev.php',
            // An update of the Composer packages rebuilds the container and with it the cache fingerprint
            // (Symfony tracks files below vendor/ via vendor/composer/installed.json, written together with installed.php)
            '/' . CacheFingerprint::INSTALLED_PACKAGES_FILE,
        ];
        foreach ($files as $file) {
            if (!is_file($filePath = $this->getRootDir() . $file)) {
                continue;
            }
            $resource = new FileResource($filePath);
            $container->addResource($resource);
        }
    }

    /**
     * Returns the di container
     *
     * @return Container
     */
    public function getContainer(): ContainerInterface
    {
        if (!$this->container instanceof Container) {
            throw new LogicException('Cannot retrieve the container from a non-booted kernel.');
        }

        return $this->container;
    }

    /**
     * @return array
     */
    public function getConfig()
    {
        return $this->config;
    }

    /**
     * @return array
     */
    public function getHttpCacheConfig()
    {
        return \is_array($this->config['httpcache']) ? $this->config['httpcache'] : [];
    }

    /**
     * @return array
     */
    public function getElasticSearchConfig()
    {
        return \is_array($this->config['es']) ? $this->config['es'] : [];
    }

    /**
     * @return array
     */
    public function getRelease()
    {
        return $this->release;
    }

    /**
     * {@inheritdoc}
     */
    public function terminate(SymfonyRequest $request, SymfonyResponse $response): void
    {
        if ($this->container && $this->container->initialized('events')) {
            $this->container->get('events')->notify(KernelEvents::TERMINATE, [
                'postResponseEvent' => new TerminateEvent($this, $request, $response),
                'container' => $this->container,
            ]);
        }
        // nuevo5: the answer is sent, now the change listeners of plugins run (plugin SDK)
        $this->deliverChanges();
    }

    /**
     * nuevo5: delivers the changes saved so far to the change listeners of plugins. Without listeners nothing happens.
     */
    public function deliverChanges(): void
    {
        // The collector exists as soon as there is a database connection
        if ($this->container && $this->container->initialized(ChangeCollector::class)
            && $this->container->get(ChangeCollector::class)->isActive()
        ) {
            $this->container->get(ChangeDispatcher::class)->deliver();
        }
    }

    public function getName(): string
    {
        return 'Shopware';
    }

    /**
     * {@inheritdoc}
     */
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $config = $this->config;
        $loader->load(static function (ContainerBuilder $containerBuilder) use ($config) {
            foreach ($config as $key => $values) {
                if ($containerBuilder->hasExtension($key)) {
                    $containerBuilder->loadFromExtension($key, $values);
                }
            }
        });
    }

    public function registerBundles(): array
    {
        return [
            new AccountBundle(),
            new AttributeBundle(),
            new CookieBundle(),
            new ContentTypeBundle(),
            new ControllerBundle(),
            new CustomerSearchBundleDBALBundle(),
            new EmotionBundle(),
            new EsBackendBundle(),
            new ESIndexingBundle(),
            new FormBundle(),
            new MailBundle(),
            new MediaBundle(),
            new PluginInstallerBundle(),
            new SearchBundle(),
            new SearchBundleDBAL(),
            new SearchBundleES(),
            new SitemapBundle(),
            new StaticContentBundle(),
            new StoreFrontBundle(),
            new OrderBundle(),
        ];
    }

    /**
     * {@inheritdoc}
     */
    protected function initializeBundles(): void
    {
        if ($this->bundlesInitialized) {
            return;
        }
        $this->bundlesInitialized = true;
        parent::initializeBundles();
    }

    protected function initializePlugins()
    {
        if ($this->withoutPlugins) {
            // Own container class, so that the container of the shop stays as it is
            $this->pluginHash = $this->createPluginHash($this->bundles) . 'WithoutPlugins';

            return;
        }

        $initializer = $this->createPluginInitializer(
            $this->connection,
            [
                'ShopwarePlugins' => $this->config['plugin_directories']['ShopwarePlugins'],
                'ProjectPlugins' => $this->config['plugin_directories']['ProjectPlugins'],
            ]
        );

        $plugins = $initializer->initializePlugins();

        ksort($plugins);

        $this->bundles = array_merge($this->bundles, $plugins);

        $this->activePlugins = $initializer->getActivePlugins();

        $this->pluginHash = $this->createPluginHash($this->bundles);
    }

    /**
     * nuevo5: the trial start of a plugin replaces it (Nuevo5\Components\Plugin\LoadCheck\CheckKernel).
     *
     * @param array<string, string> $pluginDirectories
     */
    protected function createPluginInitializer(PDO $connection, array $pluginDirectories): PluginInitializer
    {
        return new PluginInitializer($connection, $pluginDirectories);
    }

    /**
     * Loads the shopware configuration, which will be injected into
     * the Shopware_Application.
     * The shopware configuration is required before the shopware application booted,
     * to pass the configuration to the Symfony di container.
     *
     * @throws Exception
     */
    protected function initializeConfig()
    {
        $configLoader = new ConfigLoader(
            $this->getRootDir(),
            $this->getCacheDir(),
            $this->environment,
            $this->getName()
        );

        $this->config = $configLoader->loadConfig(
            $this->getConfigPath()
        );
    }

    /**
     * Creates a new instance of the Shopware application
     */
    protected function initializeShopware()
    {
        $container = $this->getContainer();
        $this->shopware = new Shopware($container);
        $container->setApplication($this->shopware);
    }

    /**
     * Initializes the service container.
     *
     * The cached version of the service container is used when fresh, otherwise the
     * container is built.
     *
     * @throws Exception
     * @throws RuntimeException
     */
    protected function initializeContainer(): void
    {
        /** @var class-string<Container> $class */
        $class = $this->getContainerClass();

        $cache = new ContainerCache(
            $this->config['hook']['proxyDir'] . '/' . $class . '.php',
            true // always check for file modified time
        );

        // nuevo5: the cache can be cleared between writing and loading the container
        for ($attempt = 1;; ++$attempt) {
            if ($attempt > 1) {
                // PHP also remembers where a link pointed to
                clearstatcache(true);
            }

            try {
                if (!$cache->isFresh()) {
                    $container = $this->buildContainer();
                    $container->compile();
                    $this->dumpContainer($cache, $container, $class, Container::class);
                }
            } catch (IOException $exception) {
                if ($attempt === self::CONTAINER_ATTEMPTS) {
                    throw $exception;
                }

                continue;
            }

            if ($attempt === self::CONTAINER_ATTEMPTS) {
                require_once $cache->getPath();
            } else {
                @include_once $cache->getPath();
            }
            if (class_exists($class, false)) {
                break;
            }
        }

        $this->container = new $class();
        $this->container->set('kernel', $this);
        $this->getContainer()->set('db_connection', $this->connection);
    }

    /**
     * @return string
     */
    protected function getConfigPath()
    {
        return __DIR__ . '/Configs/Default.php';
    }

    /**
     * Dumps the service container to PHP code in the cache.
     *
     * @param ConfigCache      $cache     The config cache
     * @param ContainerBuilder $container The service container
     * @param string           $class     The name of the class to generate
     * @param string           $baseClass The name of the container's base class
     *
     * @throws RuntimeException
     */
    protected function dumpContainer(ConfigCache $cache, ContainerBuilder $container, $class, $baseClass): void
    {
        // cache the container
        $dumper = new LegacyPhpDumper($container);

        // Kernel::stripComments() is deprecated since Symfony 6.4 and removed in 7.0; comments stay in the dump.
        $content = $dumper->dump(['class' => $class, 'base_class' => $baseClass]);

        $cache->write($content, $container->getResources());

        $xmlDumper = new XmlDumper($container);
        $xml = $xmlDumper->dump(['class' => $class, 'base_class' => $baseClass]);

        // Only for development tools
        if (CacheDirectory::ensure($this->getCacheDir())) {
            @file_put_contents($this->getCacheDir() . '/container.xml', $xml);
        }
    }

    /**
     * Builds the service container.
     *
     * @throws Exception
     * @throws RuntimeException
     *
     * @return ContainerBuilder The compiled service container
     */
    protected function buildContainer(): ContainerBuilder
    {
        $runtimeDirectories = [
            'cache' => $this->getCacheDir(),
            'coreCache' => $this->config['cache']['backendOptions']['cache_dir'],
            'mpdfTemp' => $this->config['mpdf']['defaultConfig']['tempDir'],
            'mpdfFontData' => $this->config['mpdf']['defaultConfig']['tempDir'] . '/ttfontdata',
            'pdfTemp' => $this->config['pdf']['tempDir'],
            'pdfFontCache' => $this->config['pdf']['fontCache'],
            'logs' => $this->getLogDir(),
        ];

        foreach ($runtimeDirectories as $name => $dir) {
            if (!CacheDirectory::ensure($dir)) {
                throw new RuntimeException(sprintf("Unable to create the %s directory (%s)\n", $name, $dir));
            }
            if (!CacheDirectory::isWritable($dir)) {
                throw new RuntimeException(sprintf("Unable to write in the %s directory (%s)\n", $name, $dir));
            }
        }

        $container = $this->getContainerBuilder();
        $container->addObjectResource($this);
        $this->prepareContainer($container);

        // Since Symfony 6 registerContainerConfiguration() no longer returns a ContainerBuilder to merge.
        $this->registerContainerConfiguration($this->getContainerLoader($container));

        return $container;
    }

    /**
     * Prepares the ContainerBuilder before it is compiled.
     *
     * @param ContainerBuilder $container A ContainerBuilder instance
     *
     * @throws Exception
     */
    protected function prepareContainer(ContainerBuilder $container): void
    {
        $loader = new XmlFileLoader($container, new FileLocator(__DIR__ . '/Components/DependencyInjection/'));
        $loader->load('services.xml');
        $loader->load('theme.xml');
        $loader->load('logger.xml');
        $loader->load('commands.xml');

        if (is_file($file = __DIR__ . '/Components/DependencyInjection/services_local.xml')) {
            $loader->load($file);
        }

        $this->addShopwareConfig($container, 'shopware', $this->config);
        $this->addResources($container);

        $container->addCompilerPass(new EventListenerCompilerPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new EventSubscriberCompilerPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new DoctrineEventSubscriberCompilerPass());
        $container->addCompilerPass(new FormPass());
        $container->addCompilerPass(new AddConstraintValidatorsPass());
        $container->addCompilerPass(new StaticResourcesCompilerPass());
        $container->addCompilerPass(new AddConsoleCommandPass());
        $container->addCompilerPass(new ConfigureContainerAwareCommands());
        $container->addCompilerPass(new LegacyApiResourcesPass());
        $container->addCompilerPass(new ConfigureApiResourcesPass(), PassConfig::TYPE_OPTIMIZE, -500);
        $container->addCompilerPass(new RegisterFieldsCompilerPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 500);
        $container->addCompilerPass(new RegisterDynamicController());
        $container->addCompilerPass(new RegisterTypeRepositories());
        $container->addCompilerPass(new ControllerCompilerPass());
        $container->addCompilerPass(new ControllerServiceArgumentsTagPass());
        $container->addCompilerPass(new RegisterControllerArgumentLocatorsPass());
        $container->addCompilerPass(new VersionCompilerPass());
        $container->addCompilerPass(new DBALHandlerCompilerPass());
        $container->addCompilerPass(new ESHandlerCompilerPass());
        // nuevo5: plugins made for another version of the SDK, before Symfony loads their classes
        $container->addCompilerPass(new OutdatedPluginPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, OutdatedPluginPass::PRIORITY);
        $container->addCompilerPass(new PluginServiceClassPass(), PassConfig::TYPE_OPTIMIZE);
        $container->addCompilerPass(new CoreRoutesPass(), PassConfig::TYPE_OPTIMIZE);

        $container->setParameter('active_plugins', $this->activePlugins);

        $this->loadPlugins($container);
    }

    /**
     * Adds all shopware configuration as di container parameter.
     * Each shopware configuration has the alias "shopware."
     *
     * @param string $alias
     * @param array  $options
     */
    protected function addShopwareConfig(ContainerBuilder $container, $alias, $options)
    {
        foreach ($options as $key => $option) {
            $container->setParameter($alias . '.' . $key, $option);

            if (\is_array($option)) {
                $this->addShopwareConfig($container, $alias . '.' . $key, $option);
            }
        }
    }

    /**
     * Gets a new ContainerBuilder instance used to build the service container.
     */
    protected function getContainerBuilder(): ContainerBuilder
    {
        return new ContainerBuilder(
            new ParameterBag(
                $this->getKernelParameters()
            )
        );
    }

    /**
     * Returns the kernel parameters.
     *
     * @return array An array of kernel parameters
     */
    protected function getKernelParameters(): array
    {
        $bundles = [];
        $bundlesMetadata = [];

        foreach ($this->getBundles() as $name => $bundle) {
            $bundles[$name] = \get_class($bundle);
            $bundlesMetadata[$name] = [
                'path' => $bundle->getPath(),
                'namespace' => $bundle->getNamespace(),
            ];
        }

        return [
            'kernel.root_dir' => $this->getRootDir(),
            'kernel.project_dir' => realpath($this->getProjectDir()) ?: $this->getProjectDir(),
            'kernel.environment' => $this->environment,
            'kernel.debug' => $this->debug,
            'kernel.name' => $this->getName(),
            'kernel.cache_dir' => $this->getCacheDir(),
            'kernel.logs_dir' => $this->getLogDir(),
            'kernel.bundles' => $bundles,
            'kernel.bundles_metadata' => $bundlesMetadata,
            'kernel.charset' => 'UTF-8',
            'kernel.container_class' => $this->getContainerClass(),
            'shopware.release.version' => $this->release['version'],
            'shopware.release.version_text' => $this->release['version_text'],
            'shopware.release.revision' => $this->release['revision'],
            // Namespace part of the shared caches (APCu, Redis), changes with the Composer packages and core models
            'nuevo5.cache_fingerprint' => CacheFingerprint::create($this->getRootDir(), $this->release),
            'kernel.default_error_level' => $this->config['logger']['level'],
            'shopware.bundle.content_type.types' => $this->loadContentTypes(),
        ];
    }

    /**
     * Gets the container class.
     *
     * @return string The container class
     */
    protected function getContainerClass(): string
    {
        return $this->getName() . ucfirst($this->environment) . $this->pluginHash . ($this->debug ? 'Debug' : '') . 'ProjectContainer';
    }

    private function adminPaths(): AdminPaths
    {
        $config = \is_array($this->config['admin'] ?? null) ? $this->config['admin'] : [];

        return new AdminPaths([
            'path' => (string) ($config['path'] ?? 'admin'),
            'api_path' => (string) ($config['api_path'] ?? 'admin-api'),
        ]);
    }

    private function adminPage(SymfonyRequest $request): ?SymfonyResponse
    {
        if (!$this->isAdminPageRequest($request)) {
            return null;
        }

        return (new AdminPageHandler($this->getRootDir() . '/web/admin', $this->adminPaths()))->handle($request);
    }

    /**
     * Returns a hash containing the plugin names
     *
     * @param array<BundleInterface> $plugins
     */
    private function createPluginHash(array $plugins): string
    {
        $string = '';
        foreach ($plugins as $plugin) {
            $string .= $plugin->getPath() . $plugin->getName();
        }

        return sha1($string);
    }

    private function loadPlugins(ContainerBuilder $container): void
    {
        if (\count($this->getBundles()) === 0) {
            return;
        }

        $activePlugins = [];
        foreach ($this->getBundles() as $bundle) {
            if ($bundle instanceof Plugin && !$bundle->isActive()) {
                continue;
            }

            if ($extension = $bundle->getContainerExtension()) {
                $container->registerExtension($extension);
            }

            $container->addObjectResource($bundle);
            $bundle->build($container);

            if ($bundle instanceof Plugin) {
                $activePlugins[] = $bundle;
            }
        }

        $container->addCompilerPass(new RegisterControllerCompilerPass($activePlugins));
        $container->addCompilerPass(new PluginLoggerCompilerPass($activePlugins));
        $container->addCompilerPass(new PluginResourceCompilerPass($activePlugins));

        $extensions = [];

        foreach ($container->getExtensions() as $extension) {
            $extensions[] = $extension->getAlias();
        }
        // ensure these extensions are implicitly loaded
        $container->getCompilerPassConfig()->setMergePass(new MergeExtensionConfigurationPass($extensions));
    }

    private function loadContentTypes(): array
    {
        if ($this->connection === null) {
            return [];
        }

        try {
            $contentTypes = $this->connection->query('SELECT internalName, config FROM s_content_types');
        } catch (Exception $e) {
            return [];
        }

        $result = [];

        try {
            foreach ($contentTypes->fetchAll(PDO::FETCH_KEY_PAIR) as $key => $type) {
                $result[$key] = json_decode($type, true);
            }
        } catch (Exception $e) {
        }

        return $result;
    }
}
