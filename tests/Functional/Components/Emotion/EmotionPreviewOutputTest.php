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

namespace Shopware\Tests\Functional\Components\Emotion;

use Enlight_Components_Test_Controller_TestCase;
use Nuevo5\Components\Emotion\AutofillConfig;
use Nuevo5\Components\Emotion\EmotionAutofill;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\Emotion\LandingPage;
use Shopware\Tests\Functional\AdminApi\AdminApiRequestTrait;

/**
 * What the shop shows of the preview of a shopping world: the same as of the saved one, but only with the secret.
 */
class EmotionPreviewOutputTest extends Enlight_Components_Test_Controller_TestCase
{
    use AdminApiRequestTrait;

    public function testAPreviewWithoutAChangeLooksLikeTheShoppingWorld(): void
    {
        $ids = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE preview_id IS NULL ORDER BY id'));
        static::assertNotSame([], $ids);
        foreach ($ids as $id) {
            $emotion = $this->read($id);
            [$previewId, $secret] = $this->preview($id, array_intersect_key($emotion, ['settings' => true, 'attributes' => true, 'elements' => true]));
            // Opening pages writes missing SEO addresses, which then appear in the next page
            $this->html('/widgets/emotion/index/emotionId/' . $id);
            $expected = $this->html('/widgets/emotion/index/emotionId/' . $id);
            static::assertNotSame('', trim($expected));
            static::assertSame($expected, $this->html('/widgets/emotion/index/emotionId/' . $previewId . '/secret/' . $secret), 'Shopping world ' . $id);
        }
    }

    public function testNeedsTheSecret(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL');
        [$previewId, $secret] = $this->preview($id, []);
        $url = '/widgets/emotion/index/emotionId/' . $previewId;
        static::assertStringContainsString('emotion--container', $this->html($url . '/secret/' . $secret));
        $this->assertNotStored();
        foreach (['', '/secret/', '/secret/' . strrev($secret), '/secret/' . $secret . 'x', '?secret[]=' . $secret] as $wrong) {
            static::assertStringNotContainsString('emotion--container', $this->html($url . $wrong), $wrong);
            $this->assertNotStored();
        }
        // Expired, but not deleted yet
        $modified = (string) $this->connection->fetchOne('SELECT modified FROM s_emotion WHERE id = ?', [$previewId]);
        $this->connection->update('s_emotion', ['modified' => date('Y-m-d H:i:s', time() - EmotionAutofill::PREVIEW_LIFETIME - 60)], ['id' => $previewId]);
        static::assertStringNotContainsString('emotion--container', $this->html($url . '/secret/' . $secret));
        $this->connection->update('s_emotion', ['modified' => $modified], ['id' => $previewId]);
        static::assertStringContainsString('emotion--container', $this->html($url . '/secret/' . $secret));
        $this->connection->update('s_emotion', ['preview_secret' => null], ['id' => $previewId]);
        static::assertStringNotContainsString('emotion--container', $this->html($url));
        static::assertStringNotContainsString('emotion--container', $this->html($url . '/secret/'));

        // The page around it names the secret of the address, the device and nothing else
        $page = $this->html('/widgets/emotion/preview/?emotionId=' . $previewId . '&secret=' . $secret);
        $this->assertNotStored();
        static::assertStringContainsString($secret, $page);
        static::assertStringNotContainsString('emotion--container', $page);
    }

    public function testShowsTheFilledAreasOfTheDraft(): void
    {
        $categoryId = (int) $this->connection->fetchOne('SELECT categoryID FROM s_articles_categories_ro GROUP BY categoryID ORDER BY COUNT(*) DESC, categoryID LIMIT 1');
        $this->connection->insert('s_emotion', [
            'name' => 'N5', 'active' => 1, 'cols' => 4, 'cell_spacing' => 10, 'cell_height' => 185, 'article_height' => 2, '`rows`' => 2, 'show_listing' => 0, 'is_landingpage' => 0,
            'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '', 'create_date' => '2026-12-01 09:00:00', 'modified' => '2026-12-01 09:00:00', 'template_id' => 1, 'mode' => 'fluid',
        ]);
        $id = (int) $this->connection->lastInsertId();
        $this->connection->insert('s_emotion_categories', ['emotion_id' => $id, 'category_id' => $categoryId]);
        $autofill = json_decode(AutofillConfig::fromArray([
            'active' => true,
            'rows' => 1,
            'loadMore' => true,
            'tiles' => array_fill_keys(AutofillConfig::VIEWS, ['cols' => 1, 'rows' => 1]),
            'sources' => [['type' => 'category', 'categoryId' => $categoryId, 'sortingId' => null]],
        ])->toJson(), true);

        [$previewId, $secret] = $this->preview($id, ['autofill' => array_diff_key($autofill, ['version' => true])]);
        $html = $this->html('/widgets/emotion/index/emotionId/' . $previewId . '/secret/' . $secret);
        static::assertSame(4, substr_count($html, 'class="product--box'));
        static::assertStringContainsString('emotion--autofill-more', $html);
        static::assertStringContainsString('class="product--box', $this->html('/widgets/emotion/autofill/emotionId/' . $previewId . '/page/2/secret/' . $secret));
        $this->assertNotStored();
        // The saved one is not filled
        static::assertStringNotContainsString('product--box', $this->html('/widgets/emotion/index/emotionId/' . $id));
    }

