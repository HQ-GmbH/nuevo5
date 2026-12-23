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

namespace Nuevo5\Components\Mail;

use Enlight_Exception;
use SmartyCompilerException;

/**
 * A mail template uses a command that is not available in mail templates (MailTemplateEngine). The mail is not made: an
 * empty or incomplete one would be sent without anybody noticing.
 */
final class BlockedMailCommandException extends Enlight_Exception
{
    private const PATTERN = '/by security setting|Security:|secure mode/';

    /**
     * @param string      $command      name of the function, class, tag or variable, or the message of Smarty
     * @param int|null    $templateLine line in the text, or in the included file
     * @param string|null $templateFile name of the included template file
     * @param string      $template     name of the mail template, empty if unknown
     * @param string      $field        field of the mail template, empty if unknown
     */
    private function __construct(
        public readonly string $command,
        public readonly ?int $templateLine,
        public readonly ?string $templateFile,
        public readonly string $template = '',
        public readonly string $field = '',
        ?SmartyCompilerException $previous = null,
    ) {
        parent::__construct(sprintf(
            'The mail%s cannot be created: "%s" is not allowed in mail templates for security reasons (%s). Change the template; exceptions: docs/backend/mail-templates.md.',
            $template !== '' ? sprintf(' "%s"', $template) : '',
            $command,
            implode(', ', array_filter([
                $field !== '' ? 'field ' . $field : '',
                $templateFile !== null ? 'file ' . $templateFile : '',
                $templateLine !== null ? 'line ' . $templateLine : '',
            ])) ?: 'line unknown'
        ), 0, $previous);
    }

    public static function isBlocked(SmartyCompilerException $exception): bool
    {
        return preg_match(self::PATTERN, self::reason($exception)) === 1;
    }

    public static function fromSmarty(SmartyCompilerException $exception): self
    {
        $reason = self::reason($exception);
        $command = preg_match("/(?:PHP function|modifier|tag|static class|constant|special variable) '([^']+)'/", $reason, $match) === 1 ? $match[1] : str_replace(' not allowed by security setting', '', $reason);
        $file = preg_match('/^Syntax error in template "file:([^"]+)"/i', $exception->getMessage(), $match) === 1 ? basename($match[1]) : null;

        return new self($command, $exception->getLine() > 0 ? $exception->getLine() : null, $file, previous: $exception);
    }

    public function inField(string $template, string $field): self
    {
        $previous = $this->getPrevious();

        return new self($this->command, $this->templateLine, $this->templateFile, $template, $field, $previous instanceof SmartyCompilerException ? $previous : null);
    }

    /**
     * The message of Smarty without the template, which may contain anything.
     */
    private static function reason(SmartyCompilerException $exception): string
    {
        return $exception->desc !== null && $exception->desc !== '' ? $exception->desc : $exception->getMessage();
    }
}
