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

namespace Shopware\Components\Model;

use Doctrine\Common\Annotations\AnnotationReader;
use Doctrine\Common\Annotations\PsrCachedReader;
use Doctrine\Common\Annotations\Reader;
use Doctrine\Common\Cache\ApcuCache;
use Doctrine\Common\Cache\CacheProvider;
use Doctrine\Common\Cache\Psr6\CacheAdapter;
use Doctrine\Common\Cache\RedisCache;
use Doctrine\Common\Cache\XcacheCache;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\Configuration as BaseConfiguration;
use Doctrine\ORM\Proxy\ProxyFactory;
use Doctrine\ORM\Repository\RepositoryFactory;
use DoctrineExtensions\Query\Mysql\DateFormat;
use DoctrineExtensions\Query\Mysql\GroupConcat;
use DoctrineExtensions\Query\Mysql\IfElse;
use DoctrineExtensions\Query\Mysql\IfNull;
use DoctrineExtensions\Query\Mysql\Regexp;
use DoctrineExtensions\Query\Mysql\Replace;
use Exception;
use Nuevo5\Components\Cache\CacheDirectory;
use Nuevo5\Components\Cache\CacheFingerprint;
use Nuevo5\Components\Cache\CacheMark;
use Nuevo5\Components\Dbal\Types\JsonArrayType;
use Nuevo5\Components\Dbal\Types\Utf8ArrayType;
use Nuevo5\Components\Dbal\Types\Utf8ObjectType;
use Nuevo5\Doctrine\Dbal\ObjectType;
use Redis;
use RuntimeException;
use Shopware\Components\CacheManager;
use Shopware\Components\Model\DBAL\Types\AllowInvalidArrayType;
use Shopware\Components\ShopwareReleaseStruct;
use Zend_Cache_Core;

class Configuration extends BaseConfiguration
{
    /**
     * Directory for generated attribute models
     *
     * @var string
     */
    protected $attributeDir;

    /**
     * Custom namespace for doctrine cache provider
     *
     * @var string
     */
    protected $cacheNamespace;

    /**
     * @var ShopwareReleaseStruct
     */
    protected $release;

    /**
     * Fingerprint of the code (kernel parameter "nuevo5.cache_fingerprint", see CacheFingerprint); part of the
     * generated cache namespace.
     */
    protected string $cacheFingerprint = '';

    /**
     * Directory of the generated Doctrine proxy classes (only used up to PHP 8.3, see constructor).
     *
     * @var string
     */
    protected $proxyDirectory = '';

    /**
     * Doctrine cache provider behind the PSR-6 caches of the ORM (metadata, query and result cache).
     *
     * @var CacheProvider|null
     */
    protected $doctrineCache;

