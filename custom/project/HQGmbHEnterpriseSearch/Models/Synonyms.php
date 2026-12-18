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

namespace HQGmbHEnterpriseSearch\Models;

use Doctrine\ORM\Mapping as ORM;
use Shopware\Components\Model\ModelEntity;

/**
 *
 * @author marcus
 *
 * @ORM\Entity(repositoryClass="Repository")
 * @ORM\Table(name="s_plugin_hq_enterprise_search_synonyms")
 */
class Synonyms extends ModelEntity
{
    /**
     * @var int
     *
     * @ORM\Id
     * @ORM\Column(type="integer")
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    private $id;

    /**
     * @var int
     *
     * @ORM\Column(type="integer")
     */
    private $synonymGroupId;

    /**
     * @var SynonymGroups
     *
     * @ORM\ManyToOne(
     *      targetEntity="HQGmbHEnterpriseSearch\Models\SynonymGroups",
     *      inversedBy="synonyms",
     *      cascade={"persist"}
     * )
     * @ORM\JoinColumn(name="synonymGroupId", referencedColumnName="id")
     */
    private $synonymGroup;

    /**
     * @var string
     *
     * @ORM\Column()
     */
    private $name;

    public function __clone()
    {
        $this->id = null;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getSynonymGroup()
    {
        return $this->synonymGroup;
    }
    
    public function setSynonymGroup($synonymGroup)
    {
        $this->synonymGroup = $synonymGroup;

        return $this;
    }

    public function getName()
    {
        return $this->name;
    }

    public function setName($name)
    {
        $this->name = $name;

        return $this;
    }
}

