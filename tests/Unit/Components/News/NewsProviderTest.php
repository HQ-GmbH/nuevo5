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

namespace Shopware\Tests\Unit\Components\News;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Nuevo5\Components\News\NewsProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Components\HttpClient\GuzzleFactory;
use Shopware_Components_Config;
use Zend_Cache_Core;

#[AllowMockObjectsWithoutExpectations]
class NewsProviderTest extends TestCase
{
    private const FEED_URL = 'https://nuevo5.de/news/de.xml';

    /**
     * @var array<string, mixed>
     */
    private array $cacheStore = [];

    /**
     * @var array<string, int>
     */
    private array $cacheLifetimes = [];

    private int $requestCount = 0;

    /**
     * @var array<string, mixed>
     */
    private array $lastClientConfig = [];

    public function testParsesRssAndKeepsOnlyAllowedLinks(): void
    {
        $items = $this->createProvider([])->parseFeed($this->rss([
            ['<b>Release 1.0</b> &amp; mehr', 'https://nuevo5.de/news/release-1-0', 'Fri, 11 Dec 2026 10:00:00 +0000'],
            ['Fremder Link', 'https://example.org/phishing', 'Fri, 11 Dec 2026 10:00:00 +0000'],
            ['Unverschlüsselt', 'http://nuevo5.de/news/x', 'Fri, 11 Dec 2026 10:00:00 +0000'],
            ['Script', 'javascript:alert(1)', 'Fri, 11 Dec 2026 10:00:00 +0000'],
            ['Anderes GitHub-Repo', 'https://github.com/HQ-GmbH/nuevo5evil', 'Fri, 11 Dec 2026 10:00:00 +0000'],
            ['Projekt auf GitHub', 'https://github.com/HQ-GmbH/nuevo5/releases', 'Thu, 10 Dec 2026 10:00:00 +0000'],
            ['Ohne Datum', 'https://nuevo5.de/news/y', 'kein Datum'],
        ]));

        static::assertSame([
            [
                'title' => 'Release 1.0 & mehr',
                'link' => 'https://nuevo5.de/news/release-1-0',
                'linkHash' => md5('https://nuevo5.de/news/release-1-0'),
                'pubDate' => '2026-12-11T10:00:00',
            ],
            [
                'title' => 'Projekt auf GitHub',
                'link' => 'https://github.com/HQ-GmbH/nuevo5/releases',
                'linkHash' => md5('https://github.com/HQ-GmbH/nuevo5/releases'),
                'pubDate' => '2026-12-10T10:00:00',
            ],
        ], $items);
    }

    public function testExternalEntitiesAreNotResolved(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'n5news');
        static::assertIsString($secret);
        file_put_contents($secret, 'GEHEIM');

        $body = '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY xxe SYSTEM "file://' . $secret . '">]>'
            . '<rss version="2.0"><channel><item><title>A &xxe;</title><link>https://nuevo5.de/a</link>'
            . '<pubDate>Fri, 11 Dec 2026 10:00:00 +0000</pubDate></item></channel></rss>';

        $items = $this->createProvider([])->parseFeed($body);
        unlink($secret);

