<?php

declare(strict_types=1);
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
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Controllers\Widgets;

use Enlight_Controller_Action;

class Blog extends Enlight_Controller_Action
{
    public function formAction(): void
    {
        $this->Response()->headers->set('cache-control', 'private');
        $formData = $this->Request()->getParam('formData');
        if ($formData === null && $this->Request()->getParam('customerData')) {
            $formData = $this->getCustomerData();
        }
        $this->View()->assign('sFormData', $formData);
        $this->View()->assign('sErrorFlag', $this->Request()->getParam('errorFlags'));
        $this->View()->assign('sArticleId', $this->Request()->getParam('sArticleId'));
    }

    /**
     * @return array{eMail: string, name: string}|null
     */
    private function getCustomerData(): ?array
    {
        if (empty($this->container->get('session')->get('sUserId'))) {
            return null;
        }
        $customer = $this->container->get('modules')->Admin()->sGetUserData();
        if (!\is_array($customer)) {
            return null;
        }

        return [
            'eMail' => (string) ($customer['additional']['user']['email'] ?? ''),
            'name' => trim(($customer['billingaddress']['firstname'] ?? '') . ' ' . ($customer['billingaddress']['lastname'] ?? '')),
        ];
    }
}
