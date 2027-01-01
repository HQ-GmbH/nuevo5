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

use Shopware_Components_Snippet_Manager;

/**
 * Texts of {@see DocumentLockedException} and {@see CorrectionException} in the language of the user of the classic backend.
 */
final class DocumentLockMessages
{
    public const NAMESPACE = 'backend/order/document_lock';

    public const CORRECTION_NAMESPACE = 'backend/order/document_correction';

    public static function translate(Shopware_Components_Snippet_Manager $snippets, DocumentLockedException|CorrectionException $exception): string
    {
        if ($exception instanceof CorrectionException) {
            return (string) $snippets->getNamespace(self::CORRECTION_NAMESPACE)->get($exception->reason, $exception->getMessage());
        }
        $text = (string) $snippets->getNamespace(self::NAMESPACE)->get($exception->reason, DocumentLockedException::MESSAGES[$exception->reason]);

        return str_replace('%s', $exception->numberList(), $text);
    }
}
