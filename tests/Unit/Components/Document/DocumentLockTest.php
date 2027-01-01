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

namespace Shopware\Tests\Unit\Components\Document;

use Nuevo5\Components\Document\CorrectionException;
use Nuevo5\Components\Document\DocumentLock;
use Nuevo5\Components\Document\DocumentLockedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentLockTest extends TestCase
{
    public function testEverythingButDeliveryNotesIsAnAccountingDocument(): void
    {
        static::assertFalse(DocumentLock::isAccounting('delivery_note'));
        foreach (['invoice', 'credit', 'cancellation', 'custom', '', null] as $key) {
            static::assertTrue(DocumentLock::isAccounting($key));
        }
    }

    #[DataProvider('numberRanges')]
    public function testNumberRange(int $typeId, string $numbers, string $expected): void
    {
        static::assertSame($expected, DocumentLock::numberRange($typeId, $numbers));
    }

    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function numberRanges(): iterable
    {
        yield 'as set' => [1, 'doc_0', 'doc_0'];
        yield 'own range of the operator for cancellations' => [4, 'storno', 'storno'];
        yield 'cancellation without a setting' => [4, '', 'doc_3'];
        yield 'as in the core' => [2, '', 'doc_2'];
        yield 'custom type as in the core' => [5, '', 'doc_6'];
    }

    public function testTheMessagesAreTheGermanSnippets(): void
    {
        $file = parse_ini_file(__DIR__ . '/../../../../snippets/backend/order/document_lock.ini', true, \INI_SCANNER_RAW);
        static::assertIsArray($file);
        $sorted = DocumentLockedException::MESSAGES;
        ksort($sorted);
        static::assertSame($sorted, $file['de_DE']);
        static::assertSame(array_keys($sorted), array_keys($file['en_GB']));
        foreach ($file['en_GB'] as $text) {
            static::assertSame(1, substr_count((string) $text, '%s'));
        }
    }

    public function testTheMessagesOfCorrectionsAreTheGermanSnippets(): void
    {
        $file = parse_ini_file(__DIR__ . '/../../../../snippets/backend/order/document_correction.ini', true, \INI_SCANNER_RAW);
        static::assertIsArray($file);
        $sorted = CorrectionException::MESSAGES;
        ksort($sorted);
        static::assertSame($sorted, $file['de_DE']);
        static::assertSame(array_keys($sorted), array_keys($file['en_GB']));
    }

    public function testTheMessageNamesTheDocuments(): void
    {
        $exception = new DocumentLockedException(DocumentLockedException::DELETE_ORDER, ['20001', '40001']);
        static::assertStringContainsString('20001, 40001', $exception->getMessage());
        static::assertStringContainsString('Stornorechnung', $exception->getMessage());
    }
}
