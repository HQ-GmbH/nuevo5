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
 * since 2026-12-21; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components;

use Exception;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\SearchBundle\ConditionInterface;
use Shopware\Bundle\SearchBundle\FacetInterface;
use Shopware\Bundle\SearchBundle\SortingInterface;

class LogawareReflectionHelper
{
    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var ReflectionHelper
     */
    private $reflector;

    public function __construct(LoggerInterface $logger)
    {
        $this->logger = $logger;
        $this->reflector = new ReflectionHelper();
    }

    /**
     * @param array  $serialized
     * @param string $errorSource
     *
     * @return array<ConditionInterface|SortingInterface|FacetInterface>
     */
    public function unserialize($serialized, $errorSource)
    {
        $classes = [];

        foreach ($serialized as $className => $arguments) {
            $className = explode('|', $className);
            /** @var class-string<ConditionInterface|SortingInterface|FacetInterface> $className */
            $className = $className[0];

            if (!is_a($className, ConditionInterface::class, true)
                && !is_a($className, SortingInterface::class, true)
                && !is_a($className, FacetInterface::class, true)
            ) {
                $this->logger->critical($errorSource . ': ' . sprintf('Class "%s" is no condition, sorting or facet', $className));
                continue;
            }

            try {
                $classes[] = $this->reflector->createInstanceFromNamedArguments($className, $arguments);
            } catch (Exception $e) {
                $this->logger->critical($errorSource . ': ' . $e->getMessage());
            }
        }

        return $classes;
    }
}
