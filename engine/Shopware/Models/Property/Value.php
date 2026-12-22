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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Mapping as ORM;
use Shopware\Components\Model\ModelEntity;
use Shopware\Models\Attribute\PropertyValue as PropertyValueAttribute;
use Shopware\Models\Media\Media;

/**
 * Shopware Article Property Model
 */
#[ORM\Table(name: 's_filter_values')]
#[ORM\Entity]
class Value extends ModelEntity
{
    /**
     * INVERSE SIDE
     *
     * @var PropertyValueAttribute|null
     */
    #[ORM\OneToOne(targetEntity: \Shopware\Models\Attribute\PropertyValue::class, mappedBy: 'propertyValue', orphanRemoval: true, cascade: ['persist'])]
    protected $attribute;

    /**
     * @var int
     */
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private $id;

    /**
     * @var string
     */
    #[ORM\Column(name: 'value', type: 'string', length: 255, nullable: false)]
    private $value;

    /**
     * Position of this value
     *
     * @var int
     */
    #[ORM\Column(name: 'position', type: 'integer', nullable: false)]
    private $position = 0;

    /**
     * Id of assigned Option
     *
     * @var int
     */
    #[ORM\Column(name: 'optionID', type: 'integer')]
    private $optionId;

    /**
     * @var Option
     */
    #[ORM\JoinColumn(name: 'optionID', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Property\Option::class, inversedBy: 'values', cascade: ['persist'])]
    private $option;

    /**
     * @var ArrayCollection<\Shopware\Models\Article\Article>
     */
    #[ORM\ManyToMany(targetEntity: \Shopware\Models\Article\Article::class, mappedBy: 'propertyValues')]
    private $articles;

    /**
     * @var int|null
     */
    #[ORM\Column(name: 'media_id', type: 'integer', nullable: true)]
    private $mediaId;

    /**
     * @var Media|null
     */
    #[ORM\JoinColumn(name: 'media_id', referencedColumnName: 'id')]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Media\Media::class, inversedBy: 'properties')]
    private $media;

    /**
     * nuevo5: number for the slider, entered by hand; null: the text is read
     */
    #[ORM\Column(name: 'numeric_value', type: 'decimal', precision: 16, scale: 4, nullable: true)]
    private ?string $numericValue = null;

    /**
     * @param string $value
     */
    public function __construct(Option $option, $value)
    {
        $this->option = $option;
        $this->setValue($value);
        $this->articles = new ArrayCollection();
    }

    /**
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * A new text loses the number that was entered for the old one.
     *
     * @param string $value
     *
     * @return Value
     */
    public function setValue($value)
    {
        if ((string) $value !== (string) $this->value) {
            $this->numericValue = null;
        }
        $this->value = $value;

        return $this;
    }

    /**
     * @return string
     */
    public function getValue()
    {
        return $this->value;
    }

    public function getNumericValue(): ?float
    {
        return $this->numericValue !== null ? (float) $this->numericValue : null;
    }

    public function setNumericValue(?float $numericValue): self
    {
        $this->numericValue = $numericValue !== null ? sprintf('%.4F', $numericValue) : null;

        return $this;
    }

    /**
     * @param int $position
     *
     * @return Value
     */
    public function setPosition($position)
    {
        $this->position = $position;

        return $this;
    }

    /**
     * @return int
     */
    public function getPosition()
    {
        return $this->position;
    }

    /**
     * @param Option $option
     */
    public function setOption($option)
    {
        $this->option = $option;
    }

    /**
     * @return Option
     */
    public function getOption()
    {
        return $this->option;
    }

    /**
     * @return Media|null
     */
    public function getMedia()
    {
        return $this->media;
    }

    /**
     * @param Media|null $media
     */
    public function setMedia($media)
    {
        $this->media = $media;
    }

    /**
     * @return PropertyValueAttribute|null
     */
    public function getAttribute()
    {
        return $this->attribute;
    }

    /**
     * @param PropertyValueAttribute|array|null $attribute
     *
     * @return Value
     */
    public function setAttribute($attribute)
    {
        return $this->setOneToOne($attribute, PropertyValueAttribute::class, 'attribute', 'propertyValue');
    }
}
