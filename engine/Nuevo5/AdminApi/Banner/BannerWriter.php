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

namespace Nuevo5\AdminApi\Banner;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Banner\Banner;
use Shopware\Models\Media\Media;
use Throwable;

/**
 * Saves and deletes banners through the model, so the Doctrine events of plugins run as before. After the commit the
 * pages of the category, before and after the change, are created again.
 *
 * @phpstan-import-type Values from BannerInput
 */
class BannerWriter
{
    /**
     * Above all shops; no customer sees it
     */
    private const ROOT_CATEGORY = 1;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly BannerDetails $details,
        private readonly MediaLibrary $media,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @param int|null             $id   null for a new banner
     * @param array<string, mixed> $body
     *
     * @return int id of the banner
     */
    public function save(?int $id, array $body, AdminApiContext $context): int
    {
        $categories = [];
        $this->connection->beginTransaction();
        try {
            $id = $this->write($id, $body, $context, $categories);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
        $this->refresh($categories);

        return $id;
    }

    /**
     * Deletes banners with their free text fields, views and clicks.
     *
     * @param list<int> $ids
     *
     * @return array{deleted: list<int>, notFound: list<int>}
     */
    public function delete(array $ids): array
    {
        $result = ['deleted' => [], 'notFound' => []];
        $categories = [];
        try {
            foreach ($ids as $id) {
                $this->connection->beginTransaction();
                try {
                    $category = $this->connection->fetchOne('SELECT categoryID FROM s_emarketing_banners WHERE id = ? FOR UPDATE', [$id]);
                    $banner = $category !== false ? $this->models->find(Banner::class, $id) : null;
                    if ($banner instanceof Banner) {
                        $this->models->remove($banner);
                        $this->models->flush();
                        $this->connection->delete('s_emarketing_banners_statistics', ['bannerID' => $id]);
                    }
                    $this->connection->commit();
                } catch (Throwable $exception) {
                    $this->connection->rollBack();
                    $this->models->clear();
                    throw $exception;
                }
                if ($banner instanceof Banner) {
                    $result['deleted'][] = $id;
                    $categories[] = (int) $category;
                } else {
                    $result['notFound'][] = $id;
                }
            }
        } finally {
            $this->refresh($categories);
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $body
     * @param list<int>            $categories pages to create again
     */
    private function write(?int $id, array $body, AdminApiContext $context, array &$categories): int
    {
        $stored = null;
        if ($id !== null) {
            $row = $this->connection->fetchAssociative('SELECT * FROM s_emarketing_banners WHERE id = ? FOR UPDATE', [$id]);
            if ($row === false) {
                throw ProblemException::notFound('Unknown banner.');
            }
            $body = ChangeGuard::check($this->details->fingerprint($row), $body, 'The banner was changed in the meantime.');
            $stored = BannerDetails::fields($row);
            // Values of older modules stay valid until they are changed
            $body = array_filter($body, static fn (mixed $value, string $name): bool => !\array_key_exists($name, $stored) || $value !== $stored[$name], ARRAY_FILTER_USE_BOTH);
        }
        ['values' => $values, 'attributes' => $input, 'errors' => $errors] = BannerInput::check($body, $id === null);
        $attributes = $this->attributes->validate($this->details->attributeFields($context), $input, 'attributes.', BannerDetails::ATTRIBUTES, $id ?? 0, $context);
        $errors = [...$errors, ...$attributes['errors']];

        $from = \array_key_exists('validFrom', $values) ? $values['validFrom'] : $stored['validFrom'] ?? null;
        $to = \array_key_exists('validTo', $values) ? $values['validTo'] : $stored['validTo'] ?? null;
        if ((isset($values['validFrom']) || isset($values['validTo'])) && $from !== null && $to !== null && $to <= $from) {
            $errors[] = ['field' => 'validTo', 'code' => 'before_start'];
        }
        if (isset($values['categoryId']) && ($values['categoryId'] === self::ROOT_CATEGORY || $this->connection->fetchOne('SELECT 1 FROM s_categories WHERE id = ?', [$values['categoryId']]) === false)) {
            $errors[] = ['field' => 'categoryId', 'code' => 'not_found'];
        }
        if (isset($values['image']) && !\in_array('image', array_column($errors, 'field'), true)) {
            $medium = $this->media->byPaths([$values['image']])[$values['image']] ?? null;
            if ($medium === null || $medium['file'] === null || $medium['albumId'] === MediaLibrary::TRASH_ALBUM_ID) {
                $errors[] = ['field' => 'image', 'code' => 'not_found'];
            } elseif ($medium['type'] !== Media::TYPE_IMAGE) {
                $errors[] = ['field' => 'image', 'code' => 'not_image'];
            } else {
                $values['image'] = $medium['file'];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $banner = $id !== null ? $this->models->find(Banner::class, $id) : new Banner();
        if (!$banner instanceof Banner) {
            throw ProblemException::notFound('Unknown banner.');
        }
        if ($id !== null) {
            $this->models->refresh($banner);
        } else {
            $values += ['link' => null, 'linkTarget' => BannerInput::SAME_WINDOW, 'validFrom' => null, 'validTo' => null];
        }
        self::fill($banner, $values);
        $this->models->persist($banner);
        $this->models->flush();
        $id = (int) $banner->getId();
        $this->models->detach($banner);
        if ($attributes['values'] !== []) {
            $this->attributes->persist(BannerDetails::ATTRIBUTES, $id, $attributes['values']);
        }
        array_push($categories, (int) ($stored['categoryId'] ?? 0), (int) ($values['categoryId'] ?? 0));

        return $id;
    }

    /**
     * @param Values $values
     */
    private static function fill(Banner $banner, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'description' => $banner->setDescription((string) $value),
                'categoryId' => $banner->setCategoryId($value),
                'image' => $banner->setImage((string) $value),
                'link' => $banner->setLink((string) $value),
                'linkTarget' => $banner->setLinkTarget($value),
                'validFrom' => $banner->setValidFrom((string) $value),
                'validTo' => $banner->setValidTo((string) $value),
            };
        }
    }

    /**
     * @param list<int> $categories
     */
    private function refresh(array $categories): void
    {
        foreach (array_unique($categories) as $id) {
            if ($id > 0) {
                $this->refresh->category($id);
            }
        }
    }
}
