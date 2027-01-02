<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) 2027 HQ GmbH and contributors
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

namespace Shopware\Tests\Unit\Components;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The session id comes from a cookie, and with sessions in the database it is part of the queries. Every start runs in a
 * process of its own, because PHP changes the id only before the first output.
 */
class SessionCookieTest extends TestCase
{
    #[DataProvider('cookies')]
    public function testOnlyAnIdOfPhpIsUsed(string $cookie, bool $used): void
    {
        $code = <<<'CODE'
            require $argv[1];
            // No other session is open
            Shopware(new class() {
                public function Container() { return $this; }
                public function initialized($name): bool { return false; }
            });
            session_save_path(sys_get_temp_dir());
            $handler = new class() implements SessionHandlerInterface {
                public array $ids = [];
                public function open($path, $name): bool { return true; }
                public function close(): bool { return true; }
                public function read($id): string { $this->ids[] = $id; return ''; }
                public function write($id, $data): bool { $this->ids[] = $id; return true; }
                public function destroy($id): bool { return true; }
                public function gc($seconds): int { return 0; }
            };
            $storage = new Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage(['name' => 'session-1'], $handler);
            $_COOKIE['session-1'] = base64_decode($argv[2]);
            $session = new Enlight_Components_Session_Namespace($storage);
            $session->start();
            $session->save();
            echo json_encode(array_values(array_unique($handler->ids)));
            CODE;
        exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-r', $code, '--', \dirname(__DIR__, 3) . '/vendor/autoload.php', base64_encode($cookie)])) . ' 2>&1', $output);

        $ids = json_decode(implode("\n", $output), true);
        static::assertIsArray($ids, implode("\n", $output));
        static::assertCount(1, $ids);
        $used ? static::assertSame($cookie, $ids[0]) : static::assertMatchesRegularExpression('/^[a-zA-Z0-9,-]{22,}$/D', $ids[0]);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function cookies(): array
    {
        return [
            'id of PHP' => ['0123456789abcdefghijklmnop', true],
            'all allowed characters' => ['AZaz09,-AZaz09,-AZaz09,-', true],
            'emoji' => ['0123456789abcdefghijklmno😀', false],
            'invalid UTF-8' => ["0123456789abcdefghijklmno\xFF", false],
            'line break at the end' => ["0123456789abcdefghijklmnop\n", false],
        ];
    }
}
