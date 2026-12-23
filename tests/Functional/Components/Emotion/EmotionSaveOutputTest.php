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
use Shopware\Tests\Functional\AdminApi\AdminApiRequestTrait;

/**
 * Opening and saving a shopping world without a change leaves the pages of the shop as they are, sign by sign.
 */
class EmotionSaveOutputTest extends Enlight_Components_Test_Controller_TestCase
{
    use AdminApiRequestTrait;

    public function testEveryShoppingWorldKeepsItsOutput(): void
    {
        $connection = $this->connection;
        $landingPage = (int) $connection->fetchOne('SELECT MIN(id) FROM s_emotion WHERE preview_id IS NULL');
        $connection->update('s_emotion', ['is_landingpage' => 1, 'active' => 1, 'parent_id' => null, 'device' => '0,1,2,3,4'], ['id' => $landingPage]);
        $connection->delete('s_emotion_shops', ['emotion_id' => $landingPage]);
        $connection->insert('s_emotion_shops', ['emotion_id' => $landingPage, 'shop_id' => 1]);
        $ids = array_map(intval(...), $connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE preview_id IS NULL ORDER BY id'));
        static::assertNotSame([], $ids);

        foreach ($ids as $id) {
            $urls = ['/widgets/emotion/index/emotionId/' . $id];
            if ($id === $landingPage) {
                $urls[] = '/frontend/campaign/index/emotionId/' . $id;
            }
            $this->loginAsAdministrator();
            $emotion = $this->call(200, 'GET', '/v1/emotions/' . $id);
            $this->signOut();
            // Opening pages writes missing SEO addresses, which then appear in the next page
            for ($try = 0; $try < 3; ++$try) {
                array_map($this->html(...), $urls);
            }
            $before = array_map($this->html(...), $urls);
            static::assertNotSame('', trim(implode('', $before)));
            $rows = $this->rows($id);
            $this->loginAsAdministrator();
            $this->call(200, 'PUT', '/v1/emotions/' . $id, array_intersect_key($emotion, ['changed' => true, 'settings' => true, 'attributes' => true, 'elements' => true]));
            $this->signOut();
            static::assertSame($rows, $this->rows($id), 'Shopping world ' . $id);
            static::assertSame($before, array_map($this->html(...), $urls), 'Shopping world ' . $id);
        }
    }

    /**
     * @return list<list<array<string, mixed>>> all stored rows without the time of the change
     */
    private function rows(int $id): array
    {
        $rows = [$this->connection->fetchAllAssociative('SELECT *, NULL AS modified FROM s_emotion WHERE id = ?', [$id])];
        foreach (['s_emotion_element WHERE emotionID', 's_emotion_attributes WHERE emotionID', 's_emotion_categories WHERE emotion_id', 's_emotion_shops WHERE emotion_id'] as $source) {
            $rows[] = $this->connection->fetchAllAssociative('SELECT * FROM ' . $source . ' = ? ORDER BY id', [$id]);
        }
        foreach (['s_emotion_element_viewports', 's_emotion_element_value'] as $table) {
            $rows[] = $this->connection->fetchAllAssociative('SELECT * FROM ' . $table . ' WHERE elementID IN (SELECT id FROM s_emotion_element WHERE emotionID = ?) ORDER BY id', [$id]);
        }

        return $rows;
    }

    /**
     * Without what is new with every request: the ID and the picture of a random article of category teasers, tokens and
     * the time.
     */
    private function html(string $url): string
    {
        $this->resetRequest();
        $this->resetResponse();
        $this->dispatch($url);
        static::assertSame(200, $this->Response()->getStatusCode(), $url);
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return (string) preg_replace(
            ['~<style type="text/css">#teaser--.*?</style>~s', '/teaser--[0-9a-f]{32}/', '/__csrf_token"[^>]*>/', '/var timeNow = \d+;/'],
            '',
            $body
        );
    }
}
