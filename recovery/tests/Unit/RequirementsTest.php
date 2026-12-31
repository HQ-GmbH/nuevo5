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
use Shopware\Recovery\Install\Requirements;
use Shopware\Recovery\Install\Service\TranslationService;

/**
 * The installer judges the settings of PHP like the system information of the shop
 * (tests/Unit/Components/Check/RequirementsTest.php), and by the same list.
 */
class RequirementsTest extends TestCase
{
    #[DataProvider('settings')]
    public function testSettings(string $name, string $value, string $required, string $status): void
    {
        $before = ini_set($name, $value);
        static::assertIsString($before, $name . ' can be set');
        try {
            static::assertSame($status, $this->statusOf($name, $required));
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
        yield 'too little memory' => ['memory_limit', '1G', '2G', 'warning'];
        yield 'one megabyte is too small' => ['user_agent', '1M', '8M', 'warning'];
        yield 'must be on and is on' => ['user_agent', 'On', '1', 'ok'];
        yield 'must be on and is off' => ['user_agent', 'Off', '1', 'warning'];
        yield 'must be off and is off' => ['user_agent', 'off', '0', 'ok'];
        yield 'must be off and is empty' => ['user_agent', '', '0', 'ok'];
        yield 'must be off and is on' => ['user_agent', '1', '0', 'warning'];
    }

    public function testSettingThatDoesNotExist(): void
    {
        static::assertSame('ok', $this->statusOf('n5.unknown_setting', '0'));
        static::assertSame('warning', $this->statusOf('n5.unknown_setting', '1'));
        static::assertSame('warning', $this->statusOf('n5.unknown_setting', '8M'));
    }

    public function testNecessaryExtensionsStopTheInstallation(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../engine/Shopware/Components/Check/Data/System.xml');
        static::assertNotFalse($xml);
        $necessary = [];
        foreach ($xml->requirement as $requirement) {
            if ((string) $requirement->error === '1') {
                $necessary[] = 'ext-' . $requirement->name;
            }
        }
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../../composer.json'), true, 512, \JSON_THROW_ON_ERROR);
        $expected = array_filter(array_keys($composer['require']), static fn (string $name): bool => str_starts_with($name, 'ext-'));

        // Every PHP has date and hash
        static::assertEqualsCanonicalizing(array_values(array_diff($expected, ['ext-date', 'ext-hash'])), $necessary);
        static::assertSame('error', $this->statusOf('n5.unknown_setting', '1', '<error>1</error>'));
    }

    public function testExecutionTimeIsTheOneOfTheServer(): void
    {
        $configured = (string) \ini_get('max_execution_time');
        ini_set('max_execution_time', '7777');
        try {
            static::assertSame('ok', $this->statusOf('max_execution_time', '30', '', $configured));
            static::assertSame('7777', \ini_get('max_execution_time'));
        } finally {
            ini_set('max_execution_time', $configured);
        }
    }

    public function testListOfTheShop(): void
    {
        $result = (new Requirements(__DIR__ . '/../../../engine/Shopware/Components/Check/Data/System.xml', new TranslationService([])))->toArray();
        $checks = array_column($result['checks'], null, 'name');

        // This PHP runs the shop
        foreach (['ctype', 'dom', 'filter', 'tokenizer', 'zlib', 'pdo_mysql', 'xmlwriter'] as $extension) {
            static::assertSame('ok', $checks[$extension]['status'], $extension);
        }
        static::assertArrayNotHasKey('database', $checks, 'There is no connection yet');
    }

    private function statusOf(string $name, string $required, string $more = '', ?string $found = null): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'n5');
        file_put_contents($file, sprintf('<requirements><requirement><name>%s</name><group>config</group><required>%s</required>%s</requirement></requirements>', $name, $required, $more));
        try {
            $checks = (new Requirements($file, new TranslationService([])))->toArray()['checks'];
        } finally {
            unlink($file);
        }

        $check = array_column($checks, null, 'name')[$name];
        if ($found !== null) {
            static::assertSame($found, $check['version']);
        }

        return $check['status'];
    }
}
