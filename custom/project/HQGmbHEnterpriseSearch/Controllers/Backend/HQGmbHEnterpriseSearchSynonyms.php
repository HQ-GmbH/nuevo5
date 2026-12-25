<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Controllers\Backend;

use HQGmbHEnterpriseSearch\AdminApi\AclResource;
use HQGmbHEnterpriseSearch\Models\SynonymGroups;

/**
 * Description of HQGmbHEnterpriseSearchSynonyms
 *
 * @author HQ GmbH
 */

class HQGmbHEnterpriseSearchSynonyms extends \Shopware_Controllers_Backend_Application
{
    protected $model = SynonymGroups::class;
    protected $alias = 'synonymGroups';
    protected $filterFields = ['groupName'];
    protected $sortFields = ['groupName', 'active'];
    
    public function cloneSynonymGroupAction()
    {
        $id = (int) $this->Request()->getParam('synonymGroupId');

        if (empty($id)) {
            $this->View()->assign(
                [
                    'success' => false,
                    'message' => 'No valid synonym group ID passed!',
                ]
            );

            return;
        }

        /** @var \HQGmbHEnterpriseSearch\Models\SynonymGroups $synonymGroup */
        $synonymGroup = $this->get('models')->find($this->model, $id);
        if ($synonymGroup === null) {
            $this->View()->assign(['success' => false, 'message' => 'Synonym group not found.']);

            return;
        }

        $newSynonymGroup = clone $synonymGroup;
        $newSynonymGroup->setGroupName($newSynonymGroup->getGroupName() . 'Clone');

        $this->get('models')->persist($newSynonymGroup);
        $this->get('models')->flush();

        $this->View()->assign(
            [
                'success' => true,
                'synonymGroupId' => $newSynonymGroup->getId(),
            ]
        );
    }
    
    public function searchAssociation($search, $association, $offset, $limit, $id = null, $filter = [], $sort = []){
        // The association search ignores the entered term, like the original module did.
        return parent::searchAssociation('', $association, $offset, $limit, $id, $filter, $sort);
    }
    
    public function updateAction()
    {
        $data = $this->Request()->getParams();
        // save() creates a group if the ID is missing or unknown
        if ($this->getRepository()->find((int) ($data['id'] ?? 0)) === null) {
            $this->denyUnlessActionAllowed('create');
        }

        $validFrom = null;
        if (!empty($data['normalSearchValidFrom']) &&
            !empty($data['normalSearchValidFromTime'])) {
            $fromDate = new \DateTime($data['normalSearchValidFrom']);
            $fromTime = new \DateTime($data['normalSearchValidFromTime']);

            $validFrom = $fromDate->format('d.m.Y') . ' ' . $fromTime->format('H:i');
        }

        $validTo = null;
        if (!empty($data['normalSearchValidTo']) &&
            !empty($data['normalSearchValidToTime'])) {
            $toDate = new \DateTime($data['normalSearchValidTo']);
            $toTime = new \DateTime($data['normalSearchValidToTime']);

            $validTo = $toDate->format('d.m.Y') . ' ' . $toTime->format('H:i');
        }
        $data['normalSearchValidFrom'] = $validFrom;
        $data['normalSearchValidTo'] = $validTo;
        unset($data['normalSearchValidToTime']);
        unset($data['normalSearchValidFromTime']);
        $this->View()->assign(
            $this->save(
                $data
            )
        );
    }
    
    protected function getAdditionalDetailData(array $data)
    {
        $validFrom = $data['normalSearchValidFrom'];
        $validTo = $data['normalSearchValidTo'];

        /** @var \DateTimeInterface $validFrom */
        if ($validFrom instanceof \DateTimeInterface) {
            $data['normalSearchValidFrom'] = $validFrom->format('d.m.Y');
            $data['normalSearchValidFromTime'] = $validFrom->format('H:i');
        }

        /** @var \DateTimeInterface $validTo */
        if ($validTo instanceof \DateTimeInterface) {
            $data['normalSearchValidTo'] = $validTo->format('d.m.Y');
            $data['normalSearchValidToTime'] = $validTo->format('H:i');
        }
        
        return $data;
    }

    protected function getDetailQuery($id)
    {
        $builder = parent::getDetailQuery($id);

        $builder->addSelect(['synonyms', 'shop'])
            ->leftJoin('synonymGroups.synonyms', 'synonyms')
            ->leftJoin('synonymGroups.shop', 'shop');

        return $builder;
    }

    protected function getListQuery()
    {
        $shopId = (int) $this->Request()->getParam('shopId');

        $builder = parent::getListQuery();
        $builder->leftJoin($this->alias . '.shop', 'shop')
            ->addSelect(['shop'])
            ->where($this->alias . '.shop = :shopId')
            ->setParameter('shopId', $shopId);

        return $builder;
    }

    protected function getFilterConditions($filters, $model, $alias, $whiteList = [])
    {
        $conditions = parent::getFilterConditions($filters, $model, $alias, $whiteList);

        foreach ($conditions as &$condition) {
            if ($condition['property'] == 'synonymGroups.groupName') {
                unset($condition['operator']);
            }
        }

        return $conditions;
    }

    protected function initAcl(): void
    {
        $this->setAclResourceName(AclResource::NAME);
        $this->addAclPermissions(AclResource::CREATE, ['create', 'cloneSynonymGroup']);
        $this->addAclPermissions(AclResource::UPDATE, ['update']);
        $this->addAclPermissions(AclResource::DELETE, ['delete']);
    }
}
