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

namespace Nuevo5\Components\News;

use DateTimeImmutable;
use Exception;
use Shopware\Components\CacheManager;
use Shopware\Components\HttpClient\GuzzleFactory;
use Shopware_Components_Config;
use SimpleXMLElement;
use Throwable;
use Zend_Cache_Core;

/**
 * News for the backend dashboard widget "nuevo5 News".
 *
 * The news shipped with the release (bundled-news.json) are always shown. If the operator has not disabled
 * the setting "nuevo5NewsFetch" (Settings > Basic settings > System > Backend) and the hoster has not disabled
 * the feed in config.php ('nuevo5_news' => ['enabled' => false]), the RSS 2.0 feed of the project is fetched
 * in addition: at most once per cache lifetime (default 8 hours) and language, only when a backend user opens
 * the dashboard, without query parameters, cookies or identifiers. Failed requests are cached as well, so
 * an unreachable server does not slow down every dashboard request.
 */
class NewsProvider
{
    public const CONFIG_ELEMENT = 'nuevo5NewsFetch';

    private const CACHE_ID_PREFIX = 'nuevo5_news_';

    private const MAX_BODY_BYTES = 524288;

    private const MAX_TITLE_LENGTH = 200;

    /**
     * Hosts the feed may link to. Other links are dropped, so a manipulated feed cannot send the
     * backend user to arbitrary pages.
     */
    private const ALLOWED_LINK_HOSTS = ['nuevo5.de', 'www.nuevo5.de', 'github.com'];

    private GuzzleFactory $guzzleFactory;

    private Zend_Cache_Core $cache;

    private Shopware_Components_Config $config;

    /**
     * @var array{enabled?: bool, urls?: array<string, string>, cache_lifetime?: int, timeout?: int, connect_timeout?: int}
     */
    private array $options;

    private string $bundledNewsFile;

    /**
     * @param array{enabled?: bool, urls?: array<string, string>, cache_lifetime?: int, timeout?: int, connect_timeout?: int} $options
     */
    public function __construct(
        GuzzleFactory $guzzleFactory,
        Zend_Cache_Core $cache,
        Shopware_Components_Config $config,
        array $options,
        ?string $bundledNewsFile = null
    ) {
        $this->guzzleFactory = $guzzleFactory;
        $this->cache = $cache;
        $this->config = $config;
        $this->options = $options;
        $this->bundledNewsFile = $bundledNewsFile ?? __DIR__ . '/bundled-news.json';
    }

    /**
     * @return list<array{title: string, link: string, linkHash: string, pubDate: string}>
     */
    public function getNews(string $language, int $limit = 5): array
    {
        $language = $language === 'de' ? 'de' : 'en';

        $news = array_merge($this->getRemoteNews($language), $this->getBundledNews($language));

        $unique = [];
        foreach ($news as $item) {
            $unique[$item['linkHash'] . $item['title']] ??= $item;
        }
        $news = array_values($unique);

        usort($news, static function (array $a, array $b): int {
            return strcmp($b['pubDate'], $a['pubDate']);
        });

        return \array_slice($news, 0, max(1, $limit));
    }

    public function isRemoteFetchEnabled(): bool
    {
        if (($this->options['enabled'] ?? true) === false) {
            return false;
        }

        return (bool) $this->config->get(self::CONFIG_ELEMENT, true);
    }

