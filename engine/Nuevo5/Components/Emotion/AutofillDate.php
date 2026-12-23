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

namespace Nuevo5\Components\Emotion;

use DateTimeImmutable;
use DateTimeInterface;
use Enlight_Controller_Request_Request as Request;
use Shopware\Components\HttpCache\InvalidationDate\InvalidationDateInterface;

/**
 * Cache time of automatically filled shopping worlds: new articles carry no cache ID that a filled world knows, so the
 * world is renewed after an hour at the latest, earlier at the end of its display period.
 *
 * EmotionAutofill registers the worlds it fills, so other worlds need no query and keep their cache time. The cache time
 * is only ever shortened (DynamicCacheTimeService).
 */
class AutofillDate implements InvalidationDateInterface
{
    public const MAX_AGE = 3600;

    private const ROUTES = ['widgets/emotion/index', 'widgets/emotion/autofill'];

    /**
     * @var array<int, DateTimeInterface>
     */
    private array $dates = [];

    public function register(int $emotionId, ?DateTimeInterface $validTo): void
    {
        $now = new DateTimeImmutable();
        $date = $now->modify('+' . self::MAX_AGE . ' seconds');
        $this->dates[$emotionId] = $validTo !== null && $validTo > $now && $validTo < $date ? $validTo : $date;
    }

    public function supportsRoute($route)
    {
        return \in_array($route, self::ROUTES, true);
    }

    public function getInvalidationDate(Request $request)
    {
        return $this->dates[(int) $request->getParam('emotionId')] ?? null;
    }
}
