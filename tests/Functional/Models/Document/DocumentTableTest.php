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

namespace Shopware\Tests\Functional\Models\Document;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Shopware\Tests\Functional\Traits\FixtureBehaviour;
use Shopware_Components_Document;

class DocumentTableTest extends TestCase
{
    use ContainerTrait;
    use DatabaseTransactionBehaviour;
    use FixtureBehaviour;

    private const RULE = '/td\.number \{\s*padding-left: 3mm;\s*\}/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->executeFixture(__DIR__ . '/_fixtures/order.sql');
    }

    #[DataProvider('documents')]
    public function testColumnsWithNumbersKeepADistance(int $type, bool $isNet, int $cells): void
    {
        $html = $this->html($type, $isNet);
        static::assertSame(1, preg_match(self::RULE, $html));
        static::assertSame($cells, substr_count($html, 'class="head number"'), 'headings');
        static::assertSame(1, substr_count($html, 'class="head description"'));
        static::assertSame(1, substr_count($html, 'class="head articleid"'));
        preg_match_all('~<tr>(.*?)</tr>~s', $html, $rows);
        $positions = array_filter($rows[1], static fn (string $row): bool => str_contains($row, 'class="description"'));
        static::assertNotEmpty($positions);
        foreach ($positions as $row) {
            static::assertSame($cells, substr_count($row, 'class="number"'));
        }
    }

    /**
     * @return iterable<string, array{int, bool, int}>
     */
    public static function documents(): iterable
    {
        yield 'invoice' => [1, false, 4];
        yield 'invoice, net' => [1, true, 3];
        yield 'delivery note' => [2, false, 1];
        yield 'credit note' => [3, false, 4];
        yield 'credit note, net' => [3, true, 3];
        yield 'cancellation' => [4, false, 4];
        yield 'cancellation, net' => [4, true, 3];
    }

    public function testDocumentsWithOwnCssStayAsTheyAre(): void
    {
        $this->getContainer()->get('dbal_connection')->executeStatement("UPDATE s_core_documents_box SET style = 'padding: 2px;' WHERE documentID = 1 AND name = 'Td'");
        $html = $this->html(1, false);
        static::assertStringContainsString('padding: 2px;', $html);
        static::assertStringNotContainsString('td.number', $html);
        static::assertStringNotContainsString('td.articleid', $html);
        static::assertStringNotContainsString('td.description', $html);
    }

    private function html(int $type, bool $isNet): string
    {
        return Shopware_Components_Document::initDocument(60001, $type, [
            '_preview' => true, '_previewSample' => false, 'netto' => $isNet, 'bid' => '', 'voucher' => null, 'date' => '23.12.2026',
            'delivery_date' => null, 'shippingCostsAsPosition' => true, 'docComment' => '',
        ])->renderHtml();
    }
}
