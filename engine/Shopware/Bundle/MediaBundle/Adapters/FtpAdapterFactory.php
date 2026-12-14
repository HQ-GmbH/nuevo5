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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\MediaBundle\Adapters;

use League\Flysystem\Ftp\FtpAdapter;
use League\Flysystem\Ftp\FtpConnectionOptions;
use RuntimeException;

class FtpAdapterFactory implements AdapterFactoryInterface
{
    /**
     * nuevo5: Flysystem 3 (league/flysystem-ftp); same configuration keys and defaults as before.
     *
     * @return FtpAdapter
     */
    public function create(array $config)
    {
        if (!\extension_loaded('ftp')) {
            throw new RuntimeException('The storage type "ftp" needs the PHP extension "ftp".');
        }

        return new FtpAdapter(FtpConnectionOptions::fromArray(array_filter([
            'host' => $config['host'],
            'username' => $config['username'],
            'password' => $config['password'],

            /* optional config settings */
            'port' => $config['port'] ?? null,
            'root' => $config['root'] ?? null,
            'passive' => $config['passive'] ?? null,
            'ssl' => $config['ssl'] ?? null,
            'timeout' => $config['timeout'] ?? null,
        ], static fn ($value): bool => $value !== null)));
    }

    /**
     * {@inheritdoc}
     */
    public function getType()
    {
        return 'ftp';
    }
}
