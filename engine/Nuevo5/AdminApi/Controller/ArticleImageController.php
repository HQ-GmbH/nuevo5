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

use Closure;
use DateTime;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleImageInput;
use Nuevo5\AdminApi\Form\UploadContentType;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionIsBlacklistedException;
use Shopware\Bundle\MediaBundle\Exception\MediaFileExtensionNotAllowedException;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Components\Api\Resource\Variant as VariantResource;
use Shopware\Components\Thumbnail\Manager as ThumbnailManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Configurator\Option;
use Shopware\Models\Article\Image;
use Shopware\Models\Article\Repository as ArticleRepository;
use Shopware\Models\Media\Album;
use Shopware\Models\Media\Media;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Images of an article (step C3c5, docs/BACKEND-ARCHITEKTUR.md), as the tab "Bilder" of the Ext JS article module:
 * images in the order of the shop, preview image ("Hauptbild"), description (alternative text in the shop), removing
 * an image from the article (the medium stays in the media manager), assignment to variants through rules of
 * configurator options, uploading into the album "Artikel" and choosing media of the media manager.
 *
 * Uploads go through the media model of the core like the media manager of the Ext JS backend
 * (MediaManager::uploadAction): the same lists of allowed and forbidden file extensions, the upload limit of PHP, the
 * album "Artikel" (-1) and the thumbnails of the core (thumbnail manager with the sizes of the album). Only media of
 * the type "image" become article images here; the Ext JS module also accepted other types (e.g. SVG or PDF), which
 * the shop cannot show as article images. Unlike there, the content of an upload must fit its extension
 * (UploadContentType, decided 19.12.2026).
 *
 * Saving goes through the article resource of the REST API (order, preview image, description, new images) and the
 * Doctrine models (removing images, rules for variants as Article::saveMediaMappingAction; the variant images are then
 * created by the resource, Article::generateVariantImages). A missing alternative text is a hint, not an error
 * (decided 19.12.2026, R5): "imageWarnings" lists the images without one.
 *
 * Privileges: reading "article" / "read", saving "article" / "save" as the Ext JS module; choosing media
 * "mediamanager" / "read" and uploading "mediamanager" / "upload", as the media manager the Ext JS module opens.
 */
final class ArticleImageController
{
    public const MEDIA_LIMIT = 50;

    public const MAX_MEDIA_LIMIT = 100;

    /**
     * Album "Artikel" of the media manager, where the Ext JS module uploads article images.
     */
    public const ARTICLE_ALBUM_ID = -1;

    /**
     * Album "Dateien" of the media manager, for downloads of an article (C3c8).
     */
    public const FILES_ALBUM_ID = -6;

    /**
     * Album "Papierkorb" (trash) of the media manager; its files are not offered for downloads.
     */
    public const TRASH_ALBUM_ID = -13;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * @param Closure(): ArticleResource       $articles
     * @param Closure(): VariantResource       $variants
     * @param Closure(): MediaServiceInterface $mediaService
     * @param Closure(): ThumbnailManager      $thumbnails
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $articles,
        private readonly Closure $variants,
        private readonly Closure $mediaService,
        private readonly Closure $thumbnails,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/images', methods: ['GET'], name: 'articles.images', acl: 'article:read', requirements: self::ID)]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Replaces the images of an article: all images in the order of the shop, existing ones with "id", new ones with
     * "mediaId". Images not sent are removed from the article (not from the media manager). "changed" as for
     * PUT /v1/articles/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/images', methods: ['PUT'], name: 'articles.images.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = ArticleChangeGuard::check($this->connection, $id, JsonBody::decode($request));
        foreach (array_keys($body) as $name) {
            if ($name !== 'images') {
                throw ProblemException::invalidFields([['field' => (string) $name, 'code' => 'unknown']]);
            }
        }
        $checked = ArticleImageInput::check($body['images'] ?? null);
        $images = $checked['images'];
        $errors = array_merge($checked['errors'], $this->checkReferences($id, $images));
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $main = ArticleImageInput::mainIndex($images);
        $params = [];
        foreach ($images as $index => $image) {
            $entry = ['position' => $index + 1, 'main' => $index === $main ? 1 : 2, 'description' => $image['description']];
            if ($image['id'] !== null) {
                $entry['id'] = $image['id'];
            } else {
                $entry['mediaId'] = $image['mediaId'];
            }
            $params[] = $entry;
        }
        $keep = array_values(array_filter(array_column($images, 'id'), static fn (?int $imageId): bool => $imageId !== null));

