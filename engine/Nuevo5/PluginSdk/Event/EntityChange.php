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

namespace Nuevo5\PluginSdk\Event;

use DateTimeImmutable;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Records that were saved: what happened to which ids, never the values. Load what you need; a record may have changed
 * again in the meantime.
 */
#[PluginApi]
final class EntityChange
{
    /**
     * @param list<int>         $ids    at most 100; more records make several changes
     * @param list<string>      $fields names of the changed fields of all these records together, never values; empty
     *                                  for new and deleted records and if the fields are not known
     * @param StatusChange|null $status only for orders whose status changed; there is exactly one id then
     */
    public function __construct(
        public readonly ChangedEntity $entity,
        public readonly ChangeType $type,
        public readonly array $ids,
        public readonly array $fields,
        public readonly ChangeOriginInfo $origin,
        public readonly DateTimeImmutable $time,
        public readonly ?StatusChange $status = null,
    ) {
    }
}
