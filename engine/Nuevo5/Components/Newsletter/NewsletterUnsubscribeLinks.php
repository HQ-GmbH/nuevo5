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
use Shopware\Components\Routing\RouterInterface;
use Shopware\Models\Shop\Shop;

/**
 * Signed references to a recipient for the links to unsubscribe. A reference names the entry in
 * s_campaigns_mailaddresses and the customer (0: none), never the address. The signature covers the purpose and the
 * address the mail went to: a reference is worthless for another purpose, and also if the entry belongs to another
 * address by now. The customer keeps older links valid after unsubscribing and subscribing again.
 *
 * References do not expire, as old newsletters must have a working link, too.
 */
class NewsletterUnsubscribeLinks
{
    /**
     * Link in the newsletter: opens the form with the address filled in
     */
    public const FORM = 'form';

    /**
     * Header of the mail (RFC 8058): unsubscribes without a further question
     */
    public const ONE_CLICK = 'one-click';

    /**
     * Parameter of the shop. Links of older newsletters and templates have the value "1".
     */
    public const PARAMETER = 'sUnsubscribe';

    /**
     * Path of the address for one click, below the address of the shop
     */
    public const ONE_CLICK_PATH = '/newsletter/unsubscribe/' . self::PARAMETER . '/';

    private const SECRET_NAME = 'newsletter_unsubscribe';

    private const PATTERN = '/^(\d{1,10})-(\d{1,10})-([0-9a-f]{64})\z/';

    public function __construct(
        private readonly Connection $connection,
        private readonly InstallationSecret $secret,
    ) {
    }

    /**
     * @param self::FORM|self::ONE_CLICK $purpose
     */
    public function reference(string $purpose, string $email, int $addressId, int $customerId): string
    {
        $recipient = $addressId . '-' . $customerId;

        return $recipient . '-' . $this->sign($purpose, $recipient, $email);
    }

    /**
     * Address of the recipient; null for everything that is not a valid reference, without a difference between a wrong
     * signature and an unknown recipient.
     *
     * @param self::FORM|self::ONE_CLICK $purpose
     */
    public function resolve(string $purpose, mixed $reference): ?string
    {
        if (!\is_string($reference) || preg_match(self::PATTERN, $reference, $match) !== 1) {
            return null;
        }
        $candidates = [
            $this->connection->fetchOne('SELECT email FROM s_campaigns_mailaddresses WHERE id = ?', [$match[1]]),
            $this->connection->fetchOne('SELECT email FROM s_user WHERE id = ?', [$match[2]]),
        ];
        $found = null;
        foreach ($candidates as $email) {
            // Also calculated without an address, so that the time does not tell whether there is one
            $valid = hash_equals($this->sign($purpose, $match[1] . '-' . $match[2], (string) $email), $match[3]);
            if ($valid && \is_string($email) && $email !== '') {
                $found ??= $email;
            }
        }

        return $found;
    }

    /**
     * Address of the form for a reference with the purpose FORM.
     */
    public function formUrl(RouterInterface $router, string $reference): string
    {
        return (string) $router->assemble(['module' => 'frontend', 'controller' => 'newsletter', self::PARAMETER => $reference]);
    }

    /**
     * Address for one click, for a reference with the purpose ONE_CLICK; null without https, which RFC 8058 demands.
     */
    public function oneClickUrl(Shop $shop, string $reference): ?string
    {
        $host = (string) $shop->getHost();
        if (!$shop->getSecure() || $host === '') {
            return null;
        }
        $url = 'https://' . $host . rtrim((string) ($shop->getBaseUrl() ?: $shop->getBasePath()), '/') . self::ONE_CLICK_PATH . $reference;

        // Only what may stand in a header as it is; anything else would be encoded and useless
        return preg_match('#^[\x21-\x3b\x3d\x3f-\x7e]{1,900}\z#', $url) === 1 ? $url : null;
    }

    private function sign(string $purpose, string $recipient, string $email): string
    {
        return hash_hmac('sha256', $purpose . '|' . $recipient . '|' . strtolower(trim($email)), $this->secret->get(self::SECRET_NAME));
    }
}
