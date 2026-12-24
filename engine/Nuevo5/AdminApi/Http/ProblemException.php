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

use Nuevo5\PluginSdk\PluginApi;
use RuntimeException;
use Throwable;

/**
 * An error answer of the Admin API as "application/problem+json" (RFC 9457).
 *
 * Title and detail are sent to the client: never put paths, SQL, stack traces or personal data in them.
 */
#[PluginApi]
class ProblemException extends RuntimeException
{
    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $extensions additional members of the problem object (RFC 9457, section 3.2)
     */
    public function __construct(
        private readonly int $status,
        private readonly string $title,
        private readonly ?string $detail = null,
        private readonly string $type = 'about:blank',
        private readonly array $headers = [],
        ?Throwable $previous = null,
        private readonly array $extensions = [],
    ) {
        parent::__construct($title, $status, $previous);
    }

    public static function badRequest(string $detail): self
    {
        return new self(400, 'Bad Request', $detail);
    }

    /**
     * Query parameters the route does not know (AdminRoute "query"): 400 with both lists, so that a typo is
     * noticed instead of being ignored.
     *
     * @param list<string> $unknown
     * @param list<string> $allowed
     */
    public static function unknownQueryParameters(array $unknown, array $allowed): self
    {
        $detail = sprintf('Unknown query parameter(s): %s. ', implode(', ', $unknown))
            . ($allowed === [] ? 'This route accepts no query parameters.' : sprintf('Allowed: %s.', implode(', ', $allowed)));

        return new self(400, 'Bad Request', $detail, 'about:blank', [], null, [
            'unknownParameters' => $unknown,
            'allowedParameters' => $allowed,
        ]);
    }

    public static function unauthorized(?string $detail = null): self
    {
        return new self(401, 'Unauthorized', $detail);
    }

    public static function forbidden(?string $detail = null): self
    {
        return new self(403, 'Forbidden', $detail);
    }

    public static function notFound(?string $detail = null): self
    {
        return new self(404, 'Not Found', $detail);
    }

    /**
     * Input that does not match the field descriptions: 422 with one entry per field.
     *
     * @param list<array{field: string, code: string}> $errors
     */
    public static function invalidFields(array $errors): self
    {
        return new self(422, 'Unprocessable Content', 'Some values are not valid.', 'about:blank', [], null, ['errors' => $errors]);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $problem = ['type' => $this->type, 'title' => $this->title, 'status' => $this->status];
        if ($this->detail !== null) {
            $problem['detail'] = $this->detail;
        }

        return $problem + $this->extensions;
    }
}
