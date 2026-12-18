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

namespace HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle;

use Shopware\Bundle\ESIndexingBundle\SettingsInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;
use HQGmbHEnterpriseSearch\Components\SynonymService;
use Elasticsearch\Client;

/**
 * Description of SuffixAnalyzerSetting
 *
 * @author christopher
 */
class AnalyzerSettings implements SettingsInterface {

    private $synonymService;
    private $client;

    public function __construct(
            SynonymService $synonymService,
            Client $client
    ) {
        $this->client = $client;
        $this->synonymService = $synonymService;
    }

    public function get(Shop $shop) {
        $settings = [
            'settings' => [
                'analysis' => [
                    'analyzer' => [
                        'autocomplete_analyzer' => [
                            'type' => 'custom',
                            'tokenizer' => 'ngram_tokenizer'
                        ],
                        'suffix_analyzer' => [
                            'type' => 'custom',
                            'tokenizer' => 'standard',
                            'filter' => ['lowercase', 'reverse']
                        ],
                        'koelnerphonetik_analyzer' => [
                            'type' => 'custom',
                            'tokenizer' => 'standard',
                            'filter' => ['lowercase', 'phonetic_colone']
                        ],
                        'soundex_analyzer' => [
                            'type' => 'custom',
                            'tokenizer' => 'standard',
                            'filter' => ['lowercase', 'soundex']
                        ],
                        'metaphone_analyzer' => [
                            'type' => 'custom',
                            'tokenizer' => 'standard',
                            'filter' => ['lowercase', 'metaphone']
                        ],
                        "synonym_analyzer" => [
                            'type' => 'custom',
                            "tokenizer" => "whitespace",
                            "filter" => ["lowercase"]
                        ],
                        "german_analyzer" => [
                            'type' => 'custom',
                            "tokenizer" => "standard",
                            "filter" => ["lowercase", "german_stop", "german_normalization", "german_stemmer"]
                        ]
                    ],
                    'filter' => [
                        'soundex' => [
                            'type' => 'phonetic',
                            'encoder' => 'soundex'
                        ],
                        'metaphone' => [
                            'type' => 'phonetic',
                            'encoder' => 'metaphone'
                        ],
                        'phonetic_colone' => [
                            'type' => 'phonetic',
                            'encoder' => 'koelnerphonetik'
                        ],
                        "german_stop" => [
                            "type" => "stop",
                            "stopwords" => '_german_'
                        ],
                        "german_stemmer" => [
                            "type" => "stemmer",
                            "language" => 'light_german'
                        ]
                    ],
                    "tokenizer" => [
                        "ngram_tokenizer" => [
                            "type" => "ngram",
                            "min_gram" => 3,
                            "max_gram" => 10,
                            "token_chars" => [
                                "letter",
                                "digit"
                            ]
                        ]
                    ]
                ]
            ]
        ];
        if (version_compare($this->client->info([])['version']['number'], '7', '>=')) {
            $settings['settings']['index']['max_ngram_diff'] = 10;
        }
        $synonyms = $this->getSynonyms($shop);
        if ($synonyms) {
            $settings['settings']['analysis']['analyzer']['synonym_analyzer']['filter'][] = "synonym_filter";
            $settings['settings']['analysis']['filter']['synonym_filter'] = [
                "type" => "synonym",
                "expand" => true,
                "synonyms" => $synonyms
            ];
        }
        return $settings;
    }

    private function getSynonyms($shop) {
        $synonymretstring = "";
        $synonymretarr = [];
        $synonymService = $this->synonymService;
        $synonymGroups = $synonymService->getSynonyms('', $shop->getId());

        foreach ($synonymGroups as $i => $group) {
            $group['groupName'] = strtolower($group['groupName']);
            foreach ($group['synonyms'] as $k => $synonym) {
                $synonym['name'] = strtolower($synonym['name']);
                if (($k + 1) == count($group['synonyms'])) {
                    $synonymretstring .= "" . $synonym['name'] . " , " . $group['groupName'];
                } else {
                    $synonymretstring .= "" . $synonym['name'] . ", ";
                }
            }
            $synonymretarr[] = $synonymretstring;
            $synonymretstring = "";
        }
        return $synonymretarr;
    }

}
