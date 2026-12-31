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

namespace Shopware\Tests\Unit\PluginSdk;

use Nuevo5\PluginSdk\Extension\ExtensionManifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ExtensionManifestTest extends TestCase
{
    public function testCompleteManifest(): void
    {
        $manifest = ExtensionManifest::parse('{"sdk": ["1.0", "2.3"], "prefix": "acme-size-advisor", "entry": "index.js", "styles": ["a.css"], "rights": [["acme", "read"]], "colour": 1}');

        static::assertNull($manifest->problem);
        static::assertSame(['1.0', '2.3'], $manifest->sdk);
        static::assertSame(['acme-size-advisor', 'index.js', ['a.css'], [['acme', 'read']]], [$manifest->prefix, $manifest->entry, $manifest->styles, $manifest->rights]);
        static::assertSame(['colour'], $manifest->unknown, 'later versions may bring new fields');
        static::assertSame('acme_size_advisor', ExtensionManifest::underscored('acme-size-advisor'));
    }

    public function testOnlyVersionAndPrefixAreNeeded(): void
    {
        $manifest = ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x"}');

        static::assertNull($manifest->problem);
        static::assertSame([['1.0'], null, [], null], [$manifest->sdk, $manifest->entry, $manifest->styles, $manifest->rights]);
        static::assertFalse($manifest->encryptSettings, 'never without the consent of the plugin');
        static::assertTrue(ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "encryptSettings": true}')->encryptSettings);
    }

    public function testRightsForCredentials(): void
    {
        $manifest = ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x"}');
        static::assertSame([null, [], false], [$manifest->credentialRights, $manifest->credentialSettings, $manifest->storesSecrets]);

        $manifest = ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "credentialRights": [["acme_x", "credentials"]], "credentialSettings": ["publicKey"], "storesSecrets": true}');
        static::assertNull($manifest->problem);
        static::assertSame([[['acme_x', 'credentials']], ['publicKey'], true], [$manifest->credentialRights, $manifest->credentialSettings, $manifest->storesSecrets]);
        static::assertSame([], $manifest->unknown);
    }

    public function testReplacedSettings(): void
    {
        static::assertSame([], ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x"}')->replacedSettings);

        $manifest = ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "replacedSettings": {"btnTest": "setup", "btn_help": "help-page"}}');
        static::assertNull($manifest->problem);
        static::assertSame([], $manifest->unknown);
        static::assertSame(['btnTest' => 'setup', 'btn_help' => 'help-page'], $manifest->replacedSettings);
        static::assertNull(ExtensionManifest::parse('{"sdk": "1.0", "prefix": "acme-x", "replacedSettings": {}}')->problem);
    }

    /**
     * Other versions of the SDK do not open the credentials to everybody, and a typing error does not either.
     */
    #[DataProvider('unreadableRightsProvider')]
    public function testAStatementThatCannotBeReadStillProtects(string $json): void
    {
        static::assertSame([], ExtensionManifest::parse($json)->credentialRights);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableRightsProvider(): iterable
    {
        yield 'no JSON' => ['{'];
        yield 'text' => ['{"sdk": "1.0", "prefix": "acme-x", "credentialRights": "acme_x:credentials"}'];
        yield 'one right without the list' => ['{"sdk": "1.0", "prefix": "acme-x", "credentialRights": ["acme_x", "credentials"]}'];
        yield 'null' => ['{"sdk": "1.0", "prefix": "acme-x", "credentialRights": null}'];
        yield 'settings only' => ['{"sdk": "1.0", "prefix": "acme-x", "credentialSettings": ["publicKey"]}'];
    }

    public function testTheRightAlsoAppliesWithAnotherVersionOfTheSdk(): void
    {
        $manifest = ExtensionManifest::parse('{"sdk": "0.9", "prefix": "acme-x", "credentialRights": [["acme_x", "credentials"]], "storesSecrets": true}');
        static::assertNotNull($manifest->problem);
        static::assertSame([[['acme_x', 'credentials']], true], [$manifest->credentialRights, $manifest->storesSecrets]);
    }

    #[DataProvider('mistakeProvider')]
    public function testMistakes(string $json, string $status, string $reason): void
    {
        $problem = ExtensionManifest::parse($json)->problem;

        static::assertSame([$status, $reason], [$problem?->status, $problem?->reason]);
        foreach (['de', 'en'] as $language) {
            static::assertStringNotContainsString('%', (string) $problem?->message($language));
        }
        static::assertNotSame($problem?->message('de'), $problem?->message('en'));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function mistakeProvider(): iterable
    {
        yield 'no JSON' => ['{', 'invalid_manifest', 'not_json'];
        yield 'list' => ['["1.0"]', 'invalid_manifest', 'not_json'];
        yield 'empty' => ['{}', 'invalid_manifest', 'sdk'];
        yield 'version as number' => ['{"sdk": 1.0, "prefix": "acme-x"}', 'invalid_manifest', 'sdk'];
        yield 'version range' => ['{"sdk": "^1.0", "prefix": "acme-x"}', 'invalid_manifest', 'sdk'];
        yield 'prefix without vendor' => ['{"sdk": "1.0", "prefix": "advisor"}', 'invalid_manifest', 'prefix'];
        yield 'prefix with capital letters' => ['{"sdk": "1.0", "prefix": "Acme-x"}', 'invalid_manifest', 'prefix'];
        yield 'prefix too long' => ['{"sdk": "1.0", "prefix": "acme-' . str_repeat('x', 28) . '"}', 'invalid_manifest', 'prefix'];
        yield 'entry' => ['{"sdk": "1.0", "prefix": "acme-x", "entry": ["index.js"]}', 'invalid_manifest', 'entry'];
        yield 'styles' => ['{"sdk": "1.0", "prefix": "acme-x", "styles": "a.css"}', 'invalid_manifest', 'styles'];
        yield 'rights' => ['{"sdk": "1.0", "prefix": "acme-x", "rights": ["acme:read"]}', 'invalid_manifest', 'rights'];
        yield 'encryption' => ['{"sdk": "1.0", "prefix": "acme-x", "encryptSettings": "yes"}', 'invalid_manifest', 'encryptSettings'];
        yield 'rights for credentials' => ['{"sdk": "1.0", "prefix": "acme-x", "credentialRights": ["acme:read"]}', 'invalid_manifest', 'credentialRights'];
        yield 'further credentials' => ['{"sdk": "1.0", "prefix": "acme-x", "credentialRights": [["acme", "read"]], "credentialSettings": [1]}', 'invalid_manifest', 'credentialSettings'];
        yield 'secrets in tables' => ['{"sdk": "1.0", "prefix": "acme-x", "storesSecrets": 1}', 'invalid_manifest', 'storesSecrets'];
        yield 'replaced settings as a list' => ['{"sdk": "1.0", "prefix": "acme-x", "replacedSettings": ["btnTest"]}', 'invalid_manifest', 'replacedSettings'];
        yield 'replaced setting without the name of a page' => ['{"sdk": "1.0", "prefix": "acme-x", "replacedSettings": {"btnTest": "/ext/acme-x/setup"}}', 'invalid_manifest', 'replacedSettings'];
        yield 'shop too old' => ['{"sdk": "1.99", "prefix": "acme-x"}', 'sdk_too_old', 'sdk_too_old'];
        yield 'plugin too old' => ['{"sdk": "0.9", "prefix": "acme-x"}', 'sdk_too_new', 'sdk_too_new'];
    }
}
