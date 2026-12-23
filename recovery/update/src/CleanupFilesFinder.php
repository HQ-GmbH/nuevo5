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
 * since 2026-12-23; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Recovery\Update;

class CleanupFilesFinder
{
    /**
     * @var string
     */
    private $shopwarePath;

    /**
     * @var string
     */
    private $assetPath;

    /**
     * @param string $shopwarePath
     * @param string $assetPath    directory with the list of deleted files
     */
    public function __construct($shopwarePath, $assetPath = UPDATE_ASSET_PATH)
    {
        $this->shopwarePath = $shopwarePath;
        $this->assetPath = $assetPath;
    }

    /**
     * @return string[]
     */
    public function getCleanupFiles()
    {
        $cleanupFile = $this->assetPath . '/cleanup.txt';
        if (!is_file($cleanupFile)) {
            return [];
        }

        $lines = file($cleanupFile, \FILE_IGNORE_NEW_LINES);

        $cleanupList = [];
        foreach ($lines as $path) {
            if (!$this->isRelativePath($path)) {
                continue;
            }
            $realpath = $this->shopwarePath . '/' . $path;
            if (file_exists($realpath)) {
                $cleanupList[] = $realpath;
            }
        }

        return $cleanupList;
    }

    /**
     * An empty line or ".." would mean the shop itself or files outside of it.
     */
    private function isRelativePath(string $path): bool
    {
        return preg_match('/[\x00-\x1F\x7F\\\\]/', $path) !== 1
            && array_intersect(explode('/', rtrim($path, '/')), ['', '.', '..']) === [];
    }
}
