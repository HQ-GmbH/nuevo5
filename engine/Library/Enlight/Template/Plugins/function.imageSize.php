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

/**
 * width="…" height="…" of a thumbnail, so that the browser reserves its place before it is loaded:
 * <img src="…" {imageSize image=$sArticle.media thumbnail=0}>
 *
 * Only for images whose container has no fixed height. The size is the one the thumbnail generator gives the file
 * ({@see Shopware\Components\Thumbnail\Generator\Basic}): never larger than the original, in its proportions.
 * Without known sizes and for SVG nothing is returned.
 *
 * @param array{image?: mixed, thumbnail?: int|string} $params
 */
function smarty_function_imageSize(array $params): string
{
    $image = $params['image'] ?? null;
    $thumbnail = \is_array($image) ? $image['thumbnails'][(int) ($params['thumbnail'] ?? 0)] ?? null : null;
    if (!\is_array($image) || !\is_array($thumbnail) || strtolower((string) ($image['extension'] ?? '')) === 'svg') {
        return '';
    }

    $width = (int) ($image['width'] ?? 0);
    $height = (int) ($image['height'] ?? 0);
    $maxWidth = (int) ($thumbnail['maxWidth'] ?? 0);
    $maxHeight = (int) ($thumbnail['maxHeight'] ?? 0) ?: $maxWidth;
    if ($width < 1 || $height < 1 || $maxWidth < 1) {
        return '';
    }
    $factor = min(1, $maxWidth / $width, $maxHeight / $height);

    return sprintf('width="%d" height="%d"', max(1, round($width * $factor)), max(1, round($height * $factor)));
}
