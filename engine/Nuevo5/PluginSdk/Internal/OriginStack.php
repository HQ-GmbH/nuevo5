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

namespace Nuevo5\PluginSdk\Internal;

use InvalidArgumentException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Event\ChangeOriginInfo;
use Nuevo5\PluginSdk\Event\ChangeOriginKind;
use Shopware_Components_Auth;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Who makes the changes at the moment: the innermost {@see self::during()}, else the caller of the Admin API, else the
 * user signed in to the classic backend, else the storefront or the console.
 */
final class OriginStack
{
    /**
     * @var list<ChangeOriginInfo>
     */
    private array $stack = [];

    private ?ChangeOriginInfo $caller = null;

    private ?ChangeOriginInfo $user = null;

    private readonly ChangeOriginInfo $fallback;

    public function __construct(private readonly ContainerInterface $container)
    {
        $this->fallback = new ChangeOriginInfo(\PHP_SAPI === 'cli' ? ChangeOriginKind::Console : ChangeOriginKind::Shop);
    }

    /**
     * Origin of the changes of a request to the Admin API and of a run started by it.
     */
    public static function of(AdminApiContext $context): ?ChangeOriginInfo
    {
        $identity = $context->getIdentity();
        if ($identity === null) {
            return null;
        }
        $tokenId = $context->getIntegrationTokenId();
        if ($tokenId !== null) {
            return new ChangeOriginInfo(ChangeOriginKind::Token, (string) ($identity->name ?? ''), $tokenId);
        }

        return new ChangeOriginInfo(ChangeOriginKind::User, (string) ($identity->username ?? ''));
    }

    /**
     * Origin of the changes a plugin makes with a service of the SDK.
     */
    public static function plugin(string $name): ChangeOriginInfo
    {
        if ($name === '') {
            throw new InvalidArgumentException('The technical name of the plugin is missing.');
        }

        return new ChangeOriginInfo(ChangeOriginKind::Plugin, $name);
    }

    /**
     * The caller of the Admin API, for the rest of the request.
     */
    public function caller(AdminApiContext $context): void
    {
        $this->caller = self::of($context);
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function during(?ChangeOriginInfo $origin, callable $work): mixed
    {
        $this->stack[] = $origin ?? $this->fallback;
        try {
            return $work();
        } finally {
            array_pop($this->stack);
        }
    }

    public function current(): ChangeOriginInfo
    {
        return $this->stack !== [] ? $this->stack[\count($this->stack) - 1] : $this->caller ?? $this->signedIn() ?? $this->fallback;
    }

    private function signedIn(): ?ChangeOriginInfo
    {
        if (!$this->container->initialized('auth')) {
            return null;
        }
        $auth = $this->container->get('auth');
        if (!$auth instanceof Shopware_Components_Auth || !$auth->hasIdentity()) {
            return null;
        }
        $name = (string) ($auth->getIdentity()->username ?? '');
        if ($this->user?->name !== $name) {
            $this->user = new ChangeOriginInfo(ChangeOriginKind::User, $name);
        }

        return $this->user;
    }
}
