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

namespace Nuevo5\AdminApi\Controller;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\SystemInfo\FileIntegrity;
use Nuevo5\AdminApi\SystemInfo\LibraryList;
use Nuevo5\AdminApi\SystemInfo\PhpInformation;
use Nuevo5\AdminApi\SystemInfo\ServerRequirements;
use Nuevo5\AdminApi\SystemInfo\SupportEnd;
use Nuevo5\Components\Update\Nuevo5Version;
use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use Shopware\Bundle\MediaBundle\OptimizerServiceInterface;
use Shopware\Components\Check\MySQLVersionExtractor;
use Shopware_Components_Check_Path;
use Shopware_Components_Config;
use Symfony\Component\HttpFoundation\Request;

/**
 * State of the server and the installation, classic module "Systeminfo" (docs/backend/system-info.md).
 */
final class SystemInfoController
{
    public function __construct(
        private readonly Connection $connection,
        private readonly ServerRequirements $requirements,
        private readonly WebserverProtectionCheck $webserver,
        private readonly FileIntegrity $integrity,
        private readonly PhpInformation $php,
        private readonly LibraryList $libraries,
        private readonly SupportEnd $support,
        private readonly OptimizerServiceInterface $optimizers,
        private readonly Shopware_Components_Config $config,
        private readonly string $rootDir,
        private readonly string $revision,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system/requirements', methods: ['GET'], name: 'system.requirements', acl: 'systeminfo:read')]
    public function requirements(Request $request, AdminApiContext $context): array
    {
        return $this->requirements->read();
    }

    /**
     * Requests protected paths of the main shop as a visitor would. Only on demand: it takes some seconds.
     *
     * @return array{address: string|null, data: list<array{key: string, path: string, status: string, httpStatus: int|null, reason: string|null}>}
     */
    #[AdminRoute(path: '/system/webserver/check', methods: ['POST'], name: 'system.webserver.check', acl: 'systeminfo:read')]
    public function webserver(Request $request, AdminApiContext $context): array
    {
        return ['address' => $this->webserver->baseUrl(), 'data' => $this->webserver->run()];
    }

    /**
     * Directories and files the shop must be able to write to.
     *
     * @return array{data: list<array{name: string, exists: bool, writable: bool}>}
     */
    #[AdminRoute(path: '/system/paths', methods: ['GET'], name: 'system.paths', acl: 'systeminfo:read')]
    public function paths(Request $request, AdminApiContext $context): array
    {
        $list = (new Shopware_Components_Check_Path())->setBasePath($this->rootDir)->toArray();
        $data = [];
        foreach ($list as $path) {
            $name = (string) $path['name'];
            $data[] = ['name' => $name, 'exists' => file_exists($this->rootDir . '/' . $name), 'writable' => (bool) $path['result']];
        }

        return ['data' => $data];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system/integrity', methods: ['GET'], name: 'system.integrity', acl: 'systeminfo:read')]
    public function integrity(Request $request, AdminApiContext $context): array
    {
        @set_time_limit(300);

        return $this->integrity->check();
    }

    /**
     * @return array{version: string|null, base: string, revision: string|null, php: string, database: array{name: string, version: string}, plugins: list<array{name: string, label: string, namespace: string, source: string, version: string, active: bool, installed: bool}>}
     */
    #[AdminRoute(path: '/system/versions', methods: ['GET'], name: 'system.versions', acl: 'systeminfo:read')]
    public function versions(Request $request, AdminApiContext $context): array
    {
        [$platform, $version] = MySQLVersionExtractor::extract((string) $this->connection->fetchOne('SELECT VERSION()'));
        $plugins = $this->connection->fetchAllAssociative('SELECT name, label, namespace, source, version, active, installation_date FROM s_core_plugins ORDER BY label, name');

        return [
            // null: a development version
            'version' => Nuevo5Version::installed(),
            // Version of the release this project is based on
            'base' => (string) $this->config->get('Version'),
            // The placeholder is only replaced in release packages
            'revision' => str_contains($this->revision, '___') || $this->revision === '' ? null : $this->revision,
            'php' => PHP_VERSION,
            'database' => ['name' => $platform === 'mariadb' ? 'MariaDB' : 'MySQL', 'version' => $version],
            'plugins' => array_map(static fn (array $row): array => [
                'name' => (string) $row['name'],
                'label' => (string) ($row['label'] ?? '') !== '' ? (string) $row['label'] : (string) $row['name'],
                'namespace' => (string) $row['namespace'],
                'source' => (string) $row['source'],
                'version' => (string) $row['version'],
                'active' => (int) $row['active'] === 1,
                'installed' => $row['installation_date'] !== null,
            ], $plugins),
        ];
    }

    /**
     * Libraries of other projects with version and licence, and how long PHP and the database get security updates.
     * Everything comes from files of the shop, nothing is asked on the internet.
     *
     * @return array{support: array{asOf: string, products: list<array<string, mixed>>}, data: list<array<string, mixed>>, missing: list<string>}
     */
    #[AdminRoute(path: '/system/libraries', methods: ['GET'], name: 'system.libraries', acl: 'systeminfo:read')]
    public function libraries(Request $request, AdminApiContext $context): array
    {
        return ['support' => $this->support->describe(new DateTimeImmutable())] + $this->libraries->read();
    }

    /**
     * Programs that make images smaller when they are uploaded.
     *
     * @return array{data: list<array{name: string, mimeTypes: list<string>, runnable: bool}>}
     */
    #[AdminRoute(path: '/system/optimizers', methods: ['GET'], name: 'system.optimizers', acl: 'systeminfo:read')]
    public function optimizers(Request $request, AdminApiContext $context): array
    {
        $data = [];
        foreach ($this->optimizers->getOptimizers() as $optimizer) {
            $data[] = [
                'name' => (string) $optimizer->getName(),
                'mimeTypes' => array_values(array_map('strval', $optimizer->getSupportedMimeTypes())),
                'runnable' => (bool) $optimizer->isRunnable(),
            ];
        }

        return ['data' => $data];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/system/php', methods: ['GET'], name: 'system.php', acl: 'systeminfo:read')]
    public function php(Request $request, AdminApiContext $context): array
    {
        return $this->php->read();
    }
}
