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

namespace Shopware\Tests\Unit\AdminApi\Emotion;

use Nuevo5\AdminApi\Emotion\EmotionLists;
use Nuevo5\AdminApi\Emotion\EmotionOldLinks;
use PHPUnit\Framework\TestCase;

class EmotionOldLinksTest extends TestCase
{
    private const FORMATS = [1 => 'banner-link', 2 => 'banner-areas', 3 => 'banner-slides', 4 => null];

    public function testEmptiesExactlyWhatTheRulesRefuse(): void
    {
        $cases = json_decode((string) file_get_contents(__DIR__ . '/../../../../admin-app/tests/fixtures/shared/emotion-links.json'), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($cases as ['link' => $link]) {
            ['body' => $body, 'removed' => $removed] = EmotionOldLinks::emptied($this->body($link), $this->components());
            $values = array_column($body['elements'][0]['values'], 'value', 'fieldId');
            static::assertSame(EmotionLists::isBannerLink($link) ? $link : '', $values[1], $link);
            static::assertSame(EmotionLists::linkProblem($link) === null ? $link : '', $values[2][0]['link'], $link);
            static::assertSame(EmotionLists::isSlideLink($link) ? $link : '', $values[3][0]['link'], $link);
            static::assertSame('A', $values[2][0]['title']);
            static::assertSame($link, $values[4], 'Other fields stay');
            static::assertSame($link !== '' && \in_array('', [$values[1], $values[2][0]['link'], $values[3][0]['link']], true), $removed !== [], $link);
        }
    }

    public function testLeavesWhatIsNotAsExpectedToTheCheck(): void
    {
        foreach ([['elements' => 'x'], ['elements' => ['x', ['key' => 'a', 'componentId' => 9, 'values' => 'x'], ['key' => 'a', 'componentId' => 9, 'values' => ['x', ['fieldId' => 2, 'value' => ['x']]]]]], []] as $body) {
            static::assertSame(['body' => $body, 'removed' => []], EmotionOldLinks::emptied($body, $this->components()));
        }
        ['body' => $body, 'removed' => $removed] = EmotionOldLinks::emptied($this->body(['x']), $this->components());
        static::assertSame(['key' => ['']], $removed);
        static::assertSame('', $body['elements'][0]['values'][1]['value'][0]['link']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function components(): array
    {
        $fields = [];
        foreach (self::FORMATS as $id => $format) {
            $fields[] = ['id' => $id, 'form' => $format !== null ? ['format' => $format] : []];
        }

        return [9 => ['id' => 9, 'fields' => $fields]];
    }

    /**
     * @return array<string, mixed>
     */
    private function body(mixed $link): array
    {
        return ['elements' => [['key' => 'key', 'componentId' => 9, 'values' => [
            ['fieldId' => 1, 'value' => $link],
            ['fieldId' => 2, 'value' => [['link' => $link, 'title' => 'A']]],
            ['fieldId' => 3, 'value' => [['link' => $link, 'title' => 'A']]],
            ['fieldId' => 4, 'value' => $link],
        ]]]];
    }
}
