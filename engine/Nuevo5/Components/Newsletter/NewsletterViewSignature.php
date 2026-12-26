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

namespace Nuevo5\Components\Newsletter;

use Doctrine\DBAL\Connection;
use Nuevo5\Components\Security\InstallationSecret;

/**
 * Signature of the addresses that show a newsletter in the browser: the link in the mail (address of the recipient and
 * newsletter) and the archive of the shop (newsletter only).
 */
final class NewsletterViewSignature
{
    /**
     * Name of the secret of the installation
     */
    private const SECRET = 'newsletter_view';

    private readonly InstallationSecret $secrets;

    public function __construct(Connection $connection)
    {
        $this->secrets = new InstallationSecret($connection);
    }

    /**
     * @param array<array-key, mixed> $values
     */
    public function sign(array $values): string
    {
        return hash_hmac('sha256', implode('|', $values), $this->secrets->get(self::SECRET));
    }

    public function ofNewsletter(int $newsletterId): string
    {
        return $this->sign([$newsletterId]);
    }
}
