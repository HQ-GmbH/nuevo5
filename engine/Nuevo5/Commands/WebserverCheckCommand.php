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

use Nuevo5\Components\Webserver\WebserverProtectionCheck;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Self-test of the web server as in the module "System information": requests paths that must never be delivered
 * from the main shop. Exit code 1 if one of them is delivered, 2 if a path could not be checked, so that it can run
 * after a deployment. Paths behind a password protection (HTTP 401) are shown as not checked and are no error.
 */
class WebserverCheckCommand extends ShopwareCommand
{
    public const EXIT_EXPOSED = 1;
    public const EXIT_UNKNOWN = 2;

    protected function configure(): void
    {
        $this
            ->setName('nuevo5:webserver:check')
            ->setDescription('Checks from the outside that the web server blocks paths that must never be delivered (admin-app/, var/, documents, .git, .env, PHP files of the shop and the updater).');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $check = $this->container->get(WebserverProtectionCheck::class);
        $output->writeln(\sprintf('Main shop: %s', $check->baseUrl() ?? '(no host)'));
        $table = new Table($output);
        $table->setHeaders(['Check', 'Path', 'HTTP', 'Result']);
        $exposed = false;
        $unknown = false;
        $skipped = false;
        foreach ($check->run() as $result) {
            $exposed = $exposed || $result['status'] === WebserverProtectionCheck::STATUS_EXPOSED;
            $unknown = $unknown || $result['status'] === WebserverProtectionCheck::STATUS_UNKNOWN;
            $skipped = $skipped || $result['status'] === WebserverProtectionCheck::STATUS_SKIPPED;
            $table->addRow([
                $result['key'],
                $result['path'],
                $result['httpStatus'] ?? '-',
                match ($result['status']) {
                    WebserverProtectionCheck::STATUS_OK => 'ok',
                    WebserverProtectionCheck::STATUS_EXPOSED => 'DELIVERED – block it in the web server configuration',
                    WebserverProtectionCheck::STATUS_SKIPPED => 'not checked (password protection)',
                    default => 'not checked (' . ($result['reason'] ?? '') . ')',
                },
            ]);
        }
        $table->render();
        if ($skipped) {
            $output->writeln('The shop is behind a password protection (HTTP 401). Check again once it has been removed.');
        }

        return $exposed ? self::EXIT_EXPOSED : ($unknown ? self::EXIT_UNKNOWN : self::SUCCESS);
    }
}
