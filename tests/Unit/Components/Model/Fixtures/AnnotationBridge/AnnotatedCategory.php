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
 * @ORM\Entity(repositoryClass="Shopware\Components\Model\ModelRepository")
 * @ORM\Table(name="s_plugin_bridge_category")
 */
class AnnotatedCategory
{
    /**
     * @ORM\Id
     * @ORM\Column(type="integer")
     * @ORM\GeneratedValue(strategy="IDENTITY")
     */
    public ?int $id = null;

    /**
     * @ORM\Column(type="string", length=255)
     */
    public string $name = '';

    /**
     * @ORM\OneToMany(targetEntity="AnnotatedProduct", mappedBy="category", orphanRemoval=true, cascade={"persist", "remove"})
     * @ORM\OrderBy({"number" = "DESC"})
     *
     * @var Collection<int, AnnotatedProduct>
     */
    public Collection $products;

    /**
     * Inverse side with a join table definition, as some plugin models have it: Doctrine ORM 2 ignored it, the
     * bridge drops it (Doctrine ORM 3 would reject it).
     *
     * @ORM\ManyToMany(targetEntity="AnnotatedProduct", mappedBy="tags")
     * @ORM\JoinTable(name="s_plugin_bridge_product_tags",
     *     joinColumns={@ORM\JoinColumn(name="category_id", referencedColumnName="id")},
     *     inverseJoinColumns={@ORM\JoinColumn(name="product_id", referencedColumnName="id")}
     * )
     *
     * @var Collection<int, AnnotatedProduct>
     */
    public Collection $taggedProducts;

    public function __construct()
    {
        $this->products = new ArrayCollection();
        $this->taggedProducts = new ArrayCollection();
    }
}
