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

namespace Nuevo5\Components\Model;

use Nuevo5\Components\Cache\CacheDirectory;
use Shopware\Components\Model\Generator;

/**
 * Loads attribute models whose file is missing, because the cache was cleared after the running request had started.
 *
 * All models are generated at the start of the first request after clearing the cache
 * (Shopware\Components\DependencyInjection\Bridge\Models). That request takes the missing model of the customer groups as
 * the sign for it, so this model is never generated alone.
 */
final class AttributeModelLoader
{
    private const NAMESPACE = 'Shopware\\Models\\Attribute\\';

    private const FIRST_CHECKED = 'CustomerGroup';

    /**
     * @var array<string, self> loader of each directory
     */
    private static array $registered = [];

    /**
     * @var callable(): Generator
     */
    private $createGenerator;

    private ?Generator $generator = null;

    private bool $started = false;

    /**
     * @param callable(): Generator $createGenerator
     */
    public function __construct(private readonly string $directory, callable $createGenerator)
    {
        $this->createGenerator = $createGenerator;
    }

    /**
     * After the loader of the shop, which loads the existing files.
     *
     * @param callable(): Generator $createGenerator
     */
    public static function register(string $directory, callable $createGenerator): self
    {
        if (isset(self::$registered[$directory])) {
            spl_autoload_unregister([self::$registered[$directory], 'load']);
        }
        self::$registered[$directory] = new self($directory, $createGenerator);
        spl_autoload_register([self::$registered[$directory], 'load']);

        return self::$registered[$directory];
    }

    /**
     * The request has checked whether the models have to be generated.
     */
    public function setStarted(): void
    {
        $this->started = true;
    }

    public function load(string $class): void
    {
        if (!str_starts_with($class, self::NAMESPACE)) {
            return;
        }
        $name = substr($class, \strlen(self::NAMESPACE));
        if (preg_match('/^\w+$/', $name) !== 1 || ($name === self::FIRST_CHECKED && !$this->started)) {
            return;
        }

        $generator = $this->generator ??= ($this->createGenerator)();
        $table = $generator->getAttributeTableName($name);
        if ($table === null) {
            return;
        }

        $generator->generateAttributeModels($name === self::FIRST_CHECKED ? [] : [$table]);
        @include_once $this->directory . $name . '.php';

        // Cleared once more in the meantime
        for ($attempt = 0; $attempt < 3 && !class_exists($class, false); ++$attempt) {
            $this->loadSource($name, $generator->getSourceCodeForTable($table));
        }
    }

    private function loadSource(string $name, string $source): void
    {
        CacheDirectory::ensure($this->directory);
        $file = $this->directory . $name . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($file, $source) === \strlen($source)) {
            @include $file;
        }
        @unlink($file);
    }
}
