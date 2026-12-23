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

namespace Nuevo5\AdminApi\Emotion;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Emotion\EmotionAutofill;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Random;
use Shopware\Models\Shop\Repository;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;

/**
 * Preview of an unsaved shopping world: the draft is written into a copy of its own, which the shop shows only with the
 * secret of its address. The Ext JS module uses the same copy (docs/backend/emotion-preview.md).
 *
 * @phpstan-type Preview array{
 *     previewId: int,
 *     expiresAt: string,
 *     shops: list<array{shopId: int, name: string, url: string, embeddable: bool}>,
 *     devices: list<array{alias: string, width: int}>
 * }
 */
final class EmotionPreview
{
    /**
     * Seconds after which the shop no longer shows a copy and the cron job deletes it
     */
    public const LIFETIME = EmotionAutofill::PREVIEW_LIFETIME;

    /**
     * Width of the window in pixels by view, matching the breakpoints of the theme "Responsive"
     */
    private const DEVICES = ['xl' => 1260, 'l' => 1024, 'm' => 768, 's' => 480, 'xs' => 340];

    private const SECRET_LENGTH = 32;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly EmotionWriter $writer,
        private readonly EmotionRemoval $removal,
        private readonly EmotionRefresh $refresh,
        private readonly EmotionShops $emotionShops,
    ) {
    }

    /**
     * Each call replaces the previous draft and its secret: the last preview wins.
     *
     * @param array<string, mixed> $body as when saving, without "changed"; what is missing is taken as stored
     *
     * @return Preview
     */
    public function show(int $id, array $body, Request $request, AdminApiContext $context): array
    {
        $secret = Random::getAlphanumericString(self::SECRET_LENGTH);
        $copy = $this->writer->preview($id, $body, $secret, $context);
        $copyId = (int) $copy['emotion']['id'];
        $this->refresh->renew([['emotions' => [$copyId], 'categories' => []]]);

        return [
            'previewId' => $copyId,
            'expiresAt' => (new DateTimeImmutable((string) $copy['emotion']['modified']))->modify('+' . self::LIFETIME . ' seconds')->format(\DATE_ATOM),
            'shops' => $this->shops($copyId, $secret, $copy['shopIds'], $copy['categoryIds'], $request->getSchemeAndHttpHost()),
            'devices' => array_map(static fn (string $alias, int $width): array => ['alias' => $alias, 'width' => $width], array_keys(self::DEVICES), self::DEVICES),
        ];
    }

    /**
     * Deletes the copy of a shopping world, if there is one.
     */
    public function remove(int $id): void
    {
        $copyId = $this->connection->fetchOne('SELECT id FROM s_emotion WHERE preview_id = ?', [$id]);
        if ($copyId !== false) {
            $this->removal->deletePreview((int) $copyId);
        }
    }

    /**
     * Deletes copies older than a day and copies whose original is gone.
     *
     * @return int number of deleted copies
     */
    public function cleanup(): int
    {
        // Times of the database are those of PHP, not NOW()
        $before = date('Y-m-d H:i:s', time() - self::LIFETIME);
        $copyIds = $this->connection->fetchFirstColumn(
            'SELECT p.id FROM s_emotion p LEFT JOIN s_emotion o ON o.id = p.preview_id
             WHERE p.preview_id IS NOT NULL AND (o.id IS NULL OR p.modified IS NULL OR p.modified < ?) ORDER BY p.id',
            [$before]
        );

        return \count(array_filter($copyIds, fn (mixed $copyId): bool => $this->removal->deletePreview((int) $copyId, $before)));
    }

    /**
     * Active shops, only the assigned ones if there are any. "__shop" lets the shop switch to a language shop without
     * an address of its own. The shop of the categories comes first.
     *
     * @param list<int> $assigned
     * @param list<int> $categoryIds
     * @param string    $backend     scheme, host and port of the backend
     *
     * @return list<array{shopId: int, name: string, url: string, embeddable: bool}>
     */
    private function shops(int $copyId, string $secret, array $assigned, array $categoryIds, string $backend): array
    {
        /** @var Repository $repository */
        $repository = $this->models->getRepository(Shop::class);
        $shops = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, `position`, id') as $shopId) {
            $shop = $assigned === [] || \in_array((int) $shopId, $assigned, true) ? $repository->getActiveById((int) $shopId) : null;
            if ($shop === null) {
                continue;
            }
            $host = (string) $shop->getHost();
            $origin = $host !== '' ? ($shop->getSecure() ? 'https://' : 'http://') . $host : $backend;
            $shops[] = [
                'shopId' => (int) $shopId,
                'name' => (string) $shop->getName(),
                'url' => $origin . rtrim((string) $shop->getBaseUrl(), '/') . '/widgets/emotion/preview/?'
                    . http_build_query(['emotionId' => $copyId, 'secret' => $secret, '__shop' => (int) $shopId]),
                'embeddable' => $origin === $backend,
            ];
        }

        $preferred = $this->emotionShops->preferred($categoryIds);
        usort($shops, static fn (array $a, array $b): int => ($b['shopId'] === $preferred) <=> ($a['shopId'] === $preferred));

        return $shops;
    }
}
