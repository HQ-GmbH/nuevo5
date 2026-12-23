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

namespace Shopware\Tests\Unit\Components\Check;

use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Check\Requirements;
use Shopware_Components_Snippet_Manager;

/**
 * Values of PHP settings against the requirements: switches, sizes, unlimited values and settings that do not exist.
 */
class RequirementsTest extends TestCase
{
    #[DataProvider('settings')]
    public function testSettings(string $name, string $value, string $required, string $status): void
    {
        $before = ini_set($name, $value);
        static::assertIsString($before, $name . ' can be set');
        try {
            static::assertSame($status, $this->check($name, $required)['status']);
        } finally {
            ini_set($name, $before);
        }
    }

    /**
     * "user_agent" takes any text and stands for settings that cannot be changed while PHP runs.
     *
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function settings(): iterable
    {
        yield 'unlimited memory' => ['memory_limit', '-1', '256M', 'ok'];
        yield 'one gigabyte of memory' => ['memory_limit', '1G', '256M', 'ok'];
        yield 'enough memory' => ['memory_limit', '1024M', '1G', 'ok'];
        yield 'too little memory' => ['memory_limit', '1G', '2G', 'warning'];
        yield 'one gigabyte is no switch' => ['user_agent', '1G', '8M', 'ok'];
        yield 'one megabyte is too small' => ['user_agent', '1M', '8M', 'warning'];
        yield 'must be on and is on' => ['user_agent', 'On', '1', 'ok'];
        yield 'must be on and is 1' => ['user_agent', '1', '1', 'ok'];
        yield 'must be on and is off' => ['user_agent', 'Off', '1', 'warning'];
        yield 'must be off and is off' => ['user_agent', 'off', '0', 'ok'];
        yield 'must be off and is 0' => ['user_agent', '0', '0', 'ok'];
        yield 'must be off and is empty' => ['user_agent', '', '0', 'ok'];
        yield 'must be off and is on' => ['user_agent', '1', '0', 'warning'];
    }

    public function testSettingThatDoesNotExist(): void
    {
        static::assertSame('ok', $this->check('n5.unknown_setting', '0')['status']);
        static::assertSame('warning', $this->check('n5.unknown_setting', '1')['status']);
        static::assertSame('warning', $this->check('n5.unknown_setting', '8M')['status']);
    }

    public function testStrictModeOfTheDatabase(): void
    {
        static::assertSame('ok', $this->check('mysql_strict_mode', '0', 'NO_ENGINE_SUBSTITUTION')['status']);
        static::assertSame('warning', $this->check('mysql_strict_mode', '0', 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION')['status']);
    }

    /**
     * Installer and system information name every extension that Composer requires for the shop or for one of its
     * packages; the release contains the packages, so nobody else would report a missing one.
     */
    public function testExtensionsOfComposerAreChecked(): void
    {
        $root = __DIR__ . '/../../../..';
        $xml = simplexml_load_string((string) file_get_contents($root . '/engine/Shopware/Components/Check/Data/System.xml'));
        static::assertNotFalse($xml);
        $checked = [];
        foreach ($xml->requirement as $requirement) {
            $checked[] = strtolower((string) $requirement->name);
        }

        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        $lock = json_decode((string) file_get_contents($root . '/composer.lock'), true, 512, \JSON_THROW_ON_ERROR);
        $required = $composer['require'];
        foreach ($lock['packages'] as $package) {
            $required += $package['require'] ?? [];
        }
        $missing = [];
        foreach (array_map('strval', array_keys($required)) as $name) {
            $extension = str_starts_with($name, 'ext-') ? strtolower(substr($name, 4)) : null;
            // Always part of PHP 8.3, they cannot be left out
            if ($extension !== null && !\in_array($extension, ['date', 'hash', 'pcre', 'spl', 'reflection'], true) && !\in_array($extension, $checked, true)) {
                $missing[] = $extension;
            }
        }
        static::assertSame([], $missing);
    }

    /**
     * @return array<string, mixed>
     */
    private function check(string $name, string $required, string $database = ''): array
    {
        $statement = static::createStub(PDOStatement::class);
        $statement->method('fetchColumn')->willReturn($database);
        $connection = static::createStub(PDO::class);
        $connection->method('query')->willReturn($statement);
        $file = (string) tempnam(sys_get_temp_dir(), 'n5');
        file_put_contents($file, sprintf('<requirements><requirement><name>%s</name><group>config</group><required>%s</required></requirement></requirements>', $name, $required));
        try {
            $checks = (new Requirements($file, $connection, static::createStub(Shopware_Components_Snippet_Manager::class)))->toArray()['checks'];
        } finally {
            unlink($file);
        }

        return array_column($checks, null, 'name')[$name];
    }
}
