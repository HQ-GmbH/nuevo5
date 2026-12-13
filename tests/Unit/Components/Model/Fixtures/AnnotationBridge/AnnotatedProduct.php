<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2026 HQ GmbH and contributors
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

declare(strict_types=1);

namespace Shopware\Tests\Unit\Components\Model\Fixtures\AnnotationBridge;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Plugin model in the notation of Doctrine ORM 2 (docblock annotations), read by the annotation bridge.
 *
 * @ORM\Entity
 * @ORM\Table(
 *     name="s_plugin_bridge_product",
 *     indexes={@ORM\Index(name="idx_number", columns={"number"})},
 *     uniqueConstraints={@ORM\UniqueConstraint(name="uniq_code", columns={"code"})}
 * )
 * @ORM\HasLifecycleCallbacks()
 */
class AnnotatedProduct
{
    /**
     * @ORM\Id
     * @ORM\Column(name="id", type="integer", nullable=false)
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    public ?int $id = null;

    /**
     * @ORM\Column(name="number", type="string", length=40, nullable=false)
     */
    public string $number = '';

    /**
     * @ORM\Column(name="code", type="string", length=20, nullable=true, options={"default" : "none"})
     */
    public ?string $code = null;

    /**
     * @ORM\Column(name="price", type="decimal", precision=10, scale=2)
     */
    public string $price = '0.00';

    /**
     * @ORM\ManyToOne(targetEntity="AnnotatedCategory", inversedBy="products")
     * @ORM\JoinColumns({
     *     @ORM\JoinColumn(name="category_id", referencedColumnName="id", onDelete="SET NULL")
     * })
     */
    public ?AnnotatedCategory $category = null;

    /**
     * @ORM\ManyToMany(targetEntity="\Shopware\Tests\Unit\Components\Model\Fixtures\AnnotationBridge\AnnotatedCategory", inversedBy="taggedProducts", cascade={"persist"})
     * @ORM\JoinTable(name="s_plugin_bridge_product_tags",
     *     joinColumns={@ORM\JoinColumn(name="product_id", referencedColumnName="id")},
     *     inverseJoinColumns={@ORM\JoinColumn(name="category_id", referencedColumnName="id")}
     * )
     * @ORM\OrderBy({"name" = "ASC"})
     *
     * @var Collection<int, AnnotatedCategory>
     */
    public Collection $tags;

    public bool $prePersistCalled = false;

    public function __construct()
    {
        $this->tags = new ArrayCollection();
    }

    /**
     * @ORM\PrePersist
     */
    public function onPrePersist(): void
    {
        $this->prePersistCalled = true;
    }
}
