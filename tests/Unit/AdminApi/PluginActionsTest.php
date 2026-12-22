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

namespace Shopware\Tests\Unit\AdminApi;

use Doctrine\DBAL\Exception\InvalidArgumentException as DatabaseException;
use Exception;
use Nuevo5\AdminApi\Plugin\PluginActions;
use Nuevo5\AdminApi\Plugin\PluginText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;
use TypeError;

/**
 * What the client learns when the code of a plugin fails.
 */
class PluginActionsTest extends TestCase
{
    /**
     * The script plays a plugin that ends the request during an action.
     */
    #[DataProvider('endingProvider')]
    public function testPluginThatEndsTheRequestStillGetsAnAnswer(string $ending): void
    {
        $script = <<<'PHP'
            require $argv[1];
            ini_set('display_errors', '0');
            $connection = new class() extends Doctrine\DBAL\Connection {
                public function __construct() {}
                public function fetchOne(string $query, array $params = [], array $types = []): mixed { return 1; }
                public function getTransactionNestingLevel(): int { return 0; }
                public function close(): void {}
            };
            $actions = new Nuevo5\AdminApi\Plugin\PluginActions(
                new Symfony\Component\DependencyInjection\Container(),
                $connection,
                new Nuevo5\AdminApi\Plugin\PluginRecords($connection),
                new Nuevo5\AdminApi\Plugin\PluginDirectories([], sys_get_temp_dir()),
                static fn () => throw new RuntimeException('Not needed'),
                new Psr\Log\NullLogger()
            );
            $actions->guard('N5World', function () use ($argv) { echo 'output of the plugin'; eval($argv[2]); });
            PHP;
        $process = new Process([PHP_BINARY, '-r', $script, __DIR__ . '/../../../vendor/autoload.php', $ending]);
        $process->run();

        $answer = json_decode($process->getOutput(), true);
        static::assertIsArray($answer, $process->getOutput() . $process->getErrorOutput());
        static::assertSame(['plugin_aborted', 'N5World', 500], [$answer['code'], $answer['plugin'], $answer['status']]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function endingProvider(): iterable
    {
        yield 'exit' => ['exit("bye");'];
        yield 'fatal error' => ['interface A {} class B implements A { abstract function x(); }'];
    }

    #[DataProvider('reasonProvider')]
    public function testOnlyMessagesAPluginWroteReachTheClient(Throwable $exception, ?string $expected): void
    {
        static::assertSame($expected, PluginActions::reason($exception));
    }

    /**
     * @return iterable<string, array{Throwable, string|null}>
     */
    public static function reasonProvider(): iterable
    {
        yield 'message for the user' => [new Exception('Please <b>install</b> PHP extension X.'), 'Please install PHP extension X.'];
        yield 'program error' => [new TypeError('foo(): Argument #1'), null];
        yield 'database error' => [new DatabaseException('SELECT secret'), null];
        yield 'wrapped program error' => [new RuntimeException('Unable to install', 0, new TypeError('x')), null];
        yield 'path of the shop' => [new Exception('Missing ' . realpath(__DIR__ . '/../../..') . '/custom/x'), 'Missing custom/x'];
    }

    public function testTextsOfPluginsArePlainText(): void
    {
        static::assertSame("Neu:\n\n- eins\n- zwei", PluginText::plain('<p>Neu:</p><ul><li>eins</li><li>zwei</li></ul><script>alert(1)</script>'));
        static::assertSame("a\nb", PluginText::plain(['a', ['b']]));
        static::assertNull(PluginText::plain('  '));
        static::assertSame('Hallo', PluginText::localised(['de' => 'Hallo', 'en' => 'Hello'], 'de_DE', null));
        static::assertSame('Hello', PluginText::localised(['en' => 'Hello'], 'de_DE', 'x'));
    }
}
