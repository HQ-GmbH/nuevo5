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

namespace Nuevo5\Tools\PluginApi;

use DateTimeImmutable;

/**
 * Compares the interface with the one of the last release of the SDK (plugin-sdk/api/released/). Before the first
 * release there is nothing to compare with and every change is allowed. After that a change needs a higher version of
 * the SDK, and one that can break plugins needs an entry with its reason in changes.json (plugin-sdk/api/README.md).
 *
 * @phpstan-import-type Change from ApiChanges
 *
 * @phpstan-type Entry array{symbol: string, kind: string, reason: string, replacement: string|null, announced: string|null, release: string}
 */
final class ReleaseRules
{
    /**
     * "break": needs a new major version. "compatible": looks like a break, but does no harm. "security": cannot wait
     * for a new major version.
     */
    private const KINDS = ['break', 'compatible', 'security'];

    /**
     * @param list<Change> $changes  since the last release
     * @param string       $released version of the last release, "1.0"
     * @param string       $current  version in SdkVersion
     * @param list<Entry>  $entries  of changes.json
     *
     * @return list<string> what is missing
     */
    public static function check(array $changes, string $released, string $current, array $entries): array
    {
        [$releasedMajor, $releasedMinor] = self::parts($released);
        [$major, $minor] = self::parts($current);
        $newMajor = $major > $releasedMajor;
        $newMinor = $newMajor || ($major === $releasedMajor && $minor > $releasedMinor);
        $problems = [];
        if ([$major, $minor] < [$releasedMajor, $releasedMinor]) {
            $problems[] = sprintf('SdkVersion says %s, but %s is already released.', $current, $released);
        }
        $next = $newMajor ? $current : sprintf('%d.0', $releasedMajor + 1);
        $missingReason = [];
        $needsMajor = [];
        foreach ($changes as $change) {
            if (!$change['breaking']) {
                continue;
            }
            $entry = self::entry($change['symbol'], $released, $entries);
            if ($entry === null) {
                $missingReason[] = ApiChanges::line($change);
            } elseif ($entry['kind'] === 'break' && !$newMajor) {
                $needsMajor[] = ApiChanges::line($change);
            }
        }
        if ($missingReason !== []) {
            $problems[] = "These changes can break plugins made for SDK {$released}:\n" . implode("\n", $missingReason) . "\n\n"
                . "  Is there a way without it, e.g. keeping the old name beside the new one? Otherwise add an entry with the reason\n"
                . "  for each of them to plugin-sdk/api/changes.json:\n"
                . "    {\"symbol\": \"…\", \"kind\": \"break\", \"reason\": \"…\", \"replacement\": \"…\", \"announced\": \"YYYY-MM-DD\", \"release\": \"{$next}\"}\n"
                . '  Kinds: "break" (needs a new major version), "compatible" (does no harm, say why), "security" (cannot wait).';
        }
        if ($needsMajor !== []) {
            $problems[] = "These changes need a new major version of the SDK, SdkVersion says {$current} and {$released} is released:\n" . implode("\n", $needsMajor) . "\n\n"
                . '  ' . self::raise($next) . "\n"
                . '  Plugins for the old major version are then switched off until their makers update them. We try to make at most one such change a year.';
        }
        if ($changes !== [] && !$newMinor && $needsMajor === [] && $missingReason === []) {
            $problems[] = "The interface has changed since SDK {$released}, so it needs a new version:\n" . implode("\n", array_map(ApiChanges::line(...), \array_slice($changes, 0, 20))) . "\n\n"
                . '  ' . self::raise(sprintf('%d.%d', $releasedMajor, $releasedMinor + 1));
        }

        return $problems;
    }

    /**
     * Notes for a new major version; they do not fail the check, because the interval is an aim and no promise.
     *
     * @param array<string, string> $versions released version => day
     * @param list<Entry>           $entries
     *
     * @return list<string>
     */
    public static function notes(string $current, array $versions, array $entries, DateTimeImmutable $today): array
    {
        [$major] = self::parts($current);
        $majors = [];
        foreach ($versions as $version => $day) {
            $number = self::parts($version)[0];
            $majors[$number] = min($majors[$number] ?? $day, $day);
        }
        if ($majors === [] || $major <= max(array_keys($majors))) {
            return [];
        }
        $notes = [];
        $last = $majors[max(array_keys($majors))];
        if (new DateTimeImmutable($last) > $today->modify('-12 months')) {
            $notes[] = sprintf('The last major version of the SDK is from %s. We try to make at most one a year: say in changes.json and in the changelog why this one cannot wait.', $last);
        }
        foreach ($entries as $entry) {
            if ($entry['release'] === $current && $entry['kind'] === 'break' && ($entry['announced'] === null || new DateTimeImmutable($entry['announced']) > $today->modify('-3 months'))) {
                $notes[] = sprintf('%s was not announced three months ahead. Try to give the makers of plugins this time.', $entry['symbol']);
            }
        }

        return $notes;
    }

    /**
     * @param mixed $data content of changes.json
     *
     * @return array{list<Entry>, list<string>} entries and what is wrong with the file
     */
    public static function entries(mixed $data): array
    {
        $entries = [];
        $problems = [];
        foreach (\is_array($data) && \is_array($data['changes'] ?? null) ? $data['changes'] : [null] as $number => $entry) {
            $entry = \is_array($entry) ? $entry : [];
            $text = static fn (string $name): string => \is_string($entry[$name] ?? null) ? trim($entry[$name]) : '';
            $announced = $text('announced');
            $wrong = array_keys(array_filter([
                'symbol' => $text('symbol') === '',
                'kind' => !\in_array($text('kind'), self::KINDS, true),
                'reason' => mb_strlen($text('reason')) < 10,
                'announced' => $announced !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/D', $announced) !== 1,
                'release' => preg_match('/^\d+\.\d+$/D', $text('release')) !== 1,
            ]));
            if ($wrong !== []) {
                $problems[] = sprintf('plugin-sdk/api/changes.json, entry %d: missing or wrong: %s. The format is in plugin-sdk/api/README.md.', (int) $number + 1, implode(', ', $wrong));
                continue;
            }
            $entries[] = [
                'symbol' => $text('symbol'),
                'kind' => $text('kind'),
                'reason' => $text('reason'),
                'replacement' => $text('replacement') ?: null,
                'announced' => $announced ?: null,
                'release' => $text('release'),
            ];
        }

        return [$entries, $problems];
    }

    /**
     * The entry for a symbol or for what it belongs to: an entry for a class covers its members. Entries of versions that
     * are already released do not count.
     *
     * @param list<Entry> $entries
     *
     * @return Entry|null
     */
    private static function entry(string $symbol, string $released, array $entries): ?array
    {
        foreach ($entries as $entry) {
            if (self::parts($entry['release']) > self::parts($released) && preg_match('/^' . preg_quote($entry['symbol'], '/') . '(?:$|::|\.| )/', $symbol) === 1) {
                return $entry;
            }
        }

        return null;
    }

    private static function raise(string $version): string
    {
        return sprintf('Set %s in engine/Nuevo5/PluginSdk/SdkVersion.php and admin-app/src/extensions/version.ts.', $version);
    }

    /**
     * @return array{int, int}
     */
    private static function parts(string $version): array
    {
        [$major, $minor] = explode('.', $version, 2) + [1 => '0'];

        return [(int) $major, (int) $minor];
    }
}
