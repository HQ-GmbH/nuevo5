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

namespace Nuevo5\AdminApi\Emotion;

use DateTime;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Query;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\AttributeBundle\Service\DataPersisterInterface;
use Shopware\Components\Model\ModelEntity;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Category\Category;
use Shopware\Models\Emotion\Data;
use Shopware\Models\Emotion\Element;
use Shopware\Models\Emotion\ElementViewport;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\Emotion\Library\Component;
use Shopware\Models\Emotion\Library\Field;
use Shopware\Models\Emotion\Template;
use Shopware\Models\Shop\Shop;
use Shopware\Models\User\User;
use Throwable;

/**
 * Creates and saves whole shopping worlds through the models, so that the listeners of plugins run. Only rows that
 * change are written: elements, views and values keep their ids, and with them translations and what plugins know.
 *
 * @phpstan-import-type Raw from EmotionFormat
 * @phpstan-import-type Plan from EmotionInput
 * @phpstan-import-type ElementPlan from EmotionInput
 * @phpstan-import-type Rect from EmotionGrid
 * @phpstan-import-type View from EmotionGrid
 *
 * @phpstan-type Saved array{id: int, created: array<array-key, int>, warnings: list<array<string, mixed>>}
 */
final class EmotionWriter
{
    /**
     * Event after the commit, with "emotionId"
     */
    public const EVENT_SAVED = 'Nuevo5_AdminApi_Emotion_Saved';

    private const TRANSLATION = 'emotion';
    private const ELEMENT_TRANSLATION = 'emotionElement';

    private const COPY_SUFFIX = ' (Kopie)';
    private const MAX_NAME = 255;

    /**
     * Table and column by setting
     */
    private const ASSIGNMENTS = ['categoryIds' => ['s_emotion_categories', 'category_id'], 'shopIds' => ['s_emotion_shops', 'shop_id']];

