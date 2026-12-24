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

namespace Nuevo5\AdminApi\Entity;

use Nuevo5\PluginSdk\PluginApi;

/**
 * A record as selection fields show it. Only these display fields leave the server, never other columns.
 */
#[PluginApi]
final class EntityItem
{
    /**
     * @param int        $id    primary key
     * @param int|string $value what the field stores: the id or the number, depending on the key
     */
    public function __construct(
        public readonly int $id,
        public readonly int|string $value,
        public readonly string $label,
        public readonly ?string $description = null,
        public readonly ?bool $active = null,
        public readonly ?string $image = null,
    ) {
    }

    public function withValue(int|string $value): self
    {
        return new self($this->id, $value, $this->label, $this->description, $this->active, $this->image);
    }

    /**
     * @return array{id: int, value: int|string, label: string, description: string|null, active: bool|null, image: string|null}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'value' => $this->value,
            'label' => $this->label,
            'description' => $this->description,
            'active' => $this->active,
            'image' => $this->image,
        ];
    }
}
