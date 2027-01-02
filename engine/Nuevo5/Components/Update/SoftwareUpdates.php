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
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Exception\IOException;

/**
 * Updates of nuevo5 from the backend (docs/backend/software-updates.md): what is possible, the search and the update that
 * was found.
 *
 * @phpstan-import-type Settings from UpdateSettings
 */
class SoftwareUpdates
{
    public const CURRENT = 'current';
    public const AVAILABLE = 'available';

    /**
     * Everything a search can end with
     */
    public const RESULTS = [self::CURRENT, self::AVAILABLE, UpdateException::UNREACHABLE, UpdateException::LIMITED, UpdateException::INVALID];

    /**
     * One search, download or start at a time (ShopLock).
     */
    public const LOCK = 'nuevo5_software_update';

    /**
     * Seconds in which the last result is used again. GitHub allows 60 requests per hour and address; on shared
     * servers others use them up as well.
     */
    private const PAUSE = 300;

    /**
     * Shorter after a failed connection, but never none: GitHub may also count requests it answers with an error.
     */
    private const PAUSE_AFTER = [UpdateException::UNREACHABLE => 60, UpdateException::LIMITED => 3600];

    public function __construct(
        private readonly UpdateSettings $settings,
        private readonly UpdateSource $source,
        private readonly UpdatePackage $package,
        private readonly ?string $installed,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public static function create(UpdateSettings $settings, UpdateSource $source, UpdatePackage $package, LoggerInterface $logger): self
    {
        return new self($settings, $source, $package, Nuevo5Version::installed(), $logger);
    }

    public function installedVersion(): ?string
    {
        return $this->installed;
    }

    /**
     * Whether pre-releases are offered as well: if a beta or release candidate is installed or the operator has chosen them.
     *
     * @param Settings $settings
     */
    public function usesPreReleases(array $settings): bool
    {
        return $settings['preReleases'] || Nuevo5Version::isPreRelease((string) $this->installed);
    }

    /**
     * Why updates from the backend are not possible in this shop, no matter what the user switches on.
     *
     * @return list<'locked'|'no_source'|'no_version'|'no_zip'>
     */
    public function blockers(): array
    {
        return array_keys(array_filter([
            'locked' => $this->source->isLocked(),
            'no_version' => $this->installed === null,
            'no_source' => $this->source->repository() === null,
            'no_zip' => !\extension_loaded('zip'),
        ]));
    }

    /**
     * Looks for a newer version. The result is stored, also a failure, so that nobody takes an old answer for a new one. An
     * update found before stays if the search fails.
     *
     * @return string one of RESULTS
     */
    public function search(DateTimeImmutable $now): string
    {
        $settings = $this->settings->read();
        if ($settings['searchResult'] !== null && $this->isPaused($settings, $now)) {
            return $settings['searchResult'];
        }
        $values = ['searched_at' => $now->format('Y-m-d H:i:s')];
        try {
            $values['manifest'] = $this->find($settings);
            $values['search_result'] = $values['manifest'] !== null ? self::AVAILABLE : self::CURRENT;
        } catch (UpdateException $exception) {
            $values['search_result'] = $exception->reason;
            // The page only names the kind of problem and points to the log
            $this->logger?->error('Search for updates: ' . $exception->getMessage());
        }
        $this->settings->update($values);

        return $values['search_result'];
    }

    /**
     * Description of the update that was found, null if there is none (any more).
     */
    public function available(): ?UpdateManifest
    {
        $settings = $this->settings->read();
        if ($settings['manifest'] === null || $this->blockers() !== []) {
            return null;
        }
        try {
            $manifest = UpdateManifest::fromJson($settings['manifest']);
        } catch (UpdateException) {
            return null;
        }

        return $this->isOffered($manifest->version, Nuevo5Version::isPreRelease($manifest->version), $settings) ? $manifest : null;
    }

    /**
     * After an update: notes that it is finished and deletes the package, also if that has failed or was broken off before.
     */
    public function settle(DateTimeImmutable $now): void
    {
        if ($this->installed === null || $this->package->isRunning()) {
            return;
        }
        if ($this->settings->finished($this->installed, $now)) {
            $this->settings->update(['manifest' => null, 'search_result' => null, 'searched_at' => null]);
            $this->removePackage();

            return;
        }
        $checksum = $this->package->unpackedChecksum();
        if ($checksum !== null && $this->settings->isFinished($this->installed, $checksum)) {
            $this->removePackage();
        }
    }

    /**
     * @param Settings $settings
     */
    private function isPaused(array $settings, DateTimeImmutable $now): bool
    {
        if ($settings['searchedAt'] === null) {
            return false;
        }
        $seconds = $now->getTimestamp() - (new DateTimeImmutable($settings['searchedAt'], $now->getTimezone()))->getTimestamp();

        return $seconds >= 0 && $seconds < (self::PAUSE_AFTER[$settings['searchResult']] ?? self::PAUSE);
    }

    /**
     * @param Settings $settings
     *
     * @throws UpdateException
     *
     * @return string|null description of the newest version, as it was published
     */
    private function find(array $settings): ?string
    {
        $release = $this->newest($settings);
        if ($release === null) {
            return null;
        }
        if (!isset($release->files[UpdateSource::DESCRIPTION])) {
            throw new UpdateException(UpdateException::INVALID, sprintf('Release %s has no file "%s".', $release->version, UpdateSource::DESCRIPTION));
        }
        $description = $this->source->description($release);
        $manifest = UpdateManifest::fromJson($description);
        if ($manifest->version !== $release->version || ($release->files[$manifest->package] ?? null) !== $manifest->size) {
            throw new UpdateException(UpdateException::INVALID, sprintf('The description of release %s is for another version or package.', $release->version));
        }

        return $description;
    }

    /**
     * A newer stable version always comes first: a beta must not hide a security update. The beta is offered afterwards.
     *
     * @param Settings $settings
     *
     * @throws UpdateException
     */
    private function newest(array $settings): ?Release
    {
        $newest = null;
        foreach ($this->source->releases() as $release) {
            if ($this->isOffered($release->version, $release->preRelease, $settings)
                && ($newest === null || ($release->preRelease !== $newest->preRelease ? $newest->preRelease : version_compare($release->version, $newest->version, '>')))
            ) {
                $newest = $release;
            }
        }

        return $newest;
    }

    /**
     * @param Settings $settings
     */
    private function isOffered(string $version, bool $preRelease, array $settings): bool
    {
        return version_compare($version, (string) $this->installed, '>') && (!$preRelease || $this->usesPreReleases($settings));
    }

    /**
     * The page for updates and the search must work even if the files belong to another user of the server.
     */
    private function removePackage(): void
    {
        try {
            $this->package->remove();
        } catch (IOException $exception) {
            $this->logger?->warning('The files of the finished update could not be deleted: ' . $exception->getMessage());
        }
    }
}
