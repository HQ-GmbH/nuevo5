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

namespace Nuevo5\Components\SearchServer;

use Closure;
use Elasticsearch\Client;
use Shopware\Bundle\ESIndexingBundle\Product\ProductMapping;

/**
 * The search server from the section "es" of config.php: OpenSearch or Elasticsearch. Asks it once per request.
 */
class SearchServer
{
    /**
     * Seconds. A server that does not answer must not hold up the page.
     */
    private const TIMEOUT = 5;

    private ?SearchServerVersion $version = null;

    /**
     * @var list<string>|null
     */
    private ?array $plugins = null;

    /**
     * @param Closure(): Client $client
     * @param string|null       $configuredVersion es.version of config.php
     * @param string            $indexPrefix       es.prefix of config.php
     */
    public function __construct(
        private readonly Closure $client,
        private readonly bool $enabled,
        private readonly ?string $configuredVersion = null,
        private readonly string $indexPrefix = '',
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * What the server says about itself. Throws an exception of the client if it does not answer.
     */
    public function version(): SearchServerVersion
    {
        return $this->version ??= SearchServerVersion::fromInfo((array) ($this->client)()->info(self::options()));
    }

    /**
     * Version for comparisons with versions of Elasticsearch. Unlike the parameter shopware.es.version it is never the
     * fallback of a container that was built while the server did not answer.
     */
    public function elasticsearchVersion(): string
    {
        return $this->configuredVersion ?? $this->version()->asElasticsearch();
    }

    /**
     * Whether a plugin of the server is installed, e.g. "analysis-phonetic".
     */
    public function hasPlugin(string $component): bool
    {
        if ($this->plugins === null) {
            $plugins = ($this->client)()->cat()->plugins(['format' => 'json'] + self::options());
            $this->plugins = array_values(array_filter(array_column(\is_array($plugins) ? $plugins : [], 'component'), '\is_string'));
        }

        return \in_array($component, $this->plugins, true);
    }

    /**
     * Whether the products of a shop are in an index built by an earlier version, which lacks values the lists need.
     */
    public function hasOldProductIndex(): bool
    {
        $mappings = ($this->client)()->indices()->getMapping([
            'index' => $this->indexPrefix . '*_' . ProductMapping::TYPE,
            'ignore_unavailable' => true,
            'allow_no_indices' => true,
        ] + self::options());
        // The answer names the real indices: "<prefix><shop>_product_<time>"
        $pattern = '/^' . preg_quote($this->indexPrefix, '/') . '\d+_' . ProductMapping::TYPE . '(_\d+)?$/';
        foreach ((array) $mappings as $index => $data) {
            if (preg_match($pattern, (string) $index) === 1
                && (int) ($data['mappings']['_meta'][ProductMapping::META_VERSION] ?? 0) < ProductMapping::VERSION) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{client: array{timeout: int, connect_timeout: int}}
     */
    private static function options(): array
    {
        return ['client' => ['timeout' => self::TIMEOUT, 'connect_timeout' => self::TIMEOUT]];
    }
}
