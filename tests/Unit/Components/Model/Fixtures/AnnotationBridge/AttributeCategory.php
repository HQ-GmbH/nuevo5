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
use Shopware\Components\Model\ModelRepository;

/**
 * The model AnnotatedCategory written with PHP attributes (Doctrine ORM 3).
 */
#[ORM\Entity(repositoryClass: ModelRepository::class)]
#[ORM\Table(name: 's_plugin_bridge_category')]
class AttributeCategory
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    public ?int $id = null;

    #[ORM\Column(type: 'string', length: 255)]
    public string $name = '';

    /**
     * @var Collection<int, AttributeProduct>
     */
    #[ORM\OneToMany(targetEntity: AttributeProduct::class, mappedBy: 'category', orphanRemoval: true, cascade: ['persist', 'remove'])]
    #[ORM\OrderBy(['number' => 'DESC'])]
    public Collection $products;

    /**
     * @var Collection<int, AttributeProduct>
     */
    #[ORM\ManyToMany(targetEntity: AttributeProduct::class, mappedBy: 'tags')]
    public Collection $taggedProducts;

    public function __construct()
    {
        $this->products = new ArrayCollection();
        $this->taggedProducts = new ArrayCollection();
    }
}
