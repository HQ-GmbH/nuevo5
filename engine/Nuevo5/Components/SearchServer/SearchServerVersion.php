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

use InvalidArgumentException;

/**
 * Which search server answers, and as which Elasticsearch version the shop has to treat it.
 *
 * OpenSearch counts its versions on its own (1, 2, 3 …) and speaks the interface of Elasticsearch 7.10, from which it
 * started. Compared with the versions of Elasticsearch, "3.10.1" would wrongly be older than 7.
 */
final class SearchServerVersion
{
    public const ELASTICSEARCH = 'elasticsearch';
    public const OPENSEARCH = 'opensearch';

    /**
     * Last version of Elasticsearch before OpenSearch became a project of its own.
     */
    public const OPENSEARCH_AS_ELASTICSEARCH = '7.10.2';

    public const SUPPORT_RECOMMENDED = 'recommended';
    /**
     * Works, but its vendor no longer publishes security updates.
     */
    public const SUPPORT_OUTDATED = 'outdated';
    public const SUPPORT_UNTESTED = 'untested';
    public const SUPPORT_NONE = 'unsupported';

    public function __construct(
        public readonly string $distribution,
        public readonly string $number,
    ) {
    }

    /**
     * @param array<mixed> $info answer of the server to "GET /"
     */
    public static function fromInfo(array $info): self
    {
        $version = \is_array($info['version'] ?? null) ? $info['version'] : [];
        $number = $version['number'] ?? null;
        if (!\is_string($number) || $number === '') {
            throw new InvalidArgumentException('The search server did not tell its version.');
        }
        $distribution = $version['distribution'] ?? null;

        // Elasticsearch does not name a distribution
        return new self(\is_string($distribution) && strtolower($distribution) === self::OPENSEARCH ? self::OPENSEARCH : self::ELASTICSEARCH, $number);
    }

    public function isOpenSearch(): bool
    {
        return $this->distribution === self::OPENSEARCH;
    }

    public function name(): string
    {
        return $this->isOpenSearch() ? 'OpenSearch' : 'Elasticsearch';
    }

    /**
     * Version for comparisons with versions of Elasticsearch (parameter shopware.es.version).
     */
    public function asElasticsearch(): string
    {
        return $this->isOpenSearch() ? self::OPENSEARCH_AS_ELASTICSEARCH : $this->number;
    }

    /**
     * @return self::SUPPORT_*
     */
    public function support(): string
    {
        $major = (int) $this->number;
        if ($this->isOpenSearch()) {
            return $major === 3 ? self::SUPPORT_RECOMMENDED : self::SUPPORT_UNTESTED;
        }

        return $major === 7 ? self::SUPPORT_OUTDATED : self::SUPPORT_NONE;
    }
}
