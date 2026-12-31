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
 * since 2026-12-31; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\SearchBundleDBAL\SearchTerm;

use Doctrine\DBAL\Connection;
use Shopware\Bundle\SearchBundleDBAL\KeywordFinderInterface;
use Shopware\Bundle\StoreFrontBundle\Service\CacheInterface;
use Shopware_Components_Config;

class CacheKeywordFinder implements KeywordFinderInterface
{
    /**
     * @var KeywordFinderInterface
     */
    private $keywordFinder;

    /**
     * @var CacheInterface
     */
    private $cache;

    /**
     * @var Shopware_Components_Config
     */
    private $config;

    /**
     * @internal param $CacheInterface
     */
    public function __construct(
        CacheInterface $cache,
        Shopware_Components_Config $config,
        KeywordFinderInterface $keywordFinder,
        private readonly ?Connection $connection = null
    ) {
        $this->cache = $cache;
        $this->config = $config;
        $this->keywordFinder = $keywordFinder;
    }

    /**
     * @param string $term
     *
     * @return Keyword[]
     */
    public function getKeywordsOfTerm($term)
    {
        // nuevo5: a new word in the index has the highest id. Former results are not used any more then, else a new article
        // would be missing until they expire.
        $newest = (string) $this->connection?->fetchOne('SELECT MAX(id) FROM s_search_keywords');
        $id = md5('Shopware_Modules_Search_' . $term . ($newest !== '' ? '_' . $newest : ''));

        if (($keywords = $this->cache->fetch($id)) !== false) {
            return $keywords;
        }

        $keywords = $this->keywordFinder->getKeywordsOfTerm($term);

        // An article that is added next should be found without waiting for the cache
        if ($keywords !== []) {
            $this->cache->save(
                $id,
                $keywords,
                $this->config->get('cachesearch')
            );
        }

        return $keywords;
    }
}
