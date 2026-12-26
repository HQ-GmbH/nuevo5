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

namespace Shopware\Tests\Unit\Components\Autoload;

use Monolog\Logger;
use Nuevo5\Components\Autoload\DeferredFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\CookieBundle\CookieGroupCollection;
use Shopware\Bundle\CookieBundle\Services\CookieRemoveHandler;
use Shopware\Bundle\CookieBundle\Structs\CookieGroupStruct;
use Shopware\Components\HttpCache\Store;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpCache\Esi;
use Symfony\Component\Process\PhpProcess;

/**
 * The cases run in processes of their own, here all files are loaded already.
 */
class DeferredFilesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private const START = <<<'PHP'
        <?php
        require 'engine/Nuevo5/Components/Autoload/DeferredFiles.php';
        Nuevo5\Components\Autoload\DeferredFiles::allow();
        require 'autoload.php';
        $result = [];
        $loaded = static fn (): array => [function_exists('Shopware'), class_exists(Sabberworm\CSS\Rule\Rule::class, false)];
        PHP;

    private const END = "\necho json_encode(\$result, JSON_THROW_ON_ERROR);";

    public function testKnowsTheFilesOfComposer(): void
    {
        $files = require self::ROOT . '/vendor/composer/autoload_files.php';
        foreach (DeferredFiles::FILES as $identifier => $file) {
            static::assertSame(md5($file), $identifier);
            static::assertArrayHasKey($identifier, $files, $file . ' is no longer loaded by Composer, please remove it from the list');
        }
    }

    /**
     * The package for Elasticsearch still has implicitly nullable parameters, PHP 8.4 and later report them.
     */
    public function testTheSearchPackageIsLoadedWithoutReports(): void
    {
        $result = $this->runScript(<<<'PHP'
            <?php
            $result = [];
            error_reporting(E_ALL);
            set_error_handler(static function (int $level, string $message) use (&$result): bool {
                if (error_reporting() & $level) {
                    $result[] = $message;
                }

                return true;
            });
            require 'autoload.php';
            class_exists(ONGR\ElasticsearchDSL\Aggregation\Bucketing\FilterAggregation::class);
            $result[] = class_exists(ONGR\ElasticsearchDSL\Query\Compound\FunctionScoreQuery::class);
            $result[] = error_reporting() === E_ALL;
            PHP);
        static::assertSame([true, true], $result);
    }

    public function testLoadsTheFilesWithTheFirstOtherClass(): void
    {
        $result = $this->runScript(self::START . <<<'PHP'

            $result[] = $loaded();
            $result[] = [class_exists(Symfony\Component\HttpFoundation\Request::class), ...$loaded()];
            $result[] = [class_exists(Monolog\Logger::class), ...$loaded()];
            Nuevo5\Components\Autoload\DeferredFiles::load();
            $files = array_map(realpath(...), array_intersect_key(require 'vendor/composer/autoload_files.php', Nuevo5\Components\Autoload\DeferredFiles::FILES));
            $result[] = array_values(array_diff($files, get_included_files()));
            $result[] = interface_exists(Doctrine\ORM\Proxy\Proxy::class);
            PHP);

        static::assertSame([false, false], $result[0]);
        static::assertSame([true, false, false], $result[1]);
        static::assertSame([true, true, true], $result[2]);
        static::assertSame([], $result[3]);
        static::assertTrue($result[4], 'former class names');
    }

    /**
     * PHP does not find a class a second time while it is being loaded, but the postponed files need these themselves
     */
    #[DataProvider('getClassesOfTheFiles')]
    public function testFirstClassCanBeOneTheFilesNeed(string $class): void
    {
        $result = $this->runScript(self::START . '$class = ' . var_export($class, true) . ';' . <<<'PHP'

            $result[] = class_exists($class) || interface_exists($class) || trait_exists($class);
            $result[] = $loaded();
            foreach (Nuevo5\Components\Model\LegacyDoctrineClasses::ALIASES as $alias => $replacement) {
                if (!class_exists($alias, false) && !interface_exists($alias, false)) {
                    $result[] = $alias;
                }
            }
            PHP);

        static::assertSame([true, [true, true]], $result);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function getClassesOfTheFiles(): iterable
    {
        yield 'parent class' => ['Doctrine\Common\EventArgs'];
        yield 'trait' => ['Doctrine\ORM\Mapping\GetReflectionClassImplementation'];
        yield 'class with a former name' => ['Doctrine\ORM\Mapping\ClassMetadata'];
        yield 'interface with a former name' => ['Doctrine\ORM\Exception\ORMException'];
        yield 'former name' => ['Doctrine\ORM\ORMException'];
        yield 'application' => ['Enlight_Application'];
        yield 'list of former names' => ['Nuevo5\Components\Model\LegacyDoctrineClasses'];
        yield 'CSS parser' => ['Sabberworm\CSS\Property\Declaration'];
        yield 'Elasticsearch' => ['Elasticsearch\Endpoints\AbstractEndpoint'];
    }

    public function testWithoutPermissionAllFilesAreLoadedAtOnce(): void
    {
        $script = str_replace('Nuevo5\Components\Autoload\DeferredFiles::allow();', '', self::START, $count);
        static::assertSame(1, $count);

        static::assertSame([[true, true]], $this->runScript($script . "\n\$result[] = \$loaded();"));
    }

    public function testPageFromTheCacheNeedsNone(): void
    {
        $directory = sys_get_temp_dir() . '/nuevo5-deferred-' . bin2hex(random_bytes(6));
        $groups = new CookieGroupCollection([new CookieGroupStruct(CookieGroupStruct::TECHNICAL, '', '', true)]);
        $headers = [
            'Cache-Control' => 'public, s-maxage=600',
            'Surrogate-Control' => 'content="ESI/1.0"',
            CookieRemoveHandler::COOKIE_CONFIG_KEY => '{"cookieNoteMode":1}',
            CookieRemoveHandler::COOKIE_GROUP_COLLECTION_KEY => base64_encode(serialize($groups)),
        ];
        foreach (['/page' => 'Page <esi:include src="/block" />', '/block' => 'and block'] as $path => $content) {
            $request = Request::create('http://localhost' . $path);
            $response = new Response($content, 200, $headers);
            (new Esi())->process($request, $response);
            (new Store($directory, [], true, ['utm_source']))->write($request, $response);
        }

        try {
            $result = $this->runScript(self::START . '$directory = ' . var_export($directory, true) . ';' . <<<'PHP'

                use Shopware\Components\HttpCache\AppCache;
                use Symfony\Component\HttpFoundation\Request;
                use Symfony\Component\HttpFoundation\Response;

                $kernel = new class implements Symfony\Component\HttpKernel\HttpKernelInterface {
                    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
                    {
                        throw new LogicException('Not from the cache');
                    }
                };
                $options = ['cache_dir' => $directory, 'cache_cookies' => [], 'lookup_optimization' => true, 'ignored_url_parameters' => ['utm_source']];
                foreach ([['GET', []], ['HEAD', []], ['GET', ['session-1' => 'a', 'foo' => 'b']]] as [$method, $cookies]) {
                    $response = (new AppCache($kernel, $options))->handle(Request::create('http://localhost/page?utm_source=x', $method, [], $cookies));
                    $result[] = [$response->getContent(), $response->headers->get(AppCache::STATE_HEADER), count($response->headers->getCookies())];
                }
                $result[] = $loaded();
                PHP);
        } finally {
            (new Filesystem())->remove($directory);
        }

        static::assertSame(['Page and block', 'hit', 0], $result[0]);
        static::assertSame('hit', $result[1][1]);
        static::assertSame(['Page and block', 'hit'], \array_slice($result[2], 0, 2));
        static::assertGreaterThan(0, $result[2][2], 'expires the cookies that are not allowed');
        static::assertSame([false, false], $result[3], 'A class is missing in DeferredFiles::CACHE_CLASSES');
    }

    public function testKernelCreatesItsBundlesWhenTheyAreNeeded(): void
    {
        $result = $this->runScript(self::START . <<<'PHP'

            $kernel = new Shopware\Kernel('production', false);
            $result[] = [class_exists(Shopware\Bundle\AttributeBundle\AttributeBundle::class, false), ...$loaded()];
            $result[] = $kernel->getConfig()['logger']['level'];
            $bundles = $kernel->getBundles();
            $result[] = count($bundles);
            $result[] = $kernel->getBundle(array_key_first($bundles)) === reset($bundles);
            PHP);

        static::assertSame([false, false, false], $result[0]);
        static::assertSame(Logger::ERROR, $result[1]);
        static::assertGreaterThan(10, $result[2]);
        static::assertTrue($result[3]);
    }

    /**
     * @return array<int, mixed>
     */
    private function runScript(string $script): array
    {
        $process = new PhpProcess($script . self::END, self::ROOT);
        $process->mustRun();

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }
}
