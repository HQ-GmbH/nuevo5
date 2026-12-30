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

use Smarty_Internal_Template;
use Smarty_Resource;
use Smarty_Template_Source;
use SmartyException;

/**
 * Takes the place of a resource type that must not supply templates. Used by Enlight_Template_Manager.
 */
final class RejectedResource extends Smarty_Resource
{
    /**
     * Resource type of Smarty for every PHP stream wrapper
     */
    public const STREAM = 'stream';

    /**
     * @throws SmartyException always
     */
    public function populate(Smarty_Template_Source $source, ?Smarty_Internal_Template $_template = null): void
    {
        throw self::exception((string) $source->type);
    }

    /**
     * @throws SmartyException always
     */
    public function getContent(Smarty_Template_Source $source): string
    {
        throw self::exception((string) $source->type);
    }

    public static function exception(string $type): SmartyException
    {
        return new SmartyException(\sprintf('Template resource type "%s" is not allowed', $type));
    }
}
