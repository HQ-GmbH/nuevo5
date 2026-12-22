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

namespace Shopware\Tests\Functional\AdminApi;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Nuevo5\AdminApi\NotFound\NotFoundAddress;
use Nuevo5\AdminApi\NotFound\NotFoundLog;
use Nuevo5\AdminApi\NotFound\NotFoundSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Routing\Context;
use Shopware\Components\Routing\Matchers\RewriteMatcher;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Pages that were not found in the Admin API: list, settings, redirects, limits (docs/backend/not-found-pages.md).
 */
class NotFoundPageApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const LIST = '/v1/not-found-pages';

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $this->connection->executeStatement('DELETE FROM ' . NotFoundLog::TABLE);
    }

    public function testRoutesNeedTheirPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('not-found-pages', ['id' => '1']);
    }

    public function testCountsOneAddressOnceInTenSeconds(): void
    {
        $now = new DateTimeImmutable('2026-06-01 10:00:00');
        $this->visit('/n5-alt', $now, '/von-hier');
        $this->visit('/N5-alt', $now->modify('+5 seconds'));
        $this->visit('/n5-alt', $now->modify('+20 seconds'));
        $this->visit('/n5-neu', $now);

        $this->signInWithPrivileges(['systeminfo' => ['read']]);
        $rows = $this->requestJson(200, 'GET', self::LIST)['data'];
        static::assertSame([['/n5-alt', 2, '/von-hier', true], ['/n5-neu', 1, null, true]], array_map(static fn (array $row): array => [$row['path'], $row['hits'], $row['referer'], $row['redirectable']], $rows));
        static::assertSame([$now->format(\DATE_ATOM), $now->modify('+20 seconds')->format(\DATE_ATOM)], [$rows[0]['firstSeenAt'], $rows[0]['lastSeenAt']]);
        static::assertCount(1, $this->requestJson(200, 'GET', self::LIST . '?q=neu&filter[redirected]=0&filter[shopId]=1')['data']);
        // As the list shows it
        static::assertSame(['/n5-neu'], array_column($this->requestJson(200, 'GET', self::LIST . '?q=' . urlencode('/n5-neu'))['data'], 'path'));
        $this->requestJson(403, 'DELETE', self::LIST);
    }

    public function testNoFloodOfNewAddresses(): void
    {
        $now = new DateTimeImmutable('2026-06-01 10:00:00');
        for ($i = 0; $i < NotFoundLog::MAX_NEW_PER_MINUTE + 5; ++$i) {
            $this->visit('/n5-' . $i, $now);
        }
        static::assertSame(NotFoundLog::MAX_NEW_PER_MINUTE, $this->log()->count());
        $this->visit('/n5-spaeter', $now->modify('+2 minutes'));
        static::assertSame(NotFoundLog::MAX_NEW_PER_MINUTE + 1, $this->log()->count());

        static::assertSame(NotFoundLog::MAX_NEW_PER_MINUTE, $this->log()->cleanUp(30, $now->modify('+30 days +1 minute')));
        static::assertSame(1, $this->log()->count());
    }

    public function testSettings(): void
    {
        $this->signIn();
        $overview = $this->requestJson(200, 'GET', self::LIST . '/overview');
        static::assertSame([false, 30, 0, NotFoundLog::MAX_ENTRIES], [$overview['active'], $overview['retentionDays'], $overview['entries'], $overview['maxEntries']]);
        $body = ['active' => true, 'retentionDays' => 14, 'changed' => $overview['changed']];
        $saved = $this->requestJson(200, 'PUT', self::LIST . '/settings', $body);
        static::assertSame([true, 14], [$saved['active'], $saved['retentionDays']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::LIST . '/settings', ['retentionDays' => 15] + $body)['code']);
        $errors = $this->requestJson(422, 'PUT', self::LIST . '/settings', ['active' => true, 'retentionDays' => 0, 'changed' => $saved['changed']])['errors'];
        static::assertSame(['retentionDays'], array_column($errors, 'field'));
        $this->requestJson(200, 'PUT', self::LIST . '/settings', ['active' => false, 'retentionDays' => 30, 'changed' => $saved['changed']]);
    }

    public function testRedirectsAnAddressThroughTheRouterOfTheShop(): void
    {
        $id = $this->visit('/n5-alter-artikel');
        $target = $this->connection->fetchAssociative("SELECT org_path, path FROM s_core_rewrite_urls WHERE subshopID = 1 AND main = 1 AND org_path LIKE 'sViewport=detail&sArticle=%' LIMIT 1");
        static::assertIsArray($target);
        $articleId = (int) substr((string) strrchr((string) $target['org_path'], '='), 1);
        $this->signIn();
        $path = self::LIST . '/' . $id . '/redirect';

        static::assertSame([['type', 'option'], ['targetId', 'required']], $this->errors($path, ['type' => 'url']));
        static::assertSame([['targetId', 'not_found']], $this->errors($path, ['type' => 'article', 'targetId' => 99999999]));
        $this->connection->insert('s_cms_static', ['description' => 'n5 test', 'html' => '', '`grouping`' => '', 'position' => 0, 'link' => '', 'target' => '', 'page_title' => '', 'meta_keywords' => '', 'meta_description' => '', 'parentID' => 0, 'tpl1variable' => '', 'tpl1path' => '', 'tpl2variable' => '', 'tpl2path' => '', 'tpl3variable' => '', 'tpl3path' => '', 'changed' => '2026-01-01 00:00:00']);
        $pageId = (int) $this->connection->lastInsertId();
        // The demo data can have the address of a deleted page with this id
        $this->connection->delete('s_core_rewrite_urls', ['org_path' => 'sViewport=custom&sCustom=' . $pageId]);
        static::assertSame([['targetId', 'no_address']], $this->errors($path, ['type' => 'shop-page', 'targetId' => $pageId]));

        $this->connection->update('s_cms_static', ['active' => 0], ['id' => $pageId]);
        static::assertSame([['targetId', 'inactive']], $this->errors($path, ['type' => 'shop-page', 'targetId' => $pageId]));

        $refreshed = [];
        $this->getContainer()->get('events')->addListener('Shopware_Plugins_HttpCache_InvalidateCacheId', static function (Enlight_Event_EventArgs $args) use (&$refreshed): void {
            $refreshed[] = $args->get('cacheId');
        });
        $entry = $this->requestJson(200, 'PUT', $path, ['type' => 'article', 'targetId' => $articleId]);
        // The page "not found" leaves the HTTP cache
        static::assertContains(NotFoundSubscriber::cacheId((string) NotFoundAddress::of('/n5-alter-artikel')?->hash(1)), $refreshed);
        static::assertSame([true, 'article', $articleId, $target['path'], true], [$entry['redirected'], $entry['redirect']['type'], $entry['redirect']['id'], $entry['redirect']['path'], $entry['redirect']['active']]);
        static::assertSame([(string) $articleId, true], $this->route('/n5-alter-artikel'));

        // Another target for the same address
        $categoryId = (int) $this->connection->fetchOne("SELECT c.id FROM s_categories c JOIN s_core_rewrite_urls u ON u.org_path = CONCAT('sViewport=cat&sCategory=', c.id) WHERE u.subshopID = 1 AND u.main = 1 AND c.active = 1 AND c.blog = 0 LIMIT 1");
        static::assertGreaterThan(0, $categoryId);
        static::assertSame(['category', $categoryId, true], array_values(array_intersect_key($this->requestJson(200, 'PUT', $path, ['type' => 'category', 'targetId' => $categoryId])['redirect'], ['type' => 1, 'id' => 1, 'active' => 1])));

        // The clean-up keeps it, and so does deleting everything else
        $this->log()->cleanUp(1, new DateTimeImmutable('+1 year'));
        $this->requestJson(204, 'DELETE', self::LIST);
        static::assertSame(1, $this->log()->count());

        $entry = $this->requestJson(200, 'DELETE', $path);
        static::assertSame([false, null], [$entry['redirected'], $entry['redirect']]);
        static::assertSame([null, false], $this->route('/n5-alter-artikel'));
        $this->requestJson(404, 'DELETE', $path);
        static::assertSame(['deleted' => 1], $this->requestJson(200, 'POST', self::LIST . '/delete', ['ids' => [$id]]));
        $this->requestJson(404, 'PUT', $path, ['type' => 'article', 'targetId' => $articleId]);
    }

    public function testRefusesAddressesOfRecordsAndIncompleteOnes(): void
    {
        $target = $this->connection->fetchAssociative("SELECT org_path, path FROM s_core_rewrite_urls WHERE subshopID = 1 AND main = 1 AND org_path LIKE 'sViewport=detail&sArticle=%' LIMIT 1");
        static::assertIsArray($target);
        $body = ['type' => 'article', 'targetId' => (int) substr((string) strrchr((string) $target['org_path'], '='), 1)];
        $this->signIn();
        // Visited while the article was inactive
        $taken = $this->visit('/' . $target['path']);
        static::assertSame('taken', $this->requestJson(409, 'PUT', self::LIST . '/' . $taken . '/redirect', $body)['code']);
        $incomplete = $this->visit('/n5/max@example.org');
        static::assertSame('incomplete', $this->requestJson(409, 'PUT', self::LIST . '/' . $incomplete . '/redirect', $body)['code']);

        // Also a former address, which would be lost otherwise
        $this->connection->insert('s_core_rewrite_urls', ['org_path' => $target['org_path'], 'path' => 'n5-frueher', 'main' => 0, 'subshopID' => 1]);
        $former = $this->visit('/n5-frueher');
        static::assertSame('taken', $this->requestJson(409, 'PUT', self::LIST . '/' . $former . '/redirect', $body)['code']);

        // Shopping worlds have addresses, too; the one of a deleted world is free
        $emotionId = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_emotion');
        static::assertGreaterThan(0, $emotionId);
        $this->connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=campaign&emotionId=' . $emotionId, 'path' => 'n5-welt', 'main' => 1, 'subshopID' => 1]);
        $world = $this->visit('/n5-welt');
        static::assertSame('taken', $this->requestJson(409, 'PUT', self::LIST . '/' . $world . '/redirect', $body)['code']);
        $this->connection->update('s_core_rewrite_urls', ['org_path' => 'sViewport=campaign&emotionId=99999999'], ['path' => 'n5-welt', 'subshopID' => 1]);
        static::assertTrue($this->requestJson(200, 'PUT', self::LIST . '/' . $world . '/redirect', $body)['redirect']['active']);

        // The address of a deleted article is free
        $this->connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=detail&sArticle=99999999', 'path' => 'n5-geloescht', 'main' => 1, 'subshopID' => 1]);
        $free = $this->visit('/n5-geloescht');
        static::assertTrue($this->requestJson(200, 'PUT', self::LIST . '/' . $free . '/redirect', $body)['redirect']['active']);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<array{0: mixed, 1: mixed}>
     */
    private function errors(string $path, array $body): array
    {
        return array_map(static fn (array $error): array => [$error['field'], $error['code']], array_values($this->requestJson(422, 'PUT', $path, $body)['errors']));
    }

    /**
     * @return array{0: string|null, 1: bool} article and whether the router redirects to its address
     */
    private function route(string $path): array
    {
        $context = Context::createFromShop($this->getContainer()->get('models')->getRepository(Shop::class)->getActiveDefault(), $this->getContainer()->get('config'));
        $match = $this->getContainer()->get(RewriteMatcher::class)->match($path, $context);

        return \is_array($match) ? [$match['sArticle'] ?? null, !empty($match['rewriteAlias'])] : [null, false];
    }

    private function visit(string $path, ?DateTimeImmutable $now = null, ?string $referer = null): int
    {
        $address = NotFoundAddress::of($path);
        static::assertNotNull($address);
        $this->log()->add(1, $address, $referer, $now ?? new DateTimeImmutable());

        return (int) $this->connection->fetchOne('SELECT id FROM ' . NotFoundLog::TABLE . ' WHERE address_hash = ?', [$address->hash(1)]);
    }

    private function log(): NotFoundLog
    {
        return new NotFoundLog($this->connection);
    }
}
