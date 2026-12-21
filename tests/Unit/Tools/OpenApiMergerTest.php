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

namespace Shopware\Tests\Unit\Tools;

use Nuevo5\Tools\AdminApi\OpenApiMerger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

require_once __DIR__ . '/../../../tools/admin-api/OpenApiMerger.php';

/**
 * Merging the OpenAPI parts of the modules (tools/admin-api/openapi.php).
 */
class OpenApiMergerTest extends TestCase
{
    private const COMMON = <<<'YAML'
        # comment of the part
        openapi: 3.1.0
        info:
          title: Test
        servers:
          - url: /
        tags:
          - name: first
        security:
          - session: []
        components:
          schemas:
            Shared: {type: object}
        YAML;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/nuevo5-openapi-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->write('_common', self::COMMON);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testMergesPathsTagsAndComponents(): void
    {
        $this->write('b', "paths:\n  # list\n  /v1/b:\n    get:\n      description: >-\n        two\n\n        # no comment\n      responses: {}\ncomponents:\n  schemas:\n    B: {type: array, items: {}}\n");
        $this->write('a', "# head\ntags:\n  - name: a\npaths:\n  /v1/a:\n    get: {operationId: a}\ncomponents:\n  parameters:\n    A: {in: query}\n");

        $merger = new OpenApiMerger($this->directory);
        $merged = $merger->merge();

        static::assertSame(['a', 'b'], $merger->modules());
        static::assertStringNotContainsString('comment of the part', $merged);
        static::assertStringContainsString("  # list\n  /v1/b:\n", $merged);
        static::assertStringContainsString('items: {}', $merged);
        static::assertSame([
            'openapi' => '3.1.0',
            'info' => ['title' => 'Test'],
            'servers' => [['url' => '/']],
            'tags' => [['name' => 'first'], ['name' => 'a']],
            'paths' => [
                '/v1/a' => ['get' => ['operationId' => 'a']],
                '/v1/b' => ['get' => ['description' => "two\n# no comment", 'responses' => []]],
            ],
            'security' => [['session' => []]],
            'components' => [
                'schemas' => ['Shared' => ['type' => 'object'], 'B' => ['type' => 'array', 'items' => []]],
                'parameters' => ['A' => ['in' => 'query']],
            ],
        ], Yaml::parse($merged));
    }

    #[DataProvider('invalidParts')]
    public function testInvalidPartIsRejected(string $part, string $message): void
    {
        $this->write('a', "paths:\n  /v1/a:\n    get: {}\ncomponents:\n  schemas:\n    A: {}\n");
        $this->write('b', $part);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        (new OpenApiMerger($this->directory))->merge();
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function invalidParts(): iterable
    {
        yield 'path of another module' => ["paths:\n  /v1/a:\n    post: {}\n", 'path /v1/a is defined in a.yaml and in b.yaml'];
        yield 'component of another module' => ["components:\n  schemas:\n    A: {}\n", 'schemas A is defined in a.yaml and in b.yaml'];
        yield 'component of the common part' => ["components:\n  schemas:\n    Shared: {}\n", 'schemas Shared is defined in _common.yaml and in b.yaml'];
        yield 'tag of the common part' => ["tags:\n  - name: first\n", 'tag first is defined in _common.yaml and in b.yaml'];
        yield 'tag twice' => ["tags:\n  - name: b\n    description: B\n  - name: b\n", 'tag b is defined in b.yaml and in b.yaml'];
        yield 'tag without leading name' => ["tags:\n  - description: B\n    name: b\n", 'a tag must start with'];
        yield 'path twice' => ["paths:\n  /v1/b:\n    get: {}\n  /v1/b:\n    post: {}\n", '"/v1/b" is defined twice'];
        yield 'key of the common part' => ["info:\n  title: x\n", 'only tags, paths, components allowed'];
        yield 'empty section' => ["paths: {}\n", 'Leave out empty sections'];
        yield 'other indentation' => ["paths:\n    /v1/b:\n        get: {}\n", 'a key with 2 spaces was expected'];
    }

    private function write(string $name, string $content): void
    {
        file_put_contents($this->directory . '/' . $name . '.yaml', $content);
    }
}
