<?php

declare(strict_types=1);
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
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Functional\Components\Console;

use Error;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Console\Application;
use Shopware\Kernel;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;

class ApplicationTest extends TestCase
{
    use ContainerTrait;

    public function testDoRun(): void
    {
        $kernel = $this->getContainer()->get('kernel');
        $consoleApplication = new Application($kernel);
        $input = new StringInput('_completion --generate-hook --shell-type=bash');
        $output = new BufferedOutput();
        $consoleApplication->doRun($input, $output);

        static::assertStringContainsString('_completion', $output->fetch());
    }

    public function testNamesTheWayOutIfTheShopDoesNotStart(): void
    {
        $kernel = static::createStub(Kernel::class);
        $kernel->method('getRelease')->willReturn(['version' => '1', 'version_text' => '', 'revision' => '']);
        $kernel->method('getEnvironment')->willReturn('testing');
        $kernel->method('boot')->willThrowException(new Error('Class "X" not found'));
        $output = new BufferedOutput();

        try {
            (new Application($kernel))->doRun(new StringInput('sw:plugin:update N5'), $output);
            static::fail('The error must not be hidden.');
        } catch (Error $error) {
            static::assertSame('Class "X" not found', $error->getMessage());
        }
        static::assertStringContainsString('nuevo5:plugin:rescue <Name> --withdraw', $output->fetch());
    }
}
