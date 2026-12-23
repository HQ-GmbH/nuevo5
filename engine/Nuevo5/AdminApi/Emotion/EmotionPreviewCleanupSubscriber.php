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

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;

/**
 * Deletes copies made for the preview: as soon as the shopping world is saved, and with the daily cron job
 * "Nuevo5EmotionPreviewCleanup" (migration 3231) those that nobody closed.
 */
final class EmotionPreviewCleanupSubscriber implements SubscriberInterface
{
    public const CRON = 'Shopware_CronJob_Nuevo5EmotionPreviewCleanup';

    public function __construct(private readonly EmotionPreview $preview)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::CRON => 'cleanup',
            EmotionWriter::EVENT_SAVED => 'removeAfterSave',
        ];
    }

    /**
     * @return array{deleted: int}
     */
    public function cleanup(Enlight_Event_EventArgs $args): array
    {
        return ['deleted' => $this->preview->cleanup()];
    }

    public function removeAfterSave(Enlight_Event_EventArgs $args): void
    {
        $this->preview->remove((int) $args->get('emotionId'));
    }
}
