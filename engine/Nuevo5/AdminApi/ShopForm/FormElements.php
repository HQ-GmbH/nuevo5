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

namespace Nuevo5\AdminApi\ShopForm;

use Shopware\Components\DependencyInjection\Container;
use Shopware_Controllers_Frontend_Forms;

/**
 * Inputs and labels of the preview, built by the controller of the shop itself, so that the preview cannot differ from it.
 */
final class FormElements extends Shopware_Controllers_Frontend_Forms
{
    public function __construct(Container $container)
    {
        parent::__construct();
        $this->setContainer($container);
    }

    /**
     * @param array<string, mixed> $element row of s_cms_support_fields with the translation
     */
    public function input(array $element): string
    {
        return $this->_createInputElement($element);
    }

    /**
     * @param array<string, mixed> $element
     */
    public function label(array $element): string
    {
        return $this->_createLabelElement($element);
    }
}