    /**
     * Columns of s_emotion a copy has of its own
     */
    private const NOT_COPIED = ['id', 'name', 'active', 'device', 'parent_id', 'userID', 'create_date', 'modified', 'preview_id', 'preview_secret'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Enlight_Event_EventManager $events,
        private readonly EmotionReader $reader,
        private readonly EmotionInput $input,
        private readonly ComponentLibrary $components,
        private readonly EmotionWarnings $warnings,
        private readonly EmotionRefresh $refresh,
        private readonly AttributeForm $attributes,
        private readonly DataPersisterInterface $attributePersister,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return Saved "created": ids of the new elements by the keys of the client
     */
    public function create(array $body, AdminApiContext $context): array
    {
        return $this->save(null, $body, $context);
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return Saved
     */
    public function update(int $id, array $body, AdminApiContext $context): array
    {
        return $this->save($id, $body, $context);
    }

    /**
     * Creates a shopping world from a checked plan whose values are texts as they are stored, e.g. those of a file.
     *
     * @param Plan                                        $plan
     * @param callable(int, array<array-key, int>): mixed $complete adds what belongs to it, in the same transaction
     *
     * @return Saved
     */
    public function createPlanned(array $plan, AdminApiContext $context, callable $complete): array
    {
        [$after, $created] = $this->transactional(function () use ($plan, $context, $complete): array {
            [$id, $created] = $this->store(null, $plan, null, $context);
            // Of a former record with the same id
            $this->dropTranslations(self::TRANSLATION, [$id]);
            $complete($id, $created);

            return [$this->reader->raw($id), $created];
        });

        return $this->finish(null, $after, $created, array_column($this->components->all($context->getIdentity()->locale ?? null), null, 'id'));
    }

    /**
     * Copies a shopping world with everything that belongs to it, also what this class does not know. The copy is always
     * inactive. The copy of a landing page belongs to it, that of one for other devices to the same landing page.
     *
     * @param array<string, mixed> $body "name" and "devices" of the copy
     *
     * @return Saved
     */
    public function duplicate(int $id, array $body, AdminApiContext $context): array
    {
        // Before the transaction: its first plain read fixes the state for all later ones, which must be that after the lock
        $parentId = (int) $this->connection->fetchOne('SELECT parent_id FROM s_emotion WHERE id = ?', [$id]);
        $after = $this->transactional(function () use ($id, $parentId, $body, $context): array {
            $this->lockRows([$id, $parentId]);
            $source = $this->reader->raw($id, true);
            $stored = EmotionFormat::present($source)['settings'];
            $settings = ['active' => false] + self::copySettings($body, $stored) + $stored;
            if ($stored['landingPage'] === true) {
                $settings['parentId'] ??= $id;
            }
            $emotion = $this->newEmotion();
            $this->settings($emotion, $settings);
            // As stored: an empty text has another meaning than none
            $emotion->setCustomerStreamIds($source['emotion']['customer_stream_ids']);
            $emotion->setReplacement($source['emotion']['replacement']);
            $emotion->setAutofill($source['emotion']['autofill']);
            $now = new DateTime();
            $emotion->setCreateDate($now);
            $emotion->setModified($now);
            $user = $this->user($context);
            if ($user !== null) {
                $emotion->setUser($user);
            }
            $this->models->persist($emotion);
            $this->models->flush();
            $this->copyRows($emotion, $source);

            return $this->reader->raw((int) $emotion->getId());
        });
        $copyId = (int) $after['emotion']['id'];
        $warnings = $this->warnings->find($after, array_column($this->components->all($context->getIdentity()->locale ?? null), null, 'id'));
        $this->notify($copyId);
        $this->refresh->afterSave(null, $after);

        return ['id' => $copyId, 'created' => [], 'warnings' => $warnings];
    }

    /**
     * Writes a draft into the copy of the shopping world made for the preview: the stored state first, then the draft as
     * when saving. The shopping world itself stays as it is. There is one copy at most; it keeps its id and is always
     * inactive. Listeners of EVENT_SAVED are not called.
     *
     * @param array<string, mixed> $body
     *
     * @return Raw the copy
     */
    public function preview(int $id, array $body, string $secret, AdminApiContext $context): array
    {
        try {
            return $this->writePreview($id, $body, $secret, $context);
        } catch (UniqueConstraintViolationException) {
            // The Ext JS module, which does not wait for the lock, created the copy at the same moment
            return $this->writePreview($id, $body, $secret, $context);
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return Raw
     */
    private function writePreview(int $id, array $body, string $secret, AdminApiContext $context): array
    {
        $components = array_column($this->components->all($context->getIdentity()->locale ?? null), null, 'id');

        return $this->transactional(function () use ($id, $body, $secret, $components, $context): array {
            $source = $this->reader->raw($id, true);
            $plan = $this->input->check($body, $source, $components, $context);
            $previous = $this->reader->preview($id, true) ?? $this->newPreview($id);
            $copyId = (int) $previous['emotion']['id'];
            $copy = $this->load(Emotion::class, [$copyId])[$copyId] ?? throw ProblemException::notFound('Unknown shopping world.');
            $elementIds = array_map(static fn (array $row): int => (int) $row['id'], $previous['elements']);
            foreach ($this->load(Element::class, $elementIds) as $element) {
                $this->models->remove($element);
            }
            $this->dropTranslations(self::ELEMENT_TRANSLATION, $elementIds);
            $this->connection->delete(EmotionReader::ATTRIBUTE_TABLE, ['emotionID' => $copyId]);

            $stored = ['active' => false] + EmotionFormat::present($source)['settings'];
            $this->settings($copy, $stored);
            $copy->setPreviewSecret($secret);
            $now = new DateTime();
            $copy->setCreateDate($now);
            $copy->setModified($now);
            $user = $this->user($context);
            if ($user !== null) {
                $copy->setUser($user);
            }
            $this->models->flush();
            $this->dropMissing($copyId, $previous, $stored);
            $copies = $this->copyRows($copy, $source);

            // The columns were written past the model
            $copy = $this->load(Emotion::class, [$copyId])[$copyId];
            unset($plan['settings']['active']);
            $this->write($copy, $plan['settings'], self::planForCopy($plan, $copies), $this->reader->preview($id));

            return $this->reader->preview($id) ?? throw ProblemException::notFound('Unknown shopping world.');
        });
    }

    /**
     * An empty copy for the preview; everything else follows from the original.
     *
     * @return Raw
     */
    private function newPreview(int $id): array
    {
        $this->connection->executeStatement(
            'INSERT INTO s_emotion (preview_id, name, active, cell_spacing, cell_height, article_height, `rows`, show_listing, is_landingpage, seo_title, seo_keywords, seo_description)
             SELECT id, name, 0, cell_spacing, cell_height, article_height, `rows`, show_listing, is_landingpage, seo_title, seo_keywords, seo_description FROM s_emotion WHERE id = ?',
            [$id]
        );

        return $this->reader->preview($id) ?? throw ProblemException::notFound('Unknown shopping world.');
    }

    /**
     * What is to change in the original, for its copy. "copyOf" stays: the translations are copied from the original.
     *
     * @param Plan                                                      $plan
     * @param array{elements: array<int, int>, values: array<int, int>} $copies ids by id of the original
     *
     * @return Plan
     */
    private static function planForCopy(array $plan, array $copies): array
    {
        $plan['elements'] = array_map(static function (array $element) use ($copies): array {
            $element['id'] = $element['id'] !== null ? $copies['elements'][$element['id']] : null;
            $element['values'] = array_map(
                static fn (array $value): array => ['rowId' => $value['rowId'] !== null ? $copies['values'][$value['rowId']] : null] + $value,
                $element['values']
            );

            return $element;
        }, $plan['elements']);
        $plan['removed'] = array_map(static fn (int $id): int => $copies['elements'][$id], $plan['removed']);

        return $plan;
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return Saved
     */
    private function save(?int $id, array $body, AdminApiContext $context): array
    {
        $components = array_column($this->components->all($context->getIdentity()->locale ?? null), null, 'id');
        $isCleaned = $id === null && EmotionOldLinks::areToBeEmptied($body);
        $removed = [];
        if ($isCleaned) {
            ['body' => $body, 'removed' => $removed] = EmotionOldLinks::emptied($body, $components);
        }
        [$before, $after, $created] = $this->transactional(function () use ($id, $body, $components, $context, $isCleaned): array {
            $this->lock($id, $body);
            $before = null;
            if ($id !== null) {
                $before = $this->reader->raw($id, true);
                $body = ChangeGuard::check(EmotionFormat::fingerprint($before), $body, 'The shopping world was changed in the meantime.');
            }
            $plan = $this->input->check($body, $before, $components, $context, $isCleaned);
            [$emotionId, $created] = $this->store($id, $plan, $before, $context);

            return [$before, $this->reader->raw($emotionId), $created];
        });

        $saved = $this->finish($before, $after, $created, $components);
        foreach ($removed as $key => $links) {
            if (isset($created[$key])) {
                $saved['warnings'][] = ['code' => EmotionOldLinks::REMOVED, 'elementIds' => [$created[$key]], 'links' => $links];
            }
        }

        return $saved;
    }

    /**
     * After the transaction: warnings, listeners and caches.
     *
     * @param Raw|null                         $before
     * @param Raw                              $after
     * @param array<array-key, int>            $created
     * @param array<int, array<string, mixed>> $components by id
     *
     * @return Saved
     */
    private function finish(?array $before, array $after, array $created, array $components): array
    {
        $warnings = $this->warnings->find($after, $components);
        $emotionId = (int) $after['emotion']['id'];
        $this->notify($emotionId);
        $this->refresh->afterSave($before, $after);

        return ['id' => $emotionId, 'created' => $created, 'warnings' => $warnings];
    }

    /**
     * @param Plan     $plan
     * @param Raw|null $before null for a new shopping world
     *
     * @return array{int, array<array-key, int>} id of the shopping world, ids of the new elements by the keys of the client
     */
    private function store(?int $id, array $plan, ?array $before, AdminApiContext $context): array
    {
        $emotion = $id !== null ? $this->load(Emotion::class, [$id])[$id] ?? throw ProblemException::notFound('Unknown shopping world.') : $this->newEmotion();
        $now = new DateTime();
        $emotion->setModified($now);
        if ($id === null) {
            $emotion->setCreateDate($now);
        }
        if ($id === null || self::changesAnything($plan)) {
            // Whoever changed it last; nobody if it was an access key, otherwise the user before would count as the author
            $emotion->setUser($this->user($context));
        }
        $created = $this->write($emotion, $id === null ? $plan['settings'] + EmotionFormOptions::DEFAULTS : $plan['settings'], $plan, $before);

        return [(int) $emotion->getId(), $created];
    }

    /**
     * @param array<string, mixed> $settings
     * @param Plan                 $plan
     * @param Raw|null             $before   null for a new shopping world
     *
     * @return array<array-key, int> ids of the new elements by the keys of the client
     */
    private function write(Emotion $emotion, array $settings, array $plan, ?array $before): array
    {
        $this->settings($emotion, $settings);
        if ($plan['autofill'] !== null) {
            $emotion->setAutofill($plan['autofill'][0]);
        }
        $this->models->persist($emotion);
        $this->models->flush();
        $emotionId = (int) $emotion->getId();
        if ($before === null || $plan['attributes'] !== []) {
            // Also creates the row of the free text fields if none are sent
            $this->attributes->persist(EmotionReader::ATTRIBUTE_TABLE, $emotionId, $plan['attributes']);
        }
        $this->dropMissing($emotionId, $before, $plan['settings']);

        return $this->elements($emotion, $plan, $before);
    }

    /**
     * The landing page this one is to belong to is locked with it, so that nobody makes that one a child meanwhile. In
     * the order of the ids, because two requests in opposite directions would wait for each other.
     *
     * @param array<string, mixed> $body
     */
    private function lock(?int $id, array $body): void
    {
        $parentId = \is_array($body['settings'] ?? null) ? $body['settings']['parentId'] ?? null : null;
        if (\is_int($parentId)) {
            $this->lockRows([$parentId, (int) $id]);
        }
    }

    /**
     * @param list<int> $ids
     */
    private function lockRows(array $ids): void
    {
        $this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE id IN (?) ORDER BY id FOR UPDATE', [$ids], [ArrayParameterType::INTEGER]);
    }

    /**
     * Name and views of a copy.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $stored settings of the original
     *
     * @return array<string, mixed>
     */
    private static function copySettings(array $body, array $stored): array
    {
        $sent = array_intersect_key($body, ['name' => true, 'devices' => true]);
        $checked = EmotionSettings::check($sent, $stored, static fn (string $name, array $ids): array => []);
        $errors = array_map(static fn (string $name): array => ['field' => $name, 'code' => 'unknown'], array_map(strval(...), array_keys(array_diff_key($body, $sent))));
        foreach ($checked['errors'] as $error) {
            $errors[] = ['field' => substr($error['field'], \strlen('settings.')), 'code' => $error['code']];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $checked['values'] + (isset($sent['name']) ? [] : [
            'name' => rtrim(mb_substr((string) $stored['name'], 0, self::MAX_NAME - mb_strlen(self::COPY_SUFFIX))) . self::COPY_SUFFIX,
        ]);
    }

    /**
     * Everything that belongs to the original but the settings the model knows, for a copy without elements and free
     * text fields.
     *
     * @param Raw $source
     *
     * @return array{elements: array<int, int>, values: array<int, int>} ids of the copies by id of the original
     */
    private function copyRows(Emotion $copy, array $source): array
    {
        $id = (int) $source['emotion']['id'];
        $copyId = (int) $copy->getId();
        $this->copyColumns($source['emotion'], $copyId);
        foreach (self::ASSIGNMENTS as $name => [$table, $column]) {
            $this->copyMissing($table, $column, $source[$name], $copyId);
        }
        $this->copyTranslations(self::TRANSLATION, [$id => $copyId]);
        // Of a former record with the same id
        $this->dropTranslations(EmotionReader::ATTRIBUTE_TABLE, [$copyId]);
        if ($source['attributes'] !== []) {
            // With their translations
            $this->attributePersister->cloneAttribute(EmotionReader::ATTRIBUTE_TABLE, $id, $copyId);
        } else {
            $this->attributes->persist(EmotionReader::ATTRIBUTE_TABLE, $copyId, []);
        }
        $copies = $this->copyElements($copy, $source);
        $this->copyTranslations(self::ELEMENT_TRANSLATION, $copies['elements']);

        return $copies;
    }

    /**
     * Columns the model does not know, e.g. of plugins, and values it writes in another way.
     *
     * @param array<string, mixed> $source
     */
    private function copyColumns(array $source, int $copyId): void
    {
        $copy = (array) $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?', [$copyId]);
        $values = [];
        foreach (array_diff_key($source, array_flip(self::NOT_COPIED)) as $column => $value) {
            if (($value === null) !== ($copy[$column] === null) || (string) $value !== (string) $copy[$column]) {
                $values['`' . $column . '` = ?'] = $value;
            }
        }
        if ($values !== []) {
            $this->connection->executeStatement('UPDATE s_emotion SET ' . implode(', ', array_keys($values)) . ' WHERE id = ?', [...array_values($values), $copyId]);
        }
    }

    /**
     * Assignments to deleted categories and shops, which the models do not see. Without the last shop the copy would
     * appear in all of them.
     *
     * @param list<int> $ids of the original
     */
    private function copyMissing(string $table, string $column, array $ids, int $copyId): void
    {
        $copied = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT ' . $column . ' FROM ' . $table . ' WHERE emotion_id = ?', [$copyId]));
        foreach (array_diff($ids, $copied) as $id) {
            $this->connection->executeStatement('INSERT INTO ' . $table . ' (emotion_id, ' . $column . ') VALUES (?, ?)', [$copyId, $id]);
        }
    }

    /**
     * Every row of the elements, also values of fields and views nobody knows here.
     *
     * @param Raw $source
     *
     * @return array{elements: array<int, int>, values: array<int, int>} ids of the copies by id of the original
     */
    private function copyElements(Emotion $emotion, array $source): array
    {
        $elements = [];
        foreach ($source['elements'] as $row) {
            $element = new Element();
            $element->setEmotion($emotion);
            $element->setComponent($this->reference(Component::class, (int) $row['componentID']));
            $element->setCssClass($row['css_class']);
            self::place($element, EmotionFormat::position($row));
            $this->models->persist($element);
            $elements[(int) $row['id']] = $element;
        }
        foreach ($source['viewports'] as $row) {
            $position = EmotionFormat::view($row);
            $view = new ElementViewport();
            $view->setElement($elements[(int) $row['elementID']]);
            $view->setEmotion($emotion);
            $view->setAlias((string) $row['alias']);
            self::place($view, $position);
            $view->setVisible($position['visible']);
            $this->models->persist($view);
        }
        $values = [];
        foreach ($source['values'] as $row) {
            $text = \is_scalar($row['value']) ? (string) $row['value'] : null;
            $isJson = $source['fields'][(int) $row['fieldID']]['json'] ?? false;
            $value = new Data();
            $value->setElement($elements[(int) $row['elementID']]);
            $value->setEmotion($emotion);
            $value->setComponent($this->reference(Component::class, (int) $row['componentID']));
            $value->setField($this->reference(Field::class, (int) $row['fieldID']));
            // Sliders of the shop break on an empty text
            $value->setValue($isJson && EmotionValues::present($text, true)['value'] === null ? '[]' : $text);
            $this->models->persist($value);
            $values[(int) $row['id']] = $value;
        }
        $this->models->flush();

        return [
            'elements' => array_map(static fn (Element $element): int => (int) $element->getId(), $elements),
            'values' => array_map(static fn (Data $value): int => (int) $value->getId(), $values),
        ];
    }

    /**
     * An access key is no user.
     */
    private function user(AdminApiContext $context): ?User
    {
        $userId = $context->getIntegrationTokenId() === null ? (int) ($context->getIdentity()->id ?? 0) : 0;

        return $userId > 0 ? $this->models->find(User::class, $userId) : null;
    }

    private function newEmotion(): Emotion
    {
        $emotion = new Emotion();
        // Columns without a preset
        $emotion->setSeoTitle('');
        $emotion->setSeoKeywords('');
        $emotion->setSeoDescription('');

        return $emotion;
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function settings(Emotion $emotion, array $settings): void
    {
        foreach ($settings as $name => $value) {
            match ($name) {
                'name' => $emotion->setName($value),
                'active' => $emotion->setActive($value),
                'position' => $emotion->setPosition($value),
                'landingPage' => $emotion->setIsLandingPage($value),
                'parentId' => $emotion->setParentId($value),
                'categoryIds' => $this->assign($emotion->getCategories(), Category::class, $value),
                'shopIds' => $this->assign($emotion->getShops(), Shop::class, $value),
                'showListing' => $emotion->setShowListing($value),
                'listingVisibility' => $emotion->setListingVisibility($value),
                'validFrom' => $emotion->setValidFrom($value),
                'validTo' => $emotion->setValidTo($value),
                'devices' => $emotion->setDevice(implode(',', $value)),
                'customerStreamIds' => $emotion->setCustomerStreamIds(EmotionSettings::column($value)),
                'replacementIds' => $emotion->setReplacement(EmotionSettings::column($value)),
                'seoTitle' => $emotion->setSeoTitle($value),
                'seoKeywords' => $emotion->setSeoKeywords($value),
                'seoDescription' => $emotion->setSeoDescription($value),
                'mode' => $emotion->setMode($value),
                'templateId' => $emotion->setTemplate($value !== null ? $this->models->find(Template::class, $value) : null),
                'fullscreen' => $emotion->setFullscreen($value),
                'cols' => $emotion->setCols($value),
                'rows' => $emotion->setRows($value),
                'cellSpacing' => $emotion->setCellSpacing($value),
                'cellHeight' => $emotion->setCellHeight($value),
                'articleHeight' => $emotion->setArticleHeight($value),
                default => null,
            };
        }
    }

    /**
     * Rows of the assignment that stay keep their id.
     *
     * @param Collection<int, ModelEntity> $current
     * @param class-string<ModelEntity>    $class
     * @param list<int>                    $ids
     */
    private function assign(Collection $current, string $class, array $ids): void
    {
        $missing = array_fill_keys($ids, true);
        foreach ($current->toArray() as $record) {
            $id = (int) $this->models->getUnitOfWork()->getSingleIdentifierValue($record);
            if (!isset($missing[$id])) {
                $current->removeElement($record);
            }
            unset($missing[$id]);
        }
        foreach (array_keys($missing) as $id) {
            $record = $this->models->find($class, $id);
            // Without one the id is the stored one of a deleted record, whose row stays
            if ($record !== null) {
                $current->add($record);
            }
        }
    }

    /**
     * Assignments to deleted categories and shops that are not wanted any more; the models do not see them.
     *
     * @param Raw|null             $before
     * @param array<string, mixed> $settings
     */
    private function dropMissing(int $id, ?array $before, array $settings): void
    {
        foreach (self::ASSIGNMENTS as $name => [$table, $column]) {
            $removed = $before !== null && isset($settings[$name]) ? array_values(array_diff($before[$name], $settings[$name])) : [];
            if ($removed !== []) {
                $this->connection->executeStatement('DELETE FROM ' . $table . ' WHERE emotion_id = ? AND ' . $column . ' IN (?)', [$id, $removed], [1 => ArrayParameterType::INTEGER]);
            }
        }
    }

    /**
     * @param Plan     $plan
     * @param Raw|null $before
     *
     * @return array<array-key, int> ids of the new elements by the keys of the client
     */
    private function elements(Emotion $emotion, array $plan, ?array $before): array
    {
        $changed = array_filter($plan['elements'], self::changesElement(...));
        $elements = $this->load(Element::class, [...array_filter(array_column($changed, 'id')), ...$plan['removed']]);
        $stored = [];
        foreach ($before['viewports'] ?? [] as $row) {
            $stored[(int) $row['elementID']][] = ['id' => (int) $row['id'], 'alias' => (string) $row['alias'], 'view' => EmotionFormat::view($row)];
        }
        $viewRows = [];
        $usedValues = [];
        foreach ($changed as $index => $element) {
            $viewRows[$index] = EmotionGrid::viewRows($stored[(int) $element['id']] ?? [], $element['viewports']);
            $usedValues = [...$usedValues, ...array_column($element['values'], 'rowId')];
        }
        $views = $this->load(ElementViewport::class, array_column(array_merge(...$viewRows), 'id'));
        $values = $this->load(Data::class, $usedValues);

        $new = [];
        foreach ($changed as $index => $item) {
            $id = $item['id'];
            $component = $this->reference(Component::class, $item['componentId']);
            $element = $id !== null ? $elements[$id] ?? throw ProblemException::notFound('Unknown element.') : new Element();
            if ($id === null) {
                $element->setEmotion($emotion);
                $element->setComponent($component);
                $new[] = ['key' => (string) $item['key'], 'copyOf' => $item['copyOf'], 'element' => $element];
            }
            if ($item['cssClass'] !== null) {
                $element->setCssClass($item['cssClass'][0]);
            }
            if ($item['position'] !== null) {
                self::place($element, $item['position']);
            }
            $this->models->persist($element);
            foreach ($viewRows[$index] as ['id' => $rowId, 'alias' => $alias, 'view' => $position]) {
                $view = $views[$rowId ?? 0] ?? new ElementViewport();
                $view->setElement($element);
                // Copies of the Ext JS backend carry the number of the original here
                $view->setEmotion($emotion);
                $view->setAlias($alias);
                self::place($view, $position);
                $view->setVisible($position['visible']);
                $this->models->persist($view);
            }
            foreach ($item['values'] as $row) {
                $value = $values[$row['rowId'] ?? 0] ?? new Data();
                $value->setElement($element);
                $value->setEmotion($emotion);
                $value->setComponent($component);
                $value->setField($this->reference(Field::class, $row['fieldId']));
                $value->setValue($row['text']);
                $this->models->persist($value);
            }
        }
        foreach ($plan['removed'] as $id) {
            if (isset($elements[$id])) {
                // With its views and values
                $this->models->remove($elements[$id]);
            }
        }
        $this->models->flush();

        $created = [];
        foreach ($new as ['key' => $key, 'element' => $element]) {
            $created[$key] = (int) $element->getId();
        }
        // Of a former element with the same id
        $this->dropTranslations(self::ELEMENT_TRANSLATION, array_values($created));
        foreach ($new as ['key' => $key, 'copyOf' => $copyOf]) {
            if ($copyOf !== null) {
                $this->copyTranslation(self::ELEMENT_TRANSLATION, $copyOf, $created[$key]);
            }
        }
        $this->dropTranslations(self::ELEMENT_TRANSLATION, $plan['removed']);

        return $created;
    }

    /**
     * @param array<int, int> $copies ids of new records by id of the original
     */
    private function copyTranslations(string $type, array $copies): void
    {
        // Of a former record with the same id
        $this->dropTranslations($type, array_values($copies));
        foreach ($copies as $id => $copyId) {
            $this->copyTranslation($type, $id, $copyId);
        }
    }

    private function copyTranslation(string $type, int $id, int $copyId): void
    {
        $this->connection->executeStatement(
            'INSERT INTO s_core_translations (objecttype, objectdata, objectkey, objectlanguage, dirty)
             SELECT objecttype, objectdata, ?, objectlanguage, dirty FROM s_core_translations WHERE objecttype = ? AND objectkey = ?',
            [$copyId, $type, $id]
        );
    }

    /**
     * @param list<int> $ids
     */
    private function dropTranslations(string $type, array $ids): void
    {
        if ($ids !== []) {
            $this->connection->executeStatement(
                'DELETE FROM s_core_translations WHERE objecttype = ? AND objectkey IN (?)',
                [$type, $ids],
                [1 => ArrayParameterType::INTEGER]
            );
        }
    }

    /**
     * @param Rect|View $position
     */
    private static function place(Element|ElementViewport $target, array $position): void
    {
        $target->setStartRow($position['startRow']);
        $target->setStartCol($position['startCol']);
        $target->setEndRow($position['endRow']);
        $target->setEndCol($position['endCol']);
    }

    /**
     * @param Plan $plan
     */
    private static function changesAnything(array $plan): bool
    {
        return $plan['settings'] !== [] || $plan['autofill'] !== null || $plan['attributes'] !== [] || $plan['removed'] !== [] || array_filter($plan['elements'], self::changesElement(...)) !== [];
    }

    /**
     * @param ElementPlan $element
     */
    private static function changesElement(array $element): bool
    {
        return $element['id'] === null || $element['cssClass'] !== null || $element['position'] !== null || $element['viewports'] !== [] || $element['values'] !== [];
    }

    /**
     * Models with the state of the database, also if they were loaded before the lock.
     *
     * @template T of ModelEntity
     *
     * @param class-string<T>            $class
     * @param array<array-key, int|null> $ids
     *
     * @return array<int, T> by id
     */
    private function load(string $class, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        $loaded = [];
        if ($ids !== []) {
            $query = $this->models->createQuery('SELECT m FROM ' . $class . ' m WHERE m.id IN (:ids)')->setParameter('ids', $ids, ArrayParameterType::INTEGER);
            /** @var T $model */
            foreach ($query->setHint(Query::HINT_REFRESH, true)->getResult() as $model) {
                $loaded[(int) $this->models->getUnitOfWork()->getSingleIdentifierValue($model)] = $model;
            }
        }

        return $loaded;
    }

    /**
     * Also of a record that does not exist any more: copies keep the values of a plugin that was removed.
     *
     * @template T of ModelEntity
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function reference(string $class, int $id): ModelEntity
    {
        return $this->models->getReference($class, $id) ?? throw ProblemException::notFound('Unknown record.');
    }

    /**
     * For plugins that react to shopping worlds; the change is saved, an error of theirs must not look like a failure.
     */
    private function notify(int $id): void
    {
        try {
            $this->events->notify(self::EVENT_SAVED, ['emotionId' => $id]);
        } catch (Throwable $exception) {
            $this->logger->error('A listener failed after a shopping world was saved.', ['emotionId' => $id, 'exception' => $exception::class]);
        }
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

            return $result;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }
}
