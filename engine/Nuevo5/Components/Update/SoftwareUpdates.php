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
     * Whether the shop also asks the address of the pre-releases: if a beta or release candidate is installed or the
     * operator has chosen them.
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
     * @param Settings|null $settings if they are known already
     *
     * @return list<'locked'|'no_key'|'no_sodium'|'no_source'|'no_version'|'no_zip'>
     */
    public function blockers(?array $settings = null): array
    {
        $addresses = $this->addresses($settings ?? $this->settings->read());

        return array_keys(array_filter([
            'locked' => $this->source->isLocked(),
            'no_key' => $this->keys->isEmpty(),
            'no_version' => $this->installed === null,
            'no_source' => \in_array(false, array_map($this->source->isConfigured(...), $addresses), true),
            'no_sodium' => !SignedManifest::isSupported(),
            'no_zip' => !\extension_loaded('zip'),
        ]));
    }

    /**
     * Asks every address of the shop once. The result is stored, also a failure, so that nobody takes an old answer for a
     * new one. If one address fails, what was found at the other one is still offered, but the result is the failure.
     *
     * @return string "current", "available" or a reason of UpdateException
     */
    public function search(DateTimeImmutable $now): string
    {
        $problem = null;
        foreach ($this->addresses($this->settings->read()) as $preReleases) {
            try {
                $this->ask($preReleases, $now);
            } catch (UpdateException $exception) {
                $problem ??= $exception->reason;
                // The page only names the kind of problem and points to the log
                $this->logger?->error('Search for updates' . ($preReleases ? ' (pre-releases): ' : ': ') . $exception->getMessage());
            }
        }
        $result = $problem ?? ($this->offer($now) !== null ? self::AVAILABLE : self::CURRENT);
        $this->settings->update(['searched_at' => $now->format('Y-m-d H:i:s'), 'search_result' => $result]);

        return $result;
    }

    /**
     * Description of the update that was found, null if there is none (any more).
     */
    public function available(DateTimeImmutable $now): ?UpdateManifest
    {
        return $this->offer($now)['manifest'] ?? null;
    }

    /**
     * The update that was found and the address it is from. A newer stable version always comes first: a beta must not hide
     * a security update. The beta is offered afterwards.
     *
     * @return array{manifest: UpdateManifest, preReleases: bool}|null
     */
    public function offer(DateTimeImmutable $now): ?array
    {
        $settings = $this->settings->read();
        if ($this->blockers($settings) !== []) {
            return null;
        }
        foreach ($this->addresses($settings) as $preReleases) {
            $envelope = $settings[$preReleases ? 'preManifest' : 'manifest'];
            if ($envelope === null) {
                continue;
            }
            try {
                $manifest = SignedManifest::open($envelope, $this->keys);
                $this->assertUsable($manifest, $settings, $now, $preReleases);
            } catch (UpdateException) {
                continue;
            }
            if ($this->isOffered($manifest, $settings, $preReleases)) {
                return ['manifest' => $manifest, 'preReleases' => $preReleases];
            }
        }

        return null;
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
            $this->settings->update(['manifest' => null, 'pre_manifest' => null, 'search_result' => null, 'searched_at' => null]);
            $this->removePackage();

            return;
        }
        $checksum = $this->package->unpackedChecksum();
        if ($checksum !== null && $this->settings->isFinished($this->installed, $checksum)) {
            $this->removePackage();
        }
    }

    /**
     * The addresses the shop asks, the one of the stable versions first; true is the one of the pre-releases. Before the
     * first stable version exists, a shop with a pre-release has no address for them. A shop with a stable version always
     * needs it, otherwise it would miss security updates without knowing.
     *
     * @param Settings $settings
     *
     * @return non-empty-list<bool>
     */
    private function addresses(array $settings): array
    {
        if (!$this->usesPreReleases($settings)) {
            return [false];
        }

        return Nuevo5Version::isPreRelease((string) $this->installed) && !$this->source->isConfigured() ? [true] : [false, true];
    }

    /**
     * @throws UpdateException
     */
    private function ask(bool $preReleases, DateTimeImmutable $now): void
    {
        $envelope = $this->source->manifest($preReleases);
        $manifest = SignedManifest::open($envelope, $this->keys);
        $settings = $this->settings->read();
        $this->assertUsable($manifest, $settings, $now, $preReleases);
        $prefix = $preReleases ? 'pre_' : '';
        $values = [$prefix . 'manifest' => $this->isOffered($manifest, $settings, $preReleases) ? $envelope : null];
        // A pre-release at the wrong address must not become the highest version: later stable ones would be "older"
        if (!self::isMisplaced($manifest, $preReleases)) {
            $values += [$prefix . 'highest_version' => $manifest->version, $prefix . 'highest_created' => self::stored($manifest->created)];
        }
        // A stable version seen here counts for the other address as well. Its date does not: each address has descriptions
        // of its own, renewed at different times.
        if ($preReleases && !Nuevo5Version::isPreRelease($manifest->version)
            && ($settings['highestVersion'] === null || version_compare($manifest->version, $settings['highestVersion'], '>'))
        ) {
            $values['highest_version'] = $manifest->version;
        }
        $this->settings->update($values);
    }

    /**
     * @param Settings $settings
     */
    private function isOffered(UpdateManifest $manifest, array $settings, bool $preReleases): bool
    {
        if (self::isMisplaced($manifest, $preReleases) || !version_compare($manifest->version, (string) $this->installed, '>')) {
            return false;
        }

        // No beta of a version, if the shop has already seen the finished one or a later one
        return !$preReleases || $settings['highestVersion'] === null || version_compare($manifest->version, $settings['highestVersion'], '>=');
    }

    /**
     * Pre-releases only come from their own address, even if one is published at the one of the stable versions.
     */
    private static function isMisplaced(UpdateManifest $manifest, bool $preReleases): bool
    {
        return !$preReleases && Nuevo5Version::isPreRelease($manifest->version);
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
     * security update for long or offer a version with known gaps again. Each address has its own order: a beta seen before
     * must not make the next stable version "older".
     *
     * @param Settings $settings
     *
     * @throws UpdateException
     */
    private function assertUsable(UpdateManifest $manifest, array $settings, DateTimeImmutable $now, bool $preReleases): void
    {
        [$version, $created] = $preReleases
            ? [$settings['preHighestVersion'], $settings['preHighestCreated']]
            : [$settings['highestVersion'], $settings['highestCreated']];
        if (($version !== null && version_compare($manifest->version, $version, '<'))
            || ($created !== null && self::stored($manifest->created) < $created)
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
