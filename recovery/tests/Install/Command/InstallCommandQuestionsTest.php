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

namespace Shopware\Recovery\Tests\Install\Command;

use Closure;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shopware\Recovery\Common\IOHelper;
use Shopware\Recovery\Install\Command\InstallCommand;
use Shopware\Recovery\Install\Struct\AdminUser;
use Shopware\Recovery\Install\Struct\Shop;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Names, addresses and the password of a new shop have to be entered on the command line, too.
 */
class InstallCommandQuestionsTest extends TestCase
{
    private const COMPLETE = [
        '--shop-name' => 'Shop', '--shop-email' => 'shop@example.org', '--shop-locale' => 'de_DE',
        '--admin-username' => 'erika', '--admin-password' => 'n5-secret', '--admin-email' => 'erika@example.org', '--admin-name' => 'Erika', '--admin-locale' => 'de_DE',
    ];

    public function testAsksAgainInsteadOfSuggestingAnything(): void
    {
        [$admin, $shown] = $this->askAdmin(new AdminUser(), ['', 'erika', '', 'Erika', '', 'erika', 'erika@example.org', '', 'short', 'n5-secret', 'de_DE']);
        static::assertSame(['erika', 'Erika', 'erika@example.org', 'n5-secret'], [$admin->username, $admin->name, $admin->email, $admin->password]);
        static::assertSame(2, substr_count($shown, 'Please enter a value.'));
        static::assertSame(2, substr_count($shown, 'Please enter an e-mail address.'));
        static::assertSame(2, substr_count($shown, 'needs at least 8 characters.'));
        static::assertDoesNotMatchRegularExpression('/demo|your\.email/i', $shown);
    }

    public function testSuggestsWhatTheCommandLineGivesButDoesNotShowThePassword(): void
    {
        $given = new AdminUser(['username' => 'demo', 'name' => 'Demo', 'email' => 'demo@example.org', 'password' => 'n5-secret']);
        [$admin, $shown] = $this->askAdmin($given, ['', '', '', '', 'de_DE']);
        static::assertSame(['demo', 'Demo', 'demo@example.org', 'n5-secret'], [$admin->username, $admin->name, $admin->email, $admin->password]);
        static::assertStringContainsString('Admin username (demo): ', $shown);
        static::assertStringContainsString('as given with --admin-password', $shown);
        static::assertStringNotContainsString('n5-secret', $shown);
    }

    /**
     * @param list<string> $without
     */
    #[TestWith([[], ''])]
    #[TestWith([['--shop-name', '--shop-email'], '--shop-name, --shop-email'])]
    #[TestWith([['--admin-username', '--admin-password'], '--admin-username, --admin-password'])]
    public function testWithoutQuestionsAllOptionsAreNeeded(array $without, string $missing): void
    {
        if ($missing !== '') {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Please provide these options: ' . $missing);
        } else {
            $this->expectNotToPerformAssertions();
        }
        $this->check(array_diff_key(self::COMPLETE, array_flip($without)));
    }

    public function testWithoutQuestionsAShortPasswordIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The option --admin-password needs at least 8 characters.');
        $this->check(['--admin-password' => 'short'] + self::COMPLETE);
    }

    public function testWithoutAnAdministratorOnlyTheShopIsNeeded(): void
    {
        $this->expectNotToPerformAssertions();
        $this->check(['--skip-admin-creation' => true, '--shop-name' => 'Shop', '--shop-email' => 'shop@example.org', '--shop-locale' => 'de_DE']);
    }

    public function testTheOptionsHaveNoExamples(): void
    {
        $definition = (new InstallCommand())->getDefinition();
        foreach (['shop-name', 'shop-email', 'admin-username', 'admin-password', 'admin-email', 'admin-name'] as $option) {
            static::assertNull($definition->getOption($option)->getDefault(), $option);
        }
        $input = new ArrayInput([], $definition);
        $shop = Closure::bind(static fn (InstallCommand $command): Shop => $command->getShopInfoFromArgs($input, new Shop()), null, InstallCommand::class)(new InstallCommand());
        static::assertSame([null, null, 'localhost'], [$shop->name, $shop->email, $shop->host]);
    }

    public function testExamplesFillOnlyWhatIsMissingAndNeverThePassword(): void
    {
        $options = ['--example-values' => true, '--shop-name' => 'Mein Shop', '--shop-locale' => 'de_DE', '--admin-email' => 'erika@example.org', '--admin-locale' => 'de_DE'];
        $command = new InstallCommand();
        $input = new ArrayInput($options, $command->getDefinition());
        [$shop, $admin] = Closure::bind(static fn (): array => [$command->getShopInfoFromArgs($input, new Shop()), $command->getAdminInfoFromArgs($input, new AdminUser())], null, InstallCommand::class)();
        static::assertSame(['Mein Shop', 'shop@example.com'], [$shop->name, $shop->email]);
        static::assertSame(['Test Admin', 'testadmin', 'erika@example.org', null], [$admin->name, $admin->username, $admin->email, $admin->password]);

        $this->check($options + ['--admin-password' => 'n5-secret']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/^Please provide these options: --admin-password$/');
        $this->check($options);
    }

    /**
     * @param array<string, string|bool> $options
     */
    private function check(array $options): void
    {
        $command = new InstallCommand();
        $input = new ArrayInput($options, $command->getDefinition());
        Closure::bind(static fn () => $command->checkRequiredOptions($input), null, InstallCommand::class)();
    }

    /**
     * @param list<string> $answers
     *
     * @return array{AdminUser, string}
     */
    private function askAdmin(AdminUser $adminUser, array $answers): array
    {
        $stream = fopen('php://memory', 'r+');
        static::assertIsResource($stream);
        fwrite($stream, implode("\n", $answers) . "\n");
        rewind($stream);
        $input = new ArrayInput([]);
        $input->setStream($stream);
        $input->setInteractive(true);
        $output = new BufferedOutput();
        $helper = new IOHelper($input, $output, new QuestionHelper());
        $admin = Closure::bind(static function (InstallCommand $command) use ($helper, $adminUser): AdminUser {
            $command->IOHelper = $helper;

            return $command->getAdminInfoFromInteractiveShell($adminUser);
        }, null, InstallCommand::class)(new InstallCommand());

        return [$admin, $output->fetch()];
    }
}
