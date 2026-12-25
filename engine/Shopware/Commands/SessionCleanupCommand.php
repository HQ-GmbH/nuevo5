<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Commands;

use Doctrine\DBAL\Connection;
use Shopware\Models\Shop\Shop;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class SessionCleanupCommand extends ShopwareCommand
{
    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->setName('sw:session:cleanup')
            ->setDescription('Removes expired sessions')
            ->setHelp(
                <<<'EOF'
The <info>%command.name%</info> command removes expired sessions of the storefront and the backend.
This is most useful combined with <comment>gc_probability: 0</comment> to disable session garbage collection during runtime.
EOF
            )
        ;
    }

    /**
     * {@inheritdoc}
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $backendCount = $this->removeExpiredBackendSessions();
        if ($backendCount !== null) {
            $io->success(sprintf('Successfully removed %d expired backend sessions', $backendCount));
        }

        if ($this->container->getParameter('shopware.session.save_handler') === 'file') {
            $io->error('Session save handler "file" is not supported');

            return 1;
        }

        /** @var Shop $shop */
        $shop = $this->container->get('models')->getRepository(Shop::class)->getDefault();
        $this->container->get('shopware.components.shop_registration_service')->registerShop($shop);

        $count = session_gc();
        session_destroy();

        $io->success(sprintf('Successfully removed %d expired sessions', $count));

        return 0;
    }

    /**
     * nuevo5: null if the sessions of the backend are not stored in the database
     */
    private function removeExpiredBackendSessions(): ?int
    {
        /** @var array<string, mixed> $options */
        $options = $this->container->getParameter('shopware.backendsession');
        if (($options['save_handler'] ?? 'db') !== 'db') {
            return null;
        }

        return (int) $this->container->get(Connection::class)->executeStatement(
            'DELETE FROM s_core_sessions_backend WHERE expiry < :now',
            ['now' => time()]
        );
    }
}
