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

use Nuevo5\AdminApi\SearchSettings\ListingElements;
use Shopware\Models\Search\CustomSorting;

/**
 * @extends Shopware_Controllers_Backend_Application<CustomSorting>
 */
class Shopware_Controllers_Backend_CustomSorting extends Shopware_Controllers_Backend_Application
{
    protected $model = CustomSorting::class;

    public function copyCategorySettingsAction()
    {
        $categoryId = (int) $this->Request()->getParam('categoryId');

        $connection = $this->container->get(\Doctrine\DBAL\Connection::class);

        $data = $connection->fetchAssociative(
            'SELECT `hide_sortings`, `sorting_ids` FROM s_categories WHERE id = :id',
            ['id' => $categoryId]
        ) ?: [];

        $connection->executeStatement(
            'UPDATE s_categories SET `hide_sortings` = :hideSortings, `sorting_ids` = :sortingIds WHERE path LIKE :path',
            [
                'hideSortings' => (int) ($data['hide_sortings'] ?? 0),
                'sortingIds' => (string) ($data['sorting_ids'] ?? ''),
                'path' => '%|' . $categoryId . '|%',
            ]
        );

        $this->View()->assign('success', true);
    }

    public function changePositionAction()
    {
        $target = $this->Request()->getParam('targetId');
        $moved = $this->get(ListingElements::class)->move(
            ListingElements::SORTING,
            (int) $this->Request()->getParam('id'),
            (int) $this->Request()->getParam('position'),
            is_numeric($target) ? (int) $target : null,
            $this->Request()->getParam('dropPosition') === 'before'
        );

        $this->View()->assign('success', $moved);
    }

    /**
     * {@inheritdoc}
     */
    protected function initAcl()
    {
        $this->setAclResourceName('config');
        $this->addAclPermissionAnyOf(
            [['config', 'read'], ['category', 'read']],
            ['list', 'detail', 'searchAssociation', 'reloadAssociation']
        );
        $this->addAclPermissions('create', ['create']);
        $this->addAclPermissions('update', ['update', 'changePosition']);
        $this->addAclPermissions('delete', ['delete']);
        $this->addAclPermissions('update', ['copyCategorySettings'], 'category');
    }
}
