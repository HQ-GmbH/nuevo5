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

namespace Shopware\Recovery\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use RuntimeException;
use Shopware\Recovery\Common\IOHelper;
use Shopware\Recovery\Install\Command\InstallCommand;
use Shopware\Recovery\Install\Service\AdminPassword;
use Shopware\Recovery\Install\Struct\AdminUser;
use Shopware\Recovery\Tests\Traits\InstallCommandTestTrait;
use Symfony\Component\Console\Question\Question;

class AdminPasswordTest extends TestCase
{
    use InstallCommandTestTrait;

    public function testSameLengthAsInTheBackend(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../../engine/Nuevo5/AdminApi/Form/BackendUserInput.php');

        static::assertSame(1, preg_match('/const MIN_PASSWORD_LENGTH = (\d+);/', $source, $matches));
        static::assertSame(AdminPassword::MIN_LENGTH, (int) $matches[1]);
    }

    public function testLongEnough(): void
    {
        static::assertSame('äöüäöüäö', AdminPassword::check('äöüäöüäö'));
    }

    #[DataProvider('tooShort')]
    public function testTooShort(mixed $password): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('at least 8 characters');
        AdminPassword::check($password);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function tooShort(): iterable
    {
        yield 'none' => [null];
        yield 'empty' => [''];
        yield 'seven characters' => ['äöüäöüä'];
    }

    public function testConsoleAsksHiddenAndWithoutDefault(): void
    {
        $questions = [];
        $ioHelper = static::createStub(IOHelper::class);
        $ioHelper->method('isInteractive')->willReturn(true);
        $ioHelper->method('ask')->willReturnCallback(static function (Question $question) use (&$questions): string {
            $questions[] = $question;

            return 'en_GB';
        });
        $this->initializeCommandAndCall($ioHelper, static::createStub(Container::class), 'getAdminInfoFromInteractiveShell', [new AdminUser()])->call(new InstallCommand());

        $hidden = array_values(array_filter($questions, static fn (Question $question): bool => $question->isHidden()));
        static::assertCount(1, $hidden);
        static::assertStringContainsString('password', $hidden[0]->getQuestion());
        static::assertNull($hidden[0]->getDefault());
        static::assertIsCallable($hidden[0]->getValidator());
    }
}
