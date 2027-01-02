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

use InvalidArgumentException;
use LogicException;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\SystemCheck\Acknowledgements;
use Nuevo5\AdminApi\SystemCheck\Check\FileChecks;
use Nuevo5\AdminApi\SystemCheck\Check\SecurityChecks;
use Nuevo5\AdminApi\SystemCheck\Check\ServerChecks;
use Nuevo5\AdminApi\SystemCheck\CheckContext;
use Nuevo5\AdminApi\SystemCheck\CheckFinding;
use Nuevo5\AdminApi\SystemCheck\CheckResult;
use Nuevo5\AdminApi\SystemCheck\ListCheck;
use Nuevo5\AdminApi\SystemCheck\RecordLabels;
use Nuevo5\AdminApi\SystemCheck\Severity;
use Nuevo5\AdminApi\SystemCheck\SystemCheck;
use Nuevo5\AdminApi\SystemCheck\SystemCheckOverview;
use Nuevo5\AdminApi\SystemCheck\SystemCheckProvider;
use Nuevo5\AdminApi\SystemCheck\SystemCheckRegistry;
use Nuevo5\Components\Config\Secret\SecretKeyFile;
use Nuevo5\Components\Http\ProxyHeaders;
use Nuevo5\Components\Plugin\LoadCheck\PluginLoadObstacle;
use Nuevo5\PluginSdk\Check\PluginCheckFinding;
use Nuevo5\PluginSdk\Check\PluginCheckInfo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Rules of the system check without a database (docs/backend/system-check.md).
 */
