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

namespace Shopware\Tests\Functional\Components\Model;

use Doctrine\Common\Cache\ApcuCache;
use Nuevo5\Components\Cache\CacheFingerprint;
use PHPUnit\Framework\TestCase;
use Shopware\Components\DependencyInjection\Bridge\Cache as CacheBridge;
use Shopware\Components\Model\Configuration;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Zend_Cache_Core;

/**
 * The kernel compiles the fingerprint of the code into the container; the namespaces of the Doctrine caches and the
 * prefix of the general cache contain it, so caches in APCu/Redis do not survive an update of Doctrine or the models.
 */
class CacheNamespaceTest extends TestCase
{
    use ContainerTrait;

    public function testKernelProvidesTheFingerprintOfTheCode(): void
    {
        $container = $this->getContainer();
        $kernel = $container->get('kernel');

        static::assertSame(
            CacheFingerprint::create($kernel->getRootDir(), $kernel->getRelease()),
            $container->getParameter('nuevo5.cache_fingerprint')
        );
    }

    public function testDoctrineCachesUseTheFingerprint(): void
    {
        $container = $this->getContainer();
        $configuration = $container->get(Configuration::class);
        static::assertInstanceOf(Configuration::class, $configuration);

        $customNamespace = $container->getParameter('shopware.model')['cacheNamespace'];
        if ($customNamespace !== null) {
            static::markTestSkipped('The configuration of this installation sets its own cache namespace.');
        }

        $fingerprint = $container->getParameter('nuevo5.cache_fingerprint');
        static::assertIsString($fingerprint);
        static::assertSame(
            md5($container->getParameter('shopware.model')['proxyDir'] . $container->getParameter('shopware.release.revision') . $fingerprint),
            $configuration->getCacheNamespace()
        );

        $cache = $configuration->getDoctrineCache();
        static::assertNotNull($cache);
        $namespace = 'dc2_' . $configuration->getCacheNamespace() . '_';
        if ($cache instanceof ApcuCache) {
            static::assertMatchesRegularExpression('/^' . $namespace . '[0-9a-f]{16}_$/', $cache->getNamespace());
        } else {
            static::assertSame($namespace, $cache->getNamespace());
        }
    }

    public function testGeneralCachePrefixUsesTheFingerprint(): void
    {
        $container = $this->getContainer();
        $cache = $container->get(Zend_Cache_Core::class);
        static::assertInstanceOf(Zend_Cache_Core::class, $cache);

        $frontendOptions = $container->getParameter('shopware.cache')['frontendOptions'];
        $expected = CacheBridge::applyCacheFingerprint($frontendOptions, $container->getParameter('nuevo5.cache_fingerprint'));

        static::assertSame($expected['cache_id_prefix'], $cache->getOption('cache_id_prefix'));
        static::assertNotSame($frontendOptions['cache_id_prefix'], $cache->getOption('cache_id_prefix'));
    }

    public function testComposerUpdateRebuildsTheContainer(): void
    {
        $kernel = $this->getContainer()->get('kernel');
        $installed = $kernel->getRootDir() . '/' . CacheFingerprint::INSTALLED_PACKAGES_FILE;
        static::assertFileExists($installed);

        $builder = new ContainerBuilder();
        $kernel->addResources($builder);

        $resources = [];
        foreach ($builder->getResources() as $resource) {
            if ($resource instanceof FileResource) {
                $resources[] = $resource->getResource();
            }
        }

        // Symfony tracks files below vendor/ via installed.json, which Composer writes together with installed.php
        static::assertContains(realpath(\dirname($installed) . '/installed.json'), $resources);
    }
}
