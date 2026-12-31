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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shop\PageAddresses;
use Shopware\Components\Model\ModelManager;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Reads a whole shopping world with its elements. Copies made for the preview (preview_id) are not shopping worlds of
 * their own and are not found.
 *
 * @phpstan-import-type Raw from EmotionFormat
 */
final class EmotionReader
{
    public const ATTRIBUTE_TABLE = 's_emotion_attributes';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Enlight_Event_EventManager $events,
        private readonly AttributeForm $attributeForm,
        private readonly MediaLibrary $media,
    ) {
    }

    /**
     * The stored rows. With $lock no other request changes the shopping world until the end of the transaction.
     *
     * @return Raw
     */
    public function raw(int $id, bool $lock = false): array
    {
        $emotion = $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ? AND preview_id IS NULL' . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($emotion === false) {
            throw ProblemException::notFound('Unknown shopping world.');
        }

        return $this->rows($emotion);
    }

    /**
     * The stored rows of the copy made for the preview, null without one.
     *
     * @return Raw|null
     */
    public function preview(int $originalId, bool $lock = false): ?array
    {
        // First without a lock: locking a gap would make requests for other shopping worlds wait for each other
        $id = $this->connection->fetchOne('SELECT id FROM s_emotion WHERE preview_id = ?', [$originalId]);
        $emotion = $id === false ? false : $this->connection->fetchAssociative('SELECT * FROM s_emotion WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $emotion !== false ? $this->rows($emotion) : null;
    }

    /**
     * The whole shopping world in the format of the API. One transaction, so that "changed" and everything else come
     * from the same state even if someone saves meanwhile.
     *
     * @return array<string, mixed>
     */
    public function detail(int $id, Request $request, AdminApiContext $context): array
    {
        $this->connection->beginTransaction();
        try {
            $detail = $this->read($id, $request, $context);
            $this->connection->commit();

            return $detail;
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }

    /**
     * Form fields of elements (x_type) whose value is the path of a medium.
     *
     * @return list<string>
     */
    public function mediaTypes(): array
    {
        $types = new ArrayCollection(['mediaselectionfield', 'mediatextfield', 'mediafield']);
        // Plugins name the form fields of their elements that contain media, as for the Ext JS backend
        $types = $this->events->collect('Shopware_Plugin_Collect_MediaXTypes', $types)->toArray();

        return array_values(array_filter($types, \is_string(...)));
    }

    /**
     * Media by the stored path; media that do not exist are missing.
     *
     * @param list<string> $paths
     *
     * @return array<string, array<string, mixed>>
     */
    public function media(array $paths): array
    {
        return array_map(
            static fn (array $medium): array => [
                'id' => $medium['mediaId'],
                'name' => $medium['name'],
                'url' => $medium['url'],
                'path' => $medium['path'],
                'thumbnail' => $medium['previewPath'],
                'width' => $medium['width'],
                'height' => $medium['height'],
            ],
            $this->media->byPaths($paths)
        );
    }

    /**
     * @param array<string, mixed> $emotion
     *
     * @return Raw
     */
    private function rows(array $emotion): array
    {
        $id = (int) $emotion['id'];
        $elements = $this->connection->fetchAllAssociative('SELECT * FROM s_emotion_element WHERE emotionID = ? ORDER BY id', [$id]);
        $elementIds = array_map(static fn (array $row): int => (int) $row['id'], $elements);
        // By the element: the shop reads them that way, the column emotionID of the children can be outdated
        $children = fn (string $table): array => $elementIds === [] ? [] : $this->connection->fetchAllAssociative(
            'SELECT * FROM ' . $table . ' WHERE elementID IN (?) ORDER BY id',
            [$elementIds],
            [ArrayParameterType::INTEGER]
        );
        $values = $children('s_emotion_element_value');
        $attributes = $this->connection->fetchAssociative('SELECT * FROM ' . self::ATTRIBUTE_TABLE . ' WHERE emotionID = ?', [$id]);

        return [
            'emotion' => $emotion,
            'elements' => $elements,
            'viewports' => $children('s_emotion_element_viewports'),
            'values' => $values,
            'categoryIds' => $this->ids('SELECT DISTINCT category_id FROM s_emotion_categories WHERE emotion_id = ? ORDER BY category_id', $id),
            'shopIds' => $this->ids('SELECT DISTINCT shop_id FROM s_emotion_shops WHERE emotion_id = ? ORDER BY shop_id', $id),
            'attributes' => $attributes !== false ? $attributes : [],
            'xTypes' => $this->xTypes(array_column($elements, 'componentID')),
            'fields' => $this->fields(array_column($values, 'fieldID')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function read(int $id, Request $request, AdminApiContext $context): array
    {
        $raw = $this->raw($id);
        $presented = EmotionFormat::present($raw, $this->translatedShops(array_map(static fn (array $row): int => (int) $row['id'], $raw['elements'])));
        $elements = $presented['elements'];
        unset($presented['elements']);
        $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return $presented + [
            'modifiedBy' => $this->modifiedBy($raw['emotion']['userID'], $context),
            'attributes' => (object) $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $fields),
            'elements' => $elements,
            'children' => $this->children($id),
            'addresses' => $this->addresses($raw['emotion'], $request),
            'media' => (object) $this->media(EmotionFormat::mediaPaths($raw, $this->mediaTypes())),
        ];
    }

    /**
     * Who changed it last; null if nobody knows (an access key, a deleted user) or the user may not see names of others.
     *
     * @return array{name: string, self: bool}|null
     */
    private function modifiedBy(mixed $userId, AdminApiContext $context): ?array
    {
        $userId = (int) $userId;
        $self = $userId > 0 && RunUsers::of($context)['userId'] === $userId;
        if ($userId <= 0 || (!$self && !$context->isAllowed('usermanager', 'read') && !$context->isAllowed('log', 'read'))) {
            return null;
        }
        $row = $this->connection->fetchAssociative('SELECT name, username FROM s_core_auth WHERE id = ?', [$userId]);

        return $row !== false ? ['name' => trim((string) $row['name']) !== '' ? trim((string) $row['name']) : (string) $row['username'], 'self' => $self] : null;
    }

    /**
     * Landing pages for other devices that belong to this one.
     *
     * @return list<array{id: int, name: string, devices: list<int>, active: bool}>
     */
    private function children(int $id): array
    {
        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'devices' => EmotionFormat::numbers($row['device']),
                'active' => (bool) $row['active'],
            ],
            $this->connection->fetchAllAssociative('SELECT id, name, device, active FROM s_emotion WHERE parent_id = ? AND preview_id IS NULL ORDER BY position, id', [$id])
        );
    }

    /**
     * Address of a landing page per shop. A landing page for other devices appears at the address of its master, and
     * the shop shows none if the master is inactive or has no shop.
     *
     * @param array<string, mixed> $row
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    private function addresses(array $row, Request $request): array
    {
        if ((int) $row['is_landingpage'] !== 1) {
            return [];
        }
        $id = (int) $row['parent_id'] ?: (int) $row['id'];
        if ($this->connection->fetchOne('SELECT 1 FROM s_emotion WHERE id = ? AND active = 1 AND is_landingpage = 1 AND preview_id IS NULL', [$id]) === false) {
            return [];
        }
        $shopIds = $this->ids('SELECT DISTINCT shop_id FROM s_emotion_shops WHERE emotion_id = ? ORDER BY shop_id', $id);

        // Without a shop the landing page is nowhere; PageAddresses would take that for every shop
        return $shopIds === [] ? [] : (new PageAddresses($this->connection, $this->models))
            ->find('sViewport=campaign&emotionId=' . $id, 'campaign/index/emotionId/' . $id, $shopIds, $request->getSchemeAndHttpHost());
    }

    /**
     * @param list<int> $elementIds
     *
     * @return array<int, list<int>> shops with a translation by id of the element
     */
    private function translatedShops(array $elementIds): array
    {
        $shops = [];
        if ($elementIds !== []) {
            foreach ($this->connection->fetchAllAssociative(
                "SELECT t.objectkey, s.id AS shop_id FROM s_core_translations t INNER JOIN s_core_shops s ON s.id = t.objectlanguage
                 WHERE t.objecttype = 'emotionElement' AND t.objectkey IN (?) AND t.objectdata NOT IN ('', 'a:0:{}') ORDER BY s.id",
                [$elementIds],
                [ArrayParameterType::INTEGER]
            ) as $row) {
                $shops[(int) $row['objectkey']][] = (int) $row['shop_id'];
            }
        }

        return array_map(static fn (array $ids): array => array_values(array_unique($ids)), $shops);
    }

    /**
     * @param list<mixed> $ids
     *
     * @return array<int, array{name: string, xType: string, json: bool, position: int|null}>
     */
    private function fields(array $ids): array
    {
        $fields = [];
        foreach ($ids === [] ? [] : $this->connection->fetchAllAssociative(
            'SELECT id, name, x_type, value_type, `position` FROM s_library_component_field WHERE id IN (?)',
            [array_map(intval(...), array_unique($ids))],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $fields[(int) $row['id']] = [
                'name' => (string) $row['name'],
                'xType' => (string) $row['x_type'],
                'json' => EmotionValues::isJson((string) $row['value_type']),
                'position' => $row['position'] !== null ? (int) $row['position'] : null,
            ];
        }

        return $fields;
    }

    /**
     * @param list<mixed> $ids
     *
     * @return array<int, string> by id of the component
     */
    private function xTypes(array $ids): array
    {
        $types = [];
        foreach ($ids === [] ? [] : $this->connection->fetchAllKeyValue(
            'SELECT id, x_type FROM s_library_component WHERE id IN (?)',
            [array_map(intval(...), array_unique($ids))],
            [ArrayParameterType::INTEGER]
        ) as $id => $xType) {
            $types[(int) $id] = (string) $xType;
        }

        return $types;
    }

    /**
     * @return list<int>
     */
    private function ids(string $sql, int $id): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn($sql, [$id]));
    }
}
