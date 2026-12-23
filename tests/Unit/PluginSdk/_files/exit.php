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

use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Event\ChangeType;
use Nuevo5\PluginSdk\Event\EntityChange;
use Shopware\Tests\Unit\PluginSdk\ChangeWorld;

require __DIR__ . '/../../../../vendor/autoload.php';
require_once __DIR__ . '/../ChangeWorld.php';
require_once __DIR__ . '/../SilentDriver.php';

/*
 * Ends PHP with "exit" in several situations; ChangeDispatcherTest reads what the listeners still hear.
 */
$case = $argv[1] ?? '';
$hear = static fn (string $name): callable => static function (EntityChange $change) use ($name, $case): void {
    if ($name === 'one' && $case === 'listener') {
        echo "one ends\n";
        exit(0);
    }
    echo $name . ' ' . ChangeWorld::line($change) . "\n";
};
$world = new ChangeWorld(['AcmeOne' => $hear('one'), 'AcmeTwo' => $hear('two')]);
$world->driver->rows = [5];
$world->collector->record($case === 'group' ? ChangedEntity::Setting : ChangedEntity::Article, ChangeType::Updated, [$case === 'group' ? 0 : 1], ['name']);

switch ($case) {
    case 'transaction':
        $world->connection->beginTransaction();
        $world->collector->record(ChangedEntity::Article, ChangeType::Deleted, [2]);
        break;
    case 'group':
        $world->collector->group(static function () use ($world): void {
            $world->collector->record(ChangedEntity::Order, ChangeType::Created, [5]);
            register_shutdown_function(static function (): void {
                echo "answer\n";
            });
            exit(0);
        });
        // no break: the group ends PHP
    case 'listener':
        $world->collector->record(ChangedEntity::Customer, ChangeType::Updated, [2], ['email']);
        // Registered again when PHP ends, so that it runs after the delivery
        register_shutdown_function(static fn () => register_shutdown_function(static function () use ($world): void {
            echo 'log ' . implode("\nlog ", $world->log) . "\n";
        }));
        $world->dispatcher->deliver();
}
register_shutdown_function(static function (): void {
    echo "answer\n";
});
exit(0);
