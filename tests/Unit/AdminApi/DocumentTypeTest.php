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

namespace Shopware\Tests\Unit\AdminApi;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\DocumentType\DocumentImages;
use Nuevo5\AdminApi\DocumentType\DocumentTypeReader;
use Nuevo5\AdminApi\Form\DocumentTypeInput;
use Nuevo5\Components\Document\DocumentTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Pdf\HtmlToPdfRenderer;

/**
 * Input and rules of the document types (docs/backend/document-settings.md).
 */
class DocumentTypeTest extends TestCase
{
    public function testInputTrimsShortFieldsAndKeepsTexts(): void
    {
        $checked = DocumentTypeInput::check([
            'name' => ' Invoice ', 'key' => 'own_type-2', 'template' => 'sub/index.tpl', 'left' => 0, 'pageBreak' => 999,
            'elements' => ['Footer' => ['value' => " <p>Text</p>\n", 'style' => 'color: red;'], 'Body' => []],
        ], ['name'], ['Footer', 'Body']);

        static::assertSame([], $checked['errors']);
        static::assertSame(['name' => 'Invoice', 'key' => 'own_type-2', 'template' => 'sub/index.tpl', 'left' => 0, 'pageBreak' => 999], $checked['values']);
        static::assertSame(['Footer' => ['value' => " <p>Text</p>\n", 'style' => 'color: red;']], $checked['elements']);
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('invalid')]
    public function testInvalidInput(array $body, string $field, string $code): void
    {
        static::assertSame([['field' => $field, 'code' => $code]], DocumentTypeInput::check($body, [], ['Footer'])['errors']);
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function invalid(): iterable
    {
        yield 'unknown field' => [['id' => 1], 'id', 'unknown'];
        yield 'empty name' => [['name' => ' '], 'name', 'required'];
        yield 'long name' => [['name' => str_repeat('ä', 256)], 'name', 'length'];
        yield 'line break in the name' => [['name' => "a\nb"], 'name', 'invalid'];
        yield 'key in capitals' => [['key' => 'Invoice'], 'key', 'invalid'];
        yield 'key that begins with a digit' => [['key' => '1a'], 'key', 'invalid'];
        yield 'template in another directory' => [['template' => 'a/../../index.tpl'], 'template', 'invalid'];
        yield 'absolute template' => [['template' => '/index.tpl'], 'template', 'invalid'];
        yield 'other file' => [['template' => 'index.php'], 'template', 'invalid'];
        yield 'margin as text' => [['top' => '10'], 'top', 'type'];
        yield 'negative margin' => [['top' => -1], 'top', 'min'];
        yield 'too many articles' => [['pageBreak' => 1000], 'pageBreak', 'max'];
        yield 'elements as list' => [['elements' => [[]]], 'elements', 'type'];
        yield 'unknown element' => [['elements' => ['Head' => []]], 'elements.Head', 'unknown'];
        yield 'element as text' => [['elements' => ['Footer' => 'x']], 'elements.Footer', 'type'];
        yield 'unknown part' => [['elements' => ['Footer' => ['name' => 'x']]], 'elements.Footer.name', 'unknown'];
        yield 'part of another type' => [['elements' => ['Footer' => ['value' => null]]], 'elements.Footer.value', 'type'];
        yield 'long text' => [['elements' => ['Footer' => ['value' => str_repeat('a', 200001)]]], 'elements.Footer.value', 'length'];
        yield 'end of the styles' => [['elements' => ['Footer' => ['style' => '</style>']]], 'elements.Footer.style', 'invalid'];
    }

    public function testRequiredFields(): void
    {
        static::assertSame([['field' => 'name', 'code' => 'required']], DocumentTypeInput::check([], ['name'], [])['errors']);
    }

    public function testDeliveredTypes(): void
    {
        static::assertTrue(DocumentTypes::isDelivered(4, null));
        static::assertTrue(DocumentTypes::isDelivered(17, 'credit'));
        static::assertFalse(DocumentTypes::isDelivered(5, 'reminder'));
    }

    /**
     * Two requests that copy between the same types in opposite directions must not wait for each other
     */
    public function testLocksAllTypesInOneOrder(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::once())->method('fetchFirstColumn')
            ->with(static::stringEndsWith('WHERE id IN (?) ORDER BY id FOR UPDATE'), [[3, 1, 2]])
            ->willReturn([1, 2, 3]);
        (new DocumentTypeReader($connection))->lock([3, 1, 2]);
    }

    public function testImagesOfOtherServers(): void
    {
        $connection = static::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn([['host' => 'shop.example', 'hosts' => "www.shop.example\n", 'base_path' => null]]);
        $renderer = new HtmlToPdfRenderer(['allowedRemoteHosts' => ['cdn.example']], __DIR__, $connection);

        static::assertSame([
            ['url' => 'http://www.shop.example/media/none.png', 'reason' => 'missing'],
            ['url' => 'https://other.example/a.png?a=1&b=2', 'reason' => 'host'],
            ['url' => '//other.example/b.png', 'reason' => 'host'],
        ], (new DocumentImages($renderer, $connection))->unavailable(
            '<img alt="" src="http://www.shop.example/media/none.png"><img src="https://cdn.example/a.png">'
            . "<img src='https://other.example/a.png?a=1&amp;b=2'><style>p { background: url(//other.example/b.png) }</style>"
            . '<a href="https://other.example/page">x</a><img src="data:image/gif;base64,AA==">'
        ));
    }
}
