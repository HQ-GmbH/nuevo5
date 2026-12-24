<?php

declare(strict_types=1);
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

namespace Shopware\Tests\Unit\Components\Plugin\XmlReader;

use DOMDocument;
use DOMElement;
use Generator;
use InvalidArgumentException;
use LibXMLError;
use Nuevo5\Components\Plugin\PluginXmlSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\XmlPluginInfoReader;

/**
 * plugin.xsd must load with every libxml2 version (2.15 rejects non-deterministic content models that 2.9
 * accepted), and plugin.xml files keep accepting unknown elements.
 */
class PluginXmlSchemaValidatorTest extends TestCase
{
    private const SCHEMA_DIR = __DIR__ . '/../../../../../engine/Shopware/Components/Plugin/schema';

    private const EXAMPLES_DIR = __DIR__ . '/examples/plugin';

    private bool $internalErrors;

    protected function setUp(): void
    {
        $this->internalErrors = libxml_use_internal_errors(true);
        libxml_clear_errors();
    }

    protected function tearDown(): void
    {
        libxml_clear_errors();
        libxml_use_internal_errors($this->internalErrors);
    }

    /**
     * Validating a document without a matching root declaration must only report exactly that. Any other
     * error (e.g. "The content model is not determinist.") means the schema itself does not load.
     */
    #[DataProvider('schemaFileProvider')]
    public function testSchemaLoadsWithoutErrors(string $schemaFile): void
    {
        $schemaSource = file_get_contents($schemaFile);
        static::assertIsString($schemaSource);
        if ($schemaSource === '') {
            static::fail('The schema file is empty: ' . $schemaFile);
        }

        $document = new DOMDocument();
        $document->loadXML('<nuevo5SchemaProbe/>');

        static::assertFalse(@$document->schemaValidateSource($schemaSource));
        $messages = $this->collectErrors();
        static::assertCount(1, $messages, implode("\n", $messages));
        static::assertStringContainsString('No matching global declaration available for the validation root', $messages[0]);
    }

    public static function schemaFileProvider(): Generator
    {
        foreach (['plugin.xsd', 'config.xsd', 'cronjob.xsd', 'menu.xsd'] as $file) {
            yield $file => [self::SCHEMA_DIR . '/' . $file];
        }

        yield 'contenttypes.xsd' => [__DIR__ . '/../../../../../engine/Shopware/Bundle/ContentTypeBundle/Resources/contenttypes.xsd'];
    }

    public function testMinimalPluginIsValidAgainstPluginSchemaDirectly(): void
    {
        $document = new DOMDocument();
        $document->loadXML('<plugin><version>1.0.0</version></plugin>');

        $schemaSource = file_get_contents(self::SCHEMA_DIR . '/plugin.xsd');
        static::assertIsString($schemaSource);
        if ($schemaSource === '') {
            static::fail('The schema file plugin.xsd is empty.');
        }

        static::assertTrue(@$document->schemaValidateSource($schemaSource), implode("\n", $this->collectErrors()));
    }

    #[DataProvider('validFileProvider')]
    public function testValidFiles(string $file): void
    {
        $document = $this->load($file);

        static::assertTrue((new PluginXmlSchemaValidator())->validate($document), implode("\n", $this->collectErrors()));
    }

    public static function validFileProvider(): Generator
    {
        yield 'existing example with unknown elements at the end' => ['plugin.xml'];
        yield 'existing minimal example' => ['plugin_minimal.xml'];
        yield 'unknown elements before, between and after known ones' => ['plugin_unknown_elements_between.xml'];
        yield 'known elements in any order' => ['plugin_any_order.xml'];
        yield 'duplicate version' => ['plugin_version_twice.xml'];
    }

    #[DataProvider('invalidFileProvider')]
    public function testInvalidFiles(string $file, string $expectedMessagePattern): void
    {
        $document = $this->load($file);

        static::assertFalse((new PluginXmlSchemaValidator())->validate($document));
        static::assertMatchesRegularExpression($expectedMessagePattern, implode("\n", $this->collectErrors()));
    }

    public static function invalidFileProvider(): Generator
    {
        yield 'missing version' => ['plugin_without_version.xml', "/Element 'plugin': Missing child element\\(s\\)/"];
        yield 'invalid known element after an unknown one' => ['plugin_invalid_known_element.xml', "/Element 'unexpected': This element is not expected/"];
    }

