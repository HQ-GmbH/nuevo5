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

namespace Nuevo5\AdminApi\Report;

use LogicException;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\PluginSdk\Extension\ExtensionRegistry;
use Nuevo5\PluginSdk\Internal\PluginNames;
use Nuevo5\PluginSdk\Internal\ServiceClasses;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * All reports. A plugin with a mistake loses its report and is named in the log; the others still work.
 */
class ReportRegistry
{
    public const NAME = '/^[a-z][a-z0-9-]{0,63}$/D';

    /**
     * @var array<string, Report>|null
     */
    private ?array $reports = null;

    /**
     * @param iterable<Report> $services
     */
    public function __construct(
        private readonly iterable $services,
        private readonly LoggerInterface $logger,
        private readonly ?ExtensionRegistry $extensions = null,
    ) {
    }

    /**
     * @return array<string, Report> by name
     */
    public function reports(): array
    {
        if ($this->reports === null) {
            $this->reports = [];
            foreach ($this->services as $service) {
                try {
                    $this->add($service);
                } catch (Throwable $exception) {
                    $this->logger->error('Reports: ' . $service::class . ' is left out. ' . $exception->getMessage(), ['plugin' => ServiceClasses::pluginOf($service::class), 'exception' => $exception]);
                }
            }
        }

        return $this->reports;
    }

    /**
     * Plugin a report comes from (first part of its class name), null for nuevo5.
     */
    public static function plugin(Report $report): ?string
    {
        return ServiceClasses::pluginOf($report::class);
    }

    private function add(Report $report): void
    {
        $name = $report->name();
        if (preg_match(self::NAME, $name) !== 1) {
            throw new LogicException('The name must be lower case letters, digits and hyphens.');
        }
        if ($this->extensions !== null) {
            PluginNames::assertOwn($this->extensions, $report, $name);
        }
        RegisteredRights::validate($report::class, $report->rights(), false);
        $known = $this->reports[$name] ?? null;
        // The reports of nuevo5 are not replaced by a plugin, whatever the order of the services
        if ($known !== null && (self::plugin($known) === null || self::plugin($report) !== null)) {
            throw new LogicException(sprintf('The name "%s" belongs to %s.', $name, $known::class));
        }
        $this->reports[$name] = $report;
    }
}