        $resource = ($this->articles)();
        $manager = $resource->getManager();
        $this->connection->beginTransaction();
        try {
            $article = $manager->find(Article::class, $id);
            if (!$article instanceof Article) {
                throw ProblemException::notFound('Unknown article.');
            }
            // Removed through the collection of the model: orphan removal deletes the variant images, the rules and
            // the free text fields of the image with it; the medium stays
            foreach ($article->getImages()->toArray() as $image) {
                if ($image instanceof Image && !\in_array((int) $image->getId(), $keep, true)) {
                    $article->getImages()->removeElement($image);
                }
            }
            $resource->update($id, ['images' => $params, 'changed' => new DateTime()]);
            $manager->clear();

            $mappings = [];
            foreach ($images as $index => $image) {
                if ($image['mappings'] !== null) {
                    $mappings[$index + 1] = $image['mappings'];
                }
            }
            if ($mappings !== []) {
                $this->saveMappings($id, $mappings);
            }
            $this->connection->commit();
        } catch (NotFoundException) {
            $this->connection->rollBack();
            $manager->clear();
            throw ProblemException::notFound('Unknown article.');
        } catch (ValidationException|CustomValidationException $exception) {
            $this->connection->rollBack();
            $manager->clear();
            throw new ProblemException(422, 'Unprocessable Content', 'The images cannot be saved: ' . $exception->getMessage());
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $manager->clear();
            throw $exception;
        }
        $manager->clear();

