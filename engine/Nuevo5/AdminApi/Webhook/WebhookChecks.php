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

namespace Nuevo5\AdminApi\Webhook;

use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;

/**
 * Webhooks the shop has switched off because their receiver did not accept messages any more.
 */
final class WebhookChecks implements SystemCheckProvider
{
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly Webhooks $webhooks,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield new ListCheck('webhooks-disabled', SystemCheck::GROUP_DATA, [['webhooks', 'read']], $this->acknowledgements, $this->disabled(...), listed: true);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function disabled(): iterable
    {
        foreach ($this->webhooks->disabled() as $webhook) {
            yield new CheckFinding($webhook['reason'], Severity::Warning, $webhook['reason'], $webhook['id'], label: $webhook['name']);
        }
    }
}
