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

namespace Nuevo5\AdminApi\SystemCheck\Check;

use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;

/**
 * Stored texts besides the mail templates (MailTemplateChecks) with a command that is not allowed there, e.g. after an
 * update.
 */
final class StoredTextChecks implements SystemCheckProvider
{
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly StoredTexts $texts,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield new ListCheck('stored-template-commands', SystemCheck::GROUP_DATA, [['config', 'read'], ['newslettermanager', 'read'], ['productfeed', 'read']], $this->acknowledgements, $this->texts->templates(...), listed: true);
        yield new ListCheck('page-text-commands', SystemCheck::GROUP_DATA, [['config', 'read'], ['payment', 'read'], ['emotion', 'read'], ['site', 'read'], ['snippet', 'read']], $this->acknowledgements, $this->texts->onPages(...), listed: true);
    }
}
