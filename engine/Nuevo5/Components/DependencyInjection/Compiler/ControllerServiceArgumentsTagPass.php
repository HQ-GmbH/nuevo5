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

namespace Nuevo5\Components\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Since Symfony 5.3, RegisterControllerArgumentLocatorsPass should no longer be configured with a custom
 * controller tag; from Symfony 6.0 on it only reads the tag "controller.service_arguments".
 *
 * Controllers in the core and in plugins are tagged with "shopware.controller". This pass copies every
 * "shopware.controller" tag with its attributes (including explicit "action", "argument" and "id" mappings) as
 * "controller.service_arguments" tag, so that RegisterControllerArgumentLocatorsPass sees the same controllers
 * and mappings as before. It must be registered directly before RegisterControllerArgumentLocatorsPass.
 */
class ControllerServiceArgumentsTagPass implements CompilerPassInterface
{
    public const SHOPWARE_CONTROLLER_TAG = 'shopware.controller';

    public const SYMFONY_CONTROLLER_TAG = 'controller.service_arguments';

    public function process(ContainerBuilder $container): void
    {
        foreach ($container->findTaggedServiceIds(self::SHOPWARE_CONTROLLER_TAG) as $id => $tags) {
            $definition = $container->getDefinition($id);
            $existing = $definition->getTag(self::SYMFONY_CONTROLLER_TAG);
            foreach ($tags as $attributes) {
                if (!\in_array($attributes, $existing, true)) {
                    $definition->addTag(self::SYMFONY_CONTROLLER_TAG, $attributes);
                    $existing[] = $attributes;
                }
            }
        }
    }
}