    #[DataProvider('inlineProvider')]
    public function testInlineDocuments(string $children, bool $expectedValid): void
    {
        $document = new DOMDocument();
        $document->loadXML('<plugin>' . $children . '</plugin>');

        static::assertSame($expectedValid, (new PluginXmlSchemaValidator())->validate($document), implode("\n", $this->collectErrors()));
    }

    public static function inlineProvider(): Generator
    {
        yield 'only version' => ['<version>1</version>', true];
        yield 'unknown element at the end' => ['<version>1</version><foo/>', true];
        yield 'unknown element first' => ['<foo/><version>1</version>', true];
        yield 'known element after unknown element' => ['<version>1</version><foo/><author>a</author>', true];
        yield 'author before version' => ['<author>a</author><version>1</version>', true];
        yield 'label after version' => ['<version>1</version><label>x</label>', true];
        yield 'duplicate single value element' => ['<version>1</version><copyright>a</copyright><copyright>b</copyright>', true];
        yield 'namespaced element named like a known element' => ['<version>1</version><x:author xmlns:x="urn:x"><y/></x:author>', true];
        yield 'empty plugin' => ['', false];
        yield 'only unknown elements' => ['<foo/><bar/>', false];
        yield 'invalid lang after unknown element' => ['<version>1</version><foo/><label lang="!!">x</label>', false];
        yield 'markup in description' => ['<version>1</version><description lang="de">a<br/>b <b>c <i>d</i></b></description>', true];
        yield 'markup in changes' => ['<version>1</version><changelog version="1"><changes>a<br/>b</changes><changes lang="de">c</changes></changelog>', true];
        yield 'markup in description with invalid lang' => ['<version>1</version><description lang="!!">a<br/>b</description>', false];
        yield 'unknown attribute at description with markup' => ['<version>1</version><description foo="1">a<br/>b</description>', false];
        yield 'markup in changelog' => ['<version>1</version><changelog version="1"><br/><changes>a</changes></changelog>', false];
        yield 'markup in label' => ['<version>1</version><label>a<br/>b</label>', false];
        yield 'markup in author' => ['<version>1</version><author><b>a</b></author>', false];
        yield 'element content in version' => ['<version><b/>1</version>', false];
        yield 'text content in plugin' => ['<version>1</version>text', false];
    }

    public function testRootAttributesAreStillValidated(): void
    {
        $document = new DOMDocument();
        $document->loadXML('<plugin unknownAttribute="1"><version>1</version></plugin>');

        static::assertFalse((new PluginXmlSchemaValidator())->validate($document));
    }

    public function testOtherRootElementIsInvalid(): void
    {
        $document = new DOMDocument();
        $document->loadXML('<config><version>1</version></config>');

        static::assertFalse((new PluginXmlSchemaValidator())->validate($document));
    }

    public function testValidationDoesNotModifyTheDocument(): void
    {
        $document = $this->load('plugin_unknown_elements_between.xml');
        $before = $document->saveXML();

        (new PluginXmlSchemaValidator())->validate($document);

        static::assertSame($before, $document->saveXML());
    }

    public function testWithoutUnknownElementsKeepsKnownElementsInOrder(): void
    {
        $root = PluginXmlSchemaValidator::withoutUnknownElements($this->load('plugin_unknown_elements_between.xml'))->documentElement;
        static::assertInstanceOf(DOMElement::class, $root);

        $names = [];
        foreach ($root->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $names[] = $child->localName;
            }
        }

        static::assertSame(['label', 'label', 'version', 'author', 'license', 'compatibility'], $names);
    }

    public function testDeprecatedXmlPluginInfoReaderAcceptsUnknownElements(): void
    {
        $info = (new XmlPluginInfoReader())->read(self::EXAMPLES_DIR . '/plugin_unknown_elements_between.xml');

        static::assertIsArray($info);
        static::assertSame('2.0.1', $info['version']);
        static::assertSame('Example Inc.', $info['author']);
    }

    public function testDeprecatedXmlPluginInfoReaderRejectsMissingVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/Missing child element/');

        (new XmlPluginInfoReader())->read(self::EXAMPLES_DIR . '/plugin_without_version.xml');
    }

    private function load(string $file): DOMDocument
    {
        $document = new DOMDocument();
        static::assertTrue($document->load(self::EXAMPLES_DIR . '/' . $file));

        return $document;
    }

    /**
     * @return array<int, string>
     */
    private function collectErrors(): array
    {
        $messages = array_map(static function (LibXMLError $error): string {
            return trim($error->message);
        }, libxml_get_errors());
        libxml_clear_errors();

        return $messages;
    }
}
