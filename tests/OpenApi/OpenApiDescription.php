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

namespace Shopware\Tests\OpenApi;

use JsonException;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Yaml\Yaml;

/**
 * OpenAPI description of the Admin API or of a plugin, to check real answers: endpoint, status, media type and body
 * must be described. Used by {@see \Shopware\Tests\Functional\Traits\AdminApiBehaviour} for every answer.
 */
final class OpenApiDescription
{
    public const CORE_FILE = __DIR__ . '/../../docs/admin-api/openapi.yaml';

    /**
     * @var array<string, self>
     */
    private static array $files = [];

    /**
     * @param array<mixed> $document
     */
    public function __construct(private readonly array $document)
    {
    }

    /**
     * Reads a file only once per test run, as the description of the core is large.
     */
    public static function fromFile(string $file = self::CORE_FILE): self
    {
        if (!isset(self::$files[$file])) {
            $document = Yaml::parseFile($file);
            if (!\is_array($document)) {
                throw new LogicException(sprintf('%s is not an OpenAPI description', $file));
            }
            self::$files[$file] = new self($document);
        }

        return self::$files[$file];
    }

    /**
     * @param string $path path below the Admin API with version, e.g. "/v1/customers/5"; a query string is ignored
     *
     * @return list<string> violations, empty if the answer is as described
     */
    public function checkResponse(string $method, string $path, Response $response): array
    {
        $path = explode('?', $path, 2)[0];
        $method = strtoupper($method);
        $operation = $this->operation($method, $path);
        if ($operation === null) {
            return [sprintf('%s %s is not described', $method, $path)];
        }

        $status = $response->getStatusCode();
        $described = $operation['responses'][$status] ?? $operation['responses']['default'] ?? null;
        if (!\is_array($described)) {
            return [sprintf('status %d is not described, only %s', $status, implode(', ', array_keys($operation['responses'] ?? [])))];
        }
        $checker = new SchemaChecker($this->document);
        $content = $checker->resolve($described)['content'] ?? [];
        $body = $response->getContent();
        if ($content === []) {
            return $body === '' ? [] : [sprintf('status %d is described without a body', $status)];
        }

        $mediaType = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'), 2)[0]));
        if (!isset($content[$mediaType])) {
            return [sprintf('media type "%s" is not described for status %d, only %s', $mediaType, $status, implode(', ', array_keys($content)))];
        }
        // Files are only checked for their media type
        if (!isset($content[$mediaType]['schema']) || preg_match('~^application/([a-z0-9.-]+\+)?json$~', $mediaType) !== 1) {
            return [];
        }

        try {
            $value = json_decode((string) $body, false, 512, \JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return ['invalid JSON: ' . $exception->getMessage()];
        }
        if ($mediaType === 'application/problem+json') {
            // RFC 9457 allows further members, e.g. "code" and "changed"
            $checker = new SchemaChecker($this->document, true);
        }

        return $checker->check($value, $content[$mediaType]['schema']);
    }

    /**
     * Checks an example against a component, e.g. the JSON examples of a document or test data of the frontend.
     *
     * @param mixed $value decoded with json_decode($json, false)
     *
     * @return list<string>
     */
    public function checkComponent(string $schema, mixed $value): array
    {
        return (new SchemaChecker($this->document))->check($value, ['$ref' => '#/components/schemas/' . $schema]);
    }

    /**
     * The described path with the fewest placeholders wins: "/v1/customers/schema" before "/v1/customers/{id}".
     *
     * @return array<mixed>|null
     */
    private function operation(string $method, string $path): ?array
    {
        $found = null;
        $fewest = \PHP_INT_MAX;
        foreach ($this->document['paths'] ?? [] as $template => $operations) {
            $operation = $operations[strtolower($method)] ?? null;
            $placeholders = substr_count((string) $template, '{');
            if (!\is_array($operation) || $placeholders >= $fewest) {
                continue;
            }
            $pattern = preg_replace('/\\\{[^}]+\\\}/', '[^/]+', preg_quote((string) $template, '~'));
            if (preg_match('~^' . $pattern . '$~D', $path) === 1) {
                $found = $operation;
                $fewest = $placeholders;
            }
        }

        return $found;
    }
}
