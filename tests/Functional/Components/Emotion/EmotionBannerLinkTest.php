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

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Shopware\Tests\Functional\AdminApi\EmotionRowsTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * What the shop makes of the links the new backend writes for banners (bannerLinks.ts).
 */
class EmotionBannerLinkTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use EmotionRowsTrait;

    public function testChosenRecordsLeadToTheirSeoAddress(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
        $category = 'sViewport=cat&sCategory=987654';
        $article = 'sViewport=detail&sArticle=987654';
        foreach ([$category => 'n5-banner-category/', $article => 'n5-banner-article'] as $target => $path) {
            $this->connection->insert('s_core_rewrite_urls', ['org_path' => $target, 'path' => $path, 'main' => 1, 'subshopID' => 1]);
        }
        $medium = $this->connection->fetchAssociative("SELECT id, path FROM s_media WHERE type = 'IMAGE' ORDER BY id LIMIT 1");
        static::assertIsArray($medium);
        $area = ['x' => 0, 'y' => 0, 'width' => 10, 'height' => 10, 'resizerIndex' => 0, 'linkLocation' => 'internal', 'title' => 'A', 'as_tooltip' => 0];
        $id = $this->emotion([]);
        $views = ['xs' => 1, 's' => 1, 'm' => 1, 'l' => 1, 'xl' => 1];
        $this->element($id, 'emotion-components-banner', [1, 1, 1, 4], ['file' => (string) $medium['path'], 'link' => 'shopware.php?' . $article, 'bannerMapping' => '[]'], $views);
        $this->element($id, 'emotion-components-banner', [2, 1, 2, 4], [
            'file' => (string) $medium['path'],
            'link' => '',
            'bannerMapping' => json_encode([['link' => 'shopware.php?' . $category] + $area, ['link' => '/n5-page'] + $area, ['link' => 'https://example.com/n5'] + $area], JSON_THROW_ON_ERROR),
        ], $views);
        $this->element($id, 'emotion-components-banner-slider', [3, 1, 3, 4], [
            'banner_slider_scrollspeed' => '500',
            'banner_slider_rotatespeed' => '5000',
            'banner_slider' => json_encode([['position' => 0, 'path' => $medium['path'], 'mediaId' => (int) $medium['id'], 'link' => '/n5-slide', 'altText' => '', 'title' => '']], JSON_THROW_ON_ERROR),
        ], $views);

        $this->dispatch('/widgets/emotion/index/emotionId/' . $id);
        $body = $this->Response()->getBody();
        static::assertIsString($body);
        preg_match_all('/<a[^>]+href="([^"]*)"/', $body, $links);
        $path = (string) $this->getContainer()->get('shop')->getBaseUrl();
        $shop = $this->Request()->getScheme() . '://' . $this->getContainer()->get('shop')->getHost() . $path;
        static::assertSame(
            [$shop . '/n5-banner-article', $shop . '/n5-banner-category/', $path . '/n5-page', 'https://example.com/n5', $shop . '/n5-slide'],
            $links[1]
        );
    }
}
