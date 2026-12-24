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

namespace Nuevo5\Commands;

use InvalidArgumentException;
use Nuevo5\PluginMigration\Migration\ConsentRequest;
use Nuevo5\PluginMigration\Migration\PluginSource;
use Nuevo5\PluginMigration\Migration\Workspace;
use Nuevo5\PluginMigration\Plugin\PluginInfo;
use PhpParser\ParserFactory;
use RuntimeException;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Common part of the plugin migration commands: source argument, consent option and work directory below var/.
 */
abstract class AbstractPluginMigrationCommand extends ShopwareCommand
{
    public const EXIT_OK = 0;
    public const EXIT_BLOCKED = 1;
    public const EXIT_NOT_POSSIBLE = 2;

    public const WORK_DIRECTORY = 'var/plugin-migration';

    protected function configureSource(): void
    {
        $this
            ->addArgument('source', InputArgument::REQUIRED, 'Plugin directory or ZIP file of the plugin.')
            ->addOption('vendor-consent', null, InputOption::VALUE_NONE, 'Confirms the written consent of the vendor for plugins without a recognised open-source licence.');
    }

    protected function openSource(InputInterface $input): PluginSource
    {
        $source = $input->getArgument('source');
        if (!\is_string($source) || $source === '') {
            throw new InvalidArgumentException('Missing source.');
        }
        if (!class_exists(ParserFactory::class)) {
            // nikic/php-parser is a runtime dependency of the core (composer.json "require"); it can still be missing in custom installations.
            throw new RuntimeException('Das Plugin-Migrationstool braucht das Paket nikic/php-parser; es ist nicht installiert. Bitte "composer install" ausführen.');
        }

        return PluginSource::open($source, new Workspace($this->projectDirectory() . '/' . self::WORK_DIRECTORY));
    }

    /**
     * False (after printing the request template) if the plugin needs the consent of its vendor and the option is
     * missing. The template is only printed; nothing is sent.
     */
    protected function checkConsent(InputInterface $input, OutputInterface $output, PluginInfo $plugin, bool $json): bool
    {
        if (!$plugin->requiresConsent() || $input->getOption('vendor-consent')) {
            return true;
        }
        $template = ConsentRequest::template($plugin);
        if ($json) {
            $output->writeln(json_encode([
                'plugin' => $plugin->toArray(),
                'consentRequired' => true,
                'requestTemplate' => $template,
            ], \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR), OutputInterface::OUTPUT_RAW);

            return false;
        }
        $output->writeln(sprintf('<error>Das Plugin „%s“ hat keine erkannte Open-Source-Lizenz.</error>', $plugin->name));
        $output->writeln([
            ...array_filter([$plugin->licenseFileHint()]),
            'Anpassen nur mit schriftlicher Zustimmung des Herstellers. Liegt sie vor, den Befehl mit --vendor-consent wiederholen.',
            'Vorlage für die Anfrage an den Hersteller (wird nicht versendet):',
            '',
            $template,
        ], OutputInterface::OUTPUT_RAW);

        return false;
    }

    private function projectDirectory(): string
    {
        $directory = $this->container->getParameter('kernel.project_dir');

        return \is_string($directory) ? rtrim($directory, '/') : (string) getcwd();
    }
}
