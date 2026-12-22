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

namespace Nuevo5\AdminApi\DocumentType;

use Nuevo5\AdminApi\MailTemplate\MailTemplateError;

/**
 * Result of a preview: the document or the mistake that prevents it.
 *
 * @phpstan-import-type Image from DocumentImages
 */
final class RenderedDocument
{
    /**
     * @param array{left: int, right: int, top: int, bottom: int} $margins           in mm; not part of the HTML
     * @param list<string>                                        $hiddenSettings    settings the preview shows by name only
     * @param list<Image>                                         $unavailableImages
     * @param list<string>                                        $translatedFields
     */
    public function __construct(
        public readonly int $shopId,
        public readonly ?string $html,
        public readonly ?string $pdf,
        public readonly ?MailTemplateError $error,
        public readonly array $margins,
        public readonly array $hiddenSettings,
        public readonly array $unavailableImages,
        public readonly array $translatedFields,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'shopId' => $this->shopId,
            'html' => $this->html,
            'error' => $this->error?->toArray(),
            'margins' => $this->margins,
            'hiddenSettings' => $this->hiddenSettings,
            'unavailableImages' => $this->unavailableImages,
            'translatedFields' => $this->translatedFields,
        ];
    }
}
