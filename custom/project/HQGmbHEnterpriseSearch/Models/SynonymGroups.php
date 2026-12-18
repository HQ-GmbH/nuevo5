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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Mapping as ORM;
use Shopware\Components\Model\ModelEntity;
use Shopware\Models\Shop\Shop;

/**
 * @author marcus
 *
 * @ORM\Entity(repositoryClass="Repository")
 * @ORM\Table(name="s_plugin_hq_enterprise_search_synonym_groups")
 */
class SynonymGroups extends ModelEntity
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
     * @ORM\Column(type="integer");
     */
    private $shopId;

    /**
     * @var Shop
     *
     * @ORM\ManyToOne(targetEntity="Shopware\Models\Shop\Shop")
     * @ORM\JoinColumn(name="shopId", referencedColumnName="id")
     */
    private $shop;

    /**
     * @var string ;
     *
     * @ORM\Column()
     */
    private $groupName;

    /**
     * @var ArrayCollection
     *
     * @ORM\OneToMany(
     *      targetEntity="HQGmbHEnterpriseSearch\Models\Synonyms",
     *      mappedBy="synonymGroup",
     *      orphanRemoval=true,
     *      cascade={"persist"}
     * )
     */
    private $synonyms;

    /**
     * @var bool
     *
     * @ORM\Column(type="boolean")
     */
    private $active = 0;
    
    /**
     * @var \DateTimeInterface
     *
     * @ORM\Column(type="datetime", nullable=true);
     */
    private $normalSearchValidFrom;
    
    /**
     * @var \DateTimeInterface
     *
     * @ORM\Column(type="datetime", nullable=true);
     */
    private $normalSearchValidTo;
    
    /**
     * @var string
     *
     * @ORM\Column(type="string");
     */
    private $normalSearchRedirectUrl;

    /**
     * @var int
     *
     * @ORM\Column(type="integer", nullable=true);
     */
    private $normalSearchEmotionId;

    /**
     * @var
     *
     * @ORM\ManyToOne(targetEntity="Shopware\Models\Emotion\Emotion")
     * @ORM\JoinColumn(name="normalSearchEmotionId",referencedColumnName="id")
     */
    private $normalSearchEmotion;
    
    /**
     * @var int
     *
     * @ORM\Column(type="integer", nullable=true);
     */
    private $normalSearchProductStreamId;

    /**
     * @var
     *
     * @ORM\ManyToOne(targetEntity="Shopware\Models\ProductStream\ProductStream")
     * @ORM\JoinColumn(name="normalSearchProductStreamId",referencedColumnName="id")
     */
    private $normalSearchProductStream;

    /**
     * @var string
     *
     * @ORM\Column(nullable=true)
     */
    private $normalSearchBanner = '';

    /**
     * @var string
     *
     * @ORM\Column(nullable=true)
     */
    private $normalSearchLink = '';

    /**
     * @var string
     *
     * @ORM\Column(type="text", nullable=true)
     */
    private $normalSearchHeader = '';

    /**
     * @var string
     *
     * @ORM\Column(type="text", nullable=true)
     */
    private $normalSearchDescription = '';

    /**
     * @var string
     *
     * @ORM\Column(nullable=true)
     */
    private $ajaxSearchBanner = '';

    /**
     * @var string
     *
     * @ORM\Column(nullable=true)
     */
    private $ajaxSearchLink = '';

    /**
     * @var string
     *
     * @ORM\Column(type="text", nullable=true)
     */
    private $ajaxSearchHeader = '';

    /**
     * @var string
     *
     * @ORM\Column(type="text", nullable=true)
     */
    private $ajaxSearchDescription = '';

    public function __construct()
    {
        $this->synonyms = new ArrayCollection();
    }

    public function __clone()
    {
        $this->id = null;
        $synonyms = [];

        foreach ($this->synonyms as $synonym) {
            /** @var Synonyms $new */
            $new = clone $synonym;
            $new->setSynonymGroup($this);
            $synonyms[] = $new;
        }
        $this->synonyms = $synonyms;
    }

    public function getId()
    {
        return $this->id;
    }

    public function getShop()
    {
        return $this->shop;
    }

    public function setShop($shop)
    {
        $this->shop = $shop;

        return $this;
    }

    public function getGroupName()
    {
        return $this->groupName;
    }

    public function setGroupName($groupName)
    {
        $this->groupName = $groupName;

        return $this;
    }

    public function getSynonyms()
    {
        return $this->synonyms;
    }

    public function setSynonyms($synonyms)
    {
        return $this->setOneToMany($synonyms, Synonyms::class, 'synonyms', 'synonymGroup');
    }

    public function getActive()
    {
        return $this->active;
    }

    public function setActive($active)
    {
        $this->active = $active;

        return $this;
    }
    
    public function getNormalSearchValidFrom()
    {
        return $this->normalSearchValidFrom;
    }

    public function setNormalSearchValidFrom($normalSearchValidFrom)
    {
        if ($normalSearchValidFrom !== null && !($normalSearchValidFrom instanceof \DateTimeInterface)) {
            $this->normalSearchValidFrom = new \DateTime($normalSearchValidFrom);
        } else {
            $this->normalSearchValidFrom = $normalSearchValidFrom;
        }

        return $this;
    }
    
    public function getNormalSearchValidTo()
    {
        return $this->normalSearchValidTo;
    }

    public function setNormalSearchValidTo($normalSearchValidTo)
    {
        if ($normalSearchValidTo !== null && !($normalSearchValidTo instanceof \DateTimeInterface)) {
            $this->normalSearchValidTo = new \DateTime($normalSearchValidTo);
        } else {
            $this->normalSearchValidTo = $normalSearchValidTo;
        }

        return $this;
    }
    
     public function getNormalSearchEmotion()
    {
        return $this->normalSearchEmotion;
    }

    public function setNormalSearchEmotion($normalSearchEmotion)
    {
        $this->normalSearchEmotion = $normalSearchEmotion;

        return $this;
    }

    public function getNormalSearchRedirectUrl()
    {
        return $this->normalSearchRedirectUrl;
    }

    public function setNormalSearchRedirectUrl($normalSearchRedirectUrl)
    {
        $this->normalSearchRedirectUrl = $normalSearchRedirectUrl;

        return $this;
    }
    
    public function setNormalSearchProductStream($normalSearchProductStream)
    {
        $this->normalSearchProductStream = $normalSearchProductStream;

        return $this;
    }
    
    public function getNormalSearchProductStream()
    {
        return $this->normalSearchProductStream;
    }

    public function getNormalSearchBanner()
    {
        return $this->normalSearchBanner;
    }

    public function setNormalSearchBanner($normalSearchBanner)
    {
        $this->normalSearchBanner = $normalSearchBanner;

        return $this;
    }

    public function getNormalSearchLink()
    {
        return $this->normalSearchLink;
    }

    public function setNormalSearchLink($normalSearchLink)
    {
        $this->normalSearchLink = $normalSearchLink;

        return $this;
    }

    public function getNormalSearchHeader()
    {
        return $this->normalSearchHeader;
    }

    public function setNormalSearchHeader($normalSearchHeader)
    {
        $this->normalSearchHeader = $normalSearchHeader;

        return $this;
    }

    public function getNormalSearchDescription()
    {
        return $this->normalSearchDescription;
    }

    public function setNormalSearchDescription($normalSearchDescription)
    {
        $this->normalSearchDescription = $normalSearchDescription;

        return $this;
    }

    public function getAjaxSearchBanner()
    {
        return $this->ajaxSearchBanner;
    }

    public function setAjaxSearchBanner($ajaxSearchBanner)
    {
        $this->ajaxSearchBanner = $ajaxSearchBanner;

        return $this;
    }

    public function getAjaxSearchLink()
    {
        return $this->ajaxSearchLink;
    }

    public function setAjaxSearchLink($ajaxSearchLink)
    {
        $this->ajaxSearchLink = $ajaxSearchLink;

        return $this;
    }

    public function getAjaxSearchHeader()
    {
        return $this->ajaxSearchHeader;
    }

    public function setAjaxSearchHeader($ajaxSearchHeader)
    {
        $this->ajaxSearchHeader = $ajaxSearchHeader;

        return $this;
    }

    public function getAjaxSearchDescription()
    {
        return $this->ajaxSearchDescription;
    }

    public function setAjaxSearchDescription($ajaxSearchDescription)
    {
        $this->ajaxSearchDescription = $ajaxSearchDescription;

        return $this;
    }
}

