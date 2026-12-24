<?php

declare(strict_types=1);
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Components\Plugin\XmlReader;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Shopware\Components\Plugin\XmlReader\XmlPluginReader;

class XmlPluginReaderTest extends TestCase
{
    private XmlPluginReader $pluginReader;

    protected function setUp(): void
    {
        $this->pluginReader = new XmlPluginReader();
    }

    public function testReadFile(): void
    {
        $result = $this->readFile();

        static::assertArrayHasKey('label', $result);
        static::assertArrayHasKey('en', $result['label']);
        static::assertArrayHasKey('de', $result['label']);
        static::assertEquals('My plugin', $result['label']['de']);
        static::assertEquals('My plugin', $result['label']['en']);

        static::assertArrayHasKey('description', $result);
        static::assertArrayHasKey('en', $result['description']);
        static::assertArrayHasKey('de', $result['description']);
        static::assertEquals("<h2>Mein Plugin</h2>\n<p>Meine Plugin Beschreibung</p>", $result['description']['de']);
        static::assertEquals("<h2>My Plugin</h2>\n<p>My long description</p>", $result['description']['en']);

        static::assertArrayHasKey('version', $result);
        static::assertArrayHasKey('license', $result);
        static::assertArrayHasKey('author', $result);
        static::assertArrayHasKey('copyright', $result);
        static::assertArrayHasKey('link', $result);

        static::assertEquals('1.5.3', $result['version']);
        static::assertEquals('MIT', $result['license']);
        static::assertEquals('Hasna Corp.', $result['author']);
        static::assertEquals('(c) Hansa Corp.', $result['copyright']);
        static::assertEquals('Some link', $result['link']);

        static::assertArrayHasKey('changelog', $result);
        static::assertArrayHasKey('1.0.6', $result['changelog']);
        static::assertArrayHasKey('1.0.5', $result['changelog']);
        static::assertArrayHasKey('de', $result['changelog']['1.0.6']);
        static::assertArrayHasKey('en', $result['changelog']['1.0.6']);
        static::assertCount(3, $result['changelog']['1.0.6']['de']);
        static::assertCount(1, $result['changelog']['1.0.6']['en']);

        static::assertArrayHasKey('compatibility', $result);
        static::assertArrayHasKey('minVersion', $result['compatibility']);
        static::assertArrayHasKey('maxVersion', $result['compatibility']);
        static::assertArrayHasKey('blacklist', $result['compatibility']);

        static::assertCount(2, $result['compatibility']['blacklist']);

        static::assertArrayHasKey('requiredPlugins', $result);

        static::assertCount(2, $result['requiredPlugins']);

        $firstRequiredPlugin = $result['requiredPlugins'][0];

        static::assertArrayHasKey('minVersion', $firstRequiredPlugin);
        static::assertArrayHasKey('maxVersion', $firstRequiredPlugin);
        static::assertArrayHasKey('blacklist', $firstRequiredPlugin);

        static::assertCount(2, $firstRequiredPlugin['blacklist']);

        static::assertEquals('1.0.2', $firstRequiredPlugin['blacklist'][0]);
        static::assertEquals('1.0.3', $firstRequiredPlugin['blacklist'][1]);

        $secondRequiredPlugin = $result['requiredPlugins'][1];

        static::assertArrayNotHasKey('minVersion', $secondRequiredPlugin);
        static::assertArrayNotHasKey('maxVersion', $secondRequiredPlugin);
        static::assertArrayNotHasKey('blacklist', $secondRequiredPlugin);
    }

    /**
     * Accepted by Shopware 5.7.20, too: the text counts, the markup is dropped.
     */
    public function testMarkupInDescriptionAndChangesBecomesText(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'nuevo5_plugin_xml_');
        file_put_contents($file, '<plugin><version>1.0.0</version><description>One <b onclick="x()">bold</b> word.<br/> Next &lt;i&gt;.</description>'
            . '<changelog version="1.0.0"><changes lang="de">Erstens<br/> zweitens</changes></changelog></plugin>');
        try {
            $result = $this->pluginReader->read($file);
        } finally {
            unlink($file);
        }

        static::assertSame(['en' => 'One bold word. Next <i>.'], $result['description']);
        static::assertSame(['1.0.0' => ['de' => ['Erstens zweitens']]], $result['changelog']);
    }

    public function testReadMinimalFile(): void
    {
        static::assertSame(
            ['label' => ['en' => 'My plugin'], 'version' => '0.1.0-dev'],
            $this->readFile('plugin_minimal.xml')
        );
    }

    /**
     * Unknown elements before, between and after known elements are ignored; known elements after
     * unknown ones are read (libxml2 2.9 accepted this with the former <xsd:any>, 2.15 refused the schema).
     */
    public function testReadFileWithUnknownElementsBetweenKnownElements(): void
    {
        $result = $this->readFile('plugin_unknown_elements_between.xml');

        static::assertSame(['de' => 'Mein Plugin', 'en' => 'My plugin'], $result['label']);
        static::assertSame('2.0.1', $result['version']);
        static::assertSame('Example Inc.', $result['author']);
        static::assertSame('MIT', $result['license']);
        static::assertSame(
            ['minVersion' => '5.7.0', 'maxVersion' => '', 'blacklist' => ['5.7.1']],
            $result['compatibility']
        );
        static::assertArrayNotHasKey('foobar', $result);
    }

    public function testReadFileWithKnownElementsInAnyOrder(): void
    {
        $result = $this->readFile('plugin_any_order.xml');

        static::assertSame('1.2.3', $result['version']);
        static::assertSame(['en' => 'My plugin'], $result['label']);
        static::assertSame('(c) Example Inc.', $result['copyright']);
        static::assertSame('https://example.org/plugin', $result['link']);
        static::assertSame('5.7.99', $result['compatibility']['maxVersion']);
    }

    public function testReadFileWithDuplicateVersionUsesTheFirstOne(): void
    {
        static::assertSame('1.0.0', $this->readFile('plugin_version_twice.xml')['version']);
    }

    public function testReadFileWithoutVersionFails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Element 'plugin': Missing child element/");

        $this->readFile('plugin_without_version.xml');
    }

    public function testReadFileWithInvalidKnownElementAfterUnknownElementFails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/Element 'unexpected': This element is not expected/");

        $this->readFile('plugin_invalid_known_element.xml');
    }

    private function readFile(string $file = 'plugin.xml'): array
    {
        return $this->pluginReader->read(
            sprintf('%s/examples/plugin/%s', __DIR__, $file)
        );
    }
}
