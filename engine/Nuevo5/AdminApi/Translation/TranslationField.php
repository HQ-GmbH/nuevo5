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

namespace Nuevo5\AdminApi\Translation;

use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Field of a translation: name in the API, key in the stored translation and one of the field types of
 * ConfigFieldMapper.
 */
#[PluginApi]
final class TranslationField
{
    public readonly string $key;

    /**
     * @param string|null          $key     stored key, the name if null
     * @param string|null          $label   text for the user; null if the user interface has it
     * @param array<string, mixed> $options more properties of the field type: options, multiple, media, entity
     */
    public function __construct(
        public readonly string $name,
        ?string $key = null,
        public readonly string $type = ConfigFieldMapper::TYPE_TEXT,
        public readonly ?int $maxLength = null,
        public readonly ?string $label = null,
        public readonly array $options = [],
    ) {
        $this->key = $key ?? $name;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'type' => $this->type, 'label' => $this->label, 'maxLength' => $this->maxLength] + $this->options;
    }
}
