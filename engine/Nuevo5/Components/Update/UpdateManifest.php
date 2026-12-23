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

namespace Nuevo5\Components\Update;

use DateTimeImmutable;
use JsonException;

/**
 * What a release says about its package (docs/backend/software-updates.md, "Beschreibung"). Only created from signed
 * bytes, see {@see SignedManifest}.
 */
final class UpdateManifest
{
    public const FORMAT = 1;
    public const PRODUCT = 'nuevo5';

    /**
     * Limits, so that even a mistake while signing cannot fill the disk of a shop.
     */
    public const MAX_PACKAGE_BYTES = 536870912;
    public const MAX_UNPACKED_BYTES = 2147483648;
    public const MAX_FILES = 150000;
    public const MAX_NOTES = 20000;

    private const SYSTEM_VERSION = '/^\d{1,3}(?:\.\d{1,3}){1,2}$/D';

    /**
     * @param array{de: string, en: string} $notes plain text
     */
    private function __construct(
        public readonly string $version,
        public readonly string $package,
        public readonly int $size,
        public readonly string $sha256,
        public readonly int $files,
        public readonly int $unpackedSize,
        public readonly string $minimumVersion,
        public readonly string $minimumPhp,
        public readonly string $minimumMysql,
        public readonly string $minimumMariadb,
        public readonly DateTimeImmutable $created,
        /**
         * Day of the release; $created is newer once the description was renewed
         */
        public readonly DateTimeImmutable $released,
        public readonly DateTimeImmutable $expires,
        public readonly bool $security,
        public readonly array $notes,
    ) {
    }

    /**
     * Unknown fields are allowed, so that a later version can add some.
     *
     * @throws UpdateException
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new UpdateException(UpdateException::INVALID, 'The description is not valid JSON.', $exception);
        }
        if (!\is_array($data) || ($data['format'] ?? null) !== self::FORMAT || ($data['product'] ?? null) !== self::PRODUCT) {
            throw new UpdateException(UpdateException::INVALID, 'The description has another format or is for another product.');
        }
        $notes = $data['notes'] ?? null;
        $created = self::time($data, 'created');
        $expires = self::time($data, 'expires');
        if ($expires <= $created) {
            throw self::invalid('expires');
        }
        // Optional: without it the description was never renewed, or by a tool that did not know the field
        $released = isset($data['released']) ? self::time($data, 'released') : $created;
        if ($released > $created) {
            throw self::invalid('released');
        }

        return new self(
            self::version($data, 'version'),
            self::match($data, 'package', '/^[A-Za-z0-9][A-Za-z0-9._-]{0,120}\.zip$/D'),
            self::number($data, 'size', self::MAX_PACKAGE_BYTES),
            self::match($data, 'sha256', '/^[0-9a-f]{64}$/D'),
            self::number($data, 'files', self::MAX_FILES),
            self::number($data, 'unpackedSize', self::MAX_UNPACKED_BYTES),
            self::version($data, 'minimumVersion'),
            self::match($data, 'minimumPhp', self::SYSTEM_VERSION),
            self::match($data, 'minimumMysql', self::SYSTEM_VERSION),
            self::match($data, 'minimumMariadb', self::SYSTEM_VERSION),
            $created,
            $released,
            $expires,
            \is_bool($data['security'] ?? null) ? $data['security'] : throw self::invalid('security'),
            ['de' => self::note($notes, 'de'), 'en' => self::note($notes, 'en')],
        );
    }

    public function isExpired(DateTimeImmutable $now): bool
    {
        return $this->expires <= $now;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function version(array $data, string $field): string
    {
        $value = $data[$field] ?? null;

        return \is_string($value) && Nuevo5Version::isValid($value) ? $value : throw self::invalid($field);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function match(array $data, string $field, string $pattern): string
    {
        $value = $data[$field] ?? null;

        return \is_string($value) && preg_match($pattern, $value) === 1 ? $value : throw self::invalid($field);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function number(array $data, string $field, int $max): int
    {
        $value = $data[$field] ?? null;

        return \is_int($value) && $value > 0 && $value <= $max ? $value : throw self::invalid($field);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function time(array $data, string $field): DateTimeImmutable
    {
        // Always UTC: "2027-01-15T10:00:00Z"
        $value = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sp', self::match($data, $field, '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D'));

        return $value !== false ? $value : throw self::invalid($field);
    }

    private static function note(mixed $notes, string $language): string
    {
        $note = \is_array($notes) ? ($notes[$language] ?? null) : null;

        return \is_string($note) && mb_strlen($note) <= self::MAX_NOTES ? $note : throw self::invalid('notes');
    }

    private static function invalid(string $field): UpdateException
    {
        return new UpdateException(UpdateException::INVALID, sprintf('The field "%s" of the description is not valid.', $field));
    }
}