        return $this->load($id, $context);
    }

    /**
     * Image media of the media manager to choose from, newest first; "q" searches the name, "albumId" limits to one
     * album (-1 is the album "Artikel"). "albums" lists the albums for the choice. "type=any" lists files of every
     * type without the trash, for the downloads of an article (C3c8).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/media', methods: ['GET'], name: 'articles.media', acl: 'mediamanager:read', query: ['albumId', 'limit', 'page', 'q', 'type'])]
    public function media(Request $request, AdminApiContext $context): array
    {
        $limit = self::queryInt($request, 'limit', self::MEDIA_LIMIT, 1, self::MAX_MEDIA_LIMIT);
        $page = self::queryInt($request, 'page', 1, 1, 100000);
        $search = $request->query->get('q');
        if ($search !== null && (!\is_string($search) || mb_strlen($search) > 100)) {
            throw ProblemException::badRequest('"q" must be text of at most 100 characters.');
        }
        $album = $request->query->get('albumId');
        if ($album !== null && (!\is_string($album) || preg_match('/^-?\d{1,10}$/', $album) !== 1)) {
            throw ProblemException::badRequest('"albumId" must be a whole number.');
        }

        $type = $request->query->get('type', 'image');
        if ($type !== 'image' && $type !== 'any') {
            throw ProblemException::badRequest('"type" must be "image" or "any".');
        }

        if ($type === 'image') {
            $where = 'm.type = :type';
            $params = ['type' => Media::TYPE_IMAGE];
        } else {
            $where = 'm.albumID <> :trash';
            $params = ['trash' => self::TRASH_ALBUM_ID];
        }
        if (\is_string($search) && trim($search) !== '') {
            $where .= ' AND m.name LIKE :search';
            $params['search'] = '%' . addcslashes(trim($search), '%_\\') . '%';
        }
        if ($album !== null) {
            $where .= ' AND m.albumID = :album';
            $params['album'] = (int) $album;
        }
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_media m WHERE ' . $where, $params);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.id, m.name, m.extension, m.path, m.type, m.width, m.height, m.albumID, a.name AS album_name, m.created
             FROM s_media m
             LEFT JOIN s_media_album a ON a.id = m.albumID
             WHERE ' . $where . '
             ORDER BY m.created DESC, m.id DESC
             LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $params
        );

        return [
            'data' => array_map(fn (array $row): array => $this->presentMedia($row), $rows),
            'meta' => ['total' => $total, 'page' => $page, 'limit' => $limit],
            'albums' => array_map(static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name']], $this->connection->fetchAllAssociative(
                'SELECT id, name FROM s_media_album ORDER BY position, name, id'
            )),
        ];
    }

    /**
     * Uploads an image into the album "Artikel" of the media manager (multipart/form-data, field "file"), with the
     * checks of the media model of the core; the thumbnails are created by the core. The image is not yet assigned:
     * the client adds the returned "mediaId" with PUT /v1/articles/{id}/images. With "purpose=download" (C3c8) the
     * file goes into the album "Dateien" and may be of every type the core allows; the article gets it with
     * PUT /v1/articles/{id}/cross-selling. The content must fit the extension (UploadContentType, code "content_type").
     */
    #[AdminRoute(path: '/articles/media', methods: ['POST'], name: 'articles.media.upload', acl: 'mediamanager:upload')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send the image as multipart/form-data in the field "file".');
        }
        $purpose = $request->request->get('purpose', 'image');
        if ($purpose !== 'image' && $purpose !== 'download') {
            throw ProblemException::invalidFields([['field' => 'purpose', 'code' => 'invalid']]);
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).');
            }
            throw ProblemException::badRequest('The upload failed.');
        }

        $manager = ($this->articles)()->getManager();
        $album = $manager->find(Album::class, $purpose === 'download' ? self::FILES_ALBUM_ID : self::ARTICLE_ALBUM_ID);
        if (!$album instanceof Album) {
            throw new ProblemException(409, 'Conflict', 'The album of the media manager is missing.', 'about:blank', [], null, ['code' => 'album_missing']);
        }

        $media = new Media();
        $media->setAlbum($album);
        $media->setDescription('');
        $media->setCreated(new DateTime());
        $identity = $context->getIdentity();
        $media->setUserId(isset($identity->id) ? (int) $identity->id : 0);
        try {
            // The model checks the extension against the lists of the core (allowed types, forbidden extensions)
            $media->setFile($file);
        } catch (MediaFileExtensionNotAllowedException|MediaFileExtensionIsBlacklistedException) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'extension']]);
        }
        if ($purpose === 'image' && $media->getType() !== Media::TYPE_IMAGE) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'not_image']]);
        }
        // The real type of the content must fit the extension (decided 19.12.2026), the core checks the name only
        if (UploadContentType::check($file->getPathname(), (string) $media->getExtension(), $purpose === 'image') !== null) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => UploadContentType::CODE]]);
        }

        try {
            $manager->persist($media);
            $manager->flush();
        } catch (Throwable $exception) {
            $manager->clear();
            if (is_file($file->getPathname())) {
                unlink($file->getPathname());
            }
            $this->logger->error('Admin API: image upload failed', ['exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', 'The image could not be stored.');
        }

        // As the media manager: GD cannot read TIFF; the media exists also if a thumbnail fails
        if ($media->getType() === Media::TYPE_IMAGE && !\in_array($media->getExtension(), ['tif', 'tiff'], true)) {
            try {
                ($this->thumbnails)()->createMediaThumbnail($media, [], true);
            } catch (Throwable $exception) {
                $this->logger->warning('Admin API: thumbnails of an uploaded image could not be created', ['exception' => $exception, 'mediaId' => $media->getId()]);
            }
        }
        $mediaId = (int) $media->getId();
        $manager->clear();

        $row = $this->connection->fetchAssociative(
            'SELECT m.id, m.name, m.extension, m.path, m.type, m.width, m.height, m.albumID, a.name AS album_name, m.created
             FROM s_media m LEFT JOIN s_media_album a ON a.id = m.albumID WHERE m.id = ?',
            [$mediaId]
        );
        if ($row === false) {
            throw new ProblemException(500, 'Internal Server Error', 'The image could not be stored.');
        }

        return ResponseFactory::json($this->presentMedia($row), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $article = $this->connection->fetchAssociative('SELECT changetime, configurator_set_id FROM s_articles WHERE id = ?', [$id]);
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $setId = (int) $article['configurator_set_id'];
        $rows = $this->connection->fetchAllAssociative(
            'SELECT i.id, i.media_id, i.main, i.position, i.description, i.img, i.extension,
                    m.name, m.path, m.type, m.width, m.height, m.albumID, a.name AS album_name, m.created
             FROM s_articles_img i
             LEFT JOIN s_media m ON m.id = i.media_id
             LEFT JOIN s_media_album a ON a.id = m.albumID
             WHERE i.articleID = ? AND i.parent_id IS NULL
             ORDER BY i.position, i.id',
            [$id]
        );
        $mappings = $this->mappings(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $variantImages = [];
        if ($rows !== []) {
            foreach ($this->connection->fetchAllKeyValue(
                'SELECT parent_id, COUNT(*) FROM s_articles_img WHERE parent_id IN (?) GROUP BY parent_id',
                [array_map(static fn (array $row): int => (int) $row['id'], $rows)],
                [ArrayParameterType::INTEGER]
            ) as $parent => $count) {
                $variantImages[(int) $parent] = (int) $count;
            }
        }

        $images = [];
        foreach ($rows as $row) {
            $imageId = (int) $row['id'];
            $media = $row['media_id'] !== null && $row['name'] !== null ? $this->presentMedia($row) : null;
            $images[] = [
                'id' => $imageId,
                'mediaId' => $row['media_id'] !== null ? (int) $row['media_id'] : null,
                'main' => (int) $row['main'] === 1,
                'position' => (int) $row['position'],
                'description' => (string) $row['description'],
                'name' => $media['name'] ?? (string) $row['img'],
                'extension' => $media['extension'] ?? (string) $row['extension'],
                'width' => $media['width'] ?? null,
                'height' => $media['height'] ?? null,
                'url' => $media['url'] ?? null,
                'previewPath' => $media['previewPath'] ?? null,
                'path' => $media['path'] ?? null,
                'mappings' => $mappings[$imageId] ?? [],
                'variantImages' => $variantImages[$imageId] ?? 0,
            ];
        }

        return [
            'articleId' => $id,
            'changed' => ArticleChangeGuard::dateTime($article['changetime']),
            'images' => $images,
            // Hints for the accessibility of the shop (R5), saving stays possible
            'imageWarnings' => ArticleImageInput::warnings(array_map(static fn (array $image): array => ['id' => $image['id'], 'description' => $image['description']], $images)),
            'configurator' => $setId > 0,
            'configuratorGroups' => $setId > 0 ? $this->configuratorGroups($setId) : [],
            'canSave' => $context->isAllowed('article', 'save'),
            'canSelectMedia' => $context->isAllowed('mediamanager', 'read'),
            'canUpload' => $context->isAllowed('mediamanager', 'upload'),
        ];
    }

    /**
     * Checks image ids, media and option ids of a request against the database.
     *
     * @param list<array{id: int|null, mediaId: int|null, main: bool, description: string, mappings: list<list<int>>|null}> $images
     *
     * @return list<array{field: string, code: string}>
     */
    private function checkReferences(int $articleId, array $images): array
    {
        $errors = [];
        $existing = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT id FROM s_articles_img WHERE articleID = ? AND parent_id IS NULL',
            [$articleId]
        ));
        $existingMedia = array_map('intval', $this->connection->fetchFirstColumn(
            'SELECT media_id FROM s_articles_img WHERE articleID = ? AND parent_id IS NULL AND media_id IS NOT NULL',
            [$articleId]
        ));
        $mediaIds = array_values(array_filter(array_column($images, 'mediaId'), static fn (?int $mediaId): bool => $mediaId !== null));
        $mediaTypes = [];
        if ($mediaIds !== []) {
            foreach ($this->connection->fetchAllKeyValue('SELECT id, type FROM s_media WHERE id IN (?)', [$mediaIds], [ArrayParameterType::INTEGER]) as $mediaId => $type) {
                $mediaTypes[(int) $mediaId] = (string) $type;
            }
        }
        $setId = (int) $this->connection->fetchOne('SELECT configurator_set_id FROM s_articles WHERE id = ?', [$articleId]);
        $optionGroups = [];
        if ($setId > 0) {
            foreach ($this->connection->fetchAllKeyValue(
                'SELECT o.id, o.group_id FROM s_article_configurator_set_option_relations r INNER JOIN s_article_configurator_options o ON o.id = r.option_id WHERE r.set_id = ?',
                [$setId]
            ) as $optionId => $groupId) {
                $optionGroups[(int) $optionId] = (int) $groupId;
            }
        }

        foreach ($images as $index => $image) {
            $field = 'images.' . $index;
            if ($image['id'] !== null && !\in_array($image['id'], $existing, true)) {
                $errors[] = ['field' => $field . '.id', 'code' => 'unknown'];
            }
            if ($image['mediaId'] !== null) {
                $type = $mediaTypes[$image['mediaId']] ?? null;
                if ($type === null) {
                    $errors[] = ['field' => $field . '.mediaId', 'code' => 'unknown'];
                } elseif ($type !== Media::TYPE_IMAGE) {
                    $errors[] = ['field' => $field . '.mediaId', 'code' => 'not_image'];
                } elseif (\in_array($image['mediaId'], $existingMedia, true)) {
                    // The medium is already an image of the article
                    $errors[] = ['field' => $field . '.mediaId', 'code' => 'duplicate'];
                }
            }
            if ($image['mappings'] === null || $image['mappings'] === []) {
                continue;
            }
            if ($setId === 0) {
                $errors[] = ['field' => $field . '.mappings', 'code' => 'no_configurator'];
                continue;
            }
            foreach ($image['mappings'] as $ruleIndex => $rule) {
                $groups = [];
                foreach ($rule as $optionId) {
                    $group = $optionGroups[$optionId] ?? null;
                    if ($group === null) {
                        $errors[] = ['field' => $field . '.mappings.' . $ruleIndex, 'code' => 'unknown'];
                        continue 2;
                    }
                    if (\in_array($group, $groups, true)) {
                        // A variant has one option per group: the rule would never apply
                        $errors[] = ['field' => $field . '.mappings.' . $ruleIndex, 'code' => 'same_group'];
                        continue 2;
                    }
                    $groups[] = $group;
                }
            }
        }

        return $errors;
    }

    /**
     * Replaces the rules of images, as Article::saveMediaMappingAction of the Ext JS backend: the variant images of
     * the image are deleted, the rules replaced, and the article resource creates the variant images of the variants
     * that match a rule (Article::generateVariantImages).
     *
     * @param array<int, list<list<int>>> $mappings position of the image => rules
     */
    private function saveMappings(int $articleId, array $mappings): void
    {
        $resource = ($this->articles)();
        $manager = $resource->getManager();
        $article = $manager->find(Article::class, $articleId);
        if (!$article instanceof Article) {
            throw ProblemException::notFound('Unknown article.');
        }
        $repository = $manager->getRepository(Article::class);
        if (!$repository instanceof ArticleRepository) {
            throw new ProblemException(500, 'Internal Server Error', 'The article repository is not available.');
        }
        $variantResource = ($this->variants)();
        foreach ($article->getImages() as $image) {
            if (!$image instanceof Image || !isset($mappings[(int) $image->getPosition()])) {
                continue;
            }
            $repository->getDeleteImageChildrenQuery($image->getId())->execute();
            foreach ($image->getMappings()->toArray() as $mapping) {
                $image->getMappings()->removeElement($mapping);
            }
            foreach ($mappings[(int) $image->getPosition()] as $rule) {
                $options = [];
                foreach ($rule as $optionId) {
                    $option = $manager->find(Option::class, $optionId);
                    if ($option instanceof Option) {
                        $options[] = $option;
                    }
                }
                $variantResource->createImageMappingForOptions($options, $image);
            }
        }
        $manager->flush();
        $manager->clear();

        $article = $manager->find(Article::class, $articleId);
        if ($article instanceof Article) {
            $resource->generateVariantImages($article);
        }
        $manager->clear();
    }

    /**
     * Rules of the images: per image a list of rules, each with the options a variant must have.
     *
     * @param list<int> $imageIds
     *
     * @return array<int, list<list<array{optionId: int, optionName: string, groupId: int, groupName: string}>>>
     */
    private function mappings(array $imageIds): array
    {
        if ($imageIds === []) {
            return [];
        }
        $rules = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT mp.id AS mapping_id, mp.image_id, o.id AS option_id, o.name AS option_name, g.id AS group_id, g.name AS group_name
             FROM s_article_img_mappings mp
             INNER JOIN s_article_img_mapping_rules r ON r.mapping_id = mp.id
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE mp.image_id IN (?)
             ORDER BY mp.image_id, mp.id, g.position, g.id',
            [$imageIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $rules[(int) $row['image_id']][(int) $row['mapping_id']][] = [
                'optionId' => (int) $row['option_id'],
                'optionName' => (string) $row['option_name'],
                'groupId' => (int) $row['group_id'],
                'groupName' => (string) $row['group_name'],
            ];
        }

        return array_map(static fn (array $byMapping): array => array_values($byMapping), $rules);
    }

    /**
     * Groups and options of the configurator of the article, for the rules.
     *
     * @return list<array{id: int, name: string, options: list<array{id: int, name: string}>}>
     */
    private function configuratorGroups(int $setId): array
    {
        $groups = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT g.id AS group_id, g.name AS group_name, o.id AS option_id, o.name AS option_name
             FROM s_article_configurator_set_option_relations r
             INNER JOIN s_article_configurator_options o ON o.id = r.option_id
             INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
             WHERE r.set_id = ?
             ORDER BY g.position, g.id, o.position, o.id',
            [$setId]
        ) as $row) {
            $groupId = (int) $row['group_id'];
            $groups[$groupId] ??= ['id' => $groupId, 'name' => (string) $row['group_name'], 'options' => []];
            $groups[$groupId]['options'][] = ['id' => (int) $row['option_id'], 'name' => (string) $row['option_name']];
        }

        return array_values($groups);
    }

    /**
     * A medium for the page: "url" is the public address of the file (from the media service, also for a CDN);
     * "path" and "previewPath" are paths below the installation, only when the media are stored locally, so that the
     * new backend shows them from its own origin (Content-Security-Policy img-src 'self').
     *
     * @param array<string, mixed> $row
     *
     * @return array{mediaId: int, name: string, extension: string, width: int|null, height: int|null, albumId: int|null, album: string|null, created: string|null, url: string|null, path: string|null, previewPath: string|null, type: string, file: string|null}
     */
    private function presentMedia(array $row): array
    {
        $service = ($this->mediaService)();
        $local = $service->getAdapterType() === 'local';
        $path = (string) ($row['path'] ?? '');
        $preview = ArticleImageInput::previewPath((string) ($row['type'] ?? ''), (string) ($row['name'] ?? ''), (string) ($row['extension'] ?? ''));
        $mediaId = $row['media_id'] ?? $row['id'];

        return [
            'mediaId' => (int) $mediaId,
            'name' => (string) ($row['name'] ?? ''),
            'extension' => (string) ($row['extension'] ?? ''),
            'width' => isset($row['width']) && (int) $row['width'] > 0 ? (int) $row['width'] : null,
            'height' => isset($row['height']) && (int) $row['height'] > 0 ? (int) $row['height'] : null,
            'albumId' => isset($row['albumID']) ? (int) $row['albumID'] : null,
            'album' => isset($row['album_name']) ? (string) $row['album_name'] : null,
            'created' => \is_string($row['created'] ?? null) && $row['created'] !== '' ? substr($row['created'], 0, 10) : null,
            'url' => $path !== '' ? $service->getUrl($path) : null,
            'path' => $local && $path !== '' ? $service->encode($path) : null,
            'previewPath' => $local && $preview !== null ? $service->encode($preview) : null,
            // Type of the media manager and the stored path, as downloads and the guarantee label refer to the file
            'type' => (string) ($row['type'] ?? ''),
            'file' => $path !== '' ? $path : null,
        ];
    }

    private static function queryInt(Request $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->query->get($name);
        if ($value === null) {
            return $default;
        }
        if (!\is_string($value) || preg_match('/^\d{1,10}$/', $value) !== 1 || (int) $value < $min || (int) $value > $max) {
            throw ProblemException::badRequest(sprintf('"%s" must be a whole number from %d to %d.', $name, $min, $max));
        }

        return (int) $value;
    }
}
