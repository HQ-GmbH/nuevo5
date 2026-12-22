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

namespace Nuevo5\AdminApi\SystemLog;

/**
 * Line of a log file as the loggers write it: "[date] channel.LEVEL: message {context} {extra}".
 */
final class LogLine
{
    /**
     * From harmless to serious, as in RFC 5424.
     */
    public const LEVELS = ['debug', 'info', 'notice', 'warning', 'error', 'critical', 'alert', 'emergency'];

    private const MAX_VALUE = 20000;

    private function __construct(
        public readonly ?string $date,
        public readonly ?string $level,
        private readonly string $text,
    ) {
    }

    public static function parse(string $line): self
    {
        if (preg_match('/^\[(?<date>[^\]]{8,40})\] [\w.-]{1,100}\.(?<level>[A-Z]{3,10}): /', $line, $match) !== 1 || !\in_array(strtolower($match['level']), self::LEVELS, true)) {
            return new self(null, null, $line);
        }
        $time = strtotime($match['date']);

        return new self($time !== false ? date(DATE_ATOM, $time) : null, strtolower($match['level']), substr($line, \strlen($match[0])));
    }

    /**
     * Lines of an unknown kind count as serious, so that no filter hides them.
     */
    public function isAtLeast(string $level): bool
    {
        return $this->level === null || array_search($this->level, self::LEVELS, true) >= array_search($level, self::LEVELS, true);
    }

    /**
     * @return array{date: string|null, level: string|null, message: string, context: list<array{name: string, value: string}>}
     */
    public function present(LogRedactor $redactor): array
    {
        [$message, $context] = $this->level === null ? [$this->text, []] : self::split($this->text);
        $values = [];
        foreach ($context as $name => $value) {
            $value = $redactor->value($value, (string) $name);
            $values[] = ['name' => $redactor->text((string) $name), 'value' => mb_substr(self::valueText($value), 0, self::MAX_VALUE)];
        }

        return ['date' => $this->date, 'level' => $this->level, 'message' => mb_substr($redactor->text(trim($message)), 0, self::MAX_VALUE), 'context' => $values];
    }

    /**
     * Separates the message from the two JSON values at the end. Without valid JSON everything stays in the message.
     *
     * @return array{0: string, 1: array<array-key, mixed>}
     */
    private static function split(string $text): array
    {
        $text = rtrim($text);
        $context = [];
        // First the extra data, then the context
        for ($part = 0; $part < 2; ++$part) {
            if (str_ends_with($text, ' []') || str_ends_with($text, ' {}')) {
                $text = substr($text, 0, -3);
                continue;
            }
            $found = self::lastJson($text);
            if ($found === null) {
                break;
            }
            $text = substr($text, 0, $found[0]);
            $context = $found[1] + $context;
        }

        return [$text, $context];
    }

    /**
     * The JSON object at the end of the text: the first position from which the rest is valid.
     *
     * @return array{0: int, 1: array<array-key, mixed>}|null
     */
    private static function lastJson(string $text): ?array
    {
        if (!str_ends_with($text, '}')) {
            return null;
        }
        $position = -1;
        for ($attempt = 0; $attempt < 20; ++$attempt) {
            $position = strpos($text, ' {"', $position + 1);
            if ($position === false) {
                return null;
            }
            $value = json_decode(substr($text, $position + 1), true);
            if (\is_array($value)) {
                return [$position, $value];
            }
        }

        return null;
    }

    private static function valueText(mixed $value): string
    {
        return \is_string($value) ? $value : (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
