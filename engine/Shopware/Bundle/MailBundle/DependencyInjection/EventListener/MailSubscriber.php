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

use Enlight_Event_EventArgs;
use Shopware\Bundle\MailBundle\Service\LogServiceInterface;
use Shopware_Components_Config;

class MailSubscriber implements \Enlight\Event\SubscriberInterface
{
    /**
     * @var LogServiceInterface
     */
    private $logService;

    /**
     * @var bool
     */
    private $active;

    private ?Shopware_Components_Config $config;

    public function __construct(LogServiceInterface $logService, bool $active, ?Shopware_Components_Config $config = null)
    {
        $this->config = $config;
        $this->logService = $logService;
        $this->active = $active;
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'Enlight_Components_Mail_Send' => 'onSendMail',
        ];
    }

    public function onSendMail(Enlight_Event_EventArgs $args): void
    {
        // nuevo5: a worker runs for an hour, the log can be switched on meanwhile
        if (!($this->config !== null ? (bool) $this->config->get('mailLogActive') : $this->active)) {
            return;
        }

        $this->logService->log($args->get('mail'));
    }
}
