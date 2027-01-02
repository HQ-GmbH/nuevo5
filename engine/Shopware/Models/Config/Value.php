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

namespace Shopware\Models\Config;

use Doctrine\ORM\Mapping as ORM;
use Nuevo5\Components\Config\Secret\SecretEnvelope;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Shopware\Components\Model\ModelEntity;
use Shopware\Models\Shop\Shop;

#[ORM\Table(name: 's_core_config_values')]
#[ORM\Entity]
class Value extends ModelEntity
{
    /**
     * @var int
     */
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private $id;

    /**
     * @var Element
     */
    #[ORM\JoinColumn(name: 'element_id', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Config\Element::class, inversedBy: 'values')]
    private $element;

    /**
     * @var Shop|null
     */
    #[ORM\JoinColumn(name: 'shop_id', referencedColumnName: 'id')]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Shop\Shop::class)]
    private $shop;

    /**
     * @var int|null
     */
    #[ORM\Column(name: 'shop_id', type: 'integer', nullable: true)]
    private $shopId;

    /**
     * The stored value: encrypted for secret settings (nuevo5), getValue() returns the plain one.
     *
     * @var array<array-key, mixed>|bool|float|int|string|null
     */
    #[ORM\Column(name: 'value', type: 'utf8_object', nullable: false)]
    private $value;

    /**
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @param Element $element
     *
     * @return Value
     */
    public function setElement($element)
    {
        $this->element = $element;

        return $this;
    }

    /**
     * @return Element
     */
    public function getElement()
    {
        return $this->element;
    }

    /**
     * @param Shop|null $shop
     *
     * @return Value
     */
    public function setShop($shop)
    {
        $this->shop = $shop;

        return $this;
    }

    /**
     * @return Shop|null
     */
    public function getShop()
    {
        return $this->shop;
    }

    public function getShopId(): ?int
    {
        return $this->shopId;
    }

    public function setShopId(?int $shopId): self
    {
        $this->shopId = $shopId;

        return $this;
    }

    /**
     * @param array<array-key, mixed>|bool|float|int|string|null $value
     *
     * @return Value
     */
    public function setValue($value)
    {
        $this->value = $value;

        return $this;
    }

    /**
     * @return array<array-key, mixed>|bool|float|int|string|null
     */
    public function getValue()
    {
        if (!SecretEnvelope::isEnvelope($this->value)) {
            return $this->value;
        }

        return Shopware()->Container()->get(SettingSecrets::class)->openSetting((int) $this->element->getId(), $this->value);
    }

    /**
     * Whether nobody can decrypt the stored value at the moment; getValue() returns null then. Only for the shop itself.
     */
    public function isLost(): bool
    {
        return SecretEnvelope::isEnvelope($this->value) && $this->getValue() === null;
    }

    /**
     * Takes over the stored value of the same setting unchanged, even if it cannot be decrypted. Only for the shop itself.
     */
    public function takeOver(self $other): self
    {
        $this->value = $other->value;

        return $this;
    }

    /**
     * Encrypts the value before it is stored. Only for the shop itself.
     *
     * @return bool whether the value has changed
     */
    public function seal(SettingSecrets $secrets): bool
    {
        // A new element has no id yet; its value is encrypted with the next save
        $elementId = (int) $this->element->getId();
        $value = $elementId > 0 ? $secrets->sealSetting($elementId, $this->value) : $this->value;
        if ($value === $this->value) {
            return false;
        }
        $this->value = $value;

        return true;
    }
}
