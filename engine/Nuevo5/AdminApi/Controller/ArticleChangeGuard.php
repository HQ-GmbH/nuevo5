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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;

/**
 * Protection against concurrent changes for the parts of the article page that are saved on their own (categories
 * and images, steps C3c4 and C3c5): the same rule as PUT /v1/articles/{id}. The body carries "changed" (the value of
 * the last read of the article, or null) and optionally "force"; if the article was saved in the meantime, the answer
 * is 409 with code "changed" unless "force" is true. Saving sets the time of the change, so the page takes the new
 * value from the answer and keeps working with its other parts.
 */
final class ArticleChangeGuard
{
    /**
     * @param array<string, mixed> $body
     *
     * @return array<string, mixed> the body without "changed" and "force"
     */
    public static function check(Connection $connection, int $articleId, array $body): array
    {
        $stored = $connection->fetchOne('SELECT changetime FROM s_articles WHERE id = ?', [$articleId]);
        if ($stored === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $stored = self::dateTime($stored);
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The article was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);

        return $body;
    }

    /**
     * Time of the last change as stored ("YYYY-MM-DD HH:MM:SS"), null for empty and "zero" dates.
     */
    public static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }
}
