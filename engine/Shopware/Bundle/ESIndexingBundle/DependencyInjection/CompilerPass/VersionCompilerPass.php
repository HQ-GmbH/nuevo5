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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Bundle\ESIndexingBundle\DependencyInjection\CompilerPass;

use Elasticsearch\Client;
use Exception;
use Nuevo5\Components\SearchServer\SearchServerVersion;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class VersionCompilerPass implements CompilerPassInterface
{
    /**
     * es.version of config.php, null if the version is taken from the server
     */
    public const CONFIGURED_VERSION = 'nuevo5.search_server.configured_version';

    public function process(ContainerBuilder $container): void
    {
        $configured = $container->hasParameter('shopware.es.version') ? $container->getParameter('shopware.es.version') : null;
        $configured = \is_scalar($configured) && (string) $configured !== '' ? (string) $configured : null;
        $container->setParameter(self::CONFIGURED_VERSION, $configured);

        if (!$container->getParameter('shopware.es.enabled')) {
            $container->setParameter('shopware.es.version', '6');

            return;
        }
        if ($configured !== null) {
            return;
        }

        try {
            $client = $container->get(Client::class);
            $container->setParameter('shopware.es.version', SearchServerVersion::fromInfo((array) $client->info())->asElasticsearch());
        } catch (Exception $e) {
            $container->setParameter('shopware.es.version', '6');
        }
    }
}
