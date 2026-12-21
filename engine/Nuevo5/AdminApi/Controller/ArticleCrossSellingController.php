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

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Article\ArticleTabWriter;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleCrossSellingInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Models\Article\Article as Product;
use Shopware\Models\ProductStream\ProductStream;
use Symfony\Component\HttpFoundation\Request;

/**
 * Cross-selling, links and downloads of an article (step C3c8, docs/BACKEND-ARCHITEKTUR.md), as the tabs
 * "Cross-Selling" (accessories, similar articles, product streams) and "Links und Downloads" of the Ext JS article
 * module (Shopware_Controllers_Backend_Article::prepareRelatedAssociatedData, prepareSimilarAssociatedData,
 * prepareRelatedProductStreamsData, prepareLinkAssociatedData, prepareDownloadAssociatedData).
 *
 * Saving goes through the article resource of the REST API ("related", "similar", "links", "downloads",
 * "relatedProductStreams"). "mutual" assigns the other article back, as the checkbox "Gegenseitig zuordnen" of the
 * Ext JS module; unlike there, "mutual": false for an entry that stays removes the assignment back, so that the
 * checkbox shows the stored state. Removing an entry leaves the assignment of the other article, as there.
 *
 * Links only with http or https (decided 19.12.2026). Downloads are files of the media manager (GET and POST
 * /v1/articles/media of ArticleImageController search and upload them); a new or changed download must name a file of
 * the media manager.
 *
 * Privileges as in the Ext JS module: "article" / "read" to read, "save" to change.
 */
final class ArticleCrossSellingController
{
    public const MAX_LIMIT = 50;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleTabWriter $writer,
        private readonly MediaServiceInterface $mediaService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/cross-selling', methods: ['GET'], name: 'articles.cross_selling', acl: 'article:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Changes the parts sent ("accessories", "similar", "streams", "links", "downloads"); each replaces its list.
     * "changed" as for PUT /articles/{id}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/cross-selling', methods: ['PUT'], name: 'articles.cross_selling.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = $this->writer->guard($id, JsonBody::decode($request))['body'];
        $checked = ArticleCrossSellingInput::check($body);
        $errors = $checked['errors'];

