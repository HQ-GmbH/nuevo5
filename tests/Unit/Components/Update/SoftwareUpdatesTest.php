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

namespace Shopware\Tests\Unit\Components\Update;

use DateTimeImmutable;
use DateTimeZone;
use Nuevo5\Components\Update\SoftwareUpdates;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateKeys;
use Nuevo5\Components\Update\UpdateSettings;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Search and what is offered: only newer, signed, not expired and never older than something seen before.
 */
#[RequiresPhpExtension('sodium')]
class SoftwareUpdatesTest extends TestCase
{
    private UpdateWorld $world;

    private UpdateSettings $settings;

    protected function setUp(): void
    {
        $this->world = new UpdateWorld();
        // The settings of the database in memory
        $this->settings = new class() extends UpdateSettings {
            /**
             * @var array<string, int|string|null>
             */
            public array $row = [];

            public function __construct()
            {
            }

            public function read(bool $lock = false): array
            {
                $text = fn (string $column): ?string => isset($this->row[$column]) ? (string) $this->row[$column] : null;

                return [
                    'enabled' => true,
                    'dailySearch' => false,
                    'preReleases' => (bool) ($this->row['pre_releases'] ?? false),
                    'enabledBy' => null,
                    'enabledAt' => null,
                    'searchedAt' => $text('searched_at'),
                    'searchResult' => $text('search_result'),
                    'manifest' => $text('manifest'),
                    'highestVersion' => $text('highest_version'),
                    'highestCreated' => $text('highest_created'),
                    'preManifest' => $text('pre_manifest'),
                    'preHighestVersion' => $text('pre_highest_version'),
                    'preHighestCreated' => $text('pre_highest_created'),
                ];
            }

            public function update(array $values): void
            {
                $this->row = $values + $this->row;
            }
        };
    }

    protected function tearDown(): void
    {
        $this->world->remove();
    }

    public function testNamesEveryReasonWhyUpdatesAreNotPossible(): void
    {
        $source = $this->world->source(null, false);
        $updates = new SoftwareUpdates($this->settings, $source, new UpdateKeys(), $this->world->package($source), null);
        static::assertSame(['locked', 'no_key', 'no_version', 'no_source'], $updates->blockers());
        static::assertSame([], $this->updates()->blockers());
    }

