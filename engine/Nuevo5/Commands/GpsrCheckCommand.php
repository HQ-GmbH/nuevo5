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

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Legal\GpsrCheck;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists active articles whose manufacturer lacks details required by Art. 19 of Regulation (EU) 2023/988.
 * Only reports: the exit code is 0 unless --fail-on-missing is given.
 */
class GpsrCheckCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:legal:gpsr-check')
            ->setDescription('Lists active articles with missing manufacturer details (GPSR, Art. 19 Regulation (EU) 2023/988).')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of articles listed', '200')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output as JSON')
            ->addOption('fail-on-missing', null, InputOption::VALUE_NONE, 'Exit code 1 if articles are affected (for scripts)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $check = new GpsrCheck($this->container->get(Connection::class));
        $limit = max(1, (int) $input->getOption('limit'));
        $total = $check->countArticles();
        $articles = $check->findArticles($limit);

        if ($input->getOption('json')) {
            $output->writeln((string) json_encode([
                'active' => $check->isActive(),
                'total' => $total,
                'manufacturers' => $check->countManufacturers(),
                'articles' => $articles,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            if (!$check->isActive()) {
                $output->writeln('<comment>Note: the option "Show manufacturer details and safety information (GPSR)" is off in all shops.</comment>');
            }
            $table = new Table($output);
            $table->setHeaders(['ID', 'Number', 'Article', 'Manufacturer', 'Missing']);
            foreach ($articles as $article) {
                $table->addRow([$article['articleId'], $article['number'], $article['name'], $article['manufacturer'] ?? '-', implode(', ', $article['missing'])]);
            }
            $table->render();
            $output->writeln(sprintf('%d active article(s) with missing manufacturer details.', $total));
        }

        return $total > 0 && $input->getOption('fail-on-missing') ? self::FAILURE : self::SUCCESS;
    }
}
