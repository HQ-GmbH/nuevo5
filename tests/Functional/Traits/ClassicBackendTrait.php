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

namespace Shopware\Tests\Functional\Traits;

/**
 * Calls an action of the classic backend with POST parameters, without login and rights.
 */
trait ClassicBackendTrait
{
    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function callBackend(string $path, array $params = []): array
    {
        $this->reset();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        Shopware()->Models()->clear();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch('/backend/' . $path);

        return $this->View()->getAssign();
    }
}
