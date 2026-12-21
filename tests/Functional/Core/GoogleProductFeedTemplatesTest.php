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

namespace Shopware\Tests\Functional\Core;

use Doctrine\DBAL\Connection;
use DOMDocument;
use DOMNode;
use DOMNodeList;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use sExport;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

/**
 * Renders the delivered product export templates "Google Produktsuche" (id 1, tab-delimited text) and
 * "Google Produktsuche XML" (id 15) with test products and checks the values required by the Google Merchant
 * Center product data specification.
 */
class GoogleProductFeedTemplatesTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    private const AVAILABILITY_VALUES = ['in_stock', 'out_of_stock', 'preorder', 'backorder'];

    private const PRICE_PATTERN = '/^\d+\.\d{2} [A-Z]{3}$/';

    private const TEXT_COLUMNS = [
        'id',
        'title',
        'description',
        'link',
        'image_link',
        'price',
        'brand',
        'gtin',
        'mpn',
        'condition',
        'product_type',
        'shipping_weight',
        'shipping(country:service:price)',
        'availability_date',
        'availability',
    ];

    private Connection $connection;

    public function setUp(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        static::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;

        $this->connection->executeQuery((string) file_get_contents(__DIR__ . '/fixtures/productexport/products.sql'));

        // SW10001: special characters, EAN with separators, manufacturer number, in stock
        $this->connection->executeStatement(
            "UPDATE s_articles SET name = 'Hose \"Classic\" & <b>Rock</b>', description_long = '<p>Größe&nbsp;M, \"weich\" & leicht</p>' WHERE id = 1"
        );
        $this->connection->executeStatement(
            "UPDATE s_articles_details SET ean = '4006381 333931', suppliernumber = 'M-1', instock = 5, laststock = 0, releasedate = NULL WHERE id = 1"
        );
        // SW10003: not in stock, not released yet, can be ordered
        $this->connection->executeStatement(
            'UPDATE s_articles_details SET ean = ?, instock = 0, laststock = 0, releasedate = ? WHERE id = 3',
            ['123', date('Y-m-d', strtotime('+30 days'))]
        );
        // SW10004: not in stock, closeout
        $this->connection->executeStatement(
            'UPDATE s_articles_details SET instock = 0, laststock = 1, releasedate = NULL WHERE id = 4'
        );
    }

    public function testXmlTemplateRendersWellFormedGoogleFeed(): void
    {
        $output = $this->renderFeed(15);
        if ($output === '') {
            static::fail('The feed is empty.');
        }

        $document = new DOMDocument();
        static::assertTrue($document->loadXML($output), 'The XML feed is not well-formed.');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('g', 'http://base.google.com/ns/1.0');
        $xpath->registerNamespace('atom', 'http://www.w3.org/2005/Atom');

        $shop = $this->getDefaultShop();
        $scheme = $shop['secure'] ? 'https://' : 'http://';
        $channelLink = $xpath->evaluate('string(/rss/channel/link)');
        static::assertStringStartsWith($scheme . $shop['host'], $channelLink);
        $selfLink = $xpath->evaluate('string(/rss/channel/atom:link/@href)');
        static::assertStringStartsWith($scheme . $shop['host'], $selfLink);
        static::assertStringContainsString('/backend/export/index/', $selfLink);
        static::assertSame(0, $this->query($xpath, '/rss/channel/image')->length);
        static::assertStringNotContainsString('templates/_default', $output);

        $items = $this->query($xpath, '/rss/channel/item');
        static::assertGreaterThan(0, $items->length);

        $ids = [];
        $availability = [];
        foreach ($items as $item) {
            $id = $xpath->evaluate('string(g:id)', $item);
            $ids[] = $id;
            $availability[$id] = $xpath->evaluate('string(g:availability)', $item);
            static::assertContains($availability[$id], self::AVAILABILITY_VALUES);
            static::assertSame('new', $xpath->evaluate('string(g:condition)', $item));
            static::assertMatchesRegularExpression(self::PRICE_PATTERN, $xpath->evaluate('string(g:price)', $item));
            foreach ($this->query($xpath, 'g:shipping/g:price', $item) as $shippingPrice) {
                static::assertMatchesRegularExpression(self::PRICE_PATTERN, $shippingPrice->textContent);
            }
            foreach ($this->query($xpath, 'g:gtin', $item) as $gtin) {
                static::assertMatchesRegularExpression('/^(\d{8}|\d{12,14})$/', $gtin->textContent);
            }
            static::assertSame(
                $availability[$id] === 'preorder' ? 1 : 0,
                $this->query($xpath, 'g:availability_date', $item)->length
            );
        }
        static::assertSame(array_unique($ids), $ids, 'The item IDs are not unique.');

        $first = $this->query($xpath, "/rss/channel/item[g:id = 'SW10001']")->item(0);
        static::assertNotNull($first);
        static::assertSame('Hose "Classic" & Rock', $xpath->evaluate('string(title)', $first));
        static::assertSame('Größe M, "weich" & leicht', str_replace("\u{a0}", ' ', $xpath->evaluate('string(description)', $first)));
        static::assertSame('4006381333931', $xpath->evaluate('string(g:gtin)', $first));
        static::assertSame('M-1', $xpath->evaluate('string(g:mpn)', $first));
        static::assertSame('in_stock', $availability['SW10001']);

        static::assertSame('preorder', $availability['SW10003']);
        $preorder = $this->query($xpath, "/rss/channel/item[g:id = 'SW10003']")->item(0);
        static::assertNotNull($preorder);
        static::assertSame(0, $this->query($xpath, 'g:gtin', $preorder)->length, 'An invalid EAN must not be exported as GTIN.');
        static::assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T00:00[+-]\d{4}$/',
            $xpath->evaluate('string(g:availability_date)', $preorder)
        );

        static::assertSame('out_of_stock', $availability['SW10004']);
    }

    public function testTextTemplateRendersGoogleColumns(): void
    {
        $output = $this->renderFeed(1);
        // The delivered text template uses the encoding ISO-8859-1.
        $output = mb_convert_encoding($output, 'UTF-8', 'ISO-8859-1');

        $lines = explode("\r\n", rtrim($output, "\r\n"));
        static::assertSame(self::TEXT_COLUMNS, explode("\t", (string) array_shift($lines)));
        static::assertNotEmpty($lines);

        $rows = [];
        foreach ($lines as $line) {
            $values = explode("\t", $line);
            static::assertCount(\count(self::TEXT_COLUMNS), $values, 'Row with a wrong number of columns: ' . $line);
            $row = array_combine(self::TEXT_COLUMNS, $values);
            static::assertContains($row['availability'], self::AVAILABILITY_VALUES);
            static::assertSame('new', $row['condition']);
            static::assertMatchesRegularExpression(self::PRICE_PATTERN, $row['price']);
            if ($row['gtin'] !== '') {
                static::assertMatchesRegularExpression('/^(\d{8}|\d{12,14})$/', $row['gtin']);
            }
            if ($row['shipping(country:service:price)'] !== '') {
                static::assertMatchesRegularExpression('/^DE:Standard:\d+\.\d{2} [A-Z]{3}$/', $row['shipping(country:service:price)']);
            }
            if ($row['shipping_weight'] !== '') {
                static::assertMatchesRegularExpression('/^\d+\.\d{3} kg$/', $row['shipping_weight']);
            }
            $rows[$row['id']] = $row;
        }

        static::assertArrayHasKey('SW10001', $rows);
        static::assertSame('Hose "Classic" & Rock', $rows['SW10001']['title']);
        static::assertSame('4006381333931', $rows['SW10001']['gtin']);
        static::assertSame('in_stock', $rows['SW10001']['availability']);
        static::assertSame('preorder', $rows['SW10003']['availability']);
        static::assertSame('', $rows['SW10003']['gtin']);
        static::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T00:00[+-]\d{4}$/', $rows['SW10003']['availability_date']);
        static::assertSame('out_of_stock', $rows['SW10004']['availability']);
    }

    private function renderFeed(int $feedId): string
    {
        $this->connection->executeStatement('UPDATE s_export SET active = 1 WHERE id = ?', [$feedId]);
        $hash = $this->connection->fetchOne('SELECT hash FROM s_export WHERE id = ?', [$feedId]);
        static::assertIsString($hash);

        $export = Shopware()->Modules()->Export();
        static::assertInstanceOf(sExport::class, $export);
        $export->sFeedID = $feedId;
        $export->sHash = $hash;
        $export->sInitSettings();
        $export->sSettings['categoryID'] = 0;
        $export->sSmarty = clone $this->getContainer()->get('template');
        $export->sInitSmarty();

        $file = tempnam(sys_get_temp_dir(), 'feed');
        static::assertIsString($file);
        $handle = fopen($file, 'w');
        if (!\is_resource($handle)) {
            throw new RuntimeException('Cannot open a temporary file');
        }
        // executeExport() closes the handle
        $export->executeExport($handle);
        $output = (string) file_get_contents($file);
        unlink($file);

        return $output;
    }

    /**
     * @return DOMNodeList<DOMNode>
     */
    private function query(DOMXPath $xpath, string $expression, ?DOMNode $context = null): DOMNodeList
    {
        $result = $xpath->query($expression, $context);
        static::assertInstanceOf(DOMNodeList::class, $result);

        // The expressions select elements only, never namespace nodes.
        return $result; // @phpstan-ignore return.type
    }

    /**
     * @return array{host: string, secure: int}
     */
    private function getDefaultShop(): array
    {
        $shop = $this->connection->fetchAssociative('SELECT host, secure FROM s_core_shops WHERE `default` = 1');
        static::assertIsArray($shop);

        return ['host' => (string) $shop['host'], 'secure' => (int) $shop['secure']];
    }
}
