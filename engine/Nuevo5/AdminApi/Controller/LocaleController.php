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
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Listing\ListColumn;
use Nuevo5\AdminApi\Listing\ListDefinition;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Shop\Locale;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locales: language and country of a shop or of the backend, e.g. "de_AT" (docs/backend/countries-currencies.md).
 *
 * @phpstan-type Stored array{code: string, language: string, territory: string}
 */
final class LocaleController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * German and English: the core refers to these IDs
     */
    private const LAST_BASE_ID = 2;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly UsageCheck $usageCheck,
        private readonly ContentRefresh $contentRefresh,
    ) {
    }

    public static function definition(): ListDefinition
    {
        return new ListDefinition([
            new ListColumn('id', 'l.id', ListColumn::TYPE_INTEGER),
            new ListColumn('code', 'l.locale', searchable: true),
            new ListColumn('language', 'l.language', searchable: true),
            new ListColumn('territory', 'l.territory', searchable: true),
            new ListColumn('used', '(EXISTS (SELECT 1 FROM s_core_shops s WHERE s.locale_id = l.id) OR EXISTS (SELECT 1 FROM s_core_auth a WHERE a.localeID = l.id))', ListColumn::TYPE_BOOLEAN),
        ], 'language,territory', 'l.id');
    }

    /**
     * @return array{columns: list<array{name: string, type: string, sortable: bool, slowSort: bool, filters: list<string>, searchable: bool}>, defaultSort: string, maxLimit: int}
     */
    #[AdminRoute(path: '/locales/schema', methods: ['GET'], name: 'locales.schema', acl: 'config:read')]
    public function schema(Request $request, AdminApiContext $context): array
    {
        return self::definition()->describe();
    }

    /**
     * @return array{data: list<array<string, mixed>>, meta: array{total: int, page: int, limit: int, next: string|null}}
     */
    #[AdminRoute(path: '/locales', methods: ['GET'], name: 'locales.list', acl: 'config:read', query: ['after', 'filter', 'limit', 'page', 'q', 'sort'])]
    #[ListExport('lokalisierungen', personalData: false)]
    public function list(Request $request, AdminApiContext $context): array
    {
        $definition = self::definition();
        $query = $definition->parse($request);
        $builder = $this->connection->createQueryBuilder()
            ->select(
                'l.id',
                'l.locale',
                'l.language',
                'l.territory',
                '(SELECT COUNT(*) FROM s_core_shops s WHERE s.locale_id = l.id) AS shop_count',
                '(SELECT COUNT(*) FROM s_core_auth a WHERE a.localeID = l.id) AS user_count'
            )
            ->from('s_core_locales', 'l');
        $total = $definition->apply($builder, $query);
        $rows = $builder->executeQuery()->fetchAllAssociative();
        $data = array_map(static fn (array $row): array => ['id' => (int) $row['id']] + self::values($row) + [
            'shopCount' => (int) $row['shop_count'],
            'userCount' => (int) $row['user_count'],
        ], $rows);

        return ListDefinition::result($data, $total, $query, $rows);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/locales/{id}', methods: ['GET'], name: 'locales.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'));
    }

    #[AdminRoute(path: '/locales', methods: ['POST'], name: 'locales.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $id = $this->connection->transactional(function () use ($body): int {
            $input = $this->input(null, null, $body);
            $locale = new Locale();
            self::fill($locale, $input);
            $this->models->persist($locale);
            $this->models->flush();

            return (int) $locale->getId();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::json($this->load($id), 201);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/locales/{id}', methods: ['PUT'], name: 'locales.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($id, $body): void {
            $stored = $this->stored($id, true);
            $input = $this->input($id, $stored, ChangeGuard::check(ChangeGuard::fingerprint($stored), $body) + $stored);
            self::fill($this->locale($id), $input);
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return $this->load($id);
    }

    /**
     * Deletes a locale. German and English stay (409, code "base_locale"). A locale that is in use answers 409 (code
     * "in_use"); ?force=1 confirms that its snippets are deleted as well.
     */
    #[AdminRoute(path: '/locales/{id}', methods: ['DELETE'], name: 'locales.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->connection->transactional(function () use ($id, $force, $context): void {
            $this->stored($id, true);
            if ($id <= self::LAST_BASE_ID) {
                throw new ProblemException(409, 'Conflict', 'German and English cannot be deleted.', extensions: ['code' => 'base_locale']);
            }
            $this->usageCheck->assertDeletable('locale', $id, $force, $context);
            foreach (['s_core_snippets' => 'localeID', 's_core_config_element_translations' => 'locale_id', 's_core_config_form_translations' => 'locale_id'] as $table => $column) {
                $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE ' . $column . ' = ?', [$id]);
            }
            $this->models->remove($this->locale($id));
            $this->models->flush();
        });
        $this->contentRefresh->everything();

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $stored = $this->stored($id);

        return ['id' => $id] + $stored + [
            'changed' => ChangeGuard::fingerprint($stored),
            'base' => $id <= self::LAST_BASE_ID,
            'codeLocked' => $this->codeLocked($id),
            'shops' => array_map(
                static fn (array $shop): array => ['id' => (int) $shop['id'], 'name' => (string) $shop['name']],
                $this->connection->fetchAllAssociative('SELECT id, name FROM s_core_shops WHERE locale_id = ? ORDER BY id', [$id])
            ),
            'userCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_auth WHERE localeID = ?', [$id]),
            'snippetCount' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_core_snippets WHERE localeID = ?', [$id]),
        ];
    }

    /**
     * Texts are found by the code, so a locale in use keeps it.
     */
    private function codeLocked(int $id): bool
    {
        return $id <= self::LAST_BASE_ID || $this->usageCheck->describe('locale', [$id], null)[$id]['usages'] !== [];
    }

    /**
     * @return Stored
     */
    private function stored(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT locale, language, territory FROM s_core_locales WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? self::values($row) : throw ProblemException::notFound('Unknown locale.');
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return Stored
     */
    private static function values(array $row): array
    {
        return ['code' => (string) $row['locale'], 'language' => (string) $row['language'], 'territory' => (string) $row['territory']];
    }

    private function locale(int $id): Locale
    {
        $locale = $this->models->find(Locale::class, $id) ?? throw ProblemException::notFound('Unknown locale.');
        $this->models->refresh($locale);

        return $locale;
    }

    /**
     * @param Stored|null          $stored
     * @param array<string, mixed> $body
     *
     * @return Stored
     */
    private function input(?int $id, ?array $stored, array $body): array
    {
        $fields = new BodyFields($body, ['code', 'language', 'territory']);
        $input = ['code' => $fields->text('code', 255), 'language' => $fields->text('language', 255), 'territory' => $fields->optionalText('territory', 255)];
        if ($input['territory'] === '' && ($stored === null || $stored['territory'] !== '')) {
            $fields->error('territory', 'required');
        }
        if ($input['code'] !== '' && $input['code'] !== ($stored['code'] ?? null)) {
            if ($id !== null && $this->codeLocked($id)) {
                $fields->error('code', 'code_in_use');
            } elseif (preg_match('/^[a-z]{2,3}_[A-Z]{2}$/D', $input['code']) !== 1) {
                $fields->error('code', 'format');
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_core_locales WHERE locale = ? AND id <> ? FOR UPDATE', [$input['code'], (int) $id]) !== false) {
                $fields->error('code', 'taken');
            }
        }
        $fields->assertValid();

        return $input;
    }

    /**
     * @param Stored $input
     */
    private static function fill(Locale $locale, array $input): void
    {
        $locale->setLocale($input['code']);
        $locale->setLanguage($input['language']);
        $locale->setTerritory($input['territory']);
    }
}