    public function testFindsAnUpdateAndKeepsItWhenTheServerFails(): void
    {
        $this->world->publish(UpdateWorld::files());
        $now = new DateTimeImmutable();
        static::assertNull($this->updates()->available($now));
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));
        static::assertSame('1.2.0', $this->updates()->available($now)?->version);

        $this->world->server = [];
        static::assertSame(UpdateException::UNREACHABLE, $this->updates()->search($now));
        static::assertSame('1.2.0', $this->updates()->available($now)?->version);
        static::assertSame(UpdateException::UNREACHABLE, $this->settings->read()['searchResult']);

        // Nobody can put a description into the database without a signature
        $this->settings->update(['manifest' => json_encode(['manifest' => base64_encode(UpdateWorld::manifest()), 'signatures' => []], JSON_THROW_ON_ERROR)]);
        static::assertNull($this->updates()->available($now));
    }

    /**
     * The page only names the kind of problem and points to the log.
     */
    public function testTheLogHasTheReasonOfAFailedSearch(): void
    {
        $source = $this->world->source();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error')->with(static::stringContains('status 404'));
        $updates = new SoftwareUpdates($this->settings, $source, $this->world->keys(), $this->world->package($source), '1.1.0', $logger);
        static::assertSame(UpdateException::UNREACHABLE, $updates->search(new DateTimeImmutable()));
    }

    public function testTheInstalledVersionIsNoUpdate(): void
    {
        $this->world->publish(UpdateWorld::files());
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates('1.2.0')->search(new DateTimeImmutable()));
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates('1.3.0')->search(new DateTimeImmutable()));
        static::assertNull($this->updates('1.2.0')->available(new DateTimeImmutable()));
    }

    public function testAStableShopIsNeverOfferedAPreRelease(): void
    {
        $now = new DateTimeImmutable();
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1']);
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search($now));
        static::assertNull($this->updates()->available($now));

        // It does not get in the way of the next stable version, although that one is lower
        static::assertNull($this->settings->read()['highestVersion']);
        $this->world->publish(UpdateWorld::files('1.1.1'), ['version' => '1.1.1']);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));
        static::assertSame('1.1.1', $this->updates()->available($now)?->version);
    }

    public function testABetaGetsTheNextBetaAndTheRelease(): void
    {
        $now = new DateTimeImmutable();
        foreach (['1.0.0-beta.1' => '1.0.0-beta.2', '1.0.0-beta.2' => '1.0.0-rc.1', '1.0.0-rc.1' => '1.0.0'] as $installed => $next) {
            $this->world->publish(UpdateWorld::files($next), ['version' => $next, 'minimumVersion' => '1.0.0-beta.1'], 'pre');
            // There is no address for stable versions before the first one
            $source = $this->world->source(null);
            $updates = new SoftwareUpdates($this->settings, $source, $this->world->keys(), $this->world->package($source), $installed);
            static::assertSame(SoftwareUpdates::AVAILABLE, $updates->search($now));
            static::assertSame($next, $updates->available($now)?->version);
        }

        // With the finished version, the shop goes back to the stable versions
        $this->world->publish(UpdateWorld::files('1.1.0-beta.1'), ['version' => '1.1.0-beta.1'], 'pre');
        $this->world->publish(UpdateWorld::files('1.0.1'), ['version' => '1.0.1']);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates('1.0.0')->search($now));
        static::assertSame('1.0.1', $this->updates('1.0.0')->available($now)?->version);
    }

    public function testAStableShopGetsPreReleasesOnlyIfTheOperatorChoosesThem(): void
    {
        $now = new DateTimeImmutable();
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1'], 'pre');
        $this->world->publish(UpdateWorld::files('1.1.0'), ['version' => '1.1.0']);
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search($now));
        static::assertCount(1, $this->world->requests);

        $this->settings->update(['pre_releases' => 1]);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));
        static::assertSame('1.2.0-beta.1', $this->updates()->available($now)?->version);

        // Chosen no longer: what was found is gone at once
        $this->settings->update(['pre_releases' => 0]);
        static::assertNull($this->updates()->available($now));
    }

    public function testASeenPreReleaseDoesNotMakeTheNextStableVersionOlder(): void
    {
        $now = new DateTimeImmutable();
        $this->settings->update(['pre_releases' => 1]);
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1'], 'pre');
        static::assertSame(UpdateException::UNREACHABLE, $this->updates()->search($now));
        static::assertSame(['1.2.0-beta.1', null], [$this->settings->read()['preHighestVersion'], $this->settings->read()['highestVersion']]);

        $this->settings->update(['pre_releases' => 0]);
        $this->world->publish(UpdateWorld::files('1.1.1'), ['version' => '1.1.1']);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));
        static::assertSame('1.1.1', $this->updates()->available($now)?->version);
    }

    public function testNeverFallsBackToTheOtherAddress(): void
    {
        $source = $this->world->source(UpdateWorld::URL, true, null);
        $updates = function (string $installed) use (&$source): SoftwareUpdates {
            return new SoftwareUpdates($this->settings, $source, $this->world->keys(), $this->world->package($source), $installed);
        };
        static::assertSame([], $updates('1.0.0')->blockers());
        static::assertSame(['no_source'], $updates('1.0.0-beta.1')->blockers());
        $this->settings->update(['pre_releases' => 1]);
        static::assertSame(['no_source'], $updates('1.0.0')->blockers());

        // Without the address of the stable versions, a stable shop would miss security updates
        $source = $this->world->source(null);
        static::assertSame(['no_source'], $updates('1.0.0')->blockers());
        static::assertSame([], $updates('1.0.0-beta.1')->blockers());
    }

    public function testAPreReleaseDoesNotHideASecurityUpdate(): void
    {
        $now = new DateTimeImmutable();
        $this->settings->update(['pre_releases' => 1]);
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1'], 'pre');
        $this->world->publish(UpdateWorld::files('1.1.1'), ['version' => '1.1.1', 'security' => true]);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));
        $offer = $this->updates()->offer($now);
        static::assertSame(['1.1.1', false], [$offer['manifest']->version ?? null, $offer['preReleases'] ?? null]);

        // Once it is installed, the beta is next
        $offer = $this->updates('1.1.1')->offer($now);
        static::assertSame(['1.2.0-beta.1', true], [$offer['manifest']->version ?? null, $offer['preReleases'] ?? null]);

        // A shop that runs the beta gets no older version
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates('1.2.0-beta.1')->search($now));
    }

    public function testAFailureOfOneAddressIsShownAndKeepsWhatWasFound(): void
    {
        $now = new DateTimeImmutable();
        $this->settings->update(['pre_releases' => 1]);
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1'], 'pre');
        $this->world->publish(UpdateWorld::files('1.1.1'), ['version' => '1.1.1']);
        $this->updates()->search($now);
        $server = $this->world->server;

        unset($this->world->server['/latest/update.json']);
        static::assertSame(UpdateException::UNREACHABLE, $this->updates()->search($now));
        static::assertSame('1.1.1', $this->updates()->available($now)?->version);

        $this->world->server = $server;
        $this->world->server['/pre/update.json'] = '<html>';
        static::assertSame(UpdateException::SIGNATURE, $this->updates()->search($now));
        static::assertSame('1.1.1', $this->updates()->available($now)?->version);
        static::assertSame('1.2.0-beta.1', $this->updates('1.1.1')->available($now)?->version);
    }

    public function testAStableVersionSeenAtTheAddressOfThePreReleasesCountsForBoth(): void
    {
        $now = new DateTimeImmutable();
        $time = static fn (string $change): string => $now->modify($change)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $this->settings->update(['pre_releases' => 1]);
        $this->world->publish(UpdateWorld::files('1.1.1'), ['version' => '1.1.1']);
        $this->world->publish(UpdateWorld::files(), ['created' => $time('-1 minute')], 'pre');
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));
        static::assertSame('1.2.0', $this->updates()->available($now)?->version);

        // Also after switching the pre-releases off, nobody can offer the older version again
        $this->settings->update(['pre_releases' => 0]);
        static::assertNull($this->updates()->available($now));
        static::assertSame(UpdateException::ROLLBACK, $this->updates()->search($now));
        // The same version is fine, although its description is older than the one at the other address
        $this->world->publish(UpdateWorld::files(), ['created' => $time('-30 minutes')]);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now));

        // An older stable version there changes nothing
        $this->settings->update(['pre_releases' => 1, 'highest_version' => '1.3.0']);
        $this->updates()->search($now);
        static::assertSame('1.3.0', $this->settings->read()['highestVersion']);
    }

    public function testNoBetaOfAVersionThatIsFinished(): void
    {
        $now = new DateTimeImmutable();
        $this->settings->update(['pre_releases' => 1]);
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1'], 'pre');
        $this->world->publish(UpdateWorld::files(), ['expires' => gmdate('Y-m-d\TH:i:s\Z', $now->getTimestamp() + 60)]);
        $this->updates()->search($now);
        static::assertSame('1.2.0', $this->updates()->available($now)?->version);
        // The description of the finished version has expired, the one of the beta has not
        static::assertNull($this->updates()->available($now->modify('+1 hour')));
    }

    public function testRefusesOlderAndExpiredDescriptions(): void
    {
        $now = new DateTimeImmutable();
        $time = static fn (string $change): string => $now->modify($change)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        $this->world->publish(UpdateWorld::files());
        $this->updates()->search($now);

        // Older version, also if it is newer than the installed one
        $this->world->publish(UpdateWorld::files('1.1.5'), ['version' => '1.1.5']);
        static::assertSame(UpdateException::ROLLBACK, $this->updates()->search($now));
        // Same version, but an earlier description
        $this->world->publish(UpdateWorld::files(), ['created' => $time('-2 days')]);
        static::assertSame(UpdateException::ROLLBACK, $this->updates()->search($now));
        static::assertSame('1.2.0', $this->settings->read()['highestVersion']);

        $this->world->publish(UpdateWorld::files('1.3.0'), ['version' => '1.3.0', 'expires' => $time('-1 minute')]);
        static::assertSame(UpdateException::EXPIRED, $this->updates()->search($now));
        $this->world->publish(UpdateWorld::files('1.3.0'), ['version' => '1.3.0', 'created' => $time('+3 days'), 'expires' => $time('+9 days')]);
        static::assertSame(UpdateException::INVALID, $this->updates()->search($now));

        // What was found expires as well
        static::assertNotNull($this->updates()->available($now));
        static::assertNull($this->updates()->available($now->modify('+2 days')));

        $other = new UpdateWorld();
        $other->remove();
        $this->world->server['/latest/update.json'] = \Nuevo5\Components\Update\SignedManifest::create(UpdateWorld::manifest('', ['size' => 1, 'version' => '9.0.0']), $other->secretKey);
        static::assertSame(UpdateException::SIGNATURE, $this->updates()->search($now));
        static::assertSame('1.2.0', $this->settings->read()['highestVersion']);
    }

    private function updates(string $installed = '1.1.0'): SoftwareUpdates
    {
        $source = $this->world->source();

        return new SoftwareUpdates($this->settings, $source, $this->world->keys(), $this->world->package($source), $installed);
    }
}