    /**
     * @throws Exception
     * @throws RuntimeException
     * @throws \Doctrine\ORM\Exception\ORMException
     * @throws \Doctrine\DBAL\Exception
     */
    public function __construct(array $options, Zend_Cache_Core $cache, RepositoryFactory $repositoryFactory, ShopwareReleaseStruct $release, string $cacheFingerprint = '', private readonly string $cacheDirectory = '')
    {
        // Doctrine DBAL 4 initializes the schema asset filter in the constructor
        parent::__construct();

        // Specifies the FQCN of a subclass of the EntityRepository.
        // That will be available for all entities without a custom repository class.
        $this->setDefaultRepositoryClassName('Shopware\Components\Model\ModelRepository');

        $this->proxyDirectory = (string) $options['proxyDir'];
        if (\PHP_VERSION_ID >= 80400) {
            // Doctrine ORM 3 uses native lazy objects of PHP 8.4 instead of generated proxy classes
            $this->enableNativeLazyObjects(true);
        } else {
            $this->setProxyDir($options['proxyDir']);
            $this->setProxyNamespace($options['proxyNamespace']);
            $this->setAutoGenerateProxyClasses(ProxyFactory::AUTOGENERATE_FILE_NOT_EXISTS);
        }

        $this->setRepositoryFactory($repositoryFactory);

        $this->setAttributeDir($options['attributeDir']);

        Type::overrideType('datetime', \Shopware\Components\Model\DBAL\Types\DateTimeStringType::class);
        Type::overrideType('date', \Shopware\Components\Model\DBAL\Types\DateStringType::class);
        // Doctrine DBAL 4 no longer ships the types "array" and "object", DBAL 3 no longer "json_array".
        // nuevo5 registers them under the same names, so existing columns and plugin models keep working.
        self::registerType(AllowInvalidArrayType::NAME, AllowInvalidArrayType::class);
        self::registerType(ObjectType::NAME, ObjectType::class);
        self::registerType(JsonArrayType::NAME, JsonArrayType::class);
        self::registerType(Utf8ArrayType::NAME, Utf8ArrayType::class);
        self::registerType(Utf8ObjectType::NAME, Utf8ObjectType::class);

        $this->addCustomStringFunction('DATE_FORMAT', DateFormat::class);
        $this->addCustomStringFunction('IFNULL', IfNull::class);
        $this->addCustomStringFunction('IF', IfElse::class);
        $this->addCustomStringFunction('RegExp', Regexp::class);
        $this->addCustomStringFunction('Replace', Replace::class);
        $this->addCustomStringFunction('GroupConcat', GroupConcat::class);

        $this->release = $release;
        // Without the kernel parameter (e.g. own instances of plugins) at least the Doctrine versions count
        $this->cacheFingerprint = $cacheFingerprint !== '' ? $cacheFingerprint : CacheFingerprint::forDoctrinePackages();

        // Load custom namespace for doctrine cache provider, if provided
        if (isset($options['cacheNamespace'])) {
            $this->cacheNamespace = $options['cacheNamespace'];
        }

        if (isset($options['cacheProvider'])) {
            $this->setCacheProvider($options);
        }

        if ($this->getMetadataCache() === null) {
            $this->setCacheResource($cache);
        }
    }

    /**
     * @return Configuration
     */
    public function setCache(CacheProvider $cache)
    {
        $namespace = 'dc2_' . $this->getCacheNamespace() . '_';
        if ($cache instanceof ApcuCache && ($mark = CacheMark::forApcu($this->cacheDirectory)) !== '') {
            $namespace .= $mark . '_';
        }
        $cache->setNamespace($namespace);

        // Doctrine ORM 3 and DBAL 4 only accept PSR-6 caches; the adapter keeps the Doctrine cache providers usable.
        $this->doctrineCache = $cache;
        $pool = CacheAdapter::wrap($cache);
        $this->setMetadataCache($pool);
        $this->setQueryCache($pool);
        $this->setResultCache($pool);

        return $this;
    }

    /**
     * Namespace of the Doctrine caches without the prefix "dc2_": the custom namespace of the configuration
     * ("model" => ["cacheNamespace" => …]) if set, otherwise generated from proxy directory, revision and the
     * fingerprint of the code. The fingerprint changes with every update of the Composer packages or the core models,
     * so PHP-FPM does not read metadata of an older code state from APCu or Redis after an update.
     */
    public function getCacheNamespace(): string
    {
        if ($this->cacheNamespace !== null) {
            return (string) $this->cacheNamespace;
        }

        return md5($this->proxyDirectory . $this->release->getRevision() . $this->cacheFingerprint);
    }

    /**
     * Metadata in the memory of PHP-FPM is out of reach for the command line, clearing the cache is not enough there.
     */
    public function renewCacheMark(): void
    {
        CacheMark::renew($this->cacheDirectory);
    }

    /**
     * Returns the Doctrine cache provider behind the metadata, query and result cache
     * (service "models_metadata_cache").
     *
     * @return CacheProvider|null
     */
    public function getDoctrineCache()
    {
        return $this->doctrineCache;
    }

    /**
     * @return CacheProvider|null
     */
    public function detectCacheProvider()
    {
        $cache = null;

        if (\extension_loaded('apcu')) {
            $cache = new ApcuCache();
        } elseif (\extension_loaded('xcache')) {
            $cache = new XcacheCache();
        }

        return $cache;
    }

    /**
     * @throws Exception
     */
    public function setCacheProvider(array $options)
    {
        $provider = $options['cacheProvider'];

        $cache = null;

        switch (strtolower($provider)) {
            case 'auto':
                $cache = $this->detectCacheProvider();
                break;
            case 'redis':
                $cache = $this->createRedisCacheProvider($options);
                break;
            default:
                $cache = $this->createDefaultProvider($provider);
        }

        if ($cache instanceof CacheProvider) {
            $this->setCache($cache);
        }
    }

