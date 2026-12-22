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

namespace Nuevo5\AdminApi\ContentType;

/**
 * What a kind of input stores and how a page can show it.
 */
final class FieldType
{
    public const KIND_TEXT = 'text';
    public const KIND_LONG = 'long';
    public const KIND_HTML = 'html';
    public const KIND_CODE = 'code';
    public const KIND_INTEGER = 'integer';
    public const KIND_BOOLEAN = 'boolean';
    public const KIND_DATE = 'date';
    public const KIND_CHOICE = 'choice';
    public const KIND_MEDIA = 'media';
    public const KIND_RECORD = 'record';
    /**
     * Of a plugin, only the classic backend knows how to fill it
     */
    public const KIND_OTHER = 'other';

    /**
     * @param string      $name     as stored in the definition, e.g. "media-grid" or "faq-field"
     * @param string|null $target   what the field links to: "media", "product", "shop" or "content-type"
     * @param string|null $type     name of the linked content type
     * @param bool        $multiple several records
     * @param string      $dbal     type of the column in the words of Doctrine DBAL
     * @param bool        $known    false: the class of the field is missing, e.g. because its plugin was removed
     */
    public function __construct(
        public readonly string $name,
        public readonly string $kind,
        public readonly ?string $target,
        public readonly ?string $type,
        public readonly bool $multiple,
        public readonly string $dbal,
        public readonly bool $known = true,
    ) {
    }

    /**
     * Two fields with the same source select the same records; null: the field has a value of its own.
     */
    public function source(): ?string
    {
        return match (true) {
            $this->target === null => null,
            $this->type !== null => $this->target . ':' . strtolower($this->type),
            $this->kind === self::KIND_OTHER => $this->target . ':' . $this->name,
            default => $this->target,
        };
    }

    public function isLink(): bool
    {
        return $this->target !== null;
    }
}
