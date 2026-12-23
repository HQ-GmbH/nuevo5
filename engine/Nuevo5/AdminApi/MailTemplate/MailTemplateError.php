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

namespace Nuevo5\AdminApi\MailTemplate;

use Nuevo5\Components\Mail\BlockedMailCommandException;
use RuntimeException;
use SmartyCompilerException;
use Throwable;

/**
 * A field of a mail template that Smarty cannot process, with the line for the editor.
 *
 * @phpstan-type TemplateError array{field: string, code: 'syntax'|'blocked'|'runtime', line: int|null, message: string}
 */
final class MailTemplateError extends RuntimeException
{
    /**
     * @param 'syntax'|'blocked'|'runtime' $reason
     */
    private function __construct(
        public readonly string $field,
        public readonly string $reason,
        public readonly ?int $templateLine,
        string $message,
        ?Throwable $previous,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function fromThrowable(string $field, Throwable $exception): self
    {
        if ($exception instanceof self) {
            return $exception;
        }
        if ($exception instanceof SmartyCompilerException) {
            // The message starts with the template itself
            $message = trim((string) preg_replace('/^Syntax error in template ".*?"\s+on line \d+\s*/is', '', $exception->getMessage()));
            $reason = BlockedMailCommandException::isBlocked($exception) ? 'blocked' : 'syntax';

            return new self($field, $reason, $exception->getLine() > 0 ? $exception->getLine() : null, self::shorten($message), $exception);
        }

        return new self($field, 'runtime', null, self::shorten($exception->getMessage()), $exception);
    }

    /**
     * @return TemplateError
     */
    public function toArray(): array
    {
        return ['field' => $this->field, 'code' => $this->reason, 'line' => $this->templateLine, 'message' => $this->getMessage()];
    }

    private static function shorten(string $message): string
    {
        return mb_strlen($message) > 300 ? mb_substr($message, 0, 300) . '…' : $message;
    }
}
