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

namespace Nuevo5\Components\Config\Secret;

use SensitiveParameter;

/**
 * A secret in the database, encrypted or not.
 */
final class StoredSecret
{
    /**
     * @param SecretStorage::SETTING|SecretStorage::WEBHOOK|SecretStorage::WEBHOOK_PREVIOUS|SecretStorage::INCOMING $store
     * @param string                                                                                                $context  place of the envelope (SecretEnvelope)
     * @param string                                                                                                $name     name of the setting or of the webhook, for the operator
     * @param int|null                                                                                              $shopId   shop the value belongs to
     * @param bool                                                                                                  $eligible whether it may be encrypted
     * @param string                                                                                                $content  envelope or plain content; for settings the serialized value
     */
    public function __construct(
        public readonly string $store,
        public readonly int|string $id,
        public readonly string $context,
        public readonly string $name,
        public readonly ?int $shopId,
        public readonly bool $eligible,
        #[SensitiveParameter]
        public readonly string $content,
    ) {
    }

    public function isSealed(): bool
    {
        return SecretEnvelope::isEnvelope($this->content);
    }

    /**
     * For people: "Name (shop 2)".
     */
    public function label(): string
    {
        return $this->shopId === null ? $this->name : \sprintf('%s (Shop %d)', $this->name, $this->shopId);
    }

    /**
     * Identifies the place, not the value.
     */
    public function place(): string
    {
        return $this->store . '-' . sha1($this->store . '|' . $this->id);
    }
}
