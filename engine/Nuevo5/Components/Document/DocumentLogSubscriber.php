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

namespace Nuevo5\Components\Document;

use Closure;
use Enlight\Event\SubscriberInterface;
use Enlight_Components_Mail;
use Enlight_Event_EventArgs;

/**
 * Tells {@see DocumentLog} about sent mails, whoever sends them.
 */
final class DocumentLogSubscriber implements SubscriberInterface
{
    /**
     * @param Closure(): DocumentLog $log not needed for most requests
     */
    public function __construct(private readonly Closure $log)
    {
    }

    /**
     * @return array<string, string>
     */
    public static function getSubscribedEvents(): array
    {
        return ['Nuevo5_Components_Mail_Sent' => 'onMailSent'];
    }

    public function onMailSent(Enlight_Event_EventArgs $args): void
    {
        $mail = $args->get('mail');
        if ($mail instanceof Enlight_Components_Mail && ($mail->hasAttachments || $mail->getAssociation(DocumentLog::MAIL_ASSOCIATION) !== null)) {
            ($this->log)()->mailSent($mail);
        }
    }
}
