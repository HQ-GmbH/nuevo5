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

use Shopware\Components\CSRFWhitelistAware;

class Shopware_Controllers_Backend_Document extends Enlight_Controller_Action implements CSRFWhitelistAware
{
    /**
     * Generate pdf invoice
     */
    public function indexAction()
    {
        $this->denyUnlessDocumentAllowed();

        $id = $this->Request()->id;
        $netto = $this->Request()->ust_free;
        if ($netto === 'false') {
            $netto = false;
        }
        $typ = $this->Request()->typ;
        $voucher = $this->Request()->voucher;
        $date = $this->Request()->date;
        $delivery_date = $this->Request()->delivery_date;
        $bid = $this->Request()->bid;
        $renderer = strtolower($this->Request()->getParam('renderer', 'pdf')); // html / pdf
        if (!\in_array($renderer, ['html', 'pdf'])) {
            $renderer = 'pdf';
        }
        $this->View()->setTemplate();
        $document = Shopware_Components_Document::initDocument(
            $id,
            $typ,
            [
                'netto' => $netto,
                'bid' => $bid,
                'voucher' => $voucher,
                'date' => $date,
                'delivery_date' => $delivery_date,
                'shippingCostsAsPosition' => true,
                '_renderer' => $renderer,
                '_preview' => $this->Request()->preview,
                '_previewForcePagebreak' => $this->Request()->pagebreak,
                '_previewSample' => $this->Request()->sampleData,
                'docComment' => mb_convert_encoding((string) $this->Request()->docComment, 'ISO-8859-1', 'UTF-8'),
                'forceTaxCheck' => $this->Request()->forceTaxCheck,
            ]
        );

        $document->render();
    }

    /**
     * Duplicate document properties
     */
    public function duplicatePropertiesAction()
    {
        $this->View()->setTemplate();
        $this->denyUnlessAnyAllowed([['config', 'update']]);
        $id = (int) $this->Request()->id;

        // Without a source the boxes of all other types would only be removed.
        if (!Shopware()->Db()->fetchOne('SELECT 1 FROM s_core_documents_box WHERE documentID = ? LIMIT 1', [$id])) {
            return;
        }

        // Update statement
        $getDocumentTypes = Shopware()->Db()->fetchAll(
            'SELECT DISTINCT id FROM s_core_documents WHERE id != ?',
            [$id]
        );
        foreach ($getDocumentTypes as $targetID) {
            Shopware()->Db()->query(
                'DELETE FROM s_core_documents_box WHERE documentID = ?',
                [$targetID['id']]
            );
            $sqlDuplicate = 'INSERT IGNORE INTO s_core_documents_box
                SELECT NULL AS id, ? AS documentID , name, style, value
                FROM s_core_documents_box WHERE `documentID` = ?;
            ';
            Shopware()->Db()->query($sqlDuplicate, [$targetID['id'], $id]);
        }
    }

    /**
     * Returns a list with actions which should not be validated for CSRF protection
     *
     * @return string[]
     */
    public function getWhitelistedCSRFActions()
    {
        // Only the preview is opened as a link, it changes nothing.
        return $this->isPreview() ? ['index'] : [];
    }

    private function isPreview(): bool
    {
        return (bool) $this->Request()->getParam('preview');
    }

    /**
     * The preview of the document settings uses sample data, other documents belong to an order. Without preview the
     * document is stored for the order.
     */
    private function denyUnlessDocumentAllowed(): void
    {
        if (!$this->isPreview()) {
            $this->denyUnlessAnyAllowed([['order', 'update']]);
        } elseif ($this->Request()->getParam('sampleData')) {
            $this->denyUnlessAnyAllowed([['config', 'read'], ['order', 'read']]);
        } else {
            $this->denyUnlessAnyAllowed([['order', 'read']]);
        }
    }

    /**
     * @param list<array{string, string}> $rights pairs of resource and privilege, one of them is enough
     *
     * @throws Enlight_Controller_Exception
     */
    private function denyUnlessAnyAllowed(array $rights): void
    {
        $auth = Shopware()->Plugins()->Backend()->Auth();
        if (!$auth->shouldAuth()) {
            return;
        }
        foreach ($rights as [$resource, $privilege]) {
            if ($auth->isAllowed(['resource' => $resource, 'privilege' => $privilege])) {
                return;
            }
        }

        throw new Enlight_Controller_Exception('Permission denied', 401);
    }
}
