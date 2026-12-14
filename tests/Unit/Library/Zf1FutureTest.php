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

namespace Shopware\Tests\Unit\Library;

use Enlight_Components_Mail;
use Enlight_Controller_Request_RequestHttp;
use Enlight_Controller_Response_ResponseHttp;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Zend_Auth_Adapter_Http;
use Zend_Auth_Storage_Session;
use Zend_Currency;
use Zend_Date;
use Zend_Db_Select;
use Zend_Locale;
use Zend_Locale_Data;
use Zend_Locale_Format;

/**
 * Zend Framework 1 comes from the Composer package shardj/zf1-future. A few files
 * in engine/Library/Zend replace files of the package (see THIRD-PARTY-NOTICES.md).
 */
class Zf1FutureTest extends TestCase
{
    /**
     * Files of zf1-future that engine/Library/Zend replaces, with the SHA-256 of the
     * package file the replacement is based on (shardj/zf1-future 1.28.0).
     */
    private const OVERRIDES = [
        'Zend/Auth/Adapter/Http.php' => '942b97ca33dd834ce35d5f8e03c10f1c33f0a332999acf4174fc9ce5c3e8f0af',
        'Zend/Auth/Storage/Session.php' => '992edae34b934eac5bf955376163754a63927b6a47c15811e17eb3f46057bb3f',
        'Zend/Db/Select.php' => 'eb91dc122b3320a48da60041035d79b0ea922b4e79c86b20874459a03580d2c1',
        'Zend/Locale/Data.php' => 'b95632377e5e4692b255bac32dbd373202494ac997d7b98e1efb15f958322d4d',
    ];

    /**
     * 2025-12-14 10:30:45 UTC
     */
    private const TIMESTAMP = 1765708245;

    private static string $timezone;

    public static function setUpBeforeClass(): void
    {
        self::$timezone = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        Zend_Locale_Data::disableCache(true);
    }

    public static function tearDownAfterClass(): void
    {
        date_default_timezone_set(self::$timezone);
        Zend_Locale_Data::disableCache(false);
    }

    public function testZendFrameworkComesFromZf1Future(): void
    {
        static::assertStringContainsString('/vendor/shardj/zf1-future/library/Zend/', $this->fileOf(Zend_Date::class));
        static::assertStringContainsString('/vendor/shardj/zf1-future/library/Zend/', $this->fileOf(Zend_Locale::class));
    }

    public function testOverridesAreLoadedFromTheCore(): void
    {
        foreach ([Zend_Auth_Adapter_Http::class, Zend_Auth_Storage_Session::class, Zend_Db_Select::class, Zend_Locale_Data::class] as $class) {
            static::assertStringContainsString('/engine/Library/Zend/', $this->fileOf($class), $class);
        }
    }

    /**
     * Fails after an update of zf1-future that changes a replaced file: carry the
     * changes over to the file in engine/Library/Zend and update the hash here.
     */
    public function testOverridesMatchTheInstalledPackage(): void
    {
        foreach (self::OVERRIDES as $file => $hash) {
            $packageFile = $this->packageDir() . '/' . $file;
            static::assertFileExists($packageFile);
            static::assertFileExists($this->coreDir() . '/' . $file);
            static::assertSame($hash, hash_file('sha256', $packageFile), sprintf('%s of zf1-future has changed, compare it with engine/Library/%s', $file, $file));
        }
    }

    public function testLocaleDataIsAnUnchangedCopyOfThePackageFile(): void
    {
        $core = (string) file_get_contents($this->coreDir() . '/Zend/Locale/Data.php');
        $package = (string) file_get_contents($this->packageDir() . '/Zend/Locale/Data.php');

        // The only difference is the notice in the file header.
        $core = (string) preg_replace('~ \*\n \* Modified by the nuevo5 project.*?(?= \*/\n)~s', '', $core, 1);

        static::assertSame($package, $core);
    }

    /**
     * The locale data in engine/Library/Zend/Locale/Data stays as in Shopware 5.7.20,
     * so prices, numbers and dates look as before (including the no-break spaces).
     */
    public function testLocaleFormatsStayUnchanged(): void
    {
        static::assertSame("1.234,50\u{a0}€", $this->currency('de_DE', 1234.5));
        static::assertSame('-€ 42,10', $this->currency('nl_NL', -42.1));
        static::assertSame("€\u{a0}1.234,50", $this->currency('de_AT', 1234.5));
        static::assertSame('€1,234.50', $this->currency('en_GB', 1234.5));

        static::assertSame('14.12.2025 11:30:45', $this->date('de_DE', Zend_Date::DATETIME_MEDIUM));
        static::assertSame('14.12.2025', $this->date('de_DE', Zend_Date::DATE_MEDIUM));
        static::assertSame('14 Dec 2025 11:30:45', $this->date('en_GB', Zend_Date::DATETIME_MEDIUM));

        static::assertSame('1.234,50', Zend_Locale_Format::toNumber('1234.5', ['precision' => 2, 'locale' => 'de_DE']));
        static::assertSame('1.234,50', Zend_Locale_Format::toNumber('1234.5', ['precision' => 2, 'locale' => 'de_AT']));
    }

    /**
     * Norwegian needs the locale data of Shopware 5.7.20: with the CLDR data of
     * zf1-future 1.28.0, Zend_Currency throws for nb_NO and nn_NO.
     */
    public function testNorwegianCurrencyWorks(): void
    {
        static::assertSame("kr\u{a0}1\u{a0}234,50", $this->currency('nb_NO', 1234.5, 'NOK'));
    }

    public function testHttpAuthAdapterWorksWithTheEnlightRequestAndResponse(): void
    {
        $adapter = new Zend_Auth_Adapter_Http([
            'accept_schemes' => 'basic',
            'realm' => 'Test',
        ]);
        $response = new Enlight_Controller_Response_ResponseHttp();
        $adapter->setRequest(new Enlight_Controller_Request_RequestHttp());
        $adapter->setResponse($response);

        $result = $adapter->authenticate();

        static::assertFalse($result->isValid());
        static::assertSame(401, $response->getStatusCode());
        static::assertSame('Basic realm="Test"', $response->headers->get('WWW-Authenticate'));
    }

    public function testMessageIdUsesTheConfiguredHostName(): void
    {
        $mail = new Enlight_Components_Mail('UTF-8', 'mail.example.org');

        static::assertMatchesRegularExpression('/^[0-9a-f]{40}@mail\.example\.org$/', $mail->createMessageId());
        static::assertSame('UTF-8', $mail->getCharset());
    }

    private function currency(string $locale, float $value, string $currency = 'EUR'): string
    {
        $zendCurrency = new Zend_Currency($currency, new Zend_Locale($locale));

        return $zendCurrency->toCurrency($value);
    }

    private function date(string $locale, string $format): string
    {
        $date = new Zend_Date(self::TIMESTAMP, Zend_Date::TIMESTAMP, new Zend_Locale($locale));

        return $date->toString($format);
    }

    /**
     * @param class-string $class
     */
    private function fileOf(string $class): string
    {
        return str_replace('\\', '/', (string) (new ReflectionClass($class))->getFileName());
    }

    private function coreDir(): string
    {
        return __DIR__ . '/../../../engine/Library';
    }

    private function packageDir(): string
    {
        return __DIR__ . '/../../../vendor/shardj/zf1-future/library';
    }
}
