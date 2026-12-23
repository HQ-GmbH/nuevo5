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

namespace Shopware\Bundle\MailBundle\Service\Filter;

use Enlight_Components_Mail;
use Shopware_Components_Config;

abstract class AssociationExistsFilter implements MailFilterInterface
{
    /**
     * @var bool
     */
    private $active;

    /**
     * @var array
     */
    private $associations;

    private ?Shopware_Components_Config $config;

    public function __construct(bool $active, array $associations, ?Shopware_Components_Config $config = null)
    {
        $this->config = $config;
        $this->active = $active;
        $this->associations = $associations;
    }

    public function filter(?Enlight_Components_Mail $mail): ?Enlight_Components_Mail
    {
        if ($mail === null || !$this->isActive()) {
            return $mail;
        }

        foreach ($this->associations as $association) {
            if ($mail->getAssociation($association) !== null) {
                return null;
            }
        }

        return $mail;
    }

    public function getName(): string
    {
        return self::class;
    }

    /**
     * nuevo5: with the configuration the current setting counts, also in a worker that runs for an hour.
     */
    private function isActive(): bool
    {
        if ($this->config === null) {
            return $this->active;
        }

        return \in_array($this->getName(), (array) $this->config->get('mailLogActiveFilters'), true);
    }
}
