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
use GuzzleHttp\Psr7\Response;
use Nuevo5\Components\Update\SoftwareUpdates;
use Nuevo5\Components\Update\UpdateException;
use Nuevo5\Components\Update\UpdateSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Search among the releases on GitHub and what is offered.
 */
class SoftwareUpdatesTest extends TestCase
{
    private const LIST_PATH = '/repos' . UpdateWorld::REPOSITORY . '/releases';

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
        $source = $this->world->source(false, 'nothing');
        $updates = new SoftwareUpdates($this->settings, $source, $this->world->package($source), null);
        static::assertSame(['locked', 'no_version', 'no_source'], $updates->blockers());
        static::assertSame([], $this->updates()->blockers());
    }

    /**
     * @param list<string> $published
     */
    #[DataProvider('choiceProvider')]
    public function testChoosesTheVersion(string $installed, bool $preReleases, array $published, ?string $expected): void
    {
        $this->settings->update(['pre_releases' => (int) $preReleases]);
        foreach ($published as $version) {
            $this->world->publish(UpdateWorld::files($version), ['version' => $version]);
        }
        static::assertSame($expected !== null ? SoftwareUpdates::AVAILABLE : SoftwareUpdates::CURRENT, $this->updates($installed)->search(new DateTimeImmutable()));
        static::assertSame($expected, $this->updates($installed)->available()?->version);
        // The list, and the description of the chosen version only
        static::assertCount($expected !== null ? 2 : 1, $this->world->requests);
    }

    /**
     * @return iterable<string, array{string, bool, list<string>, string|null}>
     */
    public static function choiceProvider(): iterable
    {
        yield 'nothing published' => ['1.0.0', false, [], null];
        yield 'the installed version' => ['1.2.0', false, ['1.1.0', '1.2.0'], null];
        yield 'only older ones' => ['1.3.0', false, ['1.1.0', '1.2.0'], null];
        yield 'the highest, in any order' => ['1.0.0', false, ['1.9.0', '1.10.0', '1.2.0'], '1.10.0'];
        yield 'no beta for a stable shop' => ['1.0.0', false, ['1.1.0-beta.1', '1.1.0-rc.1'], null];
        yield 'a beta if it was chosen' => ['1.0.0', true, ['1.1.0-beta.1'], '1.1.0-beta.1'];
        yield 'the stable version first, also if the beta is higher' => ['1.0.0', true, ['1.1.0-beta.1', '1.0.1'], '1.0.1'];
        yield 'then the beta' => ['1.0.1', true, ['1.1.0-beta.1', '1.0.1'], '1.1.0-beta.1'];
        yield 'from beta to beta' => ['1.0.0-beta.1', false, ['1.0.0-beta.1', '1.0.0-beta.10', '1.0.0-beta.2'], '1.0.0-beta.10'];
        yield 'from beta to release candidate' => ['1.0.0-beta.2', false, ['1.0.0-beta.2', '1.0.0-rc.1'], '1.0.0-rc.1'];
        yield 'from release candidate to the release' => ['1.0.0-rc.1', false, ['1.0.0', '1.0.0-rc.1'], '1.0.0'];
        yield 'a beta gets no lower stable version' => ['1.1.0-beta.1', false, ['1.0.1', '1.1.0-beta.1'], null];
    }

    public function testIgnoresDraftsAndOtherReleases(): void
    {
        $now = new DateTimeImmutable();
        $this->world->publish(UpdateWorld::files('1.4.0'), ['version' => '1.4.0'], ['draft' => true]);
        $this->world->publish(UpdateWorld::files('1.5.0'), ['version' => '1.5.0'], ['tag_name' => 'v1.5.0']);
        $this->world->publish(UpdateWorld::files('1.6.0'), ['version' => '1.6.0'], ['tag_name' => 'sdk-1.6.0']);
        $this->world->releases[] = 'broken';
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search($now));
    }

    /**
     * The version looks stable, but the release is marked as a pre-release.
     */
    public function testTheMarkOfGitHubCountsAsWell(): void
    {
        $this->world->publish(UpdateWorld::files(), [], ['prerelease' => true]);
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search(new DateTimeImmutable()));
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates('1.2.0-beta.1')->search(new DateTimeImmutable('+1 day')));

        $this->world->publish(UpdateWorld::files('1.3.0-beta.1'), ['version' => '1.3.0-beta.1'], ['prerelease' => false]);
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search(new DateTimeImmutable('+2 days')));
    }

    public function testReadsEveryPageOfTheList(): void
    {
        foreach (['1.1.5', '1.1.4', '1.2.0'] as $version) {
            $this->world->publish(UpdateWorld::files($version), ['version' => $version]);
        }
        $this->world->pageSize = 1;
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search(new DateTimeImmutable()));
        static::assertSame('1.2.0', $this->updates()->available()?->version);
        static::assertCount(4, $this->world->requests);
    }

    public function testChoosingPreReleasesNoLongerHidesTheBetaAtOnce(): void
    {
        $this->settings->update(['pre_releases' => 1]);
        $this->world->publish(UpdateWorld::files('1.2.0-beta.1'), ['version' => '1.2.0-beta.1']);
        $this->updates()->search(new DateTimeImmutable());
        static::assertNotNull($this->updates()->available());
        $this->settings->update(['pre_releases' => 0]);
        static::assertNull($this->updates()->available());
    }

    public function testKeepsAnUpdateWhenTheServerFails(): void
    {
        $now = new DateTimeImmutable();
        $this->world->publish(UpdateWorld::files());
        $this->updates()->search($now);
        $this->world->answers[self::LIST_PATH] = new Response(500);
        static::assertSame(UpdateException::UNREACHABLE, $this->updates()->search($now->modify('+1 day')));
        static::assertSame('1.2.0', $this->updates()->available()?->version);

        // Taken back by the project
        $this->world->answers = [];
        $this->world->releases = [];
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search($now->modify('+2 days')));
        static::assertNull($this->updates()->available());

        // Stored by a version that still had signatures
        $this->settings->update(['manifest' => '{"manifest":"e30=","signatures":[]}']);
        static::assertNull($this->updates()->available());
    }

    /**
     * The page only names the kind of problem and points to the log.
     */
    public function testTheLogHasTheReasonOfAFailedSearch(): void
    {
        $this->world->answers[self::LIST_PATH] = new Response(404);
        $source = $this->world->source();
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error')->with(static::stringContains('status 404'));
        $updates = new SoftwareUpdates($this->settings, $source, $this->world->package($source), '1.1.0', $logger);
        static::assertSame(UpdateException::UNREACHABLE, $updates->search(new DateTimeImmutable()));
    }

    public function testRefusesADescriptionThatDoesNotFitItsRelease(): void
    {
        $now = new DateTimeImmutable();
        $this->world->publish(UpdateWorld::files());
        $release = $this->world->releases[0];
        $json = $this->world->server[UpdateWorld::path()];
        $size = \strlen($this->world->server[UpdateWorld::path('nuevo5-1.2.0.zip')]);
        static::assertIsArray($release);
        foreach ([
            'other version' => [[], ['version' => '1.3.0']],
            'other size' => [[], ['size' => $size + 1]],
            'other package' => [[], ['package' => 'other.zip']],
            'no package' => [['assets' => [$release['assets'][0]]], []],
            'no description' => [['assets' => [$release['assets'][1]]], []],
        ] as $name => [$changedRelease, $changes]) {
            $this->world->releases = [$changedRelease + $release];
            $this->world->server[UpdateWorld::path()] = json_encode($changes + json_decode($json, true), JSON_THROW_ON_ERROR);
            $now = $now->modify('+1 day');
            static::assertSame(UpdateException::INVALID, $this->updates()->search($now), $name);
            static::assertNull($this->updates()->available(), $name);
        }
        $this->world->releases = [$release];
        foreach (['<html>', '', '{'] as $content) {
            $this->world->server[UpdateWorld::path()] = $content;
            $now = $now->modify('+1 day');
            static::assertSame(UpdateException::INVALID, $this->updates()->search($now), $content);
        }
        foreach (['<html>', '{"message":"x"}', ''] as $content) {
            $this->world->answers[self::LIST_PATH] = new Response(200, [], $content);
            $now = $now->modify('+1 day');
            static::assertSame(UpdateException::INVALID, $this->updates()->search($now), $content);
        }
    }

    public function testDoesNotAskAgainRightAway(): void
    {
        $now = new DateTimeImmutable();
        $this->world->publish(UpdateWorld::files());
        $this->updates()->search($now);
        static::assertCount(2, $this->world->requests);
        static::assertSame(SoftwareUpdates::AVAILABLE, $this->updates()->search($now->modify('+299 seconds')));
        static::assertCount(2, $this->world->requests);
        $this->updates()->search($now->modify('+300 seconds'));
        static::assertCount(4, $this->world->requests);
        // The clock was set back
        $this->updates()->search($now->modify('-1 day'));
        static::assertCount(6, $this->world->requests);
    }

    /**
     * The page names the same times (softwareUpdates.search.pause).
     */
    #[DataProvider('failureProvider')]
    public function testWaitsAfterAFailure(Response $answer, string $result, int $seconds): void
    {
        $now = new DateTimeImmutable();
        $this->world->answers[self::LIST_PATH] = $answer;
        static::assertSame($result, $this->updates()->search($now));
        $this->world->answers = [];
        static::assertSame($result, $this->updates()->search($now->modify(sprintf('+%d seconds', $seconds - 1))));
        static::assertCount(1, $this->world->requests);
        static::assertSame(SoftwareUpdates::CURRENT, $this->updates()->search($now->modify(sprintf('+%d seconds', $seconds))));
    }

    /**
     * @return iterable<string, array{Response, string, int}>
     */
    public static function failureProvider(): iterable
    {
        yield 'nothing left' => [new Response(403, ['X-RateLimit-Remaining' => '0']), UpdateException::LIMITED, 3600];
        yield 'too many at once' => [new Response(403, ['Retry-After' => '60']), UpdateException::LIMITED, 3600];
        yield 'too many requests' => [new Response(429), UpdateException::LIMITED, 3600];
        yield 'another reason' => [new Response(403, ['X-RateLimit-Remaining' => '12']), UpdateException::UNREACHABLE, 60];
        yield 'an error of the server' => [new Response(500), UpdateException::UNREACHABLE, 60];
        yield 'no list' => [new Response(200, [], '<html>'), UpdateException::INVALID, 300];
    }

    private function updates(string $installed = '1.1.0'): SoftwareUpdates
    {
        $source = $this->world->source();

        return new SoftwareUpdates($this->settings, $source, $this->world->package($source), $installed);
    }
}
