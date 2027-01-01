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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Maintenance\CategoryCheck;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\AdminApi\Maintenance\MaintenanceShops;
use Nuevo5\AdminApi\Maintenance\MaintenanceStatus;
use Nuevo5\AdminApi\Maintenance\PageWarmUpSelection;
use Nuevo5\AdminApi\Maintenance\PageWarmUpTask;
use Nuevo5\AdminApi\Performance\ProductionMode;
use Nuevo5\AdminApi\SearchSettings\SearchIndexRuns;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Theme\ThemeWarmUp;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Maintenance runs (docs/admin-api/maintenance-runs.md): SEO URLs, sitemap, top sellers, recommendations, warm-up of
 * pages and themes, repair of the categories. The background worker does the work ({@see MaintenanceRuns}).
 *
 * The privilege to start a run depends on its kind ({@see MaintenanceKind::rights()}), so these routes check it here.
 */
final class MaintenanceRunController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly MaintenanceRuns $runs,
        private readonly MaintenanceStatus $status,
        private readonly MaintenanceShops $shops,
        private readonly CategoryCheck $categoryCheck,
        private readonly PageWarmUpTask $pages,
        private readonly PageWarmUpSelection $selection,
        private readonly ThemeWarmUp $themes,
        private readonly SearchIndexRuns $searchRuns,
        private readonly ProductionMode $productionMode,
    ) {
    }

    /**
     * Latest run and time of the last calculation per kind.
     *
     * @return array{data: list<array<string, mixed>>, search: array{lastUpdate: string|null, runId: int|null}}
     */
    #[AdminRoute(path: '/maintenance-runs', methods: ['GET'], name: 'maintenance_runs.list', acl: 'performance:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return [
            'data' => array_map(function (string $kind): array {
                $run = $this->runs->latest($kind);

                return [
                    'kind' => $kind,
                    'lastUpdate' => $this->status->lastUpdate($kind),
                    'run' => $run !== null ? $this->runs->present($run) : null,
                ];
            }, MaintenanceKind::ALL),
            'search' => ['lastUpdate' => $this->status->lastUpdate(MaintenanceKind::SEARCH), 'runId' => $this->searchRuns->openRun()],
        ];
    }

    /**
     * {"kind": "seo", "shopId": null}; more fields for some kinds, see input().
     */
    #[AdminRoute(path: '/maintenance-runs', methods: ['POST'], name: 'maintenance_runs.create', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $kind = $body['kind'] ?? null;
        if (!\is_string($kind) || !\in_array($kind, MaintenanceKind::ALL, true)) {
            RegisteredRights::assert($context, MaintenanceKind::rights(MaintenanceKind::THEME));
            throw ProblemException::invalidFields([['field' => 'kind', 'code' => $kind === null ? 'required' : 'option']]);
        }
        RegisteredRights::assert($context, MaintenanceKind::rights($kind));
        [$shopId, $options] = $this->input($kind, $body);

        return ResponseFactory::json($this->one($this->runs->create($kind, $shopId, $options)), Response::HTTP_ACCEPTED);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/maintenance-runs/{id}', methods: ['GET'], name: 'maintenance_runs.detail', acl: 'performance:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->one((int) $request->attributes->get('id'));
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/maintenance-runs/{id}/pause', methods: ['POST'], name: 'maintenance_runs.pause', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::ID)]
    public function pause(Request $request, AdminApiContext $context): array
    {
        $id = $this->changeable($request, $context);
        $this->runs->hand($id, false);

        return $this->one($id);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/maintenance-runs/{id}/resume', methods: ['POST'], name: 'maintenance_runs.resume', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::ID)]
    public function resume(Request $request, AdminApiContext $context): array
    {
        $id = $this->changeable($request, $context);
        $this->runs->hand($id, true);

        return $this->one($id);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/maintenance-runs/{id}/cancel', methods: ['POST'], name: 'maintenance_runs.cancel', acl: AdminRoute::ACL_AUTHENTICATED, requirements: self::ID)]
    public function cancel(Request $request, AdminApiContext $context): array
    {
        $id = $this->changeable($request, $context);
        $this->runs->cancel($id);

        return $this->one($id);
    }

    /**
     * What the repair of the categories would find and delete.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/maintenance-runs/category-check', methods: ['GET'], name: 'maintenance_runs.category_check', acl: 'performance:read')]
    public function categoryCheck(Request $request, AdminApiContext $context): array
    {
        return $this->categoryCheck->report();
    }

    /**
     * Kinds of pages for the warm-up with their number and the choice of the user.
     *
     * @return array{data: list<array{kind: string, count: int, selected: bool}>, cacheActive: bool}
     */
    #[AdminRoute(path: '/maintenance-runs/page-kinds', methods: ['GET'], name: 'maintenance_runs.page_kinds', acl: 'performance:read', query: ['shopId'])]
    public function pageKinds(Request $request, AdminApiContext $context): array
    {
        $shopId = $request->query->has('shopId') ? QueryValue::int($request, 'shopId', 1, 1, \PHP_INT_MAX) : null;
        if ($shopId !== null && $this->shops->ids($shopId) === []) {
            throw ProblemException::badRequest('"shopId" is no active shop.');
        }
        $kinds = $this->pages->kinds();
        $userId = self::userId($context);
        $selected = $userId !== null ? $this->selection->read($userId, $kinds) : $kinds;
        $counts = $this->pages->counts($shopId, $kinds);
        $mode = $this->productionMode->state();

        return [
            'data' => array_map(static fn (string $kind): array => ['kind' => $kind, 'count' => $counts[$kind] ?? 0, 'selected' => \in_array($kind, $selected, true)], $kinds),
            'cacheActive' => $mode['active'] && $mode['serverEnabled'],
        ];
    }

    /**
     * Remembers the choice of the signed-in user: {"kinds": ["category", "product"]}.
     *
     * @return array{kinds: list<string>}
     */
    #[AdminRoute(path: '/maintenance-runs/page-kinds', methods: ['PUT'], name: 'maintenance_runs.page_kinds.update', acl: AdminRoute::ACL_AUTHENTICATED)]
    public function savePageKinds(Request $request, AdminApiContext $context): array
    {
        RegisteredRights::assert($context, MaintenanceKind::rights(MaintenanceKind::PAGES));
        $userId = self::userId($context);
        if ($userId === null) {
            throw ProblemException::forbidden('Only users have a choice of their own.');
        }
        $body = JsonBody::decode($request);
        $errors = self::unknown($body, ['kinds']);
        $kinds = $this->kinds($body['kinds'] ?? null, $errors);
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->selection->save($userId, $kinds);

        return ['kinds' => $this->selection->read($userId, $this->pages->kinds())];
    }

    /**
     * Shop and options of a new run.
     *
     * - http-warmup: "kinds" (required), "clearFirst" (default false), "concurrency" (1 to 10, default 2)
     * - categories: "orphans" (required), the number of assignments the check showed; 409 with the code "changed" and
     *   the current number if it is another one by now
     *
     * @param array<string, mixed> $body
     *
     * @return array{0: int|null, 1: array<string, mixed>}
     */
    private function input(string $kind, array $body): array
    {
        $allowed = ['kind'];
        if (\in_array($kind, MaintenanceKind::PER_SHOP, true)) {
            $allowed[] = 'shopId';
        }
        if ($kind === MaintenanceKind::PAGES) {
            $allowed = [...$allowed, 'kinds', 'clearFirst', 'concurrency'];
        } elseif ($kind === MaintenanceKind::CATEGORIES) {
            $allowed[] = 'orphans';
        }
        $errors = self::unknown($body, $allowed);

        $shopId = \in_array('shopId', $allowed, true) ? $body['shopId'] ?? null : null;
        if ($shopId !== null && !\is_int($shopId)) {
            $errors[] = ['field' => 'shopId', 'code' => 'type'];
            $shopId = null;
        } elseif ($shopId !== null && !\in_array($shopId, $kind === MaintenanceKind::THEME ? $this->themes->shops() : $this->shops->ids($shopId), true)) {
            $errors[] = ['field' => 'shopId', 'code' => 'option'];
        }

        $options = [];
        if ($kind === MaintenanceKind::PAGES) {
            $options = $this->pageOptions($body, $errors);
        }
        $orphans = $body['orphans'] ?? null;
        if ($kind === MaintenanceKind::CATEGORIES && (!\is_int($orphans) || $orphans < 0)) {
            $errors[] = ['field' => 'orphans', 'code' => $orphans === null ? 'required' : 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        if ($kind === MaintenanceKind::CATEGORIES && $this->runs->latest($kind, MaintenanceRuns::OPEN) === null) {
            $options['maxId'] = (int) $this->connection->fetchOne('SELECT MAX(id) FROM s_articles_categories');
            $found = $this->categoryCheck->orphans($options['maxId']);
            if ($found !== $orphans) {
                throw new ProblemException(409, 'Conflict', 'The number of left over assignments has changed since the check.', extensions: ['code' => 'changed', 'orphans' => $found]);
            }
        } elseif ($kind === MaintenanceKind::CATEGORIES) {
            $run = $this->runs->latest($kind, MaintenanceRuns::OPEN);
            throw new ProblemException(409, 'Conflict', 'Another run of this kind is not finished yet.', extensions: ['code' => 'running', 'runId' => (int) ($run['id'] ?? 0)]);
        }

        return [$shopId, $options];
    }

    /**
     * @param array<string, mixed>                     $body
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array{kinds: list<string>, clearFirst: bool, concurrency: int}
     */
    private function pageOptions(array $body, array &$errors): array
    {
        $kinds = $this->kinds($body['kinds'] ?? null, $errors);
        $clearFirst = $body['clearFirst'] ?? false;
        if (!\is_bool($clearFirst)) {
            $errors[] = ['field' => 'clearFirst', 'code' => 'type'];
        }
        $concurrency = $body['concurrency'] ?? PageWarmUpTask::CONCURRENCY;
        if (!\is_int($concurrency)) {
            $errors[] = ['field' => 'concurrency', 'code' => 'type'];
        } elseif ($concurrency < 1 || $concurrency > PageWarmUpTask::MAX_CONCURRENCY) {
            $errors[] = ['field' => 'concurrency', 'code' => $concurrency < 1 ? 'min' : 'max'];
        }

        return ['kinds' => $kinds, 'clearFirst' => $clearFirst === true, 'concurrency' => \is_int($concurrency) ? $concurrency : PageWarmUpTask::CONCURRENCY];
    }

    /**
     * @param list<array{field: string, code: string}> $errors
     *
     * @return list<string>
     */
    private function kinds(mixed $input, array &$errors): array
    {
        if (!\is_array($input) || $input === []) {
            $errors[] = ['field' => 'kinds', 'code' => $input === null || $input === [] ? 'required' : 'type'];

            return [];
        }
        $known = $this->pages->kinds();
        if (array_filter($input, static fn (mixed $kind): bool => !\in_array($kind, $known, true)) !== []) {
            $errors[] = ['field' => 'kinds', 'code' => 'option'];

            return [];
        }

        // Always in the same order, so that the same choice is the same run
        return array_values(array_intersect($known, $input));
    }

    private function changeable(Request $request, AdminApiContext $context): int
    {
        $id = (int) $request->attributes->get('id');
        $run = $this->runs->find($id);
        // Without any of the rights nobody learns which runs there are
        RegisteredRights::assert($context, MaintenanceKind::rights((string) ($run['kind'] ?? MaintenanceKind::THEME)));
        // Runs of the demo data belong to the page "Setup"
        if ($run === null || !\in_array($run['kind'], MaintenanceKind::ALL, true)) {
            throw ProblemException::notFound('Unknown run.');
        }
        if ($run['status'] !== MaintenanceRuns::OPEN) {
            throw new ProblemException(409, 'Conflict', 'The run is finished.', extensions: ['code' => 'closed']);
        }

        return $id;
    }

    /**
     * @return array<string, mixed>
     */
    private function one(int $id): array
    {
        return $this->runs->present($this->runs->find($id) ?? throw ProblemException::notFound('Unknown run.'));
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $allowed
     *
     * @return list<array{field: string, code: string}>
     */
    private static function unknown(array $body, array $allowed): array
    {
        return array_map(static fn (string $field): array => ['field' => $field, 'code' => 'unknown'], array_values(array_diff(array_keys($body), $allowed)));
    }

    /**
     * Null for an integration with an access token.
     */
    private static function userId(AdminApiContext $context): ?int
    {
        $id = $context->getIntegrationTokenId() === null ? $context->getIdentity()?->id : null;

        return is_numeric($id) ? (int) $id : null;
    }
}
