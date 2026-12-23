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

namespace Nuevo5\Components\Backend;

use RuntimeException;

/**
 * A request names a record that does not exist or contains unusable values. The message may be shown to the user.
 */
final class InvalidRecordException extends RuntimeException
{
    /**
     * @param string $snippet name of the text in the namespace of the module, the message is its default
     */
    public function __construct(public readonly string $snippet, string $message)
    {
        parent::__construct($message);
    }
}
