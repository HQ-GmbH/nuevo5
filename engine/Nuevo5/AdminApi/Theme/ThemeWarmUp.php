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

namespace Nuevo5\AdminApi\Theme;

use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use Nuevo5\Components\Dbal\ShopLock;
use RuntimeException;
use Shopware\Components\MemoryLimit;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Compiler;
use Shopware\Components\Theme\LessCompiler;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\TimestampPersistor;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Throwable;

/**
 * Compiles the CSS and JavaScript of the theme of a shop in advance (docs/backend/maintenance-runs.md), so that the
 * first visitor does not wait for it. For the maintenance run and for the theme manager.
 *
 * The shop changes over to the new files when both are complete: an error in a theme leaves the shop as it is. The
 * files used until now stay until the next time, because open and cached pages still load them. The caller clears the
 * HTTP cache afterwards (CacheCleaner::HTTP), once for all shops.
 */
class ThemeWarmUp
{
    private const LOCK = 'nuevo5_theme_warmup';
    private const LOCK_SECONDS = 10;
    private const MEMORY = 512 * 1024 * 1024;

    /**
     * Files of the compiler begin with the time stamp
     */
    private const FILE = '/^(\d+)_[0-9a-f]{32}\.(css|js)$/D';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Compiler $compiler,
        private readonly LessCompiler $less,
        private readonly TimestampPersistor $timestamps,
        private readonly PathResolver $paths,
    ) {
    }

    /**
     * Active main shops with a theme that is compiled; language shops use the files of their main shop.
     *
     * @return list<int>
     */
    public function shops(): array
    {
        return array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT s.id
               FROM s_core_shops s
               JOIN s_core_templates t ON t.id = s.template_id
              WHERE s.active = 1 AND s.main_id IS NULL AND t.version >= 3
              ORDER BY s.`default` DESC, s.position, s.id'
        ));
    }

    /**
     * @throws ThemeWarmUpBusyException another process compiles a theme
     * @throws Throwable                the theme has an error, e.g. in a LESS file; the message can contain paths of the server
     */
    public function compile(int $shopId): void
    {
        $shop = $this->models->getRepository(Shop::class)->find($shopId);
        $template = $shop?->getTemplate();
        if (!$shop instanceof Shop || $shop->getMain() !== null || $template === null) {
            throw new InvalidArgumentException(sprintf('Shop %d is no main shop with a theme.', $shopId));
        }
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            throw new ThemeWarmUpBusyException('Another process compiles a theme.');
        }
        try {
            MemoryLimit::setMinimumMemoryLimit(self::MEMORY);
            $current = (int) $this->timestamps->getCurrentTimestamp($shopId);
            $new = max(time(), $current + 1);
            $this->write($shop, $template, (string) $new);
            $this->timestamps->updateTimestamp($shopId, $new);
            $this->removeOld($shop, [$current, $new]);
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * Whether the files the shop asks for now are there.
     */
    public function isCompiled(int $shopId): bool
    {
        $shop = $this->models->getRepository(Shop::class)->find($shopId);
        if (!$shop instanceof Shop) {
            return false;
        }
        $timestamp = (string) $this->timestamps->getCurrentTimestamp($shopId);

        return is_file($this->paths->getCssFilePath($shop, $timestamp)) && is_file($this->paths->getJsFilePath($shop, $timestamp));
    }

    private function write(Shop $shop, Template $template, string $timestamp): void
    {
        $files = [$this->paths->getCssFilePath($shop, $timestamp), $this->paths->getJsFilePath($shop, $timestamp)];
        try {
            $this->compiler->compileLess($timestamp, $template, $shop);
            $this->compiler->compileJavascript($timestamp, $template, $shop);
            foreach ($files as $file) {
                clearstatcache(true, $file);
                // The compiler ends without a word if another process holds the file
                if (!is_file($file)) {
                    throw new RuntimeException(sprintf('The file %s was not written.', basename($file)));
                }
            }
        } catch (Throwable $exception) {
            // After an error the compiler would carry this theme over into the next one
            $this->less->reset();
            foreach ([...$files, $this->paths->getTmpCssFilePath($shop, $timestamp), $this->paths->getTmpJsFilePath($shop, $timestamp)] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            throw $exception;
        }
    }

    /**
     * Only files of this shop and theme, others belong to other shops.
     *
     * @param list<int> $keep time stamps
     */
    private function removeOld(Shop $shop, array $keep): void
    {
        $directory = $this->paths->getCacheDirectory();
        foreach (scandir($directory) ?: [] as $file) {
            if (preg_match(self::FILE, $file, $match) === 1
                && !\in_array((int) $match[1], $keep, true)
                && $this->paths->buildTimestampName($match[1], $shop, $match[2]) === $file
            ) {
                // Another process may have removed it already
                @unlink($directory . \DIRECTORY_SEPARATOR . $file);
            }
        }
    }
}