    /**
     * Parses an RSS 2.0 document. Public for tests.
     *
     * @return list<array{title: string, link: string, linkHash: string, pubDate: string}>
     */
    public function parseFeed(string $body): array
    {
        if ($body === '' || \strlen($body) > self::MAX_BODY_BYTES) {
            return [];
        }

        $previous = libxml_use_internal_errors(true);
        try {
            // No LIBXML_NOENT: external entities are not substituted; LIBXML_NONET forbids any network access.
            $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$xml instanceof SimpleXMLElement || !isset($xml->channel->item)) {
            return [];
        }

        $result = [];
        foreach ($xml->channel->item as $item) {
            $entry = $this->normalizeItem((string) $item->title, (string) $item->link, (string) $item->pubDate);
            if ($entry !== null) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /**
     * @return list<array{title: string, link: string, linkHash: string, pubDate: string}>
     */
    private function getRemoteNews(string $language): array
    {
        if (!$this->isRemoteFetchEnabled()) {
            return [];
        }

        $url = $this->options['urls'][$language] ?? '';
        if (!$this->isAllowedUrl($url)) {
            return [];
        }

        $cacheId = self::CACHE_ID_PREFIX . $language;
        $cached = $this->cache->load($cacheId);
        if (\is_array($cached)) {
            $result = [];
            foreach ($cached as $item) {
                if (\is_array($item)) {
                    $entry = $this->normalizeItem((string) ($item['title'] ?? ''), (string) ($item['link'] ?? ''), (string) ($item['pubDate'] ?? ''));
                    if ($entry !== null) {
                        $result[] = $entry;
                    }
                }
            }

            return $result;
        }

        $news = $this->fetch($url);
        $this->cache->save($news, $cacheId, [CacheManager::ITEM_TAG_CONFIG], (int) ($this->options['cache_lifetime'] ?? 28800));

        return $news;
    }

    /**
     * @return list<array{title: string, link: string, linkHash: string, pubDate: string}>
     */
    private function fetch(string $url): array
    {
        try {
            $client = $this->guzzleFactory->createClient([
                'timeout' => (int) ($this->options['timeout'] ?? 5),
                'connect_timeout' => (int) ($this->options['connect_timeout'] ?? 3),
                'allow_redirects' => false,
                'http_errors' => false,
                'stream' => true,
                'headers' => [
                    'User-Agent' => 'nuevo5',
                    'Accept' => 'application/rss+xml, application/xml;q=0.9',
                ],
            ]);
            $response = $client->request('GET', $url);
            if ($response->getStatusCode() !== 200) {
                return [];
            }

            $body = $response->getBody()->read(self::MAX_BODY_BYTES + 1);
        } catch (Throwable $e) {
            return [];
        }

        return $this->parseFeed($body);
    }

    /**
     * @return list<array{title: string, link: string, linkHash: string, pubDate: string}>
     */
    private function getBundledNews(string $language): array
    {
        if (!is_file($this->bundledNewsFile)) {
            return [];
        }

        try {
            $data = json_decode((string) file_get_contents($this->bundledNewsFile), true, 8, JSON_THROW_ON_ERROR);
        } catch (Exception $e) {
            return [];
        }

        $result = [];
        foreach (\is_array($data) ? $data : [] as $item) {
            if (!\is_array($item)) {
                continue;
            }
            $entry = $this->normalizeItem(
                (string) ($item['title'][$language] ?? $item['title']['en'] ?? ''),
                (string) ($item['link'] ?? ''),
                (string) ($item['pubDate'] ?? '')
            );
            if ($entry !== null) {
                $result[] = $entry;
            }
        }

        return $result;
    }

    /**
     * @return array{title: string, link: string, linkHash: string, pubDate: string}|null
     */
    private function normalizeItem(string $title, string $link, string $pubDate): ?array
    {
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '');
        $link = trim($link);

        if ($title === '' || !$this->isAllowedUrl($link)) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($pubDate);
        } catch (Exception $e) {
            return null;
        }

        return [
            'title' => mb_substr($title, 0, self::MAX_TITLE_LENGTH),
            'link' => $link,
            'linkHash' => md5($link),
            'pubDate' => $date->format('Y-m-d\TH:i:s'),
        ];
    }

    private function isAllowedUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (!\is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');
        if ($host === 'github.com') {
            return preg_match('#^/HQ-GmbH/nuevo5(/|$)#', $parts['path'] ?? '') === 1;
        }

        return \in_array($host, self::ALLOWED_LINK_HOSTS, true);
    }
}