        foreach ($items as $item) {
            static::assertStringNotContainsString('GEHEIM', $item['title']);
        }
    }

    public function testRejectsInvalidAndOversizedFeeds(): void
    {
        $provider = $this->createProvider([]);

        static::assertSame([], $provider->parseFeed(''));
        static::assertSame([], $provider->parseFeed('<html>kein Feed'));
        static::assertSame([], $provider->parseFeed(str_repeat('x', 524289)));
    }

    public function testDisabledSettingShowsOnlyBundledNewsWithoutRequest(): void
    {
        $news = $this->createProvider([new Response(200, [], $this->rss([]))], false)->getNews('de');

        static::assertSame(0, $this->requestCount);
        static::assertNotEmpty($news);
        foreach ($news as $item) {
            static::assertStringStartsWith('https://github.com/HQ-GmbH/nuevo5/', $item['link']);
        }
    }

    public function testHosterCanDisableTheFeedInConfigPhp(): void
    {
        $provider = $this->createProvider([new Response(200, [], $this->rss([]))], true, ['enabled' => false]);

        static::assertFalse($provider->isRemoteFetchEnabled());
        $provider->getNews('de');
        static::assertSame(0, $this->requestCount);
    }

    public function testFeedIsFetchedOnceAndCachedForEightHours(): void
    {
        $provider = $this->createProvider([
            new Response(200, [], $this->rss([['Neu', 'https://nuevo5.de/news/neu', 'Sat, 12 Dec 2026 09:00:00 +0000']])),
        ]);

        $first = $provider->getNews('de');
        $second = $provider->getNews('de');

        static::assertSame(1, $this->requestCount);
        static::assertSame($first, $second);
        static::assertSame('Neu', $first[0]['title']);
        static::assertSame(28800, $this->cacheLifetimes['nuevo5_news_de']);
        static::assertFalse($this->lastClientConfig['allow_redirects']);
        static::assertSame('nuevo5', $this->lastClientConfig['headers']['User-Agent']);
    }

    public function testFailedRequestIsCachedAndFallsBackToBundledNews(): void
    {
        $provider = $this->createProvider([
            new ConnectException('timeout', new Request('GET', self::FEED_URL)),
        ]);

        $first = $provider->getNews('de');
        $provider->getNews('de');

        static::assertSame(1, $this->requestCount);
        static::assertSame([], $this->cacheStore['nuevo5_news_de']);
        static::assertNotEmpty($first);
    }

    public function testErrorStatusIsTreatedAsNoNews(): void
    {
        $this->createProvider([new Response(500, [], $this->rss([['X', 'https://nuevo5.de/x', 'Sat, 12 Dec 2026 09:00:00 +0000']]))])
            ->getNews('en');

        static::assertSame([], $this->cacheStore['nuevo5_news_en']);
    }

    public function testFeedUrlOutsideTheProjectIsNotRequested(): void
    {
        $this->createProvider([new Response(200, [], $this->rss([]))], true, ['urls' => ['de' => 'http://example.org/feed']])
            ->getNews('de');

        static::assertSame(0, $this->requestCount);
    }

    /**
     * @param list<Response|ConnectException>                                                                                 $responses
     * @param array{enabled?: bool, urls?: array<string, string>, cache_lifetime?: int, timeout?: int, connect_timeout?: int} $options
     */
    private function createProvider(array $responses, bool $settingEnabled = true, array $options = []): NewsProvider
    {
        $mockHandler = new MockHandler($responses);
        $handler = HandlerStack::create(function ($request, $requestOptions) use ($mockHandler) {
            ++$this->requestCount;

            return $mockHandler($request, $requestOptions);
        });

        /** @var GuzzleFactory&MockObject $factory */
        $factory = static::createStub(GuzzleFactory::class);
        $factory->method('createClient')->willReturnCallback(function (array $config) use ($handler): Client {
            $this->lastClientConfig = $config;

            return new Client(array_merge($config, ['handler' => $handler]));
        });

        /** @var Zend_Cache_Core&MockObject $cache */
        $cache = static::createStub(Zend_Cache_Core::class);
        $cache->method('load')->willReturnCallback(function (string $id) {
            return $this->cacheStore[$id] ?? false;
        });
        $cache->method('save')->willReturnCallback(function ($data, string $id, array $tags, int $lifetime): bool {
            $this->cacheStore[$id] = $data;
            $this->cacheLifetimes[$id] = $lifetime;

            return true;
        });

        /** @var Shopware_Components_Config&MockObject $config */
        $config = $this->createMock(Shopware_Components_Config::class);
        $config->method('get')->willReturnMap([[NewsProvider::CONFIG_ELEMENT, true, $settingEnabled]]);

        return new NewsProvider($factory, $cache, $config, array_merge([
            'enabled' => true,
            'urls' => ['de' => self::FEED_URL, 'en' => 'https://nuevo5.de/news/en.xml'],
            'cache_lifetime' => 28800,
        ], $options));
    }

    /**
     * @param list<array{0: string, 1: string, 2: string}> $items
     */
    private function rss(array $items): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>nuevo5</title>';
        foreach ($items as [$title, $link, $date]) {
            $xml .= '<item><title>' . htmlspecialchars($title, ENT_XML1) . '</title><link>' . htmlspecialchars($link, ENT_XML1)
                . '</link><pubDate>' . $date . '</pubDate></item>';
        }

        return $xml . '</channel></rss>';
    }
}
