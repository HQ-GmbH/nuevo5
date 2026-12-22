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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Security\BackendSessionManager;
use Nuevo5\Components\ArticlePreview\ArticlePreviewService;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware_Components_Auth;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Translations, SEO and preview link of the article page (C3c10) through the Admin API (docs/admin-api/articles.md).
 * The shop side of the preview is tested in ArticlePreviewControllerTest.
 */
class ArticleTranslationApiTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private AdminApiHandler $handler;

    private Connection $connection;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $container = $this->getContainer();
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        $this->handler = $container->get(AdminApiHandler::class);
        $this->connection = $container->get(Connection::class);
        $this->marker = 'n5t' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $container = $this->getContainer();
        if ($container->initialized('auth')) {
            $container->get('auth')->clearIdentity();
        }
        $container->reset('auth');
        $container->reset('backendsession');
        Shopware_Components_Auth::resetInstance();
        parent::tearDown();
    }

    public function testArticleTranslationIsSavedThroughTheComponent(): void
    {
        $shopId = $this->languageShop();
        $id = $this->createArticle();
        $linkId = (int) $this->connection->fetchOne('SELECT id FROM s_articles_information WHERE articleID = ?', [$id]);
        $translation = $this->getContainer()->get(Shopware_Components_Translation::class);
        // Content of another form or plugin stays in the stored translation
        $translation->write($shopId, 'article', $id, ['name' => 'Old', '__attribute_n5_plugin_field' => 'kept']);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $overview = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations', $cookies));
        static::assertNotContains(1, array_column($overview['shops'], 'id'), 'the default shop holds the original');
        $shop = array_values(array_filter($overview['shops'], static fn (array $row): bool => $row['id'] === $shopId))[0] ?? null;
        static::assertIsArray($shop);
        static::assertTrue($shop['translated']);
        static::assertSame(1, $shop['mainId']);
        static::assertContains('nuevo5_gpsr_warnings', array_column($overview['attributes'], 'name'), 'translatable free text field');

        $detail = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies));
        static::assertSame(['original' => 'Hut ' . $this->marker, 'value' => 'Old'], $detail['values']['name']);
        static::assertSame([['id' => $linkId, 'original' => 'Anleitung', 'value' => null]], $detail['links']);

        $this->connection->executeStatement("UPDATE s_articles SET changetime = '2020-01-01 00:00:00' WHERE id = ?", [$id]);
        $changed = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies))['changed'];
        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, [
            'changed' => $changed,
            'values' => ['name' => 'x', 'price' => '3'],
            'attributes' => ['n5_unknown' => 'x'],
            'links' => [['id' => $linkId + 1000, 'value' => 'x']],
        ]);
        static::assertSame(422, $invalid->getStatusCode(), (string) $invalid->getContent());
        $errors = $this->decode($invalid)['errors'];
        static::assertContains(['field' => 'values.price', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'attributes.n5_unknown', 'code' => 'unknown'], $errors);
        static::assertContains(['field' => 'links.0.id', 'code' => 'not_found'], $errors);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, [
            'changed' => $changed,
            'values' => ['name' => 'Sun hat', 'metaTitle' => 'Sun hat | Shop', 'keywords' => ''],
            'attributes' => ['nuevo5_gpsr_warnings' => 'Keep away from fire.'],
            'links' => [['id' => $linkId, 'value' => 'Manual']],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertNotSame($changed, $saved['changed'], 'saving sets the time of the change');
        static::assertSame('Sun hat', $saved['values']['name']['value']);
        static::assertSame('Keep away from fire.', $saved['attributes']['nuevo5_gpsr_warnings']['value']);
        static::assertSame('Manual', $saved['links'][0]['value']);

        $stored = $translation->read($shopId, 'article', $id);
        static::assertSame('Sun hat', $stored['name']);
        static::assertSame('kept', $stored['__attribute_n5_plugin_field']);
        static::assertSame('Keep away from fire.', $stored['__attribute_nuevo5_gpsr_warnings']);
        static::assertArrayNotHasKey('keywords', $stored);
        static::assertSame('Manual', $translation->read($shopId, 'link', $linkId)['description'] ?? null);
        static::assertSame('Sun hat', $this->connection->fetchOne('SELECT name FROM s_articles_translations WHERE articleID = ? AND languageID = ?', [$id, $shopId]), 'search table of the core');

        // Removing a field
        $response = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, [
            'changed' => $saved['changed'],
            'values' => ['metaTitle' => null],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertNull($this->decode($response)['values']['metaTitle']['value']);
        static::assertSame('Sun hat', $this->decode($response)['values']['name']['value']);

        // Emojis would make the stored translation unreadable
        $emoji = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, [
            'changed' => $this->decode($response)['changed'],
            'values' => ['name' => "Sun \u{2600}\u{1F31E}"],
            'links' => [['id' => $linkId, 'value' => "\u{1F4D8}"]],
        ]);
        static::assertSame(422, $emoji->getStatusCode());
        static::assertSame(['values.name' => 'characters', 'links.0.value' => 'characters'], array_column($this->decode($emoji)['errors'], 'code', 'field'));

        // Stale "changed", default shop, unknown shop
        $stale = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, ['changed' => '2000-01-01 00:00:00', 'values' => ['name' => 'x']]);
        static::assertSame(409, $stale->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/articles/' . $id . '/translations/1', $cookies)->getStatusCode());
        static::assertSame(404, $this->request('GET', '/v1/articles/' . $id . '/translations/999999', $cookies)->getStatusCode());
    }

    public function testVariantTexts(): void
    {
        $shopId = $this->languageShop();
        $id = $this->createArticle();
        // A second variant as test data; the variants themselves are not part of this step
        $this->connection->insert('s_articles_details', [
            'articleID' => $id,
            'ordernumber' => $this->marker . '-red',
            'additionaltext' => 'rot',
            'kind' => 2,
            'active' => 1,
            'position' => 1,
        ]);
        $variantId = (int) $this->connection->lastInsertId();
        $mainId = (int) $this->connection->fetchOne('SELECT main_detail_id FROM s_articles WHERE id = ?', [$id]);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $list = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations/' . $shopId . '/variants', $cookies));
        static::assertSame([$variantId], array_column($list['data'], 'id'), 'without the main variant');
        static::assertSame(['original' => 'rot', 'value' => null], $list['data'][0]['fields']['additionalText']);

        $changed = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations', $cookies))['changed'];
        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/variants', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], [
            'changed' => $changed,
            'variants' => [['id' => $mainId, 'values' => ['additionalText' => 'x']]],
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertContains(['field' => 'variants.0.id', 'code' => 'not_found'], $this->decode($invalid)['errors']);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/variants', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], [
            'changed' => $changed,
            'variants' => [['id' => $variantId, 'values' => ['additionalText' => 'red', 'shippingTime' => '3 days']]],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        static::assertSame(1, $this->decode($response)['saved']);
        $stored = $this->getContainer()->get(Shopware_Components_Translation::class)->read($shopId, 'variant', $variantId);
        // The core component stores the keys in its own order: compare the values, not the order
        static::assertSame('red', $stored['additionalText'] ?? null);
        static::assertSame('3 days', $stored['shippingTime'] ?? null);
    }

    public function testImageTitlesAndFreeTextFieldsOfVariants(): void
    {
        $shopId = $this->languageShop();
        $id = $this->createArticle();
        // An image and a second variant as test data; images and variants themselves are not part of this step
        $this->connection->insert('s_articles_img', [
            'articleID' => $id,
            'img' => $this->marker,
            'main' => 1,
            'description' => 'Hut von vorn',
            'position' => 1,
            'width' => 0,
            'height' => 0,
            'relations' => '',
            'extension' => 'jpg',
        ]);
        $imageId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_details', ['articleID' => $id, 'ordernumber' => $this->marker . '-red', 'kind' => 2, 'active' => 1, 'position' => 1]);
        $variantId = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_articles_attributes', ['articledetailsID' => $variantId, 'nuevo5_gpsr_warnings' => 'Nicht ins Feuer.']);
        $translation = $this->getContainer()->get(Shopware_Components_Translation::class);
        // Content of other forms or plugins stays in the stored translations
        $translation->write($shopId, 'articleimage', $imageId, ['__attribute_n5_plugin_field' => 'kept']);
        $translation->write($shopId, 'variant', $variantId, ['additionalText' => 'red']);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $detail = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies));
        static::assertSame([['id' => $imageId, 'file' => $this->marker . '.jpg', 'main' => true, 'original' => 'Hut von vorn', 'value' => null]], $detail['images']);
        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, [
            'changed' => $detail['changed'],
            'images' => [['id' => $imageId + 1000, 'value' => 'x']],
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertContains(['field' => 'images.0.id', 'code' => 'not_found'], $this->decode($invalid)['errors']);
        $response = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId, $cookies, $writing, [
            'changed' => $detail['changed'],
            'images' => [['id' => $imageId, 'value' => 'Hat from the front']],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame('Hat from the front', $saved['images'][0]['value']);
        $stored = $translation->read($shopId, 'articleimage', $imageId);
        static::assertSame('Hat from the front', $stored['description'] ?? null);
        static::assertSame('kept', $stored['__attribute_n5_plugin_field'] ?? null);

        $list = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations/' . $shopId . '/variants', $cookies));
        static::assertSame(['original' => 'Nicht ins Feuer.', 'value' => null], $list['data'][0]['attributes']['nuevo5_gpsr_warnings'] ?? null);
        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/variants', $cookies, $writing, [
            'changed' => $saved['changed'],
            'variants' => [['id' => $variantId, 'attributes' => ['n5_unknown' => 'x']]],
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertContains(['field' => 'variants.0.attributes.n5_unknown', 'code' => 'unknown'], $this->decode($invalid)['errors']);
        $response = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/variants', $cookies, $writing, [
            'changed' => $saved['changed'],
            'variants' => [['id' => $variantId, 'attributes' => ['nuevo5_gpsr_warnings' => 'Keep away from fire.']]],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $stored = $translation->read($shopId, 'variant', $variantId);
        static::assertSame('Keep away from fire.', $stored['__attribute_nuevo5_gpsr_warnings'] ?? null);
        static::assertSame('red', $stored['additionalText'] ?? null, 'the texts of the variant stay');
    }

    public function testConfiguratorGroupsAndOptionsOfTheArticle(): void
    {
        $shopId = $this->languageShop();
        $id = $this->createArticle();
        $other = $this->createArticle('-2');
        // Configurator as test data: one group with two options used by both articles, one option of another set
        $this->connection->insert('s_article_configurator_groups', ['name' => 'Farbe ' . $this->marker, 'description' => 'Farbe des Huts', 'position' => 1]);
        $groupId = (int) $this->connection->lastInsertId();
        $optionIds = [];
        foreach (['rot', 'blau', 'grün'] as $position => $name) {
            $this->connection->insert('s_article_configurator_options', ['group_id' => $groupId, 'name' => $name, 'position' => $position]);
            $optionIds[] = (int) $this->connection->lastInsertId();
        }
        $setIds = [];
        foreach ([$id, $other] as $article) {
            $this->connection->insert('s_article_configurator_sets', ['name' => 'Set ' . $this->marker . '-' . $article, 'public' => 0, 'type' => 0]);
            $setId = (int) $this->connection->lastInsertId();
            $setIds[] = $setId;
            $this->connection->insert('s_article_configurator_set_group_relations', ['set_id' => $setId, 'group_id' => $groupId]);
            $this->connection->executeStatement('UPDATE s_articles SET configurator_set_id = ? WHERE id = ?', [$setId, $article]);
        }
        foreach ([$optionIds[0], $optionIds[1]] as $optionId) {
            $this->connection->insert('s_article_configurator_set_option_relations', ['set_id' => $setIds[0], 'option_id' => $optionId]);
        }
        $this->connection->insert('s_article_configurator_set_option_relations', ['set_id' => $setIds[1], 'option_id' => $optionIds[2]]);
        $translation = $this->getContainer()->get(Shopware_Components_Translation::class);
        $translation->write($shopId, 'configuratorgroup', $groupId, ['name' => 'Colour', '__attribute_n5_plugin_field' => 'kept']);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $writing = ['HTTP_X_CSRF_TOKEN' => $csrf];

        $configurator = $this->decode($this->request('GET', '/v1/articles/' . $id . '/translations/' . $shopId . '/configurator', $cookies));
        static::assertCount(1, $configurator['groups']);
        $group = $configurator['groups'][0];
        static::assertSame($groupId, $group['id']);
        static::assertSame(2, $group['articles'], 'the group is used by two articles');
        static::assertSame(['original' => 'Farbe ' . $this->marker, 'value' => 'Colour'], $group['fields']['name']);
        static::assertSame(['original' => 'Farbe des Huts', 'value' => null], $group['fields']['description']);
        static::assertSame([$optionIds[0], $optionIds[1]], array_column($group['options'], 'id'), 'only the options of the article');

        $invalid = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/configurator', $cookies, $writing, [
            'changed' => $configurator['changed'],
            'options' => [['id' => $optionIds[2], 'values' => ['name' => 'green']]],
        ]);
        static::assertSame(422, $invalid->getStatusCode());
        static::assertContains(['field' => 'options.0.id', 'code' => 'not_found'], $this->decode($invalid)['errors']);

        $response = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/configurator', $cookies, $writing, [
            'changed' => $configurator['changed'],
            'groups' => [['id' => $groupId, 'values' => ['description' => 'Colour of the hat']]],
            'options' => [['id' => $optionIds[0], 'values' => ['name' => 'red']]],
        ]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $saved = $this->decode($response);
        static::assertSame('Colour of the hat', $saved['groups'][0]['fields']['description']['value']);
        static::assertSame('red', $saved['groups'][0]['options'][0]['fields']['name']['value']);
        $stored = $translation->read($shopId, 'configuratorgroup', $groupId);
        static::assertSame('Colour', $stored['name'] ?? null);
        static::assertSame('Colour of the hat', $stored['description'] ?? null);
        static::assertSame('kept', $stored['__attribute_n5_plugin_field'] ?? null);
        static::assertSame('red', $translation->read($shopId, 'configuratoroption', $optionIds[0])['name'] ?? null);

        $stale = $this->request('PUT', '/v1/articles/' . $id . '/translations/' . $shopId . '/configurator', $cookies, $writing, [
            'changed' => '2000-01-01 00:00:00',
            'options' => [['id' => $optionIds[0], 'values' => ['name' => 'x']]],
        ]);
        static::assertSame(409, $stale->getStatusCode());
    }

    public function testSeoAndPreviewLink(): void
    {
        $shopId = $this->languageShop();
        $id = $this->createArticle();
        $this->connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=detail&sArticle=' . $id, 'path' => $this->marker . '/hut', 'main' => 1, 'subshopID' => 1]);
        $this->getContainer()->get(Shopware_Components_Translation::class)->write($shopId, 'article', $id, ['name' => 'Sun hat']);

        $csrf = $this->login();
        $cookies = $this->sessionCookie();
        $seo = $this->decode($this->request('GET', '/v1/articles/' . $id . '/seo', $cookies));
        static::assertTrue($seo['active']);
        static::assertTrue($seo['canPreview']);
        $default = $seo['shops'][0];
        static::assertTrue($default['default']);
        static::assertSame($this->marker . '/hut', $default['urls'][0]['path']);
        static::assertTrue($default['urls'][0]['main']);
        static::assertStringEndsWith('/' . $this->marker . '/hut', $default['urls'][0]['url']);
        static::assertSame(['value' => 'Hut ' . $this->marker, 'source' => 'original'], $default['texts']['name']);
        $language = array_values(array_filter($seo['shops'], static fn (array $row): bool => $row['id'] === $shopId))[0] ?? null;
        static::assertIsArray($language);
        static::assertSame(['value' => 'Sun hat', 'source' => 'translation'], $language['texts']['name']);
        static::assertSame(['value' => 'Mützen und Hüte', 'source' => 'original'], $language['texts']['metaTitle']);

        $response = $this->request('POST', '/v1/articles/' . $id . '/preview', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['shopId' => $shopId]);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $link = $this->decode($response);
        static::assertSame(ArticlePreviewService::TTL, $link['expiresIn']);
        static::assertSame($shopId, $link['shop']['id']);
        $url = parse_url($link['url']);
        static::assertIsArray($url);
        static::assertStringEndsWith('/articlepreview', $url['path'] ?? '');
        parse_str($url['query'] ?? '', $query);
        static::assertSame((string) $id, $query['articleId'] ?? null);
        static::assertSame((string) $shopId, $query['__shop'] ?? null);
        $token = $query['token'] ?? null;
        static::assertIsString($token);
        static::assertTrue(ArticlePreviewService::looksLikeToken($token));
        $data = $this->connection->fetchOne('SELECT data FROM s_core_optin WHERE type = ? AND hash = ?', [ArticlePreviewService::OPTIN_TYPE, ArticlePreviewService::hash($token)]);
        static::assertIsString($data, 'only the hash is stored');
        $grant = json_decode($data, true);
        static::assertIsArray($grant);
        static::assertSame($id, $grant['articleId']);
        static::assertSame($shopId, $grant['shopId']);
        $log = $this->connection->fetchAssociative('SELECT text, user FROM s_core_log WHERE `key` = ? ORDER BY id DESC LIMIT 1', [ArticlePreviewService::LOG_KEY]);
        static::assertIsArray($log, 'the backend log holds the preview');
        static::assertStringStartsWith('link issued: article ' . $id . ' (' . $this->marker . '-main), shop ' . $shopId . ', backend user ', (string) $log['text']);
        static::assertStringNotContainsString($token, (string) $log['text']);

        $unknownShop = $this->request('POST', '/v1/articles/' . $id . '/preview', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], ['shopId' => 999999]);
        static::assertSame(422, $unknownShop->getStatusCode());
        static::assertSame(404, $this->request('POST', '/v1/articles/999999999/preview', $cookies, ['HTTP_X_CSRF_TOKEN' => $csrf], [])->getStatusCode());
    }

    /**
     * A language shop of the default shop for the test.
     */
    private function languageShop(): int
    {
        $this->connection->insert('s_core_shops', [
            'main_id' => 1,
            'name' => $this->marker . ' English',
            'position' => 5,
            'base_url' => '/' . $this->marker,
            'hosts' => '',
            'secure' => 0,
            'category_id' => 3,
            'locale_id' => (int) $this->connection->fetchOne("SELECT id FROM s_core_locales WHERE locale = 'en_GB'"),
            'currency_id' => 1,
            'customer_group_id' => 1,
            'customer_scope' => 0,
            '`default`' => 0,
            'active' => 1,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function createArticle(string $suffix = ''): int
    {
        $resource = $this->getContainer()->get('shopware.api.article');
        static::assertInstanceOf(ArticleResource::class, $resource);

        return $resource->create([
            'name' => 'Hut ' . $this->marker,
            'metaTitle' => 'Mützen und Hüte',
            'active' => true,
            'taxId' => 1,
            'supplier' => $this->marker . ' Hersteller',
            'links' => [['name' => 'Anleitung', 'link' => 'https://example.org/anleitung']],
            'mainDetail' => [
                'number' => $this->marker . $suffix . '-main',
                'inStock' => 5,
                'prices' => [['customerGroupKey' => 'EK', 'price' => 119]],
            ],
        ])->getId();
    }

    private function login(): string
    {
        $response = $this->request('POST', '/v1/auth/login', [], [], ['username' => 'demo', 'password' => 'demo']);
        static::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $csrf = $this->decode($response)['csrfToken'];
        static::assertIsString($csrf);

        return $csrf;
    }

    /**
     * @param array<string, string>     $cookies
     * @param array<string, string>     $server
     * @param array<string, mixed>|null $json
     */
    private function request(string $method, string $path, array $cookies = [], array $server = [], ?array $json = null): Response
    {
        $server += ['CONTENT_TYPE' => 'application/json'];
        if ($method !== 'GET') {
            $server += ['HTTP_ORIGIN' => 'http://localhost'];
        }

        return $this->handler->handle(Request::create('/admin-api' . $path, $method, [], $cookies, [], $server, $json !== null ? (string) json_encode($json) : null));
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookie(): array
    {
        $session = $this->getContainer()->get('backendsession');

        return [BackendSessionManager::SESSION_NAME => str_pad($session->getId(), 26, '0')];
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $data = json_decode((string) $response->getContent(), true);
        static::assertIsArray($data);

        return $data;
    }
}
