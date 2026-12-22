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

namespace Shopware\Tests\Unit\OpenApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\OpenApi\OpenApiDescription;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Yaml\Yaml;

class OpenApiDescriptionTest extends TestCase
{
    private const DOCUMENT = <<<'YAML'
        paths:
          /v1/things:
            get:
              responses:
                '200':
                  content:
                    application/json:
                      schema: {type: array, items: {$ref: '#/components/schemas/Thing'}}
                '403': {$ref: '#/components/responses/Problem'}
          /v1/things/{id}:
            parameters: []
            get:
              responses:
                '200': {content: {application/json: {schema: {$ref: '#/components/schemas/Thing'}}}}
            delete:
              responses:
                '204': {description: Deleted}
          /v1/things/export:
            get:
              responses:
                '200': {content: {text/csv: {schema: {type: string}}}}
        components:
          responses:
            Problem:
              content: {application/problem+json: {schema: {type: object, required: [status], properties: {status: {type: integer}}}}}
          schemas:
            Thing: {type: object, required: [id], properties: {id: {type: integer}}}
        YAML;

    /**
     * @param list<string> $violations
     */
    #[DataProvider('responses')]
    public function testCheckResponse(string $method, string $path, int $status, string $type, string $body, array $violations): void
    {
        $response = new Response($body, $status, ['Content-Type' => $type]);
        static::assertSame($violations, $this->description()->checkResponse($method, $path, $response));
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: int, 3: string, 4: string, 5: list<string>}>
     */
    public static function responses(): iterable
    {
        $json = 'application/json';
        yield 'as described' => ['GET', '/v1/things', 200, $json, '[{"id": 1}]', []];
        yield 'query string and charset' => ['get', '/v1/things?q=a/b', 200, 'application/json; charset=UTF-8', '[]', []];
        yield 'wrong body' => ['GET', '/v1/things/5', 200, $json, '{"id": "5"}', ['$.id: string instead of integer']];
        yield 'path not described' => ['GET', '/v1/things/5/parts', 200, $json, '{}', ['GET /v1/things/5/parts is not described']];
        yield 'method not described' => ['PUT', '/v1/things/5', 200, $json, '{}', ['PUT /v1/things/5 is not described']];
        yield 'status not described' => ['GET', '/v1/things', 500, 'application/problem+json', '{"status": 500}', ['status 500 is not described, only 200, 403']];
        yield 'problem with further members' => ['GET', '/v1/things', 403, 'application/problem+json', '{"status": 403, "code": "x"}', []];
        yield 'media type not described' => ['GET', '/v1/things', 403, $json, '{"status": 403}', ['media type "application/json" is not described for status 403, only application/problem+json']];
        yield 'no JSON' => ['GET', '/v1/things', 200, $json, '[', ['invalid JSON: Syntax error']];
        yield 'without body' => ['DELETE', '/v1/things/5', 204, '', '', []];
        yield 'unexpected body' => ['DELETE', '/v1/things/5', 204, $json, '{}', ['status 204 is described without a body']];
        yield 'fixed path before placeholder, file without check of the content' => ['GET', '/v1/things/export', 200, 'text/csv; charset=UTF-8', 'id;name', []];
        yield 'placeholder if the fixed path has no such method' => ['DELETE', '/v1/things/export', 204, '', '', []];
    }

    public function testCheckComponent(): void
    {
        static::assertSame([], $this->description()->checkComponent('Thing', (object) ['id' => 1]));
        static::assertSame(['$: "id" is missing'], $this->description()->checkComponent('Thing', (object) []));
    }

    private function description(): OpenApiDescription
    {
        $document = Yaml::parse(self::DOCUMENT);
        static::assertIsArray($document);

        return new OpenApiDescription($document);
    }
}
