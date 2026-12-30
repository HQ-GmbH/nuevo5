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
use DateTimeZone;
use Psr\Log\LoggerInterface;
use Symfony\Component\Filesystem\Exception\IOException;

/**
 * Updates of nuevo5 from the backend (docs/backend/software-updates.md): what is possible, the search and the
 * description that is valid right now. The signature is checked again every time the description is used.
 *
 * @phpstan-import-type Settings from UpdateSettings
 */
class SoftwareUpdates
{
    public const CURRENT = 'current';
    public const AVAILABLE = 'available';

    /**
     * One search, download or start at a time (ShopLock).
     */
    public const LOCK = 'nuevo5_software_update';

    /**
     * How far the clock of a server may be wrong.
     */
    private const CLOCK_TOLERANCE = '+1 day';

    public function __construct(
        private readonly UpdateSettings $settings,
        private readonly UpdateSource $source,
        private readonly UpdateKeys $keys,
        private readonly UpdatePackage $package,
        private readonly ?string $installed,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public static function create(UpdateSettings $settings, UpdateSource $source, UpdateKeys $keys, UpdatePackage $package, LoggerInterface $logger): self
    {
        return new self($settings, $source, $keys, $package, Nuevo5Version::installed(), $logger);
    }

    public function installedVersion(): ?string
    {
        return $this->installed;
    }

    /**
     * Why updates from the backend are not possible in this shop, no matter what the user switches on.
     *
     * @return list<'locked'|'no_key'|'no_sodium'|'no_source'|'no_version'|'no_zip'>
     */
    public function blockers(): array
    {
        return array_keys(array_filter([
            'locked' => $this->source->isLocked(),
            'no_key' => $this->keys->isEmpty(),
            'no_version' => $this->installed === null,
            'no_source' => !$this->source->isConfigured(),
            'no_sodium' => !SignedManifest::isSupported(),
            'no_zip' => !\extension_loaded('zip'),
        ]));
    }

    /**
     * Asks the server once. The result is stored, also a failure, so that nobody takes an old answer for a new one.
     *
     * @return string "current", "available" or a reason of UpdateException
     */
    public function search(DateTimeImmutable $now): string
    {
        $values = [];
        try {
            $envelope = $this->source->manifest();
            $manifest = SignedManifest::open($envelope, $this->keys);
            $this->assertUsable($manifest, $this->settings->read(), $now);
            $isOffered = $this->isOffered($manifest);
            $result = $isOffered ? self::AVAILABLE : self::CURRENT;
            // A pre-release that is not offered must not become the highest version: later stable ones would be "older"
            $values = $this->isForeignPreRelease($manifest) ? ['manifest' => null] : [
                'manifest' => $isOffered ? $envelope : null,
                'highest_version' => $manifest->version,
                'highest_created' => self::stored($manifest->created),
            ];
        } catch (UpdateException $exception) {
            $result = $exception->reason;
            // The page only names the kind of problem and points to the log
            $this->logger?->error('Search for updates: ' . $exception->getMessage());
        }
        $this->settings->update($values + ['searched_at' => $now->format('Y-m-d H:i:s'), 'search_result' => $result]);

        return $result;
    }

    /**
     * Description of the update that was found, null if there is none (any more).
     */
    public function available(DateTimeImmutable $now): ?UpdateManifest
    {
        $settings = $this->settings->read();
        if ($settings['manifest'] === null || $this->blockers() !== []) {
            return null;
        }
        try {
            $manifest = SignedManifest::open($settings['manifest'], $this->keys);
            $this->assertUsable($manifest, $settings, $now);
        } catch (UpdateException) {
            return null;
        }

        return $this->isOffered($manifest) ? $manifest : null;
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

    private function isOffered(UpdateManifest $manifest): bool
    {
        return version_compare($manifest->version, (string) $this->installed, '>') && !$this->isForeignPreRelease($manifest);
    }

    /**
     * A shop with a stable version never gets a beta or release candidate, even if one is published at the wrong address.
     * A shop that already runs a pre-release gets the next one and the stable version.
     */
    private function isForeignPreRelease(UpdateManifest $manifest): bool
    {
        return Nuevo5Version::isPreRelease($manifest->version) && !Nuevo5Version::isPreRelease((string) $this->installed);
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

    /**
     * A signed description stays valid until it expires and is never followed by an older one: nobody can hold back a
     * security update for long or offer a version with known gaps again.
     *
     * @param Settings $settings
     *
     * @throws UpdateException
     */
    private function assertUsable(UpdateManifest $manifest, array $settings, DateTimeImmutable $now): void
    {
        if (($settings['highestVersion'] !== null && version_compare($manifest->version, $settings['highestVersion'], '<'))
            || ($settings['highestCreated'] !== null && self::stored($manifest->created) < $settings['highestCreated'])
        ) {
            throw new UpdateException(UpdateException::ROLLBACK, 'The description is older than one this shop has already seen.');
        }
        if ($manifest->isExpired($now)) {
            throw new UpdateException(UpdateException::EXPIRED, 'The description has expired.');
        }
        if ($manifest->created > $now->modify(self::CLOCK_TOLERANCE)) {
            throw new UpdateException(UpdateException::INVALID, 'The description is from the future, the clock of the server is wrong.');
        }
    }

    /**
     * Always UTC, so that the order does not depend on the time zone of PHP.
     */
    private static function stored(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
