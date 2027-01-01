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

use Nuevo5\Components\Document\DocumentLog;
use Nuevo5\Components\Document\DocumentPositions;
use Shopware\Commands\ShopwareCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Compares the files and the stored positions of the documents of all orders with the checksums stored when they were created. Documents from
 * before the log have none and are left out.
 */
class DocumentsVerifyCommand extends ShopwareCommand
{
    protected function configure(): void
    {
        $this
            ->setName('nuevo5:documents:verify')
            ->setDescription('Compares the files and positions of the documents of orders with their checksums; exit code 1 if one was changed or is missing.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $count = 0;
        $wrong = 0;
        foreach ($this->container->get(DocumentLog::class)->verify() as $document) {
            ++$count;
            if ($document['state'] !== DocumentLog::FILE_OK) {
                ++$wrong;
                $output->writeln(sprintf('<error>%s: document %s (id %d, order id %d)</error>', $document['state'], $document['number'], $document['id'], $document['orderId']));
            }
        }
        // The positions of the documents, as they were stored when the documents were created
        foreach ($this->container->get(DocumentPositions::class)->verify() as $document) {
            if (!$document['intact']) {
                ++$wrong;
                $output->writeln(sprintf('<error>positions changed: document %s (id %d, order id %d)</error>', $document['number'], $document['id'], $document['orderId']));
            }
        }
        $output->writeln(sprintf('%d documents checked, %d changed or missing.', $count, $wrong));

        return $wrong === 0 ? self::SUCCESS : self::FAILURE;
    }
}
