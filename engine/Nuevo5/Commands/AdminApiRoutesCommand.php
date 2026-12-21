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

use Nuevo5\AdminApi\Http\AdminApiHandler;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Routing\RouteLoader;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists all Admin API routes, core and plugins (docs/admin-api/README.md).
 */
class AdminApiRoutesCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:admin-api:routes')
            ->setDescription('Lists the routes of the Admin API with method, path, required privilege and accepted query parameters.')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output as JSON');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $handler = $this->container->get(AdminApiHandler::class);
        $prefix = '/' . $this->container->get(AdminPaths::class)->getApiPath();
        $routes = RouteLoader::describe($handler->getRoutes());

        if ($input->getOption('json')) {
            $output->writeln((string) json_encode(['prefix' => $prefix, 'routes' => $routes], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Method', 'Path', 'Name', 'Privilege', 'Query']);
        foreach ($routes as $route) {
            $table->addRow([$route['method'], $prefix . $route['path'], $route['name'], $route['acl'], implode(', ', $route['query'])]);
        }
        $table->render();

        return self::SUCCESS;
    }
}
