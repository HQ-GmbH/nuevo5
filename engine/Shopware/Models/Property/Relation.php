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

namespace Shopware\Models\Property;

use Doctrine\ORM\Mapping as ORM;
use Shopware\Components\Model\ModelEntity;

/**
 * Shopware Article Model
 */
#[ORM\Table(name: 's_filter_relations')]
#[ORM\Entity]
class Relation extends ModelEntity
{
    /**
     * @var int
     */
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private $id;

    /**
     * The resource property is the owning side of the association between relation and group.
     *
     * @var \Shopware\Models\Property\Group|null
     */
    #[ORM\JoinColumn(name: 'groupID', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Property\Group::class, inversedBy: 'relations')]
    private $group;

    /**
     * @var int|null
     */
    #[ORM\Column(name: 'groupID', type: 'integer', nullable: true)]
    private $groupId;

    /**
     * The resource property is the owning side of the association between relation and option.
     *
     * @var \Shopware\Models\Property\Option|null
     */
    #[ORM\JoinColumn(name: 'optionID', referencedColumnName: 'id', nullable: true)]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Property\Option::class, inversedBy: 'relations')]
    private $option;

    /**
     * @var int|null
     */
    #[ORM\Column(name: 'optionID', type: 'integer', nullable: true)]
    private $optionId;

    /**
     * @var int
     */
    #[ORM\Column(name: 'position', type: 'integer', nullable: false)]
    private $position;

    /**
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @param \Shopware\Models\Property\Option $option
     */
    public function setOption($option)
    {
        $this->option = $option;
    }

    /**
     * @return \Shopware\Models\Property\Option|null
     */
    public function getOption()
    {
        return $this->option;
    }

    /**
     * @param \Shopware\Models\Property\Group $group
     */
    public function setGroup($group)
    {
        $this->group = $group;
    }

    /**
     * @return \Shopware\Models\Property\Group|null
     */
    public function getGroup()
    {
        return $this->group;
    }

    /**
     * @param int $position
     */
    public function setPosition($position)
    {
        $this->position = $position;
    }

    /**
     * @return int
     */
    public function getPosition()
    {
        return $this->position;
    }
}