class SystemCheckTest extends TestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->directory !== null) {
            foreach (array_diff((array) scandir($this->directory), ['.', '..']) as $name) {
                is_dir($this->directory . '/' . $name) ? rmdir($this->directory . '/' . $name) : unlink($this->directory . '/' . $name);
            }
            rmdir($this->directory);
        }
    }

    /**
     * @param list<string|null> $statuses
     */
    #[DataProvider('lights')]
    public function testHintsAndUnknownResultsDoNotColourTheLight(string $expected, array $statuses): void
    {
        static::assertSame($expected, SystemCheckOverview::light($statuses)['status']);
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string|null>}>
     */
    public static function lights(): iterable
    {
        yield 'nothing checked' => ['unchecked', []];
        yield 'one never checked' => ['unchecked', ['ok', null]];
        yield 'never checked, but an error' => ['error', ['warning', null, 'error']];
        yield 'hint and unknown' => ['ok', ['ok', 'hint', 'unknown']];
        yield 'warning' => ['warning', ['ok', 'warning', 'unknown']];
    }

    public function testBlockedProcessesAreAHintAndAWrongPhpIsAWarning(): void
    {
        $find = static fn (?PluginLoadObstacle $obstacle): array => array_map(static fn (CheckFinding $finding): array => [$finding->code, $finding->severity, $finding->params], [...ServerChecks::pluginTrial($obstacle)]);
        static::assertSame([], $find(null));
        static::assertSame([['functions_blocked', Severity::Hint, ['functions' => 'proc_open']]], $find(new PluginLoadObstacle(PluginLoadObstacle::FUNCTIONS_BLOCKED, ['functions' => 'proc_open'])));
        static::assertSame([['no_php', Severity::Warning, []]], $find(new PluginLoadObstacle(PluginLoadObstacle::NO_PHP)));
    }

    public function testResultSumsUpByKind(): void
    {
        $result = CheckResult::fromFindings([
            new CheckFinding('a', Severity::Hint, 'small', 1, RecordLabels::ARTICLE, params: ['name' => 'x']),
            new CheckFinding('b', Severity::Warning, 'big', 2, RecordLabels::ARTICLE, count: 3, params: ['name' => 'y']),
            new CheckFinding('c', Severity::Warning, 'big', 3, RecordLabels::ARTICLE),
            CheckFinding::of('general', Severity::Hint, ['minutes' => 3]),
        ]);
        static::assertSame([Severity::Warning, 6], [$result->status, $result->count]);
        // Values stay only if they stand for everything that was counted
        static::assertSame([
            ['code' => 'big', 'severity' => 'warning', 'count' => 4, 'params' => []],
            ['code' => 'small', 'severity' => 'hint', 'count' => 1, 'params' => ['name' => 'x']],
            ['code' => 'general', 'severity' => 'hint', 'count' => 1, 'params' => ['minutes' => 3]],
        ], $result->details);
        static::assertSame(Severity::Ok, CheckResult::fromFindings([])->status);
    }

    public function testMarkedFindingsAreLeftOutUnlessTheirKindMustNotBeMarked(): void
    {
        $acknowledgements = static::createStub(Acknowledgements::class);
        $acknowledgements->method('active')->willReturn([0 => ['one' => true, 'never' => true]]);
        $find = static fn (): iterable => [CheckFinding::of('one', Severity::Warning), CheckFinding::of('two', Severity::Hint), CheckFinding::of('never', Severity::Error)];
        $check = new ListCheck('n5', SystemCheck::GROUP_DATA, [['systeminfo', 'read']], $acknowledgements, $find, acknowledgeable: ['one', 'two']);
        static::assertSame(['never', 'two'], array_map(static fn (CheckFinding $finding): string => $finding->reason, $check->findings(new CheckContext(), 10)));
        static::assertSame(2, $check->run(new CheckContext())->count);
        static::assertCount(1, $check->findings(new CheckContext(), 1));
    }

    public function testRegistryRefusesTheSameKeyTwice(): void
    {
        $registry = new SystemCheckRegistry([$this->provider('one'), $this->provider('two')]);
        static::assertSame(['one', 'two'], array_keys($registry->all()));
        $this->expectException(ProblemException::class);
        $registry->get('three');
    }

    public function testDuplicateKey(): void
    {
        $this->expectException(LogicException::class);
        (new SystemCheckRegistry([$this->provider('one'), $this->provider('one')]))->all();
    }

    public function testFindingsOfPluginsAreCodesWithANumber(): void
    {
        static::assertSame(1, (new PluginCheckFinding('empty', Severity::Warning))->count);
        $refused = 0;
        foreach ([
            static fn (): PluginCheckFinding => new PluginCheckFinding('Müller, Hamburg', Severity::Warning),
            static fn (): PluginCheckFinding => new PluginCheckFinding('empty', Severity::Warning, 0),
            static fn (): PluginCheckInfo => new PluginCheckInfo('', 'Description', []),
        ] as $create) {
            try {
                $create();
            } catch (InvalidArgumentException) {
                ++$refused;
            }
        }
        static::assertSame(3, $refused);
    }

    #[DataProvider('invalidKeys')]
    public function testKeysMustFitIntoAnAddress(string $key): void
    {
        $this->expectException(InvalidArgumentException::class);
        [...$this->provider($key)->checks()];
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'blocked by the web server' => ['server.php'];
        yield 'capital letters' => ['Server'];
        yield 'empty' => [''];
        yield 'too long for the name of the lock' => [str_repeat('a', 47)];
    }

    public function testAllWithoutRightsIsNotPossible(): void
    {
        $this->expectException(LogicException::class);
        new ListCheck('n5', SystemCheck::GROUP_DATA, [], static::createStub(Acknowledgements::class), static fn (): iterable => []);
    }

    public function testDiskSpace(): void
    {
        $findings = [...ServerChecks::space(['.' => 2e9, 'media' => 5e8, 'files' => 1e8, 'var/cache' => false])];
        static::assertSame(
            [['low', 'media', 476], ['critical', 'files', 95], ['no_answer', 'var/cache', null]],
            array_map(static fn (CheckFinding $finding): array => [$finding->code, $finding->label, $finding->params['megabytes'] ?? null], $findings)
        );
    }

    public function testUnmetRequirementsAreNamed(): void
    {
        $check = static fn (string $name, string $group, string $version, string $status): array => ['name' => $name, 'group' => $group, 'required' => '1', 'version' => $version, 'maxVersion' => null, 'status' => $status];
        $findings = [...ServerChecks::unmetRequirements([$check('intl', 'extension', '', 'error'), $check('zip', 'extension', '1', 'ok'), $check('opcache.jit', 'core', 'on', 'warning')])];
        static::assertCount(1, $findings);
        static::assertSame('not_met', $findings[0]->code);
        static::assertSame(['name' => 'intl', 'group' => 'extension', 'required' => '1', 'found' => '', 'newest' => ''], $findings[0]->params);
    }

    public function testOpcacheUsage(): void
    {
        $code = static fn (array|false $status): ?string => ([...ServerChecks::opcacheUsage($status)][0] ?? null)?->code;
        static::assertSame('no_status', $code(false));
        static::assertNull($code(['cache_full' => false, 'opcache_statistics' => ['num_cached_keys' => 94, 'max_cached_keys' => 100]]));
        static::assertSame('keys_full', $code(['cache_full' => false, 'opcache_statistics' => ['num_cached_keys' => 95, 'max_cached_keys' => 100]]));
        static::assertSame('memory_full', $code(['cache_full' => true, 'opcache_statistics' => []]));
    }

    public function testErrorDisplay(): void
    {
        $code = static fn (string $current, string $server): ?string => ([...SecurityChecks::errorDisplay($current, $server)][0] ?? null)?->code;
        static::assertSame('on', $code('1', '0'));
        static::assertSame('on_at_start', $code('0', 'On'));
        static::assertNull($code('', 'Off'));
        static::assertNull($code('0', 'stderr'));
    }

    public function testHttpsOfTheBackend(): void
    {
        $code = static fn (?Request $request): ?string => ([...SecurityChecks::httpsBackend(new CheckContext($request))][0] ?? null)?->code;
        static::assertNull($code(null));
        static::assertNull($code(Request::create('https://shop.example/')));
        static::assertSame('no_https', $code(Request::create('http://shop.example/')));
        static::assertSame('local', $code(Request::create('http://localhost:8000/')));
        static::assertSame('proxy', $code(Request::create('http://shop.example/', server: ['HTTP_X_FORWARDED_PROTO' => 'https'])));
        static::assertSame('proxy_forwarded', $code(Request::create('http://shop.example/', server: ['HTTP_FORWARDED' => 'for=192.0.2.60;proto=https;host=shop.example, for=192.0.2.61'])));
        static::assertSame('no_https', $code(Request::create('http://shop.example/', server: ['HTTP_FORWARDED' => 'for=192.0.2.60;proto=http'])));
    }

    /**
     * The HTTP cache removes the headers of unknown servers, the hints know them all the same.
     */
    public function testHeadersOfTheServerInFront(): void
    {
        $https = static fn (Request $request): ?string => ([...SecurityChecks::httpsBackend(new CheckContext($request))][0] ?? null)?->code;
        $host = static fn (?Request $request): ?string => ([...SecurityChecks::forwardedHost(new CheckContext($request))][0] ?? null)?->code;

        $request = Request::create('http://shop.example/', server: ['HTTP_FORWARDED' => 'proto=https', 'HTTP_X_FORWARDED_HOST' => 'www.shop.example']);
        ProxyHeaders::remember($request);
        $request->headers->remove('Forwarded');
        $request->headers->remove('X-Forwarded-Host');
        static::assertSame('proxy_forwarded', $https($request));
        static::assertSame('host', $host($request));

        static::assertNull($host(null));
        static::assertNull($host(Request::create('http://shop.example/')));
        static::assertSame('no_entry', $host(Request::create('http://shop.example/', server: ['HTTP_X_FORWARDED_HOST' => 'Shop.example'])));
        static::assertSame('no_entry', $host(Request::create('http://shop.example/', server: ['HTTP_X_FORWARDED_FOR' => '192.0.2.60'])));

        $proxies = Request::getTrustedProxies();
        $headers = Request::getTrustedHeaderSet();
        try {
            Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST);
            static::assertNull($host(Request::create('http://shop.example/', server: ['HTTP_X_FORWARDED_FOR' => '192.0.2.60', 'HTTP_X_FORWARDED_HOST' => 'www.shop.example'])));
        } finally {
            // @phpstan-ignore argument.type (the value Symfony itself has returned)
            Request::setTrustedProxies($proxies, $headers);
        }
    }

    /**
     * @param array<string, string> $server
     */
    #[DataProvider('visitorAddresses')]
    public function testServerInFrontIsKnownToTheWebserver(string $url, array $server, ?string $expected): void
    {
        $request = Request::create($url, server: $server + ['REMOTE_ADDR' => '192.0.2.60']);
        static::assertSame($expected, ([...SecurityChecks::forwardedHost(new CheckContext($request))][0] ?? null)?->code);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string|null}>
     */
    public static function visitorAddresses(): iterable
    {
        $https = 'https://shop.example/';
        yield 'address of the visitor' => [$https, ['HTTP_X_FORWARDED_FOR' => '192.0.2.60'], null];
        yield 'all headers' => [$https, ['HTTP_X_FORWARDED_FOR' => '192.0.2.60, 198.51.100.7', 'HTTP_X_FORWARDED_HOST' => 'Shop.example', 'HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_FORWARDED' => 'for=192.0.2.60;proto=https'], null];
        yield 'IPv6' => [$https, ['REMOTE_ADDR' => '2001:db8::1', 'HTTP_X_FORWARDED_FOR' => '2001:DB8:0::1'], null];
        yield 'address of the proxy' => [$https, ['HTTP_X_FORWARDED_FOR' => '198.51.100.7'], 'no_entry'];
        yield 'two servers with the same address' => [$https, ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '192.0.2.60, 127.0.0.1'], 'no_entry'];
        yield 'no address' => [$https, ['REMOTE_ADDR' => '', 'HTTP_X_FORWARDED_PROTO' => 'https'], 'no_entry'];
        yield 'other host' => [$https, ['HTTP_X_FORWARDED_FOR' => '192.0.2.60', 'HTTP_X_FORWARDED_HOST' => 'www.shop.example'], 'host'];
        yield 'encryption not known' => ['http://shop.example/', ['HTTP_X_FORWARDED_FOR' => '192.0.2.60', 'HTTP_X_FORWARDED_PROTO' => 'https'], 'no_entry'];
        yield 'encryption not known, Forwarded' => ['http://shop.example/', ['HTTP_X_FORWARDED_FOR' => '192.0.2.60', 'HTTP_FORWARDED' => 'for=192.0.2.60;proto=https'], 'no_entry'];
    }

    public function testTrustedHeaders(): void
    {
        $code = static fn (array $proxies, int $headers): ?string => ([...SecurityChecks::trustedHeaders($proxies, $headers)][0] ?? null)?->code;
        $forwardedFor = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT;
        static::assertNull($code([], -1), 'without a server in front no header counts');
        static::assertSame('all', $code(['127.0.0.1'], -1));
        static::assertSame('all', $code(['127.0.0.1'], $forwardedFor | Request::HEADER_FORWARDED));
        static::assertNull($code(['127.0.0.1'], $forwardedFor));
        static::assertNull($code(['127.0.0.1'], $forwardedFor | Request::HEADER_X_FORWARDED_PREFIX));
        static::assertNull($code(['127.0.0.1'], Request::HEADER_FORWARDED));
    }

    public function testLeftoverFiles(): void
    {
        $directory = $this->directory();
        foreach (['config.php', 'config.php.dist', 'shopware.php', 'README.md', 'archive.dist', 'dump.sql', 'config.php~', 'config.php.2', 'PHPINFO.php', 'adminer-4.php', "b\xffd.zip"] as $name) {
            // Some file systems refuse names that are no UTF-8
            @file_put_contents($directory . '/' . $name, '');
        }
        mkdir($directory . '/old.zip');
        $findings = [...(new FileChecks($directory, 'production'))->leftovers()];
        $labels = array_map(static fn (CheckFinding $finding): string => (string) $finding->label, $findings);
        static::assertSame([], array_diff(['dump.sql', 'config.php~', 'config.php.2', 'PHPINFO.php', 'adminer-4.php'], $labels));
        static::assertSame([], array_intersect(['config.php', 'config.php.dist', 'archive.dist', 'old.zip', 'README.md'], $labels));
        // Each file needs its own mark, and it fits into the column
        static::assertCount(\count($findings), array_unique(array_map(static fn (CheckFinding $finding): string => $finding->reason, $findings)));
        foreach ($findings as $finding) {
            static::assertLessThanOrEqual(Acknowledgements::MAX_REASON, \strlen($finding->reason));
            static::assertNotFalse(json_encode($finding->label));
        }
    }

    public function testAcknowledgedFindingsDoNotHideNewOnes(): void
    {
        $directory = $this->directory();
        for ($i = 100; $i < 130; ++$i) {
            file_put_contents($directory . '/' . $i . '.bak', '');
        }
        $files = new FileChecks($directory, 'production');
        $reasons = [];
        foreach ($files->leftovers() as $finding) {
            if ($finding->label < '125') {
                $reasons[$finding->reason] = true;
            }
        }
        static::assertCount(25, $reasons);
        $labels = static function (array $marked) use ($files): array {
            $acknowledgements = static::createStub(Acknowledgements::class);
            $acknowledgements->method('active')->willReturn($marked);
            $check = new ListCheck('leftover-files', SystemCheck::GROUP_SECURITY, [['systeminfo', 'security']], $acknowledgements, $files->leftovers(...), listed: true, maxFindings: 20);

            return array_map(static fn (CheckFinding $finding): string => (string) $finding->label, $check->findings(new CheckContext(), 200));
        };
        static::assertCount(20, $labels([]));
        static::assertSame(['125.bak', '126.bak', '127.bak', '128.bak', '129.bak'], $labels([0 => $reasons]));
    }

    public function testPermissions(): void
    {
        if (\DIRECTORY_SEPARATOR === '\\') {
            static::markTestSkipped('No permissions on Windows.');
        }
        $directory = $this->directory();
        foreach (['config.php' => 0640, 'config_staging.php' => 0644, '.env' => 0666, 'shopware.php' => 0666] as $name => $mode) {
            file_put_contents($directory . '/' . $name, '');
            chmod($directory . '/' . $name, $mode);
        }
        mkdir($directory . '/themes');
        chmod($directory . '/themes', 0755);
        file_put_contents($directory . '/shop-key.php', '');
        chmod($directory . '/shop-key.php', 0644);
        $files = new FileChecks($directory, 'staging', new SecretKeyFile($directory, 'staging', $directory . '/shop-key.php'));
        $pairs = static fn (iterable $findings): array => array_map(static fn (CheckFinding $finding): array => [$finding->label, $finding->code], [...$findings]);
        static::assertSame([['config_staging.php', 'readable'], ['.env', 'writable'], ['shop-key.php', 'readable']], $pairs($files->configPermissions()));
        static::assertSame([['shopware.php', 'writable']], $pairs($files->codePermissions()));

        // Everybody may write into the cache: perhaps the web server is somebody who could not read the file otherwise
        mkdir($directory . '/var/cache', 0755, true);
        chmod($directory . '/var/cache', 0777);
        $found = $pairs($files->configPermissions());
        rmdir($directory . '/var/cache');
        static::assertContains(['shop-key.php', 'shared'], $found);
    }

    private function directory(): string
    {
        $this->directory = sys_get_temp_dir() . '/n5_system_check_' . bin2hex(random_bytes(6));
        mkdir($this->directory);

        return $this->directory;
    }

    private function provider(string $key): SystemCheckProvider
    {
        return new SystemCheckTestProvider($key, static::createStub(Acknowledgements::class));
    }
}

/**
 * Has a name, as an anonymous class counts as one of a plugin.
 */
final class SystemCheckTestProvider implements SystemCheckProvider
{
    public function __construct(private readonly string $key, private readonly Acknowledgements $acknowledgements)
    {
    }

    public function checks(): iterable
    {
        yield new ListCheck($this->key, SystemCheck::GROUP_DATA, [['systeminfo', 'read']], $this->acknowledgements, static fn (): iterable => []);
    }
}
