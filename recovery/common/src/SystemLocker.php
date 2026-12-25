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

namespace Shopware\Recovery\Common;

class SystemLocker
{
    /**
     * @var string
     */
    private $lockfile;

    /**
     * @param string $lockfile
     */
    public function __construct($lockfile)
    {
        $this->lockfile = $lockfile;
    }

    public function __invoke()
    {
        file_put_contents($this->lockfile, date('YmdHi', time()));
    }

    /**
     * Keeps an existing lock file and creates a missing one.
     */
    public function ensure(): void
    {
        if (is_file($this->lockfile)) {
            return;
        }
        if (!is_dir(\dirname($this->lockfile))) {
            @mkdir(\dirname($this->lockfile), 0777, true);
        }
        @file_put_contents($this->lockfile, date('YmdHi'));
    }
}
