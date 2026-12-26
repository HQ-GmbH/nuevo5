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

namespace Nuevo5\PluginSdk\Command;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadCheck;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadResult;
use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use Nuevo5\PluginSdk\Extension\PluginFolders;
use Nuevo5\PluginSdk\Internal\AclFile;
use Nuevo5\PluginSdk\Internal\AclSynchronizer;
use Nuevo5\PluginSdk\Internal\ExtensionCheck;
use Nuevo5\PluginSdk\Internal\PluginProbe;
use Nuevo5\PluginSdk\SdkVersion;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Checks a plugin against the rules of the plugin SDK (docs/backend/plugin-sdk-server.md). For vendors, also in their CI:
 * the exit code is 1 if there are errors.
 *
 * @phpstan-import-type Finding from ExtensionCheck
 */
final class ExtensionCheckCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:extension:check')
            ->setDescription('Checks a plugin against the rules of the plugin SDK: manifest, files, services, rights and routes.')
            ->addArgument('plugin', InputArgument::REQUIRED, 'Technical name of the plugin')
            ->setHelp('The plugin must be in custom/plugins or custom/project. If it is not switched on, the shop is started once with it in a separate process. Exit code 1 if there are errors.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $plugin = (string) $input->getArgument('plugin');
        $directory = $this->container->get(PluginFolders::class)->find($plugin);
        if ($directory === null) {
            $output->writeln(\sprintf('<error>The shop does not know the plugin "%s". It must be in custom/plugins or custom/project.</error>', OutputFormatter::escape($plugin)));

            return self::FAILURE;
        }

        $findings = [...ExtensionCheck::run($directory), ...$this->checkRights($plugin, $directory), ...$this->checkRunning($plugin, $output)];
        $errors = 0;
        foreach (array_unique($findings, \SORT_REGULAR) as ['level' => $level, 'text' => $text]) {
            $errors += $level === 'error' ? 1 : 0;
            $output->writeln(\sprintf($level === 'error' ? '<error>Error</error>   %s' : '<comment>Warning</comment> %s', OutputFormatter::escape($text)));
        }
        $output->writeln($errors === 0
            ? \sprintf('<info>No errors. SDK version of this shop: %s</info>', SdkVersion::current())
            : \sprintf('%d errors. SDK version of this shop: %s', $errors, SdkVersion::current()));

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return list<Finding>
     */
    private function checkRights(string $plugin, string $directory): array
    {
        try {
            $resources = AclFile::ofPlugin($directory) ?? [];
        } catch (InvalidArgumentException) {
            // Named by ExtensionCheck
            return [];
        }
        $findings = [];
        foreach ($resources !== [] ? $this->container->get(AclSynchronizer::class)->compare($plugin, $resources)['taken'] : [] as $resource => $owner) {
            $findings[] = ['level' => 'error', 'text' => \sprintf('%s: the resource "%s" already belongs to %s.', AclFile::PATH, $resource, $owner ?? 'nuevo5')];
        }
        $manifest = ExtensionManifest::read($directory);
        foreach (array_unique([...$manifest->rights ?? [], ...$manifest->credentialRights ?? []], \SORT_REGULAR) as [$resource, $privilege]) {
            if (!isset($resources[$resource]['privileges'][$privilege]) && !$this->exists($resource, $privilege)) {
                $findings[] = ['level' => 'warning', 'text' => \sprintf('%s: the right "%s:%s" does not exist.', ExtensionManifest::FILE, $resource, $privilege)];
            }
        }

        return $findings;
    }

    private function exists(string $resource, string $privilege): bool
    {
        return $this->container->get(Connection::class)->fetchOne(
            'SELECT 1 FROM s_core_acl_resources r INNER JOIN s_core_acl_privileges p ON p.resourceID = r.id WHERE r.name = ? AND p.name = ?',
            [$resource, $privilege]
        ) !== false;
    }

    /**
     * What only shows with the plugin switched on: services, routes, tiles, reports.
     *
     * @return list<Finding>
     */
    private function checkRunning(string $plugin, OutputInterface $output): array
    {
        if ($this->container->get(PluginFolders::class)->isActive($plugin)) {
            $probe = $this->container->get(PluginProbe::class);
            $faults = array_map(static fn (array $fault): array => ['level' => $fault['level'], 'text' => $fault['message']], $probe->check($plugin));

            return [...$faults, ...self::warnings($probe->hints($plugin))];
        }
        $output->writeln('The plugin is not switched on. The shop is started once with it.');
        $result = $this->container->get(PluginLoadCheck::class)->check([$plugin]);

        return match ($result->status) {
            PluginLoadResult::FAILED => [['level' => 'error', 'text' => (string) $result->reason]],
            PluginLoadResult::SKIPPED => [['level' => 'warning', 'text' => 'Services and routes were not checked. ' . $result->reason]],
            default => self::warnings([...$result->notes, ...$result->hints]),
        };
    }

    /**
     * @param list<string> $texts
     *
     * @return list<Finding>
     */
    private static function warnings(array $texts): array
    {
        return array_map(static fn (string $text): array => ['level' => 'warning', 'text' => $text], $texts);
    }
}
