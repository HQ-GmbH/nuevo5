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

use JsonException;
use Nuevo5\PluginSdk\PluginApi;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the JSON body of a request. Other content types are rejected (415).
 */
#[PluginApi]
final class JsonBody
{
    private const MAX_BYTES = 1048576;

    /**
     * @param int $maxBytes only for bodies that are large by nature, such as a whole shopping world
     *
     * @return array<string, mixed>
     */
    public static function decode(Request $request, int $maxBytes = self::MAX_BYTES): array
    {
        if ($request->getContentTypeFormat() !== 'json') {
            throw new ProblemException(415, 'Unsupported Media Type', 'Send the request body as application/json.');
        }
        $content = $request->getContent();
        if (\strlen($content) > $maxBytes) {
            throw new ProblemException(413, 'Content Too Large');
        }
        try {
            $data = json_decode($content, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ProblemException::badRequest('The request body is not valid JSON.');
        }
        if (!\is_array($data) || array_is_list($data) && $data !== []) {
            throw ProblemException::badRequest('The request body must be a JSON object.');
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function string(array $data, string $key, int $maxLength = 255): string
    {
        $value = $data[$key] ?? null;
        if (!\is_string($value) || $value === '' || mb_strlen($value) > $maxLength) {
            throw ProblemException::badRequest(sprintf('"%s" is required and must be a string of at most %d characters.', $key, $maxLength));
        }

        return $value;
    }

    /**
     * Field "ids" of a request for several records: positive whole numbers, each once.
     *
     * @param array<string, mixed> $data
     *
     * @return non-empty-list<int>
     */
    public static function ids(array $data, int $max): array
    {
        $ids = $data['ids'] ?? null;
        $checked = [];
        if (\is_array($ids) && \count($ids) <= $max && array_is_list($ids)) {
            foreach ($ids as $id) {
                if (!\is_int($id) || $id < 1) {
                    throw ProblemException::badRequest('An id must be a positive whole number.');
                }
                $checked[$id] = $id;
            }
        }
        if ($checked === []) {
            throw ProblemException::badRequest(sprintf('"ids" must be a list of 1 to %d ids.', $max));
        }

        return array_values($checked);
    }
}