    public function setCacheResource(Zend_Cache_Core $cacheResource)
    {
        $cache = new Cache($cacheResource, 'Shopware_Models_' . $this->release->getRevision() . '_', [CacheManager::ITEM_TAG_MODELS]);

        $this->setCache($cache);
    }

    /**
     * Docblock annotation reader of doctrine/annotations (service "models.annotations_reader").
     *
     * The core no longer reads the model mapping with it (Doctrine ORM 3, see ModelMappingDriver);
     * the service is kept for plugins that read their own annotations.
     *
     * @deprecated since nuevo5 (D1b): doctrine/annotations is no longer maintained
     *
     * @return Reader
     */
    public function getAnnotationsReader()
    {
        $reader = new AnnotationReader();
        $cache = $this->getMetadataCache();

        if ($cache === null) {
            return $reader;
        }

        return new PsrCachedReader($reader, $cache);
    }

    /**
     * @param string $dir
     *
     * @throws RuntimeException
     *
     * @return Configuration
     */
    public function setAttributeDir($dir)
    {
        if (!CacheDirectory::ensure($dir)) {
            throw new RuntimeException(sprintf("Unable to create the doctrine attribute directory (%s)\n", $dir));
        }
        if (!CacheDirectory::isWritable($dir)) {
            throw new RuntimeException(sprintf("Unable to write in the doctrine attribute directory (%s)\n", $dir));
        }

        // No real path: the cache is being cleared right now
        $dir = rtrim(realpath($dir) ?: $dir, '\\/') . DIRECTORY_SEPARATOR;

        $this->attributeDir = $dir;

        return $this;
    }

    /**
     * @return string
     */
    public function getAttributeDir()
    {
        return $this->attributeDir;
    }

    /**
     * Sets the directory where Doctrine generates any necessary proxy class files.
     *
     * @param string $dir
     *
     * @throws RuntimeException
     */
    public function setProxyDir($dir): void
    {
        if (!CacheDirectory::ensure($dir)) {
            throw new RuntimeException(sprintf("Unable to create the doctrine proxy directory (%s)\n", $dir));
        }
        if (!CacheDirectory::isWritable($dir)) {
            throw new RuntimeException(sprintf("Unable to write in the doctrine proxy directory (%s)\n", $dir));
        }

        parent::setProxyDir($dir);
    }

    /**
     * @return RedisCache
     */
    private function createRedisCacheProvider(array $options)
    {
        $redis = new Redis();
        if (isset($options['redisPersistent']) && $options['redisPersistent'] == true) {
            $redis->pconnect($options['redisHost'], $options['redisPort']);
        } else {
            $redis->connect($options['redisHost'], $options['redisPort']);
        }

        if (isset($options['redisAuth'])) {
            $redis->auth($options['redisAuth']);
        }

        $redis->select($options['redisDbIndex']);
        $cache = new RedisCache();
        $cache->setRedis($redis);

        // RedisCache->setRedis might configure igbinary as serializer, which might cause problems
        // this enforces the PHP serializer
        $redis->setOption(Redis::OPT_SERIALIZER, (string) Redis::SERIALIZER_PHP);

        return $cache;
    }

    /**
     * @param string $provider
     *
     * @throws Exception
     */
    private function createDefaultProvider($provider)
    {
        $provider = $provider === 'apc' ? 'apcu' : $provider;

        if (!class_exists($provider, false)) {
            $provider = ucfirst($provider);
            $provider = "Doctrine\\Common\\Cache\\{$provider}Cache";
        }

        if (!class_exists($provider)) {
            throw new Exception(sprintf('Doctrine cache provider "%s" not found failure.', $provider));
        }

        return new $provider();
    }

    /**
     * Registers a column type in the global type registry of Doctrine DBAL; an existing type of the same name is
     * replaced, as Type::overrideType() did for "array" before Doctrine DBAL 4.
     *
     * @param class-string<Type> $className
     */
    private static function registerType(string $name, string $className): void
    {
        if (Type::hasType($name)) {
            Type::overrideType($name, $className);

            return;
        }

        Type::addType($name, $className);
    }
}
