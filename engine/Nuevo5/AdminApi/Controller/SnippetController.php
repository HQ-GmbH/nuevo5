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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Attribute\ListExport;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Snippet\SnippetCaches;
use Nuevo5\AdminApi\Snippet\SnippetList;
use Nuevo5\AdminApi\Snippet\SnippetSets;
use Nuevo5\AdminApi\Snippet\SnippetWriter;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Snippet\Snippet;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Text snippets of storefront, documents and backend (docs/backend/snippets.md). A snippet is named by its namespace
 * and name and has a text per set of shop and language.
 */
final class SnippetController
{
    private const MAX_ITEMS = 500;

    private const MAX_DELETE = 100;

    private const MAX_ID = 2147483647;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly SnippetSets $sets,
        private readonly SnippetWriter $writer,
        private readonly SnippetCaches $caches,
    ) {
    }

    /**
     * Sets of shop and language for the choice.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/options', methods: ['GET'], name: 'snippets.options', acl: 'snippet:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        return [
            'sets' => $this->sets->all(),
            'base' => ['shopId' => SnippetSets::BASE_SHOP, 'localeId' => SnippetSets::BASE_LOCALE],
            'maxText' => SnippetWriter::MAX_TEXT,
        ];
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/snippets/schema', methods: ['GET'], name: 'snippets.schema', acl: 'snippet:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return SnippetList::definition()->describe();
    }

    /**
     * Texts of one set (?shop=…&locale=…, default: the base texts), also of one namespace with everything below it.
     *
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/snippets', methods: ['GET'], name: 'snippets.list', acl: 'snippet:read', query: ['after', 'filter', 'limit', 'locale', 'namespace', 'page', 'q', 'shop', 'sort'])]
    #[ListExport('textbausteine', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $chain = $this->sets->chain(
            QueryValue::int($request, 'shop', SnippetSets::BASE_SHOP, 1, self::MAX_ID),
            QueryValue::int($request, 'locale', SnippetSets::BASE_LOCALE, 1, self::MAX_ID)
        ) ?? throw ProblemException::badRequest('Unknown shop or language.');
        $definition = SnippetList::definition(\count($chain));
        $query = $definition->parse($request);
        $builder = SnippetList::builder($this->connection, $chain, QueryValue::text($request, 'namespace', SnippetWriter::MAX_NAME));
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();

        return ListDefinition::result(array_map(static fn (array $row): array => SnippetList::present($row, $chain), $rows), $total, $query, $rows);
    }

    /**
     * All namespaces with the number of their snippets, for the tree of areas.
     *
     * @return array{data: list<array{namespace: string, count: int}>}
     */
    #[AdminRoute(path: '/snippets/namespaces', methods: ['GET'], name: 'snippets.namespaces', acl: 'snippet:read')]
    public function namespaces(Request $request, AdminApiContext $context): array
    {
        return ['data' => array_map(
            static fn (array $row): array => ['namespace' => (string) $row['namespace'], 'count' => (int) $row['number']],
            $this->connection->fetchAllAssociative('SELECT MIN(s.namespace) AS namespace, COUNT(DISTINCT s.name) AS number FROM s_core_snippets s GROUP BY s.namespace ORDER BY s.namespace')
        )];
    }

    /**
     * One snippet in all sets, to translate it.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/variants', methods: ['GET'], name: 'snippets.variants', acl: 'snippet:read', query: ['name', 'namespace'])]
    public function variants(Request $request, AdminApiContext $context): array
    {
        $namespace = QueryValue::text($request, 'namespace', SnippetWriter::MAX_NAME) ?? '';
        $name = QueryValue::text($request, 'name', SnippetWriter::MAX_NAME) ?? '';
        $rows = $this->rows($namespace, $name);
        if ($rows === []) {
            throw ProblemException::notFound('Unknown text snippet.');
        }
        $values = [];
        foreach ($rows as $row) {
            $values[(int) $row['shopID'] . '-' . (int) $row['localeID']] = $row;
        }
        $data = [];
        foreach ($this->sets->all() as $set) {
            $own = $values[$set['shopId'] . '-' . $set['localeId']] ?? null;
            $inherited = null;
            $source = null;
            foreach (\array_slice($this->sets->chain($set['shopId'], $set['localeId']) ?? [], 1) as $next) {
                $row = $values[$next['shopId'] . '-' . $next['localeId']] ?? null;
                if ($row !== null) {
                    $inherited = (string) $row['value'];
                    $source = $next;
                    break;
                }
            }
            $value = $own !== null ? (string) $own['value'] : null;
            $data[] = [
                'shopId' => $set['shopId'],
                'localeId' => $set['localeId'],
                'own' => $value,
                'inherited' => $inherited,
                'inheritedFrom' => $source,
                'customized' => $own !== null && (bool) $own['dirty'],
                'changed' => SnippetWriter::fingerprint($value),
            ];
        }

        return ['namespace' => (string) $rows[0]['namespace'], 'name' => (string) $rows[0]['name'], 'values' => $data];
    }

    /**
     * Saves up to 500 texts, each with its set: one text, one snippet in all languages or a selection of the list. All
     * or none are saved. A text of null removes the own text, so that the default text applies again.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/values', methods: ['PUT'], name: 'snippets.values', acl: 'snippet:update')]
    public function save(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $fields = new BodyFields($body, ['items', 'force']);
        $items = [];
        $rows = $fields->rows('items', ['namespace', 'name', 'shopId', 'localeId', 'text', 'changed'], self::MAX_ITEMS);
        if ($rows === []) {
            $fields->error('items', 'required');
        }
        $errors = [];
        foreach ($rows as $index => $row) {
            /** @var array<string, mixed> $item */
            $item = \is_array($body['items'] ?? null) ? $body['items'][$index] : [];
            $items[] = [
                'namespace' => $row->text('namespace', SnippetWriter::MAX_NAME),
                'name' => $row->text('name', SnippetWriter::MAX_NAME),
                'shopId' => (int) $row->id('shopId', true),
                'localeId' => (int) $row->id('localeId', true),
                'text' => self::text($row, $item),
                'guard' => ['changed' => $item['changed'] ?? null, 'force' => $body['force'] ?? false],
            ];
            $errors = [...$errors, ...$row->errors()];
        }
        $fields->assertValid($errors);

        $result = $this->connection->transactional(fn (): array => $this->saveItems($items));

        return $result + ['cachesCleared' => $result['saved'] + $result['removed'] === 0 || $this->caches->refresh(array_column($items, 'namespace'))];
    }

    #[AdminRoute(path: '/snippets', methods: ['POST'], name: 'snippets.create', acl: 'snippet:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $fields = new BodyFields($body, ['namespace', 'name', 'shopId', 'localeId', 'text']);
        $namespace = $fields->optionalText('namespace', SnippetWriter::MAX_NAME);
        $name = $fields->optionalText('name', SnippetWriter::MAX_NAME);
        $shopId = (int) $fields->id('shopId', true);
        $localeId = (int) $fields->id('localeId', true);
        $text = self::text($fields, $body) ?? '';
        $fields->assertValid();
        $this->assertKey($namespace, $name);
        if ($text === '' && !SnippetSets::isBase($shopId, $localeId)) {
            throw ProblemException::invalidFields([['field' => 'text', 'code' => 'required']]);
        }
        $this->connection->transactional(function () use ($namespace, $name, $shopId, $localeId, $text): void {
            if (!$this->sets->exists($shopId, $localeId)) {
                throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
            }
            if ($this->writer->stored($namespace, $name, $shopId, $localeId, true) !== null) {
                throw ProblemException::invalidFields([['field' => 'name', 'code' => 'taken']]);
            }
            $this->assertTexts([['field' => 'text', 'namespace' => $namespace, 'name' => $name, 'text' => $text]]);
            $this->writer->save(null, $namespace, $name, $shopId, $localeId, $text);
        });

        return ResponseFactory::json(['namespace' => $namespace, 'name' => $name, 'cachesCleared' => $this->caches->refresh([$namespace])], Response::HTTP_CREATED);
    }

    /**
     * Checks a text without saving it.
     *
     * @return array{errors: list<array{field: string, code: string, line: int|null, message: string}>}
     */
    #[AdminRoute(path: '/snippets/check', methods: ['POST'], name: 'snippets.check', acl: 'snippet:read')]
    public function check(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $fields = new BodyFields($body, ['namespace', 'name', 'text']);
        $namespace = $fields->optionalText('namespace', SnippetWriter::MAX_NAME);
        $name = $fields->optionalText('name', SnippetWriter::MAX_NAME);
        $text = self::text($fields, $body) ?? '';
        $fields->assertValid();
        $problem = $this->writer->problem('text', $namespace, $name, $text);
        if (\is_string($problem)) {
            throw ProblemException::invalidFields([['field' => 'text', 'code' => $problem]]);
        }

        return ['errors' => $problem !== null ? [$problem->toArray()] : []];
    }

    /**
     * Gives a snippet another namespace or name, in all sets. For templates of the shop owner: templates and plugins look
     * their texts up by these names.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/rename', methods: ['POST'], name: 'snippets.rename', acl: 'snippet:update')]
    public function rename(Request $request, AdminApiContext $context): array
    {
        $fields = new BodyFields(JsonBody::decode($request), ['namespace', 'name', 'newNamespace', 'newName']);
        $namespace = $fields->text('namespace', SnippetWriter::MAX_NAME);
        $name = $fields->text('name', SnippetWriter::MAX_NAME);
        $newNamespace = $fields->optionalText('newNamespace', SnippetWriter::MAX_NAME);
        $newName = $fields->optionalText('newName', SnippetWriter::MAX_NAME);
        $fields->assertValid();
        $this->assertKey($newNamespace, $newName, 'newNamespace', 'newName');
        $this->connection->transactional(function () use ($namespace, $name, $newNamespace, $newName): void {
            $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->rows($namespace, $name, true));
            if ($ids === []) {
                throw ProblemException::notFound('Unknown text snippet.');
            }
            foreach ($this->rows($newNamespace, $newName, true) as $row) {
                if (!\in_array((int) $row['id'], $ids, true)) {
                    throw ProblemException::invalidFields([['field' => 'newName', 'code' => 'taken']]);
                }
            }
            foreach ($this->models->getRepository(Snippet::class)->findBy(['id' => $ids]) as $snippet) {
                $snippet->setNamespace($newNamespace);
                $snippet->setName($newName);
                $snippet->setDirty(true);
            }
            $this->models->flush();
        });

        return ['namespace' => $newNamespace, 'name' => $newName, 'cachesCleared' => $this->caches->refresh([$namespace, $newNamespace])];
    }

    /**
     * Deletes snippets with their texts in all shops and languages.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/delete', methods: ['POST'], name: 'snippets.delete', acl: 'snippet:delete')]
    public function delete(Request $request, AdminApiContext $context): array
    {
        $fields = new BodyFields(JsonBody::decode($request), ['items']);
        $items = [];
        $errors = [];
        foreach ($fields->rows('items', ['namespace', 'name'], self::MAX_DELETE) as $row) {
            $items[] = ['namespace' => $row->text('namespace', SnippetWriter::MAX_NAME), 'name' => $row->text('name', SnippetWriter::MAX_NAME)];
            $errors = [...$errors, ...$row->errors()];
        }
        $fields->assertValid($errors);
        $deleted = $this->connection->transactional(function () use ($items): int {
            $deleted = 0;
            foreach ($items as $item) {
                $ids = array_map(static fn (array $row): int => (int) $row['id'], $this->rows($item['namespace'], $item['name'], true));
                foreach ($this->models->getRepository(Snippet::class)->findBy(['id' => $ids]) as $snippet) {
                    $this->models->remove($snippet);
                }
                $deleted += $ids !== [] ? 1 : 0;
            }
            $this->models->flush();

            return $deleted;
        });

        return ['deleted' => $deleted, 'cachesCleared' => $deleted === 0 || $this->caches->refresh(array_column($items, 'namespace'))];
    }

    /**
     * Deletes a namespace, on request with everything below it. "expected" is the number of snippets the user has
     * confirmed: 409 (code "changed") if there are others by now.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/snippets/namespaces/delete', methods: ['POST'], name: 'snippets.namespaces.delete', acl: 'snippet:delete')]
    public function deleteNamespace(Request $request, AdminApiContext $context): array
    {
        $fields = new BodyFields(JsonBody::decode($request), ['namespace', 'below', 'expected']);
        $namespace = $fields->text('namespace', SnippetWriter::MAX_NAME);
        $below = $fields->flag('below');
        $expected = $fields->integer('expected', 1, self::MAX_ID);
        $fields->assertValid();
        $condition = $below ? SnippetList::within('namespace', ':exact', ':below') : 'namespace = :exact';
        $parameters = ['exact' => $namespace] + ($below ? ['below' => addcslashes($namespace, '\\%_') . '/%'] : []);
        $this->connection->transactional(function () use ($condition, $parameters, $expected): void {
            $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_snippets WHERE ' . $condition . ' FOR UPDATE', $parameters);
            $count = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM (SELECT 1 FROM s_core_snippets WHERE ' . $condition . ' GROUP BY namespace, name) k', $parameters);
            if ($count === 0) {
                throw ProblemException::notFound('Unknown namespace.');
            }
            if ($count !== $expected) {
                throw new ProblemException(409, 'Conflict', 'The namespace holds another number of text snippets by now.', extensions: ['code' => 'changed']);
            }
            $this->connection->executeStatement('DELETE FROM s_core_snippets WHERE ' . $condition, $parameters);
        });

        return ['deleted' => $expected, 'cachesCleared' => $this->caches->refresh([$namespace])];
    }

    /**
     * @param list<array{namespace: string, name: string, shopId: int, localeId: int, text: string|null, guard: array<string, mixed>}> $items
     *
     * @return array{saved: int, removed: int, unchanged: int}
     */
    private function saveItems(array $items): array
    {
        $errors = [];
        $texts = [];
        $stored = [];
        $seen = [];
        foreach ($items as $index => $item) {
            $prefix = 'items.' . $index . '.';
            $set = $item['shopId'] . '-' . $item['localeId'];
            if (!($seen['set'][$set] ??= $this->sets->exists($item['shopId'], $item['localeId']))) {
                $errors[] = ['field' => $prefix . 'shopId', 'code' => 'not_found'];
                continue;
            }
            $key = $set . '|' . mb_strtolower($item['namespace'] . '|' . $item['name']);
            if (isset($seen['key'][$key])) {
                $errors[] = ['field' => $prefix . 'name', 'code' => 'duplicate'];
                continue;
            }
            $seen['key'][$key] = true;
            $row = $this->writer->stored($item['namespace'], $item['name'], $item['shopId'], $item['localeId'], true);
            ChangeGuard::check(SnippetWriter::fingerprint($row['value'] ?? null), $item['guard'], 'A text was changed in the meantime.');
            if ($row === null && $this->rows($item['namespace'], $item['name']) === []) {
                $errors[] = ['field' => $prefix . 'name', 'code' => 'not_found'];
            }
            if ($item['text'] === null && SnippetSets::isBase($item['shopId'], $item['localeId'])) {
                $errors[] = ['field' => $prefix . 'text', 'code' => 'required'];
            }
            if ($item['text'] !== null && $item['text'] !== ($row['value'] ?? null)) {
                $texts[] = ['field' => $prefix . 'text', 'namespace' => $item['namespace'], 'name' => $item['name'], 'text' => $item['text']];
            }
            $stored[$index] = $row;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $this->assertTexts($texts);

        $result = ['saved' => 0, 'removed' => 0, 'unchanged' => 0];
        foreach ($items as $index => $item) {
            $change = $this->writer->save($stored[$index], $item['namespace'], $item['name'], $item['shopId'], $item['localeId'], $item['text']);
            ++$result[match ($change) {
                SnippetWriter::REMOVED => 'removed',
                SnippetWriter::UNCHANGED => 'unchanged',
                default => 'saved',
            }];
        }

        return $result;
    }

    /**
     * 422 with an entry per text that cannot be saved; mistakes Smarty finds come with line and message in
     * "templateErrors".
     *
     * @param list<array{field: string, namespace: string, name: string, text: string}> $texts
     */
    private function assertTexts(array $texts): void
    {
        $errors = [];
        $templateErrors = [];
        foreach ($texts as $text) {
            $problem = $this->writer->problem($text['field'], $text['namespace'], $text['name'], $text['text']);
            if ($problem instanceof MailTemplateError) {
                $templateErrors[] = $problem->toArray();
                $errors[] = ['field' => $text['field'], 'code' => $problem->reason === 'blocked' ? 'blocked' : 'template'];
            } elseif ($problem !== null) {
                $errors[] = ['field' => $text['field'], 'code' => $problem];
            }
        }
        if ($templateErrors !== []) {
            throw new ProblemException(422, 'Unprocessable Content', 'The shop could not show these texts.', extensions: ['code' => 'template_error', 'errors' => $errors, 'templateErrors' => $templateErrors]);
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    private function assertKey(string $namespace, string $name, string $namespaceField = 'namespace', string $nameField = 'name'): void
    {
        $errors = [];
        foreach ([$namespaceField => $this->writer->keyProblem($namespace, true), $nameField => $this->writer->keyProblem($name, false)] as $field => $code) {
            if ($code !== null) {
                $errors[] = ['field' => $field, 'code' => $code];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
    }

    /**
     * The text as sent: spaces at the beginning and end can be meant.
     *
     * @param array<array-key, mixed> $body
     */
    private static function text(BodyFields $fields, array $body): ?string
    {
        if (!\array_key_exists('text', $body)) {
            $fields->error('text', 'required');

            return null;
        }
        $text = $body['text'];
        if ($text !== null && !\is_string($text)) {
            $fields->error('text', 'type');

            return null;
        }

        return $text !== null ? str_replace("\r\n", "\n", $text) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $namespace, string $name, bool $lock = false): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT id, namespace, name, shopID, localeID, value, dirty FROM s_core_snippets WHERE namespace = ? AND name = ? ORDER BY shopID, localeID' . ($lock ? ' FOR UPDATE' : ''),
            [$namespace, $name]
        );
    }
}
