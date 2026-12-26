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
 * since 2026-12-26; see CHANGELOG.md and the Git history for details.
 */

class Shopware_Controllers_Widgets_Error extends Shopware_Controllers_Frontend_Error
{
    /**
     * A widget is part of a page (ESI, AJAX): its error is a status code and never a page of its own.
     */
    public function preDispatch()
    {
        $this->Response()->setHeader('x-robots-tag', 'noindex', true);

        if ($this->Request()->getActionName() !== 'service') {
            $this->View()->loadTemplate('widgets/error/generic_error.tpl');
        }
    }

    /**
     * nuevo5: the settings for missing pages (landing page, status code) are for pages. With them, a missing widget
     * would answer with a whole page or as if it had been found.
     *
     * @return void
     */
    public function pageNotFoundErrorAction()
    {
        // Not to be logged as an error, as for pages
        $this->Response()->unsetExceptions();
        $this->forward('genericError', null, null, ['code' => 404]);
    }

    public function serviceAction()
    {
        $this->Response()->setStatusCode(503);

        // do not render a template when in service mode
        $this->Front()->Plugins()->ViewRenderer()->setNoRender(true);
    }
}
