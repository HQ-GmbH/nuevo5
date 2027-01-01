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

namespace Nuevo5\Components\Document;

/**
 * A cancellation or credit note that is being created: the invoice it corrects and the positions it gets.
 */
final class PreparedCorrection
{
    /**
     * @param DocumentContent|null $content positions of the document, null if they come from the order as they once did:
     *                                      for an old invoice without stored positions, or if a plugin adds documents
     * @param bool                 $chosen  positions, quantities and amounts were chosen, or "everything that is left"
     */
    public function __construct(
        public readonly InvoiceBalance $balance,
        public readonly ?DocumentContent $content,
        public readonly bool $chosen,
    ) {
    }

    /**
     * Settings of the document that follow from the invoice.
     *
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    public function config(array $config): array
    {
        if (empty($config['bid'])) {
            $config['bid'] = $this->balance->invoiceNumber;
        }
        if ($this->content !== null) {
            $config['netto'] = $this->content->amountIsNet;
        }

        return $config;
    }
}
