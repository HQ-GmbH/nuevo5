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

namespace Nuevo5\AdminApi\SystemCheck;

use InvalidArgumentException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;

/**
 * One check of the page "System check" (docs/backend/system-check.md). Internal: plugins use
 * Nuevo5\PluginSdk\Check\PluginCheck, which PluginChecks translates.
 */
abstract class SystemCheck
{
    public const GROUP_SERVER = 'server';
    public const GROUP_SECURITY = 'security';
    public const GROUP_DATA = 'data';
    public const GROUP_CRON = 'cron';
    public const GROUP_PLUGINS = 'plugins';

    public const GROUPS = [self::GROUP_SERVER, self::GROUP_SECURITY, self::GROUP_DATA, self::GROUP_CRON, self::GROUP_PLUGINS];

    /**
     * Only a..z, 0..9 and "-": the key is part of an address, and names such as "server.php" are blocked by the
     * configuration of the web server.
     */
    private const KEY = '/^[a-z][a-z0-9-]{0,45}$/D';

    /**
     * @param list<array{0: string, 1: string}> $rights          all of them are needed to see details
     * @param bool                              $webOnly         reads values of the web process; the console may have others,
     *                                                           so the cron job skips the check
     * @param bool                              $live            quick, evaluated with every request instead of stored
     * @param bool                              $onDemand        too slow to run when the page is opened
     * @param bool                              $listed          the findings are a list of records or names
     * @param bool|list<string>                 $acknowledgeable whether findings can be marked as intended; a list allows
     *                                                           only these codes
     */
    public function __construct(
        public readonly string $key,
        public readonly string $group,
        public readonly array $rights,
        public readonly bool $webOnly = false,
        public readonly bool $live = false,
        public readonly bool $onDemand = false,
        public readonly bool $listed = false,
        public readonly bool|array $acknowledgeable = true,
    ) {
        if (preg_match(self::KEY, $key) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is no valid key of a system check.', $key));
        }
        if (!\in_array($group, self::GROUPS, true)) {
            throw new InvalidArgumentException(sprintf('System check "%s": unknown group "%s".', $key, $group));
        }
        RegisteredRights::validate(sprintf('System check "%s"', $key), $rights, false);
    }

    /**
     * Findings without the acknowledged ones, summed up.
     */
    abstract public function run(CheckContext $context): CheckResult;

    /**
     * Findings without the acknowledged ones, ordered by record.
     *
     * @param list<int>|null $entityIds only these records
     *
     * @return list<CheckFinding>
     */
    abstract public function findings(CheckContext $context, int $limit, ?array $entityIds = null): array;

    /**
     * Unlike RegisteredRights::isAllowed(), one right is not enough here.
     */
    final public function isAllowed(AdminApiContext $context): bool
    {
        foreach ($this->rights as [$resource, $privilege]) {
            if (!$context->isAllowed($resource, $privilege)) {
                return false;
            }
        }

        return true;
    }

    final public function isAcknowledgeable(string $code): bool
    {
        return \is_array($this->acknowledgeable) ? \in_array($code, $this->acknowledgeable, true) : $this->acknowledgeable;
    }

    final public function isNightly(): bool
    {
        return !$this->webOnly && !$this->live;
    }
}
