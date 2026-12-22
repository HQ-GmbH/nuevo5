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

namespace Nuevo5\AdminApi\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the JSON answers of the Admin API with the security headers every answer carries.
 */
final class ResponseFactory
{
    public const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * @param array<mixed> $data
     */
    public static function json(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse(null, $status);
        $response->setEncodingOptions(self::JSON_FLAGS);
        $response->setData($data);
        self::secure($response);

        return $response;
    }

    public static function problem(ProblemException $problem): JsonResponse
    {
        $response = self::json($problem->toArray(), $problem->getStatus());
        $response->headers->set('Content-Type', 'application/problem+json');
        foreach ($problem->getHeaders() as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    public static function noContent(): Response
    {
        return self::secure(new Response('', 204));
    }

    /**
     * @template T of Response
     *
     * @param T $response
     *
     * @return T
     */
    public static function secure(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $frame = $response instanceof FrameResponse;
        $response->headers->set('X-Frame-Options', $frame ? 'SAMEORIGIN' : 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Content-Security-Policy', $frame ? FrameResponse::POLICY : "default-src 'none'; frame-ancestors 'none'");

        return $response;
    }
}
