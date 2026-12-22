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

namespace Shopware\Tests\Unit\Plugin\HQGmbHEnterpriseSearch;

use Closure;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\AnalyzerSettings;
use HQGmbHEnterpriseSearch\Bundle\ESIndexingBundle\FieldMapping;
use HQGmbHEnterpriseSearch\Components\PhoneticSupport;
use HQGmbHEnterpriseSearch\Components\SynonymService;
use Nuevo5\Components\SearchServer\SearchServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\ESIndexingBundle\FieldMappingInterface;
use Shopware\Bundle\StoreFrontBundle\Struct\Shop;

/**
 * Index with and without the server plugin "analysis-phonetic": every analyzer of a field must exist.
 */
class PhoneticSupportTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PluginAutoloader::register();
    }

    /**
     * @param Closure(): bool $plugin
     */
    #[DataProvider('servers')]
    public function testFieldsAndAnalyzersFit(Closure $plugin, bool $phonetic): void
    {
        $server = static::createStub(SearchServer::class);
        $server->method('hasPlugin')->willReturnCallback($plugin);
        $server->method('elasticsearchVersion')->willReturn('7.10.2');
        $support = new PhoneticSupport($server, new NullLogger());

        $synonyms = static::createStub(SynonymService::class);
        $synonyms->method('getSynonyms')->willReturn([]);
        $shop = new Shop();
        $shop->setId(1);
        $settings = (new AnalyzerSettings($synonyms, $server, $support))->get($shop);
        static::assertIsArray($settings);
        $settings = $settings['settings'];
        $inner = static::createStub(FieldMappingInterface::class);
        $inner->method('getLanguageField')->willReturn(['type' => 'text', 'fields' => []]);
        $fields = (new FieldMapping($inner, $support))->getLanguageField($shop)['fields'];

        $analyzers = array_keys($settings['analysis']['analyzer']);
        static::assertSame([], array_diff(array_column($fields, 'analyzer'), $analyzers));
        static::assertSame($phonetic, \in_array('koelnerphonetik_analyzer', $analyzers, true));
        static::assertSame($phonetic, \in_array('phonetic', array_column($settings['analysis']['filter'], 'type'), true));
        static::assertSame(10, $settings['index']['max_ngram_diff']);
    }

    public function testServerWithoutAnswerIsAskedOnce(): void
    {
        $server = $this->createMock(SearchServer::class);
        $server->expects(static::once())->method('hasPlugin')->willThrowException(new RuntimeException('No alive nodes'));
        $support = new PhoneticSupport($server, new NullLogger());
        static::assertTrue($support->isAvailable());
        static::assertTrue($support->isAvailable());
    }

    /**
     * @return iterable<string, array{0: Closure(): bool, 1: bool}>
     */
    public static function servers(): iterable
    {
        yield 'with the plugin' => [static fn (): bool => true, true];
        yield 'without the plugin' => [static fn (): bool => false, false];
        yield 'no answer' => [static fn (): bool => throw new RuntimeException('No alive nodes'), true];
    }
}
