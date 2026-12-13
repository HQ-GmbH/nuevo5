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

namespace Nuevo5\Components\Template;

use Smarty_Internal_Resource_File;

/**
 * Template file that extends another template through Enlight_Template_Default::extendsTemplate().
 *
 * Behaves like the resource "file". Smarty 3.1 ignored {extends} tags in such templates and only
 * took over their blocks; the snippet prefilter (Enlight_Components_Snippet_Resource) removes the
 * {extends} tags of this resource type, so that Smarty 4 keeps this behaviour.
 */
class ExtendsChildResource extends Smarty_Internal_Resource_File
{
    public const TYPE = 'extendschild';
}
