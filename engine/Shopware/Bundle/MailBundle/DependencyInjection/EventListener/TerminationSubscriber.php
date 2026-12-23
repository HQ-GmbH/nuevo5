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
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\MailBundle\DependencyInjection\EventListener;

use Shopware\Bundle\MailBundle\Service\LogServiceInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\HttpKernel\KernelEvents;

class TerminationSubscriber implements \Enlight\Event\SubscriberInterface
{
    /**
     * @var LogServiceInterface
     */
    private $logService;

    public function __construct(LogServiceInterface $logservice)
    {
        $this->logService = $logservice;
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::TERMINATE => 'onTermination',
            ConsoleEvents::TERMINATE => 'onTermination',
        ];
    }

    public function onTermination(): void
    {
        // nuevo5: whether a mail is logged was decided when it was sent; the log may have been switched on or off since the
        // process started. Without entries this does nothing.
        $this->logService->flush();
    }
}
