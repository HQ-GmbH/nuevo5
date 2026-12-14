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

namespace Shopware\Tests\Unit\Components\Log;

use Composer\InstalledVersions;
use DateTimeImmutable;
use Doctrine\Deprecations\Deprecation;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;
use Monolog\Processor\UidProcessor;
use Nuevo5\Components\BridgeDeprecation;
use Nuevo5\Components\Log\LegacyArrayProcessor;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Shopware\Components\Log\Formatter\HtmlFormatter;
use Shopware\Components\Log\Formatter\WildfireFormatter;
use Shopware\Components\Log\Parser\LogfileParser;
use Shopware\Components\Logger;
use Shopware\Tests\Functional\Helper\CoreBridgeGuard;
use Stringable;

/**
 * Monolog 3 with psr/log 2 (Roadmap D5c): logger of the core, formatters of the core, the bridge for processors that
 * take the record as array, and loggers of plugins written for psr/log 1.
 */
class Monolog3Test extends TestCase
{
    private const LINK = BridgeDeprecation::DOCUMENTATION . '#' . LegacyArrayProcessor::BRIDGE;

    public function testVersions(): void
    {
        $monolog = (string) InstalledVersions::getVersion('monolog/monolog');
        $psrLog = (string) InstalledVersions::getVersion('psr/log');
        static::assertTrue(version_compare($monolog, '3.0.0', '>='), $monolog);
        static::assertTrue(version_compare($psrLog, '2.0.0', '>=') && version_compare($psrLog, '3.0.0', '<'), $psrLog);
    }

    public function testLoggerOfTheCore(): void
    {
        [$logger, $handler] = $this->createLogger();

        $logger->error('Fehler [in] Plugin', ['id' => 5]);
        $logger->addRecord(MonologLogger::WARNING, 'per Konstante');
        $logger->log('info', 'per Name');
        $logger->table('Tabelle', [['a' => 1]]);
        $logger->trace('Spur');

        $records = $handler->getRecords();
        static::assertCount(5, $records);
        static::assertSame('Fehler (in) Plugin', $records[0]->message);
        static::assertSame(Level::Error, $records[0]->level);
        static::assertSame(['id' => 5], $records[0]->context);
        static::assertSame(Level::Warning, $records[1]->level);
        static::assertSame(Level::Info, $records[2]->level);
        static::assertSame(['table' => [['a' => 1]]], $records[3]->context);
        static::assertSame(Level::Debug, $records[3]->level);
        static::assertSame(['trace' => true], $records[4]->context);
        static::assertInstanceOf(LoggerInterface::class, $logger);
    }

    public function testArrayProcessorOfAPluginIsBridged(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0;
        [$logger, $handler] = $this->createLogger();

        // the bridge is meant for plugins; the guard of the functional tests allows it here on purpose
        CoreBridgeGuard::allow(static fn () => $logger->pushProcessor(static function (array $record): array {
            $record['extra']['plugin'] = 'SwagExample';
            $record['context']['level_name'] = $record['level_name'];
            $record['message'] .= ' (geprüft)';

            return $record;
        }));
        $logger->warning('Hinweis');

        $record = $handler->getRecords()[0];
        static::assertSame(['plugin' => 'SwagExample'], $record->extra);
        static::assertSame(['level_name' => 'WARNING'], $record->context);
        static::assertSame('Hinweis (geprüft)', $record->message);
        static::assertSame($before + 1, Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0);
    }

    public function testProcessorsForMonolog3AreNotWrapped(): void
    {
        Deprecation::enableTrackingDeprecations();
        $before = Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0;
        [$logger, $handler] = $this->createLogger();

        $uid = new UidProcessor();
        $logger->pushProcessor($uid);
        $logger->pushProcessor(static function (LogRecord $record): LogRecord {
            $record->extra['typed'] = true;

            return $record;
        });
        $untyped = static function ($record) {
            $record->extra['untyped'] = true;

            return $record;
        };
        $logger->pushProcessor($untyped);
        $logger->notice('Monolog 3');

        $extra = $handler->getRecords()[0]->extra;
        static::assertTrue($extra['typed']);
        static::assertTrue($extra['untyped']);
        static::assertArrayHasKey('uid', $extra);
        static::assertSame($uid, LegacyArrayProcessor::wrapIfNeeded($uid));
        static::assertSame($untyped, LegacyArrayProcessor::wrapIfNeeded($untyped));
        static::assertSame($before, Deprecation::getTriggeredDeprecations()[self::LINK] ?? 0);
    }

