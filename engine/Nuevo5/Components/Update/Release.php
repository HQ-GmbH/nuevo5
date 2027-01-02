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

/**
 * A published release of the project on GitHub, as far as an update needs it.
 */
final class Release
{
    /**
     * @param array<string, int> $files size by name
     */
    private function __construct(
        public readonly string $version,
        public readonly bool $preRelease,
        public readonly array $files,
    ) {
    }

    /**
     * Null for drafts and for releases whose tag is no version of nuevo5.
     *
     * @param mixed $data entry of the list of GitHub
     */
    public static function fromGitHub(mixed $data): ?self
    {
        if (!\is_array($data) || ($data['draft'] ?? null) !== false || !\is_string($data['tag_name'] ?? null) || !Nuevo5Version::isValid($data['tag_name'])) {
            return null;
        }
        $version = $data['tag_name'];
        $files = [];
        foreach (\is_array($data['assets'] ?? null) ? $data['assets'] : [] as $file) {
            if (\is_array($file) && \is_string($file['name'] ?? null) && \is_int($file['size'] ?? null)) {
                $files[$file['name']] = $file['size'];
            }
        }

        // One of the two marks is enough: a beta must not reach stable shops because a tick was forgotten
        return new self($version, ($data['prerelease'] ?? null) !== false || Nuevo5Version::isPreRelease($version), $files);
    }
}
