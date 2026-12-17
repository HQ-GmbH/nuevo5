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

namespace Nuevo5\AdminApi\Security;

use Enlight_Components_Session_Namespace;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\CSRFTokenValidator;
use Shopware\Components\Random;
use Symfony\Component\HttpFoundation\Request;

/**
 * CSRF token of the backend session, shared with the Ext JS backend (session key and header "X-CSRF-Token").
 */
final class CsrfToken
{
    public static function get(Enlight_Components_Session_Namespace $session): string
    {
        $token = $session->get(CSRFTokenValidator::CSRF_TOKEN_HEADER);
        if (!\is_string($token) || $token === '') {
            $token = Random::getAlphanumericString(30);
            $session->set(CSRFTokenValidator::CSRF_TOKEN_HEADER, $token);
        }

        return $token;
    }

    public static function check(Enlight_Components_Session_Namespace $session, Request $request): void
    {
        $expected = $session->get(CSRFTokenValidator::CSRF_TOKEN_HEADER);
        $given = $request->headers->get(CSRFTokenValidator::CSRF_TOKEN_HEADER);

        if (!\is_string($expected) || $expected === '' || !\is_string($given) || !hash_equals($expected, $given)) {
            throw ProblemException::forbidden('The X-CSRF-Token header is missing or invalid.');
        }
    }
}
