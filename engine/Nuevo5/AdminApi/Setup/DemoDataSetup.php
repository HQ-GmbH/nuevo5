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

namespace Nuevo5\AdminApi\Setup;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Maintenance\DemoDataTask;
use Nuevo5\AdminApi\Maintenance\MaintenanceKind;
use Nuevo5\AdminApi\Maintenance\MaintenanceRuns;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Theme\ThemeNames;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\DemoData\DemoDataCatalog;
use Nuevo5\DemoData\DemoDataInstaller;
use Nuevo5\DemoData\DemoDataRemoval;
use Nuevo5\DemoData\DemoTheme;

/**
 * Demo data on the page "Setup" (docs/backend/setup-checklist.md): what is there, and the run in the background that
 * creates or removes them. Nothing happens unless somebody starts it.
 *
 * @phpstan-type Kept array{type: string, name: string, deactivated: bool, reasons: list<array{type: string, label: string|null}>}
 * @phpstan-type Run array{id: int, action: string, status: string, background: bool, backgroundError: string|null, failed: int, kept: list<Kept>, createdAt: string, finishedAt: string|null}
 * @phpstan-type State array{present: bool, unrecorded: bool, incomplete: bool, articles: int, articleCount: int, own: array{articles: int, orders: int}, themeName: string|null, themeChanges: bool, allowed: array{install: bool, remove: bool}, run: Run|null}
 */
class DemoDataSetup
{
    /**
     * All of them are needed: the demo data touch every one of these areas
     */
    private const RIGHTS = [
        DemoDataTask::INSTALL => [['config', 'update'], ['article', 'save'], ['category', 'create'], ['emotion', 'create'], ['blog', 'create'], ['theme', 'changeTheme']],
        DemoDataTask::REMOVE => [['config', 'update'], ['article', 'delete'], ['category', 'delete'], ['emotion', 'delete'], ['blog', 'delete']],
    ];

    /**
     * For the step of a run that was cancelled just now
     */
    private const WAIT_SECONDS = 5;

    /**
     * @param Closure(): DemoDataInstaller $installer
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly MaintenanceRuns $runs,
        private readonly Closure $installer,
        private readonly DemoDataCatalog $catalog,
        private readonly ThemeNames $themes,
    ) {
    }

    /**
     * @return State
     */
    public function state(AdminApiContext $context): array
    {
        $installer = ($this->installer)();
        $theme = $this->connection->fetchAssociative('SELECT t.id, t.template FROM s_core_shops s JOIN s_core_templates t ON t.id = s.template_id WHERE s.`default` = 1');

        return [
            'present' => $installer->hasData(),
            'unrecorded' => $installer->hasUnknownData(),
            'incomplete' => $installer->isIncomplete(),
            'articles' => $installer->countInstalledArticles(),
            'articleCount' => \count($this->catalog->getArticles()),
            'own' => $this->own($installer),
            'themeName' => $theme !== false ? $this->themes->byId((int) $theme['id']) : null,
            'themeChanges' => $theme === false || $theme['template'] !== DemoTheme::TEMPLATE,
            'allowed' => [
                'install' => self::isAllowed($context, DemoDataTask::INSTALL),
                'remove' => self::isAllowed($context, DemoDataTask::REMOVE),
            ],
            'run' => $this->run(),
        ];
    }

    /**
     * What removing the demo data leaves, for the question before.
     *
     * @return array{kept: list<Kept>}
     */
    public function removal(AdminApiContext $context): array
    {
        if (!self::isAllowed($context, DemoDataTask::REMOVE)) {
            throw ProblemException::forbidden('Removing the demo data needs the rights for articles, categories, shopping worlds, blog and settings.');
        }

        return ['kept' => array_map(self::kept(...), ($this->installer)()->willKeep())];
    }

    /**
     * Starts the run or continues one that has stopped. A stopped run of the other action ends: whoever cannot finish
     * the installation can still remove what is there.
     *
     * @param bool $acceptOwnData the user knows that the shop already has articles or orders of its own
     */
    public function start(AdminApiContext $context, string $action, bool $acceptOwnData = false): void
    {
        if (!self::isAllowed($context, $action)) {
            throw ProblemException::forbidden('The demo data need the rights for articles, categories, shopping worlds, blog, theme and settings.');
        }
        if ($action === DemoDataTask::INSTALL && !$acceptOwnData && array_sum($own = $this->own(($this->installer)())) > 0) {
            throw new ProblemException(409, 'Conflict', 'The shop already has articles or orders of its own.', extensions: ['code' => 'own_data', 'own' => $own]);
        }
        $run = $this->run();
        $open = $run !== null && $run['status'] === MaintenanceRuns::OPEN;
        $gives = $open && !$run['background'] && $run['action'] !== $action;
        if ($open && !$gives) {
            // Goes on, or the other action is still at work
            $this->runs->create(MaintenanceKind::DEMO_DATA, null, ['action' => $action]);

            return;
        }
        // The console holds the lock for its whole work, a run only for each step: also one that was cancelled during it
        $lock = MaintenanceKind::lock(MaintenanceKind::DEMO_DATA);
        if (!ShopLock::acquire($this->connection, $lock, self::WAIT_SECONDS)) {
            throw new ProblemException(409, 'Conflict', 'The demo data are being created or removed elsewhere at the moment.', extensions: ['code' => 'busy']);
        }
        try {
            if ($gives) {
                $this->runs->cancel($run['id']);
            }
            $this->runs->create(MaintenanceKind::DEMO_DATA, null, ['action' => $action]);
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }

    /**
     * Ends the open run, e.g. because nothing works in the background yet. What it has created stays and can be removed.
     */
    public function cancel(AdminApiContext $context): void
    {
        $run = $this->run();
        if ($run === null || $run['status'] !== MaintenanceRuns::OPEN) {
            return;
        }
        if (!self::isAllowed($context, $run['action'])) {
            throw ProblemException::forbidden('Cancelling needs the same rights as starting the run.');
        }
        $this->runs->cancel($run['id']);
    }

    /**
     * @param array<string, mixed> $decision
     *
     * @return Kept
     */
    private static function kept(array $decision): array
    {
        return ['type' => $decision['type'], 'name' => $decision['name'], 'deactivated' => $decision['action'] === DemoDataRemoval::DEACTIVATE, 'reasons' => $decision['reasons']];
    }

    private static function isAllowed(AdminApiContext $context, string $action): bool
    {
        foreach (self::RIGHTS[$action] as [$resource, $privilege]) {
            if (!$context->isAllowed($resource, $privilege)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cancelled baskets are no orders.
     *
     * @return array{articles: int, orders: int}
     */
    private function own(DemoDataInstaller $installer): array
    {
        return [
            'articles' => $installer->countOtherArticles(),
            'orders' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order WHERE status <> -1'),
        ];
    }

    /**
     * @return Run|null
     */
    private function run(): ?array
    {
        $row = $this->runs->latest(MaintenanceKind::DEMO_DATA);
        if ($row === null) {
            return null;
        }
        $run = $this->runs->present($row);
        $options = json_decode((string) $row['options'], true);

        return [
            'id' => $run['id'],
            'action' => ($options['action'] ?? null) === DemoDataTask::REMOVE ? DemoDataTask::REMOVE : DemoDataTask::INSTALL,
            'status' => $run['status'],
            'background' => $run['background'],
            'backgroundError' => $run['backgroundError'],
            'failed' => $run['failed'],
            'kept' => array_map(self::kept(...), MaintenanceRuns::notes($row)),
            'createdAt' => $run['createdAt'],
            'finishedAt' => $run['finishedAt'],
        ];
    }
}
