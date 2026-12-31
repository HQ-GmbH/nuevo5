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

use RuntimeException;

/**
 * Another request has been creating a document for the order or deleting it for too long, see
 * {@see DocumentLock::exclusive()}.
 */
final class DocumentBusyException extends RuntimeException
{
    /**
     * German text, also the snippet "order_busy" of the classic backend
     */
    public const MESSAGE = 'Für diese Bestellung wird gerade ein Beleg erstellt, oder sie wird gelöscht. Versuche es gleich noch einmal.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
