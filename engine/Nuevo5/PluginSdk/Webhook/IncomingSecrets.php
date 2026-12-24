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

namespace Nuevo5\PluginSdk\Webhook;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\Components\Security\InstallationSecret;
use Nuevo5\PluginSdk\Internal\WebhookSignature;
use Nuevo5\PluginSdk\PluginApi;

/**
 * Secrets for incoming webhooks, made by the shop, in the form "whsec_<Base64>". The plugin shows its secret on a page of
 * its own, behind a right to write and the confirmed password, and never in a list, an export or a log.
 */
#[PluginApi]
final class IncomingSecrets
{
    private const USE = 'webhook-in:';

    /**
     * @internal the container creates this service
     */
    public function __construct(private readonly InstallationSecret $secrets)
    {
    }

    /**
     * The secret with this name; made on first use.
     *
     * @param string $name usually the prefix of the plugin
     */
    public function get(string $name): string
    {
        self::assertName($name);

        return self::format($this->secrets->get(self::USE . $name));
    }

    /**
     * Replaces the secret. The old one is invalid at once: enter the new one at the other service right away.
     */
    public function renew(string $name): string
    {
        self::assertName($name);

        return self::format($this->secrets->renew(self::USE . $name));
    }

    /**
     * Removes the secrets named after the prefix of a plugin, "prefix" and "prefix.something", with its data.
     *
     * @internal
     */
    public static function remove(Connection $connection, string $prefix): void
    {
        $connection->executeStatement(
            'DELETE FROM s_nuevo5_secret WHERE `name` = :name OR LEFT(`name`, CHAR_LENGTH(:name) + 1) = CONCAT(:name, \'.\')',
            ['name' => self::USE . $prefix]
        );
    }

    /**
     * @internal
     */
    public static function assertName(string $name): void
    {
        if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/D', $name) !== 1 || \strlen($name) > 50) {
            throw new InvalidArgumentException('The name of a secret may contain a-z, 0-9, "-" and "." only and at most 50 characters.');
        }
    }

    private static function format(string $hex): string
    {
        return WebhookSignature::PREFIX . base64_encode((string) hex2bin($hex));
    }
}
