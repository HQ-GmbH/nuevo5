<?php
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
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Bundle\MediaBundle\Commands;

use DateInterval;
use DateTime;
use Generator;
use League\Flysystem\DirectoryListing;
use League\Flysystem\FileAttributes;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Shopware\Bundle\MediaBundle\Commands\MediaOptimizeCommand;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Bundle\MediaBundle\OptimizerServiceInterface;
use Shopware\Components\Filesystem\PrefixFilesystem;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

#[AllowMockObjectsWithoutExpectations]
class MediaOptimizeCommandTest extends TestCase
{
    /**
     * @param array<string, mixed> $optimizerParameter
     */
    #[DataProvider('getFiles')]
    public function testOptimizeFilesWithSetModifiedDate(FileAttributes $file, int $expectedCount, array $optimizerParameter): void
    {
        // required as ProgressBar is a final class https://github.com/symfony/symfony/issues/24098
        $progressBarMock = new ProgressBar(new NullOutput());

        $datetime = new DateTime();
        $datetime = $datetime->format('d-m-Y h:i:s');

        $input = static::createStub(InputInterface::class);
        $media = static::createStub(MediaServiceInterface::class);
        $optimizer = $this->createMock(OptimizerServiceInterface::class);
        $output = static::createStub(OutputInterface::class);

        $prefixSystem = static::createStub(PrefixFilesystem::class);

        $media->method('getFilesystem')->willReturn($prefixSystem);

        $prefixSystem->method('listContents')->willReturn(new DirectoryListing([$file]));

        $input->method('getOption')->willReturn($datetime);

        $mediaCommand = new ReflectionClass(MediaOptimizeCommand::class);
        $mediaCommandMethod = $mediaCommand->getMethod('optimizeFiles');

        $output->method('getVerbosity')->willReturn(OutputInterface::VERBOSITY_NORMAL);

        $optimizer->expects(static::exactly($expectedCount))->method('optimize')->with(...$optimizerParameter)->willReturn(1);

        $moc_instance = new MediaOptimizeCommand();

        $mediaCommandMethod->invokeArgs($moc_instance, ['mock_dir', $input, $media, $optimizer, $progressBarMock, $output]);
    }

    public static function getFiles(): Generator
    {
        yield 'Future date' => [
            new FileAttributes(
                'media/image/39/c9/ee/grafik-20220712-084133RI1xVeZ6gUpof_1280x1280.png',
                75541,
                null,
                (new DateTime())->add(DateInterval::createFromDateString('2 day'))->getTimestamp()
            ),
            1,
            ['media/image/39/c9/ee/grafik-20220712-084133RI1xVeZ6gUpof_1280x1280.png'],
        ]
        ;

        yield 'Past date' => [
            new FileAttributes(
                'media/image/39/c9/ee/grafik-20220712-084133RI1xVeZ6gUpof_1280x1280.png',
                75541,
                null,
                (new DateTime())->sub(DateInterval::createFromDateString('2 day'))->getTimestamp()
            ),
            0,
            [],
        ];
    }
}
