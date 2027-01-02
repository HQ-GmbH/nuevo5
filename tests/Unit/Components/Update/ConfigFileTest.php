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

use Nuevo5\Components\Update\ConfigFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * What the updater does with the answer: {@see \Shopware\Tests\Functional\Recovery\Update\UpdateOfAnOlderShopTest}
 */
class ConfigFileTest extends TestCase
{
    private const VARIABLES = ['SHOPWARE_ENV', 'REDIRECT_SHOPWARE_ENV'];

    private string $shop;

    /**
     * @var array<string, string|false>
     */
    private array $before = [];

    protected function setUp(): void
    {
        $this->shop = sys_get_temp_dir() . '/nuevo5-config-' . bin2hex(random_bytes(6));
        foreach (self::VARIABLES as $variable) {
            $this->before[$variable] = getenv($variable);
            putenv($variable);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $variable => $value) {
            putenv($value === false ? $variable : $variable . '=' . $value);
        }
        (new Filesystem())->remove($this->shop);
    }

    /**
     * @param list<string>          $files
     * @param array<string, string> $server
     */
    #[DataProvider('shops')]
    public function testNamesOnlyAFileThatIsReadForSure(array $files, array $server, ?string $environment, ?string $expected): void
    {
        foreach (['config.php', ...$files] as $file) {
            (new Filesystem())->dumpFile($this->shop . '/' . $file, '<?php throw new Exception("executed");');
        }
        foreach ($server as $variable => $value) {
            putenv($variable . '=' . $value);
        }

        static::assertSame($expected, ConfigFile::overriding($this->shop, $environment));
    }

    /**
     * @return iterable<string, array{list<string>, array<string, string>, string|null, string|null}>
     */
    public static function shops(): iterable
    {
        yield 'only config.php' => [[], [], null, null];
        yield 'files of other uses' => [['config_testing.php', 'config_secrets.php', 'config_staging.php', 'config_production.php.bak'], [], null, null];
        yield 'production' => [['config_production.php', 'config_testing.php'], [], null, 'config_production.php'];
        yield 'production, read only at the end of the update' => [['config_production.php', 'config_testing.php'], ['SHOPWARE_ENV' => 'staging'], null, 'config_production.php'];
        yield 'environment of the server' => [['config_staging.php', 'config_production.php'], ['SHOPWARE_ENV' => 'staging'], null, 'config_staging.php'];
        yield 'environment after a rewrite' => [['config_staging.php'], ['REDIRECT_SHOPWARE_ENV' => 'staging'], null, 'config_staging.php'];
        yield 'environment of the command' => [['config_dev.php', 'config_staging.php'], ['SHOPWARE_ENV' => 'staging'], 'dev', 'config_dev.php'];
    }
}
