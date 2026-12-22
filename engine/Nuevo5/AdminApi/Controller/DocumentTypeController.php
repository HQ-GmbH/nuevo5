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
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\DocumentType\DocumentPreview;
use Nuevo5\AdminApi\DocumentType\DocumentTemplates;
use Nuevo5\AdminApi\DocumentType\DocumentTypeReader;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Form\DocumentTypeInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\AdminApi\NumberRange\NumberRanges;
use Nuevo5\AdminApi\Order\OrderLabels;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Translation\TranslationType;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Document\DocumentTypes;
use RuntimeException;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Document\Document;
use Shopware\Models\Document\Element;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Document types and the elements of their pages (docs/backend/document-settings.md). Changes apply to documents that
 * are created afterwards; existing documents are files and stay as they are.
 *
 * Texts of other languages are saved with the endpoints of the translations, type "document-type".
 *
 * @phpstan-import-type Elements from DocumentTypeInput
 * @phpstan-import-type Stored from DocumentTypeReader
 */
final class DocumentTypeController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly DocumentTypeReader $reader,
        private readonly DocumentTemplates $templates,
        private readonly DocumentPreview $preview,
        private readonly NumberRanges $numberRanges,
        private readonly OrderLabels $labels,
        private readonly UsageCheck $usages,
        private readonly TranslationTypeRegistry $translationTypes,
        private readonly TranslationStore $translations,
    ) {
    }

    /**
     * All types. A shop has a handful, so there are no pages.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types', methods: ['GET'], name: 'document_types.list', acl: 'config:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);
        $types = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT d.id, d.name, d.`key`, d.numbers, d.template, (SELECT COUNT(*) FROM s_order_documents o WHERE o.type = d.id) AS documents
             FROM s_core_documents d ORDER BY d.id'
        ) as $row) {
            $id = (int) $row['id'];
            $key = (string) $row['key'] !== '' ? (string) $row['key'] : null;
            $delivered = DocumentTypes::isDelivered($id, $key);
            $types[] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'label' => $labels->name('documents', $id, (string) $row['name']),
                'key' => $key,
                'numbers' => (string) $row['numbers'],
                'template' => (string) $row['template'],
                'delivered' => $delivered,
                'documentCount' => (int) $row['documents'],
                'deletable' => !$delivered && (int) $row['documents'] === 0,
            ];
        }

        return ['data' => $types];
    }

    /**
     * Choices of the form: number ranges with the types that already use them, page templates, placeholders.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types/options', methods: ['GET'], name: 'document_types.options', acl: 'config:read')]
    public function options(Request $request, AdminApiContext $context): array
    {
        $labels = $this->labels->forUser($context);
        $ranges = [];
        foreach ($this->connection->fetchAllAssociative('SELECT name, number, `desc` AS description FROM s_order_number ORDER BY id') as $row) {
            $purpose = $this->numberRanges->purpose((string) $row['name']);
            $ranges[] = [
                'name' => (string) $row['name'],
                'description' => (string) $row['description'],
                'next' => (int) $row['number'] + 1,
                'kind' => $purpose['kind'],
                'usedBy' => array_map(
                    static fn (array $type): array => ['id' => $type['id'], 'name' => $labels->name('documents', $type['id'], $type['name'])],
                    $purpose['documentTypes']
                ),
            ];
        }

        return ['numberRanges' => $ranges, 'templates' => $this->templates->all(), 'placeholders' => $this->preview->placeholders()];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types/{id}', methods: ['GET'], name: 'document_types.detail', acl: 'config:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->reader->describe((int) $request->attributes->get('id'));
    }

    /**
     * A new type has the elements of the type "copyFrom" with their translations, otherwise those every type starts with.
     */
    #[AdminRoute(path: '/document-types', methods: ['POST'], name: 'document_types.create', acl: 'config:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $copyFrom = $body['copyFrom'] ?? null;
        unset($body['copyFrom']);
        $checked = DocumentTypeInput::check($body, ['name', 'key', 'numbers', 'template'], []);
        $errors = $checked['errors'];
        if ($copyFrom !== null && (!\is_int($copyFrom) || $copyFrom < 1)) {
            $errors[] = ['field' => 'copyFrom', 'code' => 'type'];
            $copyFrom = null;
        } elseif ($copyFrom !== null && $this->connection->fetchOne('SELECT 1 FROM s_core_documents WHERE id = ?', [$copyFrom]) === false) {
            $errors[] = ['field' => 'copyFrom', 'code' => 'option'];
        }
        $errors = [...$errors, ...$this->conflicts($checked['values'], [], null)];
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $id = $this->transactional(function () use ($checked, $copyFrom): int {
            $source = $copyFrom !== null ? $this->reader->stored($copyFrom, true) : null;
            $type = new Document();
            self::apply($type, $checked['values'] + ($source !== null
                ? array_intersect_key($source, array_flip([...DocumentTypeInput::MARGINS, 'pageBreak']))
                : ['left' => 25, 'right' => 10, 'top' => 20, 'bottom' => 20, 'pageBreak' => 10]));
            $elements = $source !== null
                ? array_column($source['elements'], null, 'name')
                : DocumentTypes::ELEMENTS;
            foreach ($elements as $name => $element) {
                self::addElement($type, $name)->setValue($element['value'])->setStyle($element['style']);
            }
            $this->models->persist($type);
            $this->models->flush();
            $id = (int) $type->getId();
            if ($copyFrom !== null) {
                $this->copyTranslations($copyFrom, $id, array_map(strval(...), array_keys($elements)));
            }

            return $id;
        });

        return ResponseFactory::json($this->reader->describe($id), 201);
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read. Texts Smarty cannot process are only saved with
     * "ignoreTemplateErrors", since the shop could not create the document.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types/{id}', methods: ['PUT'], name: 'document_types.update', acl: 'config:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $ignoreErrors = $body['ignoreTemplateErrors'] ?? false;
        if (!\is_bool($ignoreErrors)) {
            throw ProblemException::badRequest('"ignoreTemplateErrors" must be true or false.');
        }
        unset($body['ignoreTemplateErrors']);

        $this->transactional(function () use ($id, $body, $ignoreErrors): void {
            $stored = $this->reader->stored($id, true);
            $body = ChangeGuard::check(DocumentTypeReader::fingerprint($stored), $body, 'The document type was changed in the meantime.');
            $checked = DocumentTypeInput::check($body, [], DocumentTypeReader::elementNames($stored));
            $errors = [...$checked['errors'], ...$this->conflicts($checked['values'], $checked['elements'], $stored)];
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            if (!$ignoreErrors) {
                $this->assertSyntax($checked['elements']);
            }
            $type = $this->type($id);
            self::apply($type, $checked['values']);
            $this->applyElements($type, $checked['elements']);
            $this->models->flush();
        });

        return $this->reader->describe($id);
    }

    /**
     * Deletes an own type that no order has a document of, with its elements and their translations. "force" also deletes
     * with usages that do not block deleting; the core has none, plugins may add some.
     */
    #[AdminRoute(path: '/document-types/{id}', methods: ['DELETE'], name: 'document_types.delete', acl: 'config:delete', requirements: self::ID, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $force = QueryValue::flag($request, 'force') === true;
        $this->transactional(function () use ($id, $force, $context): void {
            $stored = $this->reader->stored($id, true);
            if (DocumentTypes::isDelivered($id, $stored['key'])) {
                throw new ProblemException(409, 'Conflict', 'The shop needs this document type; only own types can be deleted.', 'about:blank', [], null, ['code' => 'not_deletable']);
            }
            $this->usages->assertDeletable('document-type', $id, $force, $context);
            $this->models->remove($this->type($id));
            $this->models->flush();
            $this->connection->executeStatement('DELETE FROM s_core_documents_box WHERE documentID = ?', [$id]);
            $this->translations->remove($this->translationType(), $id);
        });

        return ResponseFactory::noContent();
    }

    /**
     * Copies the texts and styles of elements to other types, e.g. a new logo to all of them. Elements only the other
     * types have stay.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/document-types/{id}/copy-elements', methods: ['POST'], name: 'document_types.copy_elements', acl: 'config:update', requirements: self::ID)]
    public function copyElements(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $source = $this->reader->stored($id);
        $all = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_documents WHERE id <> ? ORDER BY id', [$id]));

        $errors = [];
        foreach (array_diff(array_keys($body), ['targetIds', 'elements', 'translations']) as $field) {
            $errors[] = ['field' => $field, 'code' => 'unknown'];
        }
        $targets = $body['targetIds'] ?? [];
        $names = $body['elements'] ?? [];
        $translations = $body['translations'] ?? false;
        foreach (['targetIds' => [$targets, $all], 'elements' => [$names, DocumentTypeReader::elementNames($source)]] as $field => [$value, $known]) {
            if (!\is_array($value) || !array_is_list($value)) {
                $errors[] = ['field' => $field, 'code' => 'type'];
            } elseif ($value === []) {
                $errors[] = ['field' => $field, 'code' => 'required'];
            } elseif (array_filter($value, static fn (mixed $entry): bool => !\in_array($entry, $known, true)) !== []) {
                $errors[] = ['field' => $field, 'code' => 'option'];
            }
        }
        if (!\is_bool($translations)) {
            $errors[] = ['field' => 'translations', 'code' => 'type'];
        }
        if ($errors !== [] || !\is_array($targets) || !\is_array($names)) {
            throw ProblemException::invalidFields($errors);
        }
        $targets = array_values(array_unique(array_map(intval(...), $targets)));
        sort($targets);
        $names = array_values(array_unique(array_map(strval(...), $names)));

        $this->transactional(function () use ($id, $targets, $names, $translations): void {
            $this->reader->lock([$id, ...$targets]);
            $source = $this->reader->stored($id);
            $elements = [];
            foreach ($source['elements'] as $element) {
                if (\in_array($element['name'], $names, true)) {
                    $elements[$element['name']] = ['value' => $element['value'], 'style' => $element['style']];
                }
            }
            foreach ($targets as $target) {
                $this->applyElements($this->type($target), $elements);
                $this->models->flush();
                if ($translations) {
                    $this->copyTranslations($id, $target, $names);
                }
            }
        });

        return ['updatedIds' => $targets];
    }

    /**
     * @param array<string, string|int> $values
     */
    private static function apply(Document $type, array $values): void
    {
        foreach ($values as $field => $value) {
            match ($field) {
                'name' => $type->setName((string) $value),
                'key' => $type->setKey((string) $value),
                'numbers' => $type->setNumbers((string) $value),
                'template' => $type->setTemplate((string) $value),
                'left' => $type->setLeft((int) $value),
                'right' => $type->setRight((int) $value),
                'top' => $type->setTop((int) $value),
                'bottom' => $type->setBottom((int) $value),
                'pageBreak' => $type->setPageBreak((int) $value),
                default => null,
            };
        }
    }

    /**
     * @param Elements $elements
     */
    private function applyElements(Document $type, array $elements): void
    {
        foreach ($elements as $name => $values) {
            // All of the same name, whichever the document takes
            $models = $type->getElements()->filter(static fn (Element $element): bool => $element->getName() === $name)->toArray();
            foreach ($models !== [] ? $models : [self::addElement($type, $name)] as $model) {
                if (isset($values['value'])) {
                    $model->setValue($values['value']);
                }
                if (isset($values['style'])) {
                    $model->setStyle($values['style']);
                }
            }
        }
    }

    private static function addElement(Document $type, string $name): Element
    {
        $element = new Element();
        $element->setName($name);
        $element->setDocument($type);
        $type->getElements()->add($element);

        return $element;
    }

    /**
     * The target gets exactly the translations of the source for the given elements, in every shop.
     *
     * @param list<string> $names
     */
    private function copyTranslations(int $source, int $target, array $names): void
    {
        $type = $this->translationType();
        foreach (array_unique([...$this->translations->translatedShops($type, $source), ...$this->translations->translatedShops($type, $target)]) as $shopId) {
            $texts = $this->translations->read($type, $source, $shopId)['values'];
            $values = [];
            foreach ($names as $name) {
                foreach (['_Value', '_Style'] as $part) {
                    $values[$name . $part] = $texts[$name . $part] ?? null;
                }
            }
            $this->translations->save($type, $target, $shopId, $values, [], static function (): void {
            });
        }
    }

    /**
     * Checks that need the stored type or other tables.
     *
     * @param array<string, string|int> $values
     * @param Elements                  $elements
     * @param Stored|null               $stored
     *
     * @return list<array{field: string, code: string}>
     */
    private function conflicts(array $values, array $elements, ?array $stored): array
    {
        $errors = [];
        if (isset($values['key'])) {
            if ($stored !== null && $stored['key'] !== null) {
                if ($values['key'] !== $stored['key']) {
                    $errors[] = ['field' => 'key', 'code' => 'readOnly'];
                }
            } elseif ($this->connection->fetchOne('SELECT 1 FROM s_core_documents WHERE `key` = ?', [$values['key']]) !== false) {
                $errors[] = ['field' => 'key', 'code' => 'taken'];
            }
        }
        // Values that are stored already may stay, even if e.g. another theme is active now
        if (isset($values['numbers']) && $values['numbers'] !== ($stored['numbers'] ?? null)
            && $this->connection->fetchOne('SELECT 1 FROM s_order_number WHERE name = ?', [$values['numbers']]) === false
        ) {
            $errors[] = ['field' => 'numbers', 'code' => 'option'];
        }
        if (isset($values['template']) && $values['template'] !== ($stored['template'] ?? null) && !$this->templates->exists((string) $values['template'])) {
            $errors[] = ['field' => 'template', 'code' => 'option'];
        }

        $texts = isset($values['name']) ? ['name' => (string) $values['name']] : [];
        foreach ($elements as $name => $element) {
            foreach ($element as $part => $text) {
                $texts['elements.' . $name . '.' . $part] = $text;
            }
        }
        foreach ($texts as $field => $text) {
            if (!TranslationStore::isStorable($text) && !$this->storesAllCharacters()) {
                $errors[] = ['field' => $field, 'code' => 'characters'];
            }
        }

        return $errors;
    }

    /**
     * The tables come with the character set "utf8" of MySQL, in which emojis would become question marks without an
     * error.
     */
    private function storesAllCharacters(): bool
    {
        return (int) $this->connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND CHARACTER_SET_NAME <> 'utf8mb4'
             AND (TABLE_NAME = 's_core_documents' AND COLUMN_NAME = 'name' OR TABLE_NAME = 's_core_documents_box' AND COLUMN_NAME IN ('value', 'style'))"
        ) === 0;
    }

    /**
     * @param Elements $elements
     */
    private function assertSyntax(array $elements): void
    {
        $errors = $this->preview->check($elements);
        if ($errors !== []) {
            throw new ProblemException(409, 'Conflict', 'The shop could not create a document with these texts.', 'about:blank', [], null, [
                'code' => 'template_error',
                'templateErrors' => array_map(static fn (MailTemplateError $error): array => $error->toArray(), $errors),
            ]);
        }
    }

    /**
     * The stored state; another request may have changed a type that is already loaded.
     */
    private function type(int $id): Document
    {
        $type = $this->models->find(Document::class, $id);
        if (!$type instanceof Document) {
            throw ProblemException::notFound('Unknown document type.');
        }
        $this->models->refresh($type);
        foreach ($type->getElements() as $element) {
            $this->models->refresh($element);
        }

        return $type;
    }

    private function translationType(): TranslationType
    {
        return $this->translationTypes->get('document-type') ?? throw new RuntimeException('The translation type "document-type" is missing.');
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            if ($exception instanceof UniqueConstraintViolationException) {
                // Another request took the key after the check
                throw ProblemException::invalidFields([['field' => 'key', 'code' => 'taken']]);
            }
            throw $exception;
        }

        return $result;
    }
}
