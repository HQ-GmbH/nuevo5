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

namespace Nuevo5\Components\Http;

use Enlight_Controller_Exception;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Exceptions that say by their type that the request was wrong, not the shop. The code of an exception alone is no
 * proof: clients of other servers use the answer of that server as the code.
 */
final class ClientError
{
    private const STATUS = [Response::HTTP_BAD_REQUEST, Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED];

    /**
     * 400, 404 or 405; null if the exception does not say so.
     */
    public static function status(Throwable $exception): ?int
    {
        if ($exception instanceof HttpExceptionInterface) {
            return \in_array($exception->getStatusCode(), self::STATUS, true) ? $exception->getStatusCode() : null;
        }

        return $exception instanceof RequestExceptionInterface ? Response::HTTP_BAD_REQUEST : null;
    }

    /**
     * A missing page is nothing to log as an error. Enlight_Exception with the same code is one: a property is missing
     * in the program.
     */
    public static function isNotFound(Throwable $exception): bool
    {
        return self::status($exception) === Response::HTTP_NOT_FOUND
            || ($exception instanceof Enlight_Controller_Exception && $exception->getCode() === Enlight_Controller_Exception::PROPERTY_NOT_FOUND);
    }
}
