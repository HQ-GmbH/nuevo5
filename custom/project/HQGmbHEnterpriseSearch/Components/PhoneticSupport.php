<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Components;

use Nuevo5\Components\SearchServer\SearchServer;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Whether the search server can build the phonetic fields of the index.
 *
 * They need the plugin "analysis-phonetic", which neither Elasticsearch nor OpenSearch brings along. The search does
 * not query these fields, so without the plugin the index is built without them.
 */
class PhoneticSupport
{
    public const PLUGIN = 'analysis-phonetic';

    private ?bool $available = null;

    public function __construct(
        private readonly SearchServer $searchServer,
        private readonly LoggerInterface $pluginLogger,
    ) {
    }

    /**
     * Without an answer of the server true: the mapping can be read without a server, an index cannot be built anyway.
     */
    public function isAvailable(): bool
    {
        if ($this->available !== null) {
            return $this->available;
        }

        try {
            return $this->available = $this->searchServer->hasPlugin(self::PLUGIN);
        } catch (Throwable $exception) {
            $this->pluginLogger->warning('HQ Enterprise Search: plugins of the search server unknown', ['exception' => $exception]);

            // Kept: a mapping asks once per text field
            return $this->available = true;
        }
    }
}
