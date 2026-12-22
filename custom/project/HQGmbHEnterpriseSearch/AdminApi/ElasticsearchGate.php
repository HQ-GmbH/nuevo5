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

declare(strict_types=1);

namespace HQGmbHEnterpriseSearch\AdminApi;

use HQGmbHEnterpriseSearch\Components\CheckElasticsearch;
use HQGmbHEnterpriseSearch\Components\PhoneticSupport;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\SearchServer\SearchServer;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * State of the search server (OpenSearch or Elasticsearch) for the Admin API, based on Components/CheckElasticsearch.
 *
 * Problems are reported as codes, not as the operator messages of CheckElasticsearch: those can contain the
 * message of a client exception (host names, addresses), which an API answer must not show.
 */
final class ElasticsearchGate
{
    public const PROBLEM_DISABLED = 'disabled';
    public const PROBLEM_CLIENT_MISSING = 'client_missing';
    public const PROBLEM_UNREACHABLE = 'unreachable';
    public const PROBLEM_INDICES_MISSING = 'indices_missing';

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly CheckElasticsearch $check,
        private readonly SearchServer $searchServer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Throws 503 (problem+json, code "es_unavailable") unless the server can be used: switched on and reachable
     * (CheckElasticsearch::findProblem() without the indices, as on activation).
     */
    public function requireUsable(): void
    {
        $problem = $this->check->findProblem(false);
        if ($problem !== null) {
            throw new ProblemException(
                503,
                'Service Unavailable',
                'Elasticsearch cannot be used. Check the status of the Enterprise Search.',
                'about:blank',
                [],
                null,
                ['code' => 'es_unavailable']
            );
        }
    }

    /**
     * @return array{enabled: bool, reachable: bool|null, server: array{name: string, version: string}|null, phoneticPlugin: bool|null, missingIndices: list<string>|null, problem: string|null}
     */
    public function status(): array
    {
        $status = ['enabled' => false, 'reachable' => null, 'server' => null, 'phoneticPlugin' => null, 'missingIndices' => null, 'problem' => null];

        if (!$this->container->hasParameter('shopware.es.enabled') || !$this->container->getParameter('shopware.es.enabled')) {
            $status['problem'] = self::PROBLEM_DISABLED;

            return $status;
        }
        $status['enabled'] = true;
        if (!$this->container->has('shopware_elastic_search.client')) {
            $status['problem'] = self::PROBLEM_CLIENT_MISSING;

            return $status;
        }

        try {
            $client = $this->container->get('shopware_elastic_search.client');
            if (!$client->ping()) {
                $status['reachable'] = false;
                $status['problem'] = self::PROBLEM_UNREACHABLE;

                return $status;
            }
            $status['reachable'] = true;
            $server = $this->searchServer->version();
            $status['server'] = ['name' => $server->name(), 'version' => $server->number];
            $status['phoneticPlugin'] = $this->searchServer->hasPlugin(PhoneticSupport::PLUGIN);
            $status['missingIndices'] = array_values(CheckElasticsearch::findMissingIndices($client->cat()->indices(['format' => 'json'])));
        } catch (Throwable $exception) {
            $this->logger->warning('HQ Enterprise Search: Elasticsearch status failed', ['exception' => $exception]);
            $status['reachable'] = false;
            $status['problem'] = self::PROBLEM_UNREACHABLE;

            return $status;
        }

        if ($status['missingIndices'] !== []) {
            $status['problem'] = self::PROBLEM_INDICES_MISSING;
        }

        return $status;
    }

    /**
     * Service of the Elasticsearch bundles, fetched only when needed (after requireUsable()).
     */
    public function service(string $id): object
    {
        $service = $this->container->get($id);
        if (!\is_object($service)) {
            throw new ProblemException(500, 'Internal Server Error');
        }

        return $service;
    }
}
