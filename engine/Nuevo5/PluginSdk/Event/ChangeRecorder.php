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

use Nuevo5\PluginSdk\Internal\ChangeCollector;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Service for plugins that change tables of the core with SQL of their own: reports the change to all listeners.
 * Changes made through models, resources or the Admin API are reported already.
 */
#[PluginApi]
final class ChangeRecorder
{
    /**
     * @internal the container creates this service
     */
    public function __construct(private readonly ChangeCollector $collector)
    {
    }

    /**
     * Within a transaction the change counts once that is committed, and is dropped if it is rolled back. Without a
     * transaction it counts at once: call this after the statement, and after reading the id of a new record.
     *
     * @param list<int>    $ids    ids of the records, any number
     * @param list<string> $fields names of the changed fields, never values; empty if not known
     */
    public function record(ChangedEntity $entity, ChangeType $type, array $ids, array $fields = []): void
    {
        $this->collector->record($entity, $type, $ids, $fields);
    }
}
