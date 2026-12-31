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

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Routing\AdminPaths;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\PasswordConfirmation;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\Components\Update\Nuevo5Version;
use Nuevo5\Components\Update\SoftwareUpdates;
use Nuevo5\Components\Update\UpdateChecks;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateManifest;
use Nuevo5\Components\Update\UpdatePackage;
use Nuevo5\Components\Update\UpdateSettings;
use Nuevo5\Components\Update\UpdateSource;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Updates of nuevo5 from the backend (docs/backend/software-updates.md). The browser calls the steps one after the
 * other; every step can be repeated and goes on where the last one stopped.
 *
 * @phpstan-import-type Settings from UpdateSettings
 * @phpstan-import-type Check from UpdateChecks
 */
final class SoftwareUpdateController
{
    /**
     * Well below the usual limits of web servers for a request.
     */
    private const STEP_SECONDS = 8;

    public function __construct(
        private readonly Connection $connection,
        private readonly SoftwareUpdates $updates,
        private readonly UpdateSettings $settings,
        private readonly UpdateSource $source,
        private readonly UpdatePackage $package,
        private readonly UpdateChecks $checks,
        private readonly PasswordConfirmation $password,
        private readonly AdminPaths $paths,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/software-updates', methods: ['GET'], name: 'software_updates.read', acl: 'swagupdate:read')]
    public function read(Request $request, AdminApiContext $context): array
    {
        $this->updates->settle(new DateTimeImmutable());

        return $this->state();
    }

    /**
     * Switching on allows the shop to ask another server, and pre-releases are not for shops with customers, so both need
     * the password. Switching off never does.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/software-updates/settings', methods: ['PUT'], name: 'software_updates.settings.update', acl: 'swagupdate:update')]
    public function saveSettings(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        if (($body['enabled'] ?? null) === true || (($body['preReleases'] ?? null) === true && !$this->settings->read()['preReleases'])) {
            $this->password->require($context);
        }
        $this->connection->transactional(function () use ($body, $context): void {
            $stored = $this->settings->read(true);
            $body = ChangeGuard::check(self::fingerprint($stored), $body, 'The settings were changed in the meantime.');
            $fields = new BodyFields($body, ['enabled', 'dailySearch', 'preReleases']);
            $enabled = $fields->flag('enabled');
            $dailySearch = $fields->flag('dailySearch');
            $preReleases = $fields->flag('preReleases');
            $fields->assertValid();
            $new = ['preReleases' => $preReleases] + $stored;
            if ($enabled && !$stored['enabled']) {
                $this->assertNotBlocked($new);
            }
            if ($preReleases && !$stored['preReleases'] && !$this->source->isConfigured(true)) {
                throw self::conflict('blocked', 'There is no address for pre-releases.', ['blockers' => ['no_source']]);
            }
            $values = ['enabled' => (int) $enabled, 'daily_search' => (int) $dailySearch, 'pre_releases' => (int) $preReleases];
            if ($this->updates->usesPreReleases($new) !== $this->updates->usesPreReleases($stored)) {
                // The last search has asked other addresses
                $values += ['manifest' => null, 'pre_manifest' => null, 'searched_at' => null, 'search_result' => null];
            }
            if ($enabled !== $stored['enabled']) {
                $values += ['enabled_by' => self::userName($context), 'enabled_at' => (new DateTimeImmutable())->format('Y-m-d H:i:s')];
            }
            $this->settings->update($values);
        });

        return $this->state();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/software-updates/search', methods: ['POST'], name: 'software_updates.search', acl: 'swagupdate:update')]
    public function search(Request $request, AdminApiContext $context): array
    {
        $this->assertEnabled();
        $this->locked(fn (): string => $this->updates->search(new DateTimeImmutable()));

        return $this->state();
    }

    /**
     * @return array{version: string, checks: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/software-updates/check', methods: ['POST'], name: 'software_updates.check', acl: 'swagupdate:read')]
    public function check(Request $request, AdminApiContext $context): array
    {
        $manifest = $this->manifest();

        return $this->locked(fn (): array => ['version' => $manifest->version, 'checks' => self::view($this->runChecks($manifest))]);
    }

    /**
     * @return array{bytes: int, size: int, complete: bool}
     */
    #[AdminRoute(path: '/software-updates/download', methods: ['POST'], name: 'software_updates.download.step', acl: 'swagupdate:update')]
    public function download(Request $request, AdminApiContext $context): array
    {
        ['manifest' => $manifest, 'preReleases' => $preReleases] = $this->offer($request);

        return $this->locked(function () use ($manifest, $preReleases): array {
            $bytes = $this->package->download($manifest, self::STEP_SECONDS, $preReleases);

            return ['bytes' => $bytes, 'size' => $manifest->size, 'complete' => $this->package->isDownloaded($manifest)];
        });
    }

    /**
     * @return array{done: int, total: int, complete: bool}
     */
    #[AdminRoute(path: '/software-updates/unpack', methods: ['POST'], name: 'software_updates.unpack.step', acl: 'swagupdate:update')]
    public function unpack(Request $request, AdminApiContext $context): array
    {
        $manifest = $this->manifest($request);

        return $this->locked(fn (): array => $this->package->unpack($manifest, self::STEP_SECONDS));
    }

    /**
     * Hands over to the updater. From here on the shop shows its maintenance page.
     *
     * @return array{path: string, accessCode: string}
     */
    #[AdminRoute(path: '/software-updates/start', methods: ['POST'], name: 'software_updates.start', acl: 'swagupdate:update')]
    public function start(Request $request, AdminApiContext $context): array
    {
        $this->password->require($context);
        $body = JsonBody::decode($request);
        $manifest = $this->manifest($request);
        $fields = new BodyFields($body, ['version', 'backupDone', 'restoreKnown', 'acceptWarnings']);
        foreach (['backupDone', 'restoreKnown'] as $field) {
            if (!$fields->flag($field)) {
                $fields->error($field, 'required');
            }
        }
        $acceptWarnings = $fields->flag('acceptWarnings');
        $fields->assertValid();

        return $this->locked(function () use ($manifest, $acceptWarnings, $context): array {
            $checks = $this->runChecks($manifest);
            if (UpdateChecks::has($checks, 'error') || (!$acceptWarnings && UpdateChecks::has($checks, 'warning'))) {
                throw self::conflict(UpdateChecks::has($checks, 'error') ? 'checks_failed' : 'warnings', 'The checks before the update found something.', ['updateChecks' => self::view($checks)]);
            }
            $locale = $context->getIdentity()->locale ?? null;
            $id = $this->settings->started((string) $this->updates->installedVersion(), $manifest, self::userName($context), new DateTimeImmutable());
            try {
                $code = $this->package->start($manifest, \is_object($locale) && method_exists($locale, 'getLocale') ? (string) $locale->getLocale() : 'en_GB', $this->paths->getAdminPath() . '/software-updates');
            } catch (UpdateException $exception) {
                $this->settings->forget($id);
                throw $exception;
            }

            return ['path' => '/recovery/update/index.php', 'accessCode' => $code];
        });
    }

    #[AdminRoute(path: '/software-updates/package', methods: ['DELETE'], name: 'software_updates.package.delete', acl: 'swagupdate:update')]
    public function deletePackage(Request $request, AdminApiContext $context): Response
    {
        $this->locked(function (): void {
            $this->package->remove();
        });

        return ResponseFactory::noContent();
    }

    /**
     * @param Settings|null $settings
     */
    private function assertNotBlocked(?array $settings = null): void
    {
        $blockers = $this->updates->blockers($settings);
        if ($blockers !== []) {
            throw self::conflict('blocked', 'Updates from the backend are not possible in this shop.', ['blockers' => $blockers]);
        }
    }

    private function assertEnabled(): void
    {
        $this->assertNotBlocked();
        if (!$this->settings->read()['enabled']) {
            throw self::conflict('disabled', 'Updates from the backend are switched off.');
        }
    }

    private function manifest(?Request $request = null): UpdateManifest
    {
        return $this->offer($request)['manifest'];
    }

    /**
     * The update that was found. With a request, it must be the one the user has seen.
     *
     * @return array{manifest: UpdateManifest, preReleases: bool}
     */
    private function offer(?Request $request = null): array
    {
        $this->assertEnabled();
        $offer = $this->updates->offer(new DateTimeImmutable()) ?? throw self::conflict('no_update', 'There is no update, search again.');
        $manifest = $offer['manifest'];
        if ($request !== null && ($version = JsonBody::string(JsonBody::decode($request), 'version', 40)) !== $manifest->version) {
            throw self::conflict('other_version', sprintf('The update is version %s now, not %s.', $manifest->version, $version));
        }

        return $offer;
    }

    /**
     * @return list<Check>
     */
    private function runChecks(UpdateManifest $manifest): array
    {
        return $this->checks->run($manifest, (string) $this->updates->installedVersion());
    }

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function locked(Closure $work): mixed
    {
        if (!ShopLock::acquire($this->connection, SoftwareUpdates::LOCK, 2)) {
            throw self::conflict('busy', 'Someone else is working on the update.');
        }
        try {
            @set_time_limit(300);

            return $work();
        } catch (UpdateException $exception) {
            // The message may contain paths and answers of the server
            $this->logger->error('Update from the backend: ' . $exception->getMessage());
            throw $exception->reason === UpdateException::UNREACHABLE
                ? new ProblemException(502, 'Bad Gateway', 'The server with the updates could not be reached. The log of the shop has the reason.', previous: $exception, extensions: ['code' => $exception->reason])
                : self::conflict($exception->reason, 'The update cannot go on. The log of the shop has the reason.');
        } finally {
            ShopLock::release($this->connection, SoftwareUpdates::LOCK);
        }
    }

    /**
     * @param array<string, mixed> $more
     */
    private static function conflict(string $code, string $detail, array $more = []): ProblemException
    {
        return new ProblemException(409, 'Conflict', $detail, extensions: ['code' => $code] + $more);
    }

    /**
     * @param Settings $settings
     */
    private static function fingerprint(array $settings): string
    {
        return ChangeGuard::fingerprint(['enabled' => $settings['enabled'], 'dailySearch' => $settings['dailySearch'], 'preReleases' => $settings['preReleases']]);
    }

    private static function userName(AdminApiContext $context): string
    {
        $identity = $context->getIdentity();
        $name = trim((string) ($identity->name ?? ''));

        return mb_substr($name !== '' ? $name : (string) ($identity->username ?? ''), 0, 255);
    }

    /**
     * @param list<Check> $checks
     *
     * @return list<array<string, mixed>>
     */
    private static function view(array $checks): array
    {
        return array_map(static fn (array $check): array => ['params' => (object) $check['params']] + $check, $checks);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        $settings = $this->settings->read();
        $manifest = $settings['enabled'] ? $this->updates->available(new DateTimeImmutable()) : null;

        return [
            'installedVersion' => $this->updates->installedVersion(),
            'blockers' => $this->updates->blockers($settings),
            'sourceHost' => $this->source->host(),
            'preReleaseHost' => $this->source->host(true),
            'enabled' => $settings['enabled'],
            'dailySearch' => $settings['dailySearch'],
            'preReleases' => $settings['preReleases'],
            'usesPreReleases' => $this->updates->usesPreReleases($settings),
            'enabledBy' => $settings['enabledBy'],
            'enabledAt' => CronStatus::time($settings['enabledAt']),
            'changed' => self::fingerprint($settings),
            'searchedAt' => CronStatus::time($settings['searchedAt']),
            'searchResult' => $settings['searchResult'],
            'running' => $this->package->isRunning(),
            'update' => $manifest !== null ? [
                'version' => $manifest->version,
                'preRelease' => Nuevo5Version::isPreRelease($manifest->version),
                'security' => $manifest->security,
                'createdAt' => self::local($manifest->created),
                'releasedAt' => self::local($manifest->released),
                'expiresAt' => self::local($manifest->expires),
                'size' => $manifest->size,
                'notes' => $manifest->notes,
                'downloadedBytes' => min($manifest->size, $this->package->size($manifest)),
                'downloaded' => $this->package->isDownloaded($manifest),
                'unpacked' => $this->package->unpacked($manifest)['complete'],
            ] : null,
            'history' => array_map(static fn (array $row): array => [
                'startedAt' => CronStatus::time($row['startedAt']),
                'finishedAt' => CronStatus::time($row['finishedAt']),
            ] + $row, $this->settings->history()),
        ];
    }

    private static function local(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone(date_default_timezone_get()))->format(\DATE_ATOM);
    }
}
