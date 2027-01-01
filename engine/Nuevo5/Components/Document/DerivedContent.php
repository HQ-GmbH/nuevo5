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

namespace Nuevo5\Components\Document;

use Shopware_Models_Document_Order;

/**
 * Positions of a document from before they were stored, taken from its order if the order still has its amount. The same
 * for the document itself and for its corrections, so that their amounts cancel each other out per position.
 */
final class DerivedContent
{
    /**
     * @param bool $exact the positions add up to exactly the amount of the document; otherwise the order has the amount,
     *                    but its rounded positions do not add up to it
     */
    private function __construct(
        public readonly DocumentContent $content,
        public readonly bool $exact,
    ) {
    }

    /**
     * Document model of an order as its accounting documents have it. Registers the shop of the order.
     */
    public static function model(int $orderId): Shopware_Models_Document_Order
    {
        return new Shopware_Models_Document_Order($orderId, ['_preview' => false, '_previewSample' => false, 'shippingCostsAsPosition' => true]);
    }

    /**
     * @param int $amountCents amount of the document, positive
     *
     * @return self|null null if the order does not have the amount any more
     */
    public static function of(Shopware_Models_Document_Order $model, int $amountCents): ?self
    {
        $contents = [];
        foreach ([false, true] as $amountIsNet) {
            $content = $model->documentContent($amountIsNet, DocumentContent::DERIVED);
            if ($content->positions !== [] && $content->totalCents() === $amountCents) {
                return new self($content, true);
            }
            $contents[(int) $amountIsNet] = $content;
        }
        foreach ($contents as $amountIsNet => $content) {
            if ($model->hasAmount($amountCents, $amountIsNet === 1)) {
                return new self($content, false);
            }
        }

        return null;
    }
}
