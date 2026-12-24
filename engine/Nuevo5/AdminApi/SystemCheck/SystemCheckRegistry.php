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

use LogicException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\PluginSdk\Check\PluginCheck;
use Nuevo5\PluginSdk\Internal\PluginEntries;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * All checks by their key, in the order of the page.
 */
class SystemCheckRegistry
{
    /**
     * @var array<string, SystemCheck>|null
     */
    private ?array $checks = null;

    /**
     * @param iterable<SystemCheckProvider> $providers
     * @param PluginChecks|null             $plugins   checks with the contract of the SDK
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?PluginChecks $plugins = null,
    ) {
    }

    /**
     * @return array<string, SystemCheck>
     */
    public function all(): array
    {
        if ($this->checks === null) {
            $checks = $owners = [];
            PluginEntries::add(
                [
                    ...PluginEntries::of($this->providers, static fn (SystemCheckProvider $provider): iterable => $provider->checks()),
                    ...($this->plugins === null ? [] : PluginEntries::of($this->plugins->services, fn (PluginCheck $check): iterable => [$this->plugins->translate($check)])),
                ],
                static function (SystemCheck $check, object $provider) use (&$checks, &$owners): void {
                    if (isset($checks[$check->key])) {
                        throw new LogicException(sprintf('System check "%s" exists twice: %s and %s.', $check->key, $owners[$check->key], $provider::class));
                    }
                    $checks[$check->key] = $check;
                    $owners[$check->key] = $provider::class;
                },
                $this->logger
            );
            $this->checks = $checks;
        }

        return $this->checks;
    }

    public function get(string $key): SystemCheck
    {
        return $this->all()[$key] ?? throw ProblemException::notFound('Unknown system check.');
    }
}
