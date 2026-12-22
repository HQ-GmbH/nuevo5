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

namespace Nuevo5\AdminApi\MailTemplate;

use Enlight_Components_Mail;

/**
 * A mail made of a template with invented data, or the error that prevented it.
 */
final class RenderedMail
{
    /**
     * @param list<string> $hiddenSettings   settings of the shop the preview does not show
     * @param list<string> $translatedFields fields whose translation for the shop was used
     */
    public function __construct(
        public readonly ?Enlight_Components_Mail $mail,
        public readonly ?MailTemplateError $error,
        public readonly array $hiddenSettings,
        public readonly array $translatedFields,
        public readonly int $shopId,
        private readonly bool $isHtml,
        private readonly string $defaultFromMail,
        private readonly string $defaultFromName,
    ) {
    }

    /**
     * @return array{shopId: int, subject: string|null, fromMail: string|null, fromName: string|null, text: string|null, html: string|null, hiddenSettings: list<string>, translatedFields: list<string>, error: array{field: string, code: string, line: int|null, message: string}|null}
     */
    public function toArray(): array
    {
        $mail = $this->mail;

        return [
            'shopId' => $this->shopId,
            'subject' => $mail !== null ? (string) $mail->getPlainSubject() : null,
            // Without a sender in the template the shop uses its own
            'fromMail' => $mail !== null ? ((string) $mail->getFrom() ?: $this->defaultFromMail) : null,
            'fromName' => $mail !== null ? ((string) $mail->getFromName() ?: ((string) $mail->getFrom() === '' ? $this->defaultFromName : '')) : null,
            'text' => $mail !== null ? (string) $mail->getPlainBodyText() : null,
            'html' => $mail !== null && $this->isHtml ? (string) $mail->getPlainBody() : null,
            'hiddenSettings' => $this->hiddenSettings,
            'translatedFields' => $this->translatedFields,
            'error' => $this->error?->toArray(),
        ];
    }
}