    public function testHtmlFormatter(): void
    {
        $html = (new HtmlFormatter())->format($this->createRecord());

        static::assertIsString($html);
        static::assertStringContainsString('<h1 style="background: #f0ad4e;color: #ffffff;padding: 5px;">ERROR</h1>', $html);
        static::assertStringContainsString('Bestellung &lt;fehlgeschlagen&gt;', $html);
        static::assertStringContainsString('&quot;orderId&quot;: 42', str_replace('"', '&quot;', $html));
        static::assertStringContainsString('<th style="background: #cccccc" width="100px">uid:</th>', $html);
    }

    public function testWildfireFormatter(): void
    {
        $json = (new WildfireFormatter())->format($this->createRecord(['uid' => 'abc', 'file' => 'a.php', 'line' => 7]));

        $data = json_decode($json, true);
        static::assertIsArray($data);
        static::assertSame(['Type' => 'ERROR', 'File' => 'a.php', 'Line' => 7, 'Label' => 'core'], $data[0]);
        static::assertSame(['orderId' => 42], $data[1]['context']);
        static::assertSame(['uid' => 'abc'], $data[1]['extra']);
    }

    /**
     * Plugins with an own logger written for psr/log 1 (no parameter and return types) keep working with psr/log 2.
     */
    public function testLoggerOfAPluginForPsrLog1(): void
    {
        $logger = new class() extends AbstractLogger {
            /**
             * @var list<string>
             */
            public array $lines = [];

            /**
             * @param string|Stringable    $message
             * @param array<string, mixed> $context
             */
            public function log($level, $message, array $context = [])
            {
                $this->lines[] = $level . ': ' . $message;
            }
        };

        $logger->warning('alt');

        static::assertSame(['warning: alt'], $logger->lines);
    }

    /**
     * The log viewer of the backend parses the files written by the rotating file handlers.
     */
    public function testLogFileIsReadableByTheLogViewer(): void
    {
        $dir = sys_get_temp_dir() . '/n5log' . bin2hex(random_bytes(4));
        $handler = new RotatingFileHandler($dir . '/plugin_production.log', 14, Level::Debug);
        $handler->pushProcessor(new UidProcessor());
        $logger = new Logger('plugin');
        $logger->pushHandler($handler);
        $logger->error('Bestellung fehlgeschlagen', ['orderId' => 42]);
        $handler->close();

        $files = glob($dir . '/plugin_production-*.log') ?: [];
        static::assertCount(1, $files);
        try {
            $lines = (new LogfileParser())->parseLogFile($files[0]);
        } finally {
            unlink($files[0]);
            rmdir($dir);
        }

        static::assertCount(1, $lines);
        static::assertSame('plugin', $lines[0]['channel'] ?? null);
        static::assertSame('ERROR', $lines[0]['level'] ?? null);
        static::assertSame('Bestellung fehlgeschlagen', $lines[0]['message'] ?? null);
        // the parser decodes context and extra (JSON)
        static::assertSame('{"orderId":42}', json_encode($lines[0]['context'] ?? null));
        static::assertStringContainsString('"uid":', (string) json_encode($lines[0]['extra'] ?? null));
    }

    /**
     * @return array{Logger, TestHandler}
     */
    private function createLogger(): array
    {
        $handler = new TestHandler();
        $logger = new Logger('plugin');
        $logger->pushHandler($handler);

        return [$logger, $handler];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function createRecord(array $extra = ['uid' => 'abc']): LogRecord
    {
        return new LogRecord(new DateTimeImmutable('2026-12-14 10:00:00'), 'core', Level::Error, 'Bestellung <fehlgeschlagen>', ['orderId' => 42], $extra);
    }
}
