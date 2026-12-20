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

namespace Nuevo5\Components\Legal;

use Enlight\Event\SubscriberInterface;
use Enlight_Event_EventArgs;
use Zend_Mail;
use Zend_Mime;

/**
 * Attaches the guarantee notice PDF (GuaranteeNoticeAttachment) to the order confirmation mail (sORDER). Runs on the
 * filter "Shopware_Modules_Order_SendMail_Filter", i.e. also for mails that plugins create themselves
 * (Shopware_Modules_Order_SendMail_Create); a plugin that removes the mail there also removes the attachment.
 */
class GuaranteeNoticeMailSubscriber implements SubscriberInterface
{
    public function __construct(private readonly GuaranteeNoticeAttachment $attachment)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            'Shopware_Modules_Order_SendMail_Filter' => 'onFilterOrderMail',
        ];
    }

    /**
     * @return mixed the mail, unchanged except for the attachment
     */
    public function onFilterOrderMail(Enlight_Event_EventArgs $args)
    {
        $mail = $args->getReturn();
        if (!$mail instanceof Zend_Mail) {
            return $mail;
        }

        $variables = $args->get('variables');
        $attachment = $this->attachment->create(\is_array($variables) ? $variables : []);
        if ($attachment === null) {
            return $mail;
        }

        $mail->createAttachment(
            $attachment['content'],
            $attachment['mimeType'],
            Zend_Mime::DISPOSITION_ATTACHMENT,
            Zend_Mime::ENCODING_BASE64,
            $attachment['filename']
        );

        return $mail;
    }
}
