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

namespace Shopware\Tests\Unit\Components\Update;

use PHPUnit\Framework\TestCase;
use Shopware\Recovery\Update\UpdateRun;

require_once __DIR__ . '/../../../../recovery/update/src/UpdateRun.php';

class UpdateRunTest extends TestCase
{
    public function testStepsOfAnEarlierRunAreForgotten(): void
    {
        $session = UpdateRun::sessionOf(['run' => 'first'], ['language' => 'de']) + ['DB_DONE' => true, 'CLEANUP_DONE' => true, 'changedTheme' => true];

        static::assertSame($session, UpdateRun::sessionOf(['run' => 'first'], $session), 'The same run goes on');
        static::assertSame(['run' => 'second', 'language' => 'de'], UpdateRun::sessionOf(['run' => 'second'], $session));
    }

    public function testAnotherStartForgetsTheSteps(): void
    {
        static::assertSame(['run' => 'first', 'language' => 'de'], UpdateRun::restarted(['run' => 'first', 'DB_DONE' => true, 'CLEANUP_DONE' => true, 'language' => 'de']));
    }

    public function testUpdatesWithoutANameKeepTheirSession(): void
    {
        static::assertSame(['DB_DONE' => true], UpdateRun::sessionOf([], ['DB_DONE' => true]));
    }
}
