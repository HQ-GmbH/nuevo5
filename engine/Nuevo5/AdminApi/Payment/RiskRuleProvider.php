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

namespace Nuevo5\AdminApi\Payment;

/**
 * Describes risk rules of a plugin for the backend (service tag "nuevo5.admin_api.risk_rule_provider"). Without a
 * description a stored rule keeps working and stays as it is, but cannot be chosen or changed.
 */
interface RiskRuleProvider
{
    /**
     * @return iterable<RiskRule> with label and sentence
     */
    public function rules(): iterable;
}