        $params = [];
        $removeBack = ['related' => [], 'similar' => []];
        foreach (['accessories' => 's_articles_relationships', 'similar' => 's_articles_similar'] as $part => $table) {
            $rows = $checked[$part];
            if ($rows === null) {
                continue;
            }
            $ids = array_column($rows, 'id');
            $existing = $ids === [] ? [] : array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]));
            // Articles that already have this article assigned (assignment back)
            $back = array_map('intval', $this->connection->fetchFirstColumn('SELECT articleID FROM ' . $table . ' WHERE relatedarticle = ?', [(string) $id]));
            $references = [];
            foreach ($rows as $index => $row) {
                if ($row['id'] === $id) {
                    $errors[] = ['field' => $part . '.' . $index . '.id', 'code' => 'self'];
                } elseif (!\in_array($row['id'], $existing, true)) {
                    $errors[] = ['field' => $part . '.' . $index . '.id', 'code' => 'not_found'];
                } else {
                    $hasBack = \in_array($row['id'], $back, true);
                    // The resource adds the assignment back without checking for an existing one
                    $references[] = ['id' => $row['id'], 'number' => null, 'cross' => $row['mutual'] && !$hasBack];
                    if (!$row['mutual'] && $hasBack) {
                        $removeBack[$part === 'accessories' ? 'related' : 'similar'][] = $row['id'];
                    }
                }
            }
            $params[$part === 'accessories' ? 'related' : 'similar'] = $references;
        }

        $streams = null;
        if ($checked['streams'] !== null) {
            $known = $checked['streams'] === [] ? [] : array_map('intval', $this->connection->fetchFirstColumn(
                'SELECT id FROM s_product_streams WHERE id IN (?)',
                [$checked['streams']],
                [ArrayParameterType::INTEGER]
            ));
            foreach ($checked['streams'] as $index => $streamId) {
                if (!\in_array($streamId, $known, true)) {
                    $errors[] = ['field' => 'streams.' . $index . '.id', 'code' => 'not_found'];
                }
            }
            $streams = $checked['streams'];
        }

        if ($checked['links'] !== null) {
            $own = array_map('intval', $this->connection->fetchFirstColumn('SELECT id FROM s_articles_information WHERE articleID = ?', [$id]));
            $links = [];
            foreach ($checked['links'] as $index => $link) {
                if ($link['id'] !== null && !\in_array($link['id'], $own, true)) {
                    $errors[] = ['field' => 'links.' . $index . '.id', 'code' => 'not_found'];
                    continue;
                }
                $links[] = array_filter([
                    'id' => $link['id'],
                    'name' => $link['name'],
                    'link' => $link['link'],
                    // As the Ext JS module: "_blank" opens a new window, "_parent" the same one
                    'target' => $link['newWindow'] ? '_blank' : '_parent',
                ], static fn (mixed $value): bool => $value !== null);
            }
            $params['links'] = $links;
        }

        $dropDownloads = [];
        if ($checked['downloads'] !== null) {
            $own = [];
            foreach ($this->connection->fetchAllKeyValue('SELECT id, filename FROM s_articles_downloads WHERE articleID = ?', [$id]) as $downloadId => $file) {
                $own[(int) $downloadId] = (string) $file;
            }
            $downloads = [];
            $keepDownloads = [];
            foreach ($checked['downloads'] as $index => $download) {
                $file = $this->mediaService->normalize($download['file']);
                if ($download['id'] !== null && !isset($own[$download['id']])) {
                    $errors[] = ['field' => 'downloads.' . $index . '.id', 'code' => 'not_found'];
                    continue;
                }
                $unchanged = $download['id'] !== null && $own[$download['id']] === $download['file'];
                $media = $unchanged ? null : $this->connection->fetchAssociative('SELECT name FROM s_media WHERE path = ? AND albumID <> ?', [$file, ArticleImageController::TRASH_ALBUM_ID]);
                if (!$unchanged && $media === false) {
                    // Only files of the media manager, as the media selection of the Ext JS module
                    $errors[] = ['field' => 'downloads.' . $index . '.file', 'code' => 'not_found'];
                    continue;
                }
                // Without a name the name of the file without extension (as the media manager names the file)
                $name = $download['name'];
                if ($name === '') {
                    $name = \is_array($media) && (string) $media['name'] !== '' ? (string) $media['name'] : pathinfo($download['file'], \PATHINFO_FILENAME);
                }
                $downloads[] = array_filter(
                    ['id' => $download['id'], 'name' => $name, 'file' => $unchanged ? $download['file'] : $file],
                    static fn (mixed $value): bool => $value !== null
                );
                if ($download['id'] !== null) {
                    $keepDownloads[] = $download['id'];
                }
            }
            $params['downloads'] = $downloads;
            // Keep the stored rows (and their free text fields); stored rows not sent are removed below. New rows
            // get their id only on saving, so the rows to remove are fixed here from the stored ids.
            $params['__options_downloads'] = ['replace' => false];
            $dropDownloads = array_values(array_diff(array_keys($own), $keepDownloads));
        }

        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $this->writer->transaction(static function (ArticleResource $resource) use ($id, $params, $streams, $dropDownloads, $removeBack): void {
            $manager = $resource->getManager();
            if ($streams !== null) {
                $params['relatedProductStreams'] = new ArrayCollection(array_values(array_filter(
                    array_map(static fn (int $streamId): ?ProductStream => $manager->find(ProductStream::class, $streamId), $streams)
                )));
            }
            ArticleTabWriter::update($resource, $id, $params);

            $article = $manager->find(Product::class, $id);
            if (!$article instanceof Product) {
                throw ProblemException::notFound('Unknown article.');
            }
            $flush = false;
            foreach ($article->getDownloads()->toArray() as $download) {
                if (\in_array($download->getId(), $dropDownloads, true)) {
                    // orphanRemoval of Article::$downloads deletes the row
                    $article->getDownloads()->removeElement($download);
                    $flush = true;
                }
            }
            foreach ($removeBack as $kind => $otherIds) {
                foreach ($otherIds as $otherId) {
                    $other = $manager->find(Product::class, $otherId);
                    if ($other instanceof Product) {
                        $collection = $kind === 'related' ? $other->getRelated() : $other->getSimilar();
                        $collection->removeElement($article);
                        $flush = true;
                    }
                }
            }
            if ($flush) {
                $manager->flush();
            }
            $manager->clear();
        });

        return $this->load($id, $context);
    }

    /**
     * Articles to assign as accessory or similar article: search in number and name of the main variant, without
     * the article itself. At most "limit" (default 20, at most 50).
     *
     * @return array{data: list<array{id: int, number: string|null, name: string, active: bool}>}
     */
    #[AdminRoute(path: '/articles/{id}/cross-selling/article-options', methods: ['GET'], name: 'articles.cross_selling.article_options', acl: 'article:read', requirements: self::ID, query: ['limit', 'q'])]
    public function articleOptions(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        [$query, $limit] = self::search($request);
        if ($query === '') {
            return ['data' => []];
        }
        $like = '%' . addcslashes($query, '%_\\') . '%';
        $rows = $this->connection->fetchAllAssociative(
            "SELECT a.id, d.ordernumber, a.name, a.active FROM s_articles a
             LEFT JOIN s_articles_details d ON d.id = a.main_detail_id
             WHERE a.id <> ? AND (d.ordernumber LIKE ? ESCAPE '\\\\' OR a.name LIKE ? ESCAPE '\\\\')
             ORDER BY d.ordernumber = ? DESC, a.name, a.id
             LIMIT " . $limit,
            [$id, $like, $like, $query]
        );

        return ['data' => array_map(self::article(...), $rows)];
    }

    /**
     * Product streams to assign, by name. At most "limit" (default 20, at most 50).
     *
     * @return array{data: list<array{id: int, name: string, description: string|null}>}
     */
    #[AdminRoute(path: '/articles/cross-selling/stream-options', methods: ['GET'], name: 'articles.cross_selling.stream_options', acl: 'article:read', query: ['limit', 'q'])]
    public function streamOptions(Request $request, AdminApiContext $context): array
    {
        [$query, $limit] = self::search($request);
        $sql = 'SELECT id, name, description FROM s_product_streams';
        $params = [];
        if ($query !== '') {
            $sql .= " WHERE name LIKE ? ESCAPE '\\\\'";
            $params[] = '%' . addcslashes($query, '%_\\') . '%';
        }

        return ['data' => array_map(self::stream(...), $this->connection->fetchAllAssociative($sql . ' ORDER BY name, id LIMIT ' . $limit, $params))];
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $changed = $this->connection->fetchOne('SELECT changetime FROM s_articles WHERE id = ?', [$id]);
        if ($changed === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $references = fn (string $table): array => array_map(
            static fn (array $row): array => self::article($row) + ['mutual' => (int) $row['mutual'] === 1],
            $this->connection->fetchAllAssociative(
                'SELECT a.id, d.ordernumber, a.name, a.active,
                        EXISTS (SELECT 1 FROM ' . $table . ' b WHERE b.articleID = a.id AND b.relatedarticle = ?) AS mutual
                 FROM ' . $table . ' r
                 INNER JOIN s_articles a ON a.id = r.relatedarticle
                 LEFT JOIN s_articles_details d ON d.id = a.main_detail_id
                 WHERE r.articleID = ?
                 ORDER BY r.id',
                [(string) $id, $id]
            )
        );

        return [
            'changed' => ArticleTabWriter::dateTime($changed),
            'accessories' => $references('s_articles_relationships'),
            'similar' => $references('s_articles_similar'),
            'streams' => array_map(self::stream(...), $this->connection->fetchAllAssociative(
                'SELECT s.id, s.name, s.description FROM s_product_streams_articles sa INNER JOIN s_product_streams s ON s.id = sa.stream_id WHERE sa.article_id = ? ORDER BY sa.id',
                [$id]
            )),
            'links' => array_map(static fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['description'],
                'link' => (string) $row['link'],
                'newWindow' => (string) $row['target'] === '_blank',
                // Older links may use other schemes; they must be corrected before the links can be saved
                'webLink' => ArticleCrossSellingInput::isWebLink((string) $row['link']),
            ], $this->connection->fetchAllAssociative('SELECT id, description, link, target FROM s_articles_information WHERE articleID = ? ORDER BY id', [$id])),
            'downloads' => array_map(fn (array $row): array => [
                'id' => (int) $row['id'],
                'name' => (string) $row['description'],
                'file' => (string) $row['filename'],
                'url' => $this->mediaService->getUrl((string) $row['filename']),
            ], $this->connection->fetchAllAssociative('SELECT id, description, filename FROM s_articles_downloads WHERE articleID = ? ORDER BY id', [$id])),
            'canSave' => $context->isAllowed('article', 'save'),
            'canSearchMedia' => $context->isAllowed('mediamanager', 'read'),
            'canUploadMedia' => $context->isAllowed('mediamanager', 'upload'),
        ];
    }

    /**
     * @return array{0: string, 1: int}
     */
    private static function search(Request $request): array
    {
        $query = $request->query->get('q', '');
        if (!\is_string($query) || mb_strlen($query) > 100) {
            throw ProblemException::badRequest('"q" must be text of at most 100 characters.');
        }
        $limit = $request->query->get('limit', '20');
        if (!\is_string($limit) || preg_match('/^\d{1,2}$/', $limit) !== 1 || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT) {
            throw ProblemException::badRequest('"limit" must be between 1 and ' . self::MAX_LIMIT . '.');
        }

        return [trim($query), (int) $limit];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, number: string|null, name: string, active: bool}
     */
    private static function article(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'number' => $row['ordernumber'] !== null ? (string) $row['ordernumber'] : null,
            'name' => (string) $row['name'],
            'active' => (int) $row['active'] === 1,
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{id: int, name: string, description: string|null}
     */
    private static function stream(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'description' => \is_string($row['description']) && $row['description'] !== '' ? $row['description'] : null,
        ];
    }
}
