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

namespace Nuevo5\AdminApi\Webhook;

use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;

/**
 * The switch for sending webhooks, off by default. config.php can forbid them for the whole installation
 * ("nuevo5_webhooks" => ["enabled" => false]).
 */
final class WebhookSettings
{
    public const SETTING = 'nuevo5Webhooks';

    /**
     * @param array{enabled?: mixed, allow_internal?: mixed} $config
     */
    public function __construct(
        private readonly ConfigWriter $settings,
        private readonly CacheManager $cacheManager,
        private readonly array $config,
    ) {
    }

    /**
     * Read from the database, for processes that run for long.
     */
    public function isOn(): bool
    {
        return $this->isAllowed() && (bool) $this->settings->get(self::SETTING);
    }

    public function isAllowed(): bool
    {
        return (bool) ($this->config['enabled'] ?? true);
    }

    /**
     * @return array{enabled: bool, allowed: bool, changed: string}
     */
    public function load(): array
    {
        return ['enabled' => $this->isOn(), 'allowed' => $this->isAllowed(), 'changed' => ChangeGuard::fingerprint([$this->isOn()])];
    }

    /**
     * @param array<string, mixed> $body
     */
    public function save(array $body): void
    {
        $fields = new BodyFields(ChangeGuard::check($this->load()['changed'], $body), ['enabled']);
        $enabled = $fields->flag('enabled');
        $fields->assertValid();
        if ($enabled && !$this->isAllowed()) {
            throw new ProblemException(409, 'Conflict', 'The config.php of this shop forbids webhooks.', extensions: ['code' => 'blocked']);
        }
        $this->settings->save(self::SETTING, $enabled);
        $this->cacheManager->clearConfigCache();
    }
}
