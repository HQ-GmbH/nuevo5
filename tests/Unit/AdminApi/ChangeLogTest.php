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

use Nuevo5\AdminApi\Audit\BackendLog;
use Nuevo5\AdminApi\Audit\ChangeLog;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware_Components_Acl;
use stdClass;
use Symfony\Component\HttpFoundation\Request;

/**
 * Which requests of the Admin API are written to the backend log, and what the entry says.
 */
class ChangeLogTest extends TestCase
{
    #[DataProvider('routes')]
    public function testLoggedRoutes(bool $expected, string $route, int $status = 200): void
    {
        static::assertSame($expected, ChangeLog::isLogged($route, $status));
    }

    /**
     * @return iterable<string, array{0: bool, 1: string, 2?: int}>
     */
    public static function routes(): iterable
    {
        yield 'change' => [true, 'units.update'];
        yield 'deleted' => [true, 'units.delete', 204];
        yield 'password' => [true, 'profile.password', 204];
        yield 'rejected' => [false, 'units.update', 422];
        yield 'sign-in' => [false, 'auth.login'];
        yield 'own display settings' => [false, 'user_settings.update'];
        yield 'preview' => [false, 'product_streams.preview'];
        yield 'step of a run' => [false, 'articles.import.runs.step'];
        yield 'check' => [false, 'system.webserver.check'];
        yield 'own entry' => [false, 'number_ranges.number'];
        yield 'part of a name' => [true, 'steps.update'];
        yield 'preview of a draft' => [false, 'document_types.preview_pdf_draft'];
        yield 'end of a preview' => [false, 'shop_themes.preview.stop'];
        yield 'removed copy of a preview' => [false, 'emotions.preview.remove', 204];
        yield 'test of a condition' => [false, 'shipping_methods.test_sql'];
    }

    public function testEveryLoggedAreaHasANameInBothLanguages(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../../admin-app/src/features/system-info/i18n.ts');
        static::assertSame(2, preg_match_all('/^ {6}areas: \{\n(.*?)^ {6}\},$/ms', $source, $blocks), 'Texts "sysLogs.areas" in German and English');

        $areas = array_values(array_unique(array_map(static fn (string $route): string => explode('.', $route)[0], array_keys(self::loggedRoutes()))));
        foreach (['de', 'en'] as $index => $language) {
            preg_match_all('/^ {8}(\w+): /m', $blocks[1][$index], $known);
            static::assertSame([], array_values(array_diff($areas, $known[1])), 'Areas without a name in "sysLogs.areas" (' . $language . ')');
        }
    }

    /**
     * The log recognises deletions by the end of the route name, see routeParts() in admin-app/src/features/system-info/logs.ts.
     */
    public function testDeletionsAreRecognisableByTheRouteName(): void
    {
        $wrong = array_filter(
            self::loggedRoutes(),
            static fn (string $path, string $route): bool => (str_starts_with($path, 'DELETE ') || preg_match('~/(?:batch-)?delete$~', $path) === 1)
                && preg_match('/(?:^|\.)(?:(?:\w+_)?delete|delete_\w+|remove|trash|clear|revoke)$/', $route) !== 1
                // Back to the general order: the articles stay
                && $route !== 'categories.manual_sorting.reset',
            ARRAY_FILTER_USE_BOTH
        );

        static::assertSame([], $wrong);
    }

    public function testDescriptionNamesFieldsButNoValues(): void
    {
        $request = self::request('PUT', ['name' => 'geheim', 'password' => 'geheim', 'bad name' => 1, 'changed' => 'h:1', 'force' => true]);

        static::assertSame('PUT /v1/users/3, fields: name, password, ?', ChangeLog::describe('/v1/users/3', $request, ResponseFactory::json([])));
    }

    public function testDescriptionOfSeveralAndNewRecords(): void
    {
        $many = self::request('POST', ['ids' => array_merge(range(1, 25), ['x'])]);
        static::assertSame('POST /v1/x/delete, 26 records: ' . implode(', ', range(1, 20)) . ', …', ChangeLog::describe('/v1/x/delete', $many, ResponseFactory::noContent()));

        $new = self::request('POST', ['name' => 'a']);
        static::assertSame('POST /v1/x, fields: name, new record: 12', ChangeLog::describe('/v1/x', $new, ResponseFactory::json(['id' => 12], 201)));
    }

    public function testUploadsAreNotRead(): void
    {
        $request = Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'multipart/form-data'], '{"name":"x"}');

        static::assertSame('POST /v1/media', ChangeLog::describe('/v1/media', $request, ResponseFactory::noContent()));
    }

    public function testAFailingLogDoesNotFailTheRequest(): void
    {
        $log = static::createStub(BackendLog::class);
        $log->method('write')->willThrowException(new RuntimeException('full'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('error');

        (new ChangeLog($log, $logger))->record('units.update', '/v1/units/3', self::request('PUT', []), ResponseFactory::noContent(), $this->context());
    }

    /**
     * @return array<string, string> method and path by the name of the route
     */
    private static function loggedRoutes(): array
    {
        $routes = [];
        foreach (glob(__DIR__ . '/routes/*.php') ?: [] as $file) {
            foreach (require $file as $name => $route) {
                if (!str_starts_with($route[0], 'GET ') && ChangeLog::isLogged($name, 200)) {
                    $routes[$name] = $route[0];
                }
            }
        }
        static::assertNotSame([], $routes);

        return $routes;
    }

    private function context(): AdminApiContext
    {
        $identity = new stdClass();
        $identity->id = 3;
        $identity->username = 'demo';

        return new AdminApiContext($identity, null, static::createStub(Shopware_Components_Acl::class));
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function request(string $method, array $body): Request
    {
        return Request::create('/x', $method, [], [], [], ['CONTENT_TYPE' => 'application/json'], (string) json_encode($body));
    }
}