    public function testOnlyActiveShoppingWorldsAreShown(): void
    {
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL AND active = 1');
        $url = '/widgets/emotion/index/emotionId/' . $id;
        static::assertStringContainsString('emotion--container', $this->html($url));
        $states = [['active' => 0], ['valid_from' => date('Y-m-d H:i:s', time() + 86400)], ['valid_to' => date('Y-m-d H:i:s', time() - 86400)]];
        foreach ($states as $state) {
            $this->connection->update('s_emotion', ['active' => 1, 'valid_from' => null, 'valid_to' => null, ...$state], ['id' => $id]);
            static::assertStringNotContainsString('emotion--container', $this->html($url));
            $this->assertNotStored();
        }
        $this->connection->update('s_emotion', ['active' => 1, 'valid_from' => date('Y-m-d H:i:s', time() - 86400), 'valid_to' => date('Y-m-d H:i:s', time() + 86400)], ['id' => $id]);
        static::assertStringContainsString('emotion--container', $this->html($url));
    }

    public function testListsOfTheClassicBackendOmitTheCopy(): void
    {
        $auth = Shopware()->Plugins()->Backend()->Auth();
        $id = (int) $this->connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL');
        $this->connection->update('s_emotion', ['is_landingpage' => 1, 'parent_id' => null], ['id' => $id]);
        [$previewId] = $this->preview($id, []);
        $auth->setNoAuth();
        $auth->setNoAcl();
        try {
            foreach (['/backend/Base/getLandingPages', '/backend/Base/getPageNotFoundDestinationOptions', '/backend/Search/search?entity=' . urlencode(LandingPage::class), '/backend/Search/search?entity=' . urlencode(Emotion::class)] as $url) {
                $this->resetRequest();
                $this->resetResponse();
                $this->dispatch($url . (str_contains($url, '?') ? '&' : '?') . 'limit=500');
                $ids = array_map(intval(...), array_column($this->View()->getAssign('data'), 'id'));
                static::assertContains($id, $ids, $url);
                static::assertNotContains($previewId, $ids, $url);
            }
        } finally {
            $auth->setNoAuth(false);
            $auth->setNoAcl(false);
        }
    }

    private function assertNotStored(): void
    {
        static::assertTrue($this->Response()->headers->hasCacheControlDirective('no-store'));
    }

    /**
     * @return array<string, mixed>
     */
    private function read(int $id): array
    {
        $this->loginAsAdministrator();
        $emotion = $this->call(200, 'GET', '/v1/emotions/' . $id);
        $this->signOut();

        return $emotion;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{int, string} id and secret
     */
    private function preview(int $id, array $body): array
    {
        $this->getContainer()->get('models')->clear();
        $this->loginAsAdministrator();
        $previewId = $this->call(200, 'POST', '/v1/emotions/' . $id . '/preview', $body)['previewId'];
        $this->signOut();

        return [$previewId, (string) $this->connection->fetchOne('SELECT preview_secret FROM s_emotion WHERE id = ?', [$previewId])];
    }

    /**
     * Without the ID and the picture of a random article that category teasers get anew with every request.
     */
    private function html(string $url): string
    {
        $this->resetRequest();
        $this->resetResponse();
        $this->dispatch($url);
        static::assertSame(200, $this->Response()->getStatusCode(), $url);
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return (string) preg_replace(['~<style type="text/css">#teaser--.*?</style>~s', '/teaser--[0-9a-f]{32}/'], '', $body);
    }
}
