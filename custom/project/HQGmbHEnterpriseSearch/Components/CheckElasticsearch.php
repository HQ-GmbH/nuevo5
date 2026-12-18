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

namespace HQGmbHEnterpriseSearch\Components;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Checks whether the Elasticsearch server can be used by the Enterprise Search.
 *
 * check() runs once per request (the result is kept), because the storefront calls it on every search.
 */
class CheckElasticsearch
{
    public const CHECK_INDICES = ['product', 'category', 'property', 'supplier', 'emotion', 'content', 'blog'];

    private ContainerInterface $container;

    private LoggerInterface $pluginLogger;

    private ?bool $result = null;

    public function __construct(ContainerInterface $container, LoggerInterface $pluginLogger)
    {
        $this->container = $container;
        $this->pluginLogger = $pluginLogger;
    }

    public function check(): bool
    {
        if ($this->result !== null) {
            return $this->result;
        }

        $problem = $this->findProblem(true);
        if ($problem !== null) {
            $this->pluginLogger->error('HQ Enterprise Search: ' . $problem);
        }

        return $this->result = $problem === null;
    }

    /**
     * Returns a German message for the operator if Elasticsearch cannot be used, otherwise null.
     *
     * @param bool $requireIndices also require the indices of the shop (not before the first indexing)
     */
    public function findProblem(bool $requireIndices): ?string
    {
        if (!$this->container->hasParameter('shopware.es.enabled') || !$this->container->getParameter('shopware.es.enabled')) {
            return 'Elasticsearch ist nicht eingeschaltet. Bitte in der config.php unter "es" den Wert "enabled" auf true setzen und die Verbindung eintragen.';
        }
        if (!$this->container->has('shopware_elastic_search.client')) {
            return 'Der Elasticsearch-Client von nuevo5 ist nicht verfügbar.';
        }

        try {
            $client = $this->container->get('shopware_elastic_search.client');
            if (!$client->ping()) {
                return 'Der Elasticsearch-Server antwortet nicht. Bitte Adresse und Erreichbarkeit prüfen (config.php, "es" → "client" → "hosts").';
            }

            $plugins = $client->cat()->plugins(['format' => 'json']);
            if (!self::hasPhoneticPlugin($plugins)) {
                return 'Auf dem Elasticsearch-Server fehlt das Plugin "analysis-phonetic". Bitte installieren (bin/elasticsearch-plugin install analysis-phonetic) und den Server neu starten.';
            }

            if ($requireIndices) {
                $missing = self::findMissingIndices($client->cat()->indices(['format' => 'json']));
                if ($missing !== []) {
                    return 'Es fehlen Elasticsearch-Indizes für: ' . implode(', ', $missing) . '. Bitte die Daten neu indizieren (bin/console sw:es:index:populate).';
                }
            }
        } catch (Throwable $exception) {
            return 'Der Elasticsearch-Server ist nicht erreichbar: ' . $exception->getMessage();
        }

        return null;
    }

    /**
     * @param mixed $plugins response of the _cat/plugins API (JSON format) or the text format of older versions
     */
    public static function hasPhoneticPlugin($plugins): bool
    {
        if (\is_string($plugins)) {
            return str_contains($plugins, 'analysis-phonetic');
        }
        if (!\is_array($plugins)) {
            return false;
        }
        foreach ($plugins as $plugin) {
            if (\is_array($plugin) && ($plugin['component'] ?? null) === 'analysis-phonetic') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param mixed $indices response of the _cat/indices API (JSON format) or the text format of older versions
     *
     * @return string[] index types without an index
     */
    public static function findMissingIndices($indices): array
    {
        if (\is_array($indices)) {
            $names = implode("\n", array_map(static fn ($index): string => \is_array($index) ? (string) ($index['index'] ?? '') : '', $indices));
        } else {
            $names = (string) $indices;
        }

        $missing = [];
        foreach (self::CHECK_INDICES as $type) {
            if (!str_contains($names, $type)) {
                $missing[] = $type;
            }
        }

        return $missing;
    }
}
