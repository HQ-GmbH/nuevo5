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

use Nuevo5\AdminApi\MailTemplate\BlockedMailTexts;
use Nuevo5\AdminApi\MailTemplate\UnencodedMailValues;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;

/**
 * Mail templates the shop cannot send because of a command that is not allowed there, e.g. after an update, and those
 * that show values of customers without encoding them.
 */
final class MailTemplateChecks implements SystemCheckProvider
{
    public function __construct(
        private readonly Acknowledgements $acknowledgements,
        private readonly BlockedMailTexts $texts,
        private readonly UnencodedMailValues $values,
    ) {
    }

    /**
     * @return iterable<SystemCheck>
     */
    public function checks(): iterable
    {
        yield new ListCheck('mail-template-commands', SystemCheck::GROUP_DATA, [['mail', 'read']], $this->acknowledgements, $this->commands(...), listed: true);
        yield new ListCheck('mail-template-values', SystemCheck::GROUP_DATA, [['mail', 'read']], $this->acknowledgements, $this->unencoded(...), listed: true);
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function unencoded(): iterable
    {
        foreach ($this->values->templates() as $id => $found) {
            $code = $found['isTranslation'] ? 'plain_translation' : 'plain';
            $reason = $code . '_' . substr(sha1(implode('|', $found['names'])), 0, 12);
            yield new CheckFinding($reason, Severity::Warning, $code, $id, RecordLabels::MAIL_TEMPLATE, params: ['name' => $found['names'][0]]);
        }
    }

    /**
     * @return iterable<CheckFinding>
     */
    private function commands(): iterable
    {
        foreach ($this->texts->templates() as $id => $blocked) {
            $error = $blocked['error'];
            // Another mistake in the template is a new finding
            $reason = substr(sha1($blocked['shopId'] . '|' . $error->field . '|' . $error->getMessage()), 0, 16);
            $code = $blocked['shopId'] === null ? 'blocked' : 'blocked_translation';
            yield new CheckFinding($reason, Severity::Error, $code, $id, RecordLabels::MAIL_TEMPLATE, params: ['line' => $error->templateLine ?? 1]);
        }
        foreach ($this->texts->settings() as $name => $label) {
            yield new CheckFinding('setting_' . $name, Severity::Error, 'blocked_setting', label: $label);
        }
    }
}
