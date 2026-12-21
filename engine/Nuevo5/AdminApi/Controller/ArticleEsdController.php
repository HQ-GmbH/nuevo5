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

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleEsdInput;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Article\Detail;
use Shopware\Models\Article\Esd;
use Shopware\Models\Article\EsdSerial;
use Shopware\Models\Article\Repository as ArticleRepository;
use Shopware_Components_Config;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Downloads (ESD) of an article (step C3c11, docs/BACKEND-ARCHITEKTUR.md), as the tab "ESD" of the Ext JS article
 * module (Shopware_Controllers_Backend_Article::getEsdAction, createEsdAction, saveEsdAction, deleteEsdAction,
 * getSerialsAction, saveSerialsAction, deleteSerialsAction, deleteUnusedSerialsAction, getEsdFilesAction,
 * uploadEsdFileAction, getEsdDownloadAction).
 *
 * - One ESD per variant, with a file of the ESD folder of the core (private file system, folder "esdKey" of the
 *   configuration, outside the public web root) and optionally serial numbers.
 * - Changes go through the Doctrine models of the core (Esd, EsdSerial, Detail), as in the Ext JS controller. With
 *   serial numbers, the stock of the variant follows the number of free serial numbers, as there.
 * - Uploads: the same refused extensions as uploadEsdFileAction, with its filter event for plugins.
 * - Serial numbers are secrets of the merchant: only answers with "article" / "read" contain them; they are never
 *   logged and never part of an error message. Assigned serial numbers show the order (id and number), not the
 *   customer.
 *
 * Privileges: reading "article" / "read", changing "article" / "save" (the Ext JS controller checked no privilege
 * for these actions beyond opening the module).
 */
final class ArticleEsdController
{
    public const MAX_LIMIT = 100;

    /**
     * Most variants without ESD offered in one answer.
     */
    public const CANDIDATE_LIMIT = 50;

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const IDS = ['id' => '[1-9][0-9]{0,9}', 'esdId' => '[1-9][0-9]{0,9}'];

    private const UPLOAD_MODES = ['fail', 'rename', 'overwrite'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly FilesystemOperator $privateFiles,
        private readonly Shopware_Components_Config $config,
        private readonly Enlight_Event_EventManager $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * ESD of the variants of an article, the variants without ESD (search "q" in number and text, at most 50) and
     * the settings of the core that apply.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/esd', methods: ['GET'], name: 'articles.esd', acl: 'article:read', requirements: self::ID, query: ['q'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $this->article($id);
        $search = $request->query->get('q');
        if ($search !== null && (!\is_string($search) || mb_strlen($search) > 100)) {
            throw ProblemException::badRequest('"q" must be a text of at most 100 characters.');
        }

        return $this->load($id, $context, \is_string($search) ? trim($search) : '');
    }

    /**
     * Makes a variant of the article a download (createEsdAction). Body: {"variantId": int}.
     */
    #[AdminRoute(path: '/articles/{id}/esd', methods: ['POST'], name: 'articles.esd.create', acl: 'article:save', requirements: self::ID)]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $id = (int) $request->attributes->get('id');
        $this->article($id);
        $body = JsonBody::decode($request);
        $variantId = $body['variantId'] ?? null;
        if (!\is_int($variantId) || $variantId < 1) {
            throw ProblemException::invalidFields([['field' => 'variantId', 'code' => 'required']]);
        }
        $variant = $this->models->find(Detail::class, $variantId);
        if (!$variant instanceof Detail || (int) $variant->getArticleId() !== $id) {
            throw ProblemException::invalidFields([['field' => 'variantId', 'code' => 'not_found']]);
        }
        if ($this->connection->fetchOne('SELECT id FROM s_articles_esd WHERE articledetailsID = ?', [$variantId]) !== false) {
            throw new ProblemException(409, 'Conflict', 'The variant is already a download.', extensions: ['code' => 'esd_exists']);
        }

        $esd = new Esd();
        $esd->setArticleDetail($variant);
        $this->models->persist($esd);
        $this->models->flush();
        $esdId = (int) $esd->getId();
        $this->models->clear();

        return ResponseFactory::json(['esdId' => $esdId] + $this->load($id, $context, ''), 201);
    }

    /**
     * Changes the file and whether serial numbers are used (saveEsdAction). Body: "file" (name of a file in the ESD
     * folder, null or "" for none) and/or "hasSerials". With serial numbers, the stock of the variant becomes the
     * number of free serial numbers.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/esd/{esdId}', methods: ['PUT'], name: 'articles.esd.update', acl: 'article:save', requirements: self::IDS)]
    public function update(Request $request, AdminApiContext $context): array
    {
        [$id, $esd] = $this->esd($request);
        $body = JsonBody::decode($request);
        $errors = [];
        $file = false;
        if (\array_key_exists('file', $body)) {
            if ($body['file'] === null || $body['file'] === '') {
                $file = '';
            } elseif (!\is_string($body['file']) || ArticleEsdInput::fileName($body['file']) !== $body['file']) {
                $errors[] = ['field' => 'file', 'code' => 'invalid'];
            } elseif ($body['file'] !== $esd->getFile() && !$this->fileExists($body['file'])) {
                // A file that is no longer there may stay; a new one must exist
                $errors[] = ['field' => 'file', 'code' => 'not_found'];
            } else {
                $file = $body['file'];
            }
        }
        $hasSerials = $body['hasSerials'] ?? null;
        if ($hasSerials !== null && !\is_bool($hasSerials)) {
            $errors[] = ['field' => 'hasSerials', 'code' => 'type'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        if ($file !== false) {
            $esd->setFile($file);
        }
        if ($hasSerials !== null) {
            $esd->setHasSerials($hasSerials);
        }
        $this->models->flush();
        $this->syncStock($esd);
        $this->models->clear();

        return $this->load($id, $context, '');
    }

    /**
     * Removes the ESD of a variant (deleteEsdAction) with its unassigned serial numbers; assigned ones stay with their
     * orders. If customers bought the download, "force=1" is required (409 with code "has_orders"): they lose the
     * download in their account.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/esd/{esdId}', methods: ['DELETE'], name: 'articles.esd.delete', acl: 'article:save', requirements: self::IDS, query: ['force'])]
    public function delete(Request $request, AdminApiContext $context): array
    {
        [$id, $esd] = $this->esd($request);
        $orders = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_order_esd WHERE esdID = ?', [(int) $esd->getId()]);
        if ($orders > 0 && $request->query->get('force') !== '1') {
            throw new ProblemException(409, 'Conflict', 'Customers bought this download; they lose it in their account.', extensions: ['code' => 'has_orders', 'orders' => $orders]);
        }
        $this->connection->beginTransaction();
        try {
            foreach ($this->unusedSerials((int) $esd->getId()) as $serial) {
                $this->models->remove($serial);
            }
            $this->models->remove($esd);
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
        $this->models->clear();

        return $this->load($id, $context, '');
    }

    /**
     * Serial numbers of an ESD, newest first, with search "q" (serial number or order number), "state" ("free",
     * "used"), "page" and "limit" (1 to 100). Assigned serial numbers show the order and the time of the assignment.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/esd/{esdId}/serials', methods: ['GET'], name: 'articles.esd.serials', acl: 'article:read', requirements: self::IDS, query: ['limit', 'page', 'q', 'state'])]
    public function serials(Request $request, AdminApiContext $context): array
    {
        [, $esd] = $this->esd($request);
        $esdId = (int) $esd->getId();
        $this->models->clear();
        $limit = self::queryInt($request, 'limit', 25, 1, self::MAX_LIMIT);
        $page = self::queryInt($request, 'page', 1, 1, 100000);
        $state = $request->query->get('state');
        if ($state !== null && $state !== 'free' && $state !== 'used') {
            throw ProblemException::badRequest('"state" must be "free" or "used".');
        }
        $search = $request->query->get('q');
        if ($search !== null && (!\is_string($search) || mb_strlen($search) > 100)) {
            throw ProblemException::badRequest('"q" must be a text of at most 100 characters.');
        }

        $where = ['s.esdID = :esd'];
        $params = ['esd' => $esdId];
        if ($state === 'free') {
            $where[] = 'oe.id IS NULL';
        } elseif ($state === 'used') {
            $where[] = 'oe.id IS NOT NULL';
        }
        if (\is_string($search) && trim($search) !== '') {
            $where[] = '(s.serialnumber LIKE :search OR o.ordernumber LIKE :search)';
            $params['search'] = '%' . addcslashes(trim($search), '%_\\') . '%';
        }
        $from = 'FROM s_articles_esd_serials s
             LEFT JOIN s_order_esd oe ON oe.serialID = s.id
             LEFT JOIN s_order o ON o.id = oe.orderID
             WHERE ' . implode(' AND ', $where);
        $total = (int) $this->connection->fetchOne('SELECT COUNT(*) ' . $from, $params);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.serialnumber, oe.datum, o.id AS order_id, o.ordernumber ' . $from
            . ' ORDER BY s.id DESC LIMIT ' . $limit . ' OFFSET ' . (($page - 1) * $limit),
            $params
        );

        $items = [];
        foreach ($rows as $row) {
            $orderId = $row['order_id'] !== null ? (int) $row['order_id'] : null;
            $items[] = [
                'id' => (int) $row['id'],
                'serialNumber' => (string) $row['serialnumber'],
                'used' => $row['datum'] !== null || $orderId !== null,
                'assignedAt' => self::dateTime($row['datum']),
                'order' => $orderId !== null ? ['id' => $orderId, 'number' => (string) $row['ordernumber']] : null,
            ];
        }

        return [
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'limit' => $limit,
            'counts' => $this->serialCounts($esdId),
            'canSave' => $context->isAllowed('article', 'save'),
            'canOpenOrders' => $context->isAllowed('order', 'read'),
        ];
    }

    /**
     * Adds serial numbers (saveSerialsAction). Body: {"serials": ["…", …]} with at most 5000 entries; entries are
     * trimmed, empty ones and duplicates are left out, and serial numbers that exist already (for any ESD, as there)
     * are skipped. Answer: numbers added and skipped, the new counts.
     *
     * @return array{added: int, skipped: int, counts: array{total: int, used: int, free: int}}
     */
    #[AdminRoute(path: '/articles/{id}/esd/{esdId}/serials', methods: ['POST'], name: 'articles.esd.serials.add', acl: 'article:save', requirements: self::IDS)]
    public function addSerials(Request $request, AdminApiContext $context): array
    {
        [, $esd] = $this->esd($request);
        $checked = ArticleEsdInput::serials(JsonBody::decode($request)['serials'] ?? null);
        if ($checked['errors'] !== []) {
            throw ProblemException::invalidFields($checked['errors']);
        }
        $existing = [];
        foreach (array_chunk($checked['values'], 500) as $chunk) {
            foreach ($this->connection->fetchFirstColumn('SELECT serialnumber FROM s_articles_esd_serials WHERE serialnumber IN (?)', [$chunk], [ArrayParameterType::STRING]) as $serial) {
                $existing[mb_strtolower((string) $serial)] = true;
            }
        }

        $added = 0;
        $this->connection->beginTransaction();
        try {
            foreach ($checked['values'] as $value) {
                if (isset($existing[mb_strtolower($value)])) {
                    continue;
                }
                $serial = new EsdSerial();
                $serial->setSerialnumber($value);
                $serial->setEsd($esd);
                $this->models->persist($serial);
                ++$added;
            }
            $this->models->flush();
            $this->syncStock($esd);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBack();
            // Only the class: the message of a database error may contain the serial numbers
            $this->logger->error('Admin API: serial numbers could not be saved', ['exception' => $exception::class, 'esdId' => $esd->getId()]);
            throw new ProblemException(500, 'Internal Server Error', 'The serial numbers could not be saved.');
        }
        $esdId = (int) $esd->getId();
        $this->models->clear();

        return ['added' => $added, 'skipped' => \count($checked['values']) - $added, 'counts' => $this->serialCounts($esdId)];
    }

    /**
     * Removes serial numbers that are not assigned to an order: {"ids": [int, …]} (at most 500; an assigned one is
     * refused with code "used") or {"unused": true} for all of them (deleteSerialsAction, deleteUnusedSerialsAction).
     *
     * @return array{removed: int, counts: array{total: int, used: int, free: int}}
     */
    #[AdminRoute(path: '/articles/{id}/esd/{esdId}/serials/delete', methods: ['POST'], name: 'articles.esd.serials.delete', acl: 'article:save', requirements: self::IDS)]
    public function deleteSerials(Request $request, AdminApiContext $context): array
    {
        [, $esd] = $this->esd($request);
        $esdId = (int) $esd->getId();
        $body = JsonBody::decode($request);
        if (($body['unused'] ?? null) === true) {
            $serials = $this->unusedSerials($esdId);
        } else {
            $ids = ArticleEsdInput::ids($body['ids'] ?? null);
            if ($ids === null) {
                throw ProblemException::invalidFields([['field' => 'ids', 'code' => 'invalid']]);
            }
            $rows = $this->connection->fetchAllAssociative(
                'SELECT s.id, oe.id AS assignment FROM s_articles_esd_serials s LEFT JOIN s_order_esd oe ON oe.serialID = s.id
                 WHERE s.esdID = ? AND s.id IN (?)',
                [$esdId, $ids],
                [ParameterType::INTEGER, ArrayParameterType::INTEGER]
            );
            $found = [];
            foreach ($rows as $row) {
                $found[(int) $row['id']] = $row['assignment'] !== null;
            }
            $errors = [];
            foreach ($ids as $index => $serialId) {
                if (!isset($found[$serialId])) {
                    $errors[] = ['field' => 'ids.' . $index, 'code' => 'not_found'];
                } elseif ($found[$serialId]) {
                    $errors[] = ['field' => 'ids.' . $index, 'code' => 'used'];
                }
            }
            if ($errors !== []) {
                throw ProblemException::invalidFields($errors);
            }
            $serials = $this->models->getRepository(EsdSerial::class)->findBy(['id' => $ids]);
        }

        $this->connection->beginTransaction();
        try {
            foreach ($serials as $serial) {
                $this->models->remove($serial);
            }
            $this->models->flush();
            $this->syncStock($esd);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
        $this->models->clear();

        return ['removed' => \count($serials), 'counts' => $this->serialCounts($esdId)];
    }

    /**
     * Files in the ESD folder of the core (getEsdFilesAction), by name.
     *
     * @return array{files: list<array{name: string, size: int|null, modified: string|null}>}
     */
    #[AdminRoute(path: '/articles/esd-files', methods: ['GET'], name: 'articles.esd_files', acl: 'article:read')]
    public function files(Request $request, AdminApiContext $context): array
    {
        $files = [];
        try {
            foreach ($this->privateFiles->listContents($this->folder(), false) as $item) {
                if (!$item instanceof FileAttributes) {
                    continue;
                }
                $modified = $item->lastModified();
                $files[] = [
                    'name' => basename($item->path()),
                    'size' => $item->fileSize(),
                    'modified' => $modified !== null ? date('Y-m-d H:i:s', $modified) : null,
                ];
            }
        } catch (FilesystemException $exception) {
            $this->logger->error('Admin API: the ESD folder could not be read', ['exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', 'The ESD folder could not be read.');
        }
        usort($files, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return ['files' => $files];
    }

    /**
     * Uploads a file into the ESD folder (uploadEsdFileAction): multipart/form-data with "file" and "mode" ("fail":
     * 409 with code "exists" if the name is taken, "rename": "name-1.ext", "overwrite"). Refused extensions as there
     * (code "extension").
     */
    #[AdminRoute(path: '/articles/esd-files', methods: ['POST'], name: 'articles.esd_files.upload', acl: 'article:save')]
    public function upload(Request $request, AdminApiContext $context): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw ProblemException::badRequest('Send the file as multipart/form-data in the field "file".');
        }
        $mode = $request->request->get('mode', 'fail');
        if (!\in_array($mode, self::UPLOAD_MODES, true)) {
            throw ProblemException::invalidFields([['field' => 'mode', 'code' => 'invalid']]);
        }
        if (!$file->isValid()) {
            if (\in_array($file->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true)) {
                throw new ProblemException(413, 'Content Too Large', 'The file is larger than the upload limit of the server (upload_max_filesize, post_max_size).');
            }
            throw ProblemException::badRequest('The upload failed.');
        }
        $name = ArticleEsdInput::fileName($file->getClientOriginalName());
        if ($name === null) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'name']]);
        }
        if (ArticleEsdInput::isBlocked($name, $this->blockedExtensions())) {
            throw ProblemException::invalidFields([['field' => 'file', 'code' => 'extension']]);
        }

        $folder = $this->folder();
        $target = $name;
        try {
            if ($mode === 'rename') {
                for ($counter = 1; $this->privateFiles->fileExists($folder . '/' . $target); ++$counter) {
                    $target = ArticleEsdInput::numbered($name, $counter);
                }
                if (ArticleEsdInput::fileName($target) !== $target) {
                    throw ProblemException::invalidFields([['field' => 'file', 'code' => 'name']]);
                }
            } elseif ($this->privateFiles->fileExists($folder . '/' . $target)) {
                if ($mode === 'fail') {
                    throw new ProblemException(409, 'Conflict', 'A file with this name exists.', extensions: ['code' => 'exists', 'name' => $target]);
                }
                $this->privateFiles->delete($folder . '/' . $target);
            }
            $stream = fopen($file->getPathname(), 'rb');
            if (!\is_resource($stream)) {
                throw new ProblemException(500, 'Internal Server Error', 'The file could not be stored.');
            }
            try {
                $this->privateFiles->writeStream($folder . '/' . $target, $stream);
            } finally {
                if (\is_resource($stream)) {
                    fclose($stream);
                }
            }
        } catch (FilesystemException $exception) {
            $this->logger->error('Admin API: an ESD file could not be stored', ['exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', 'The file could not be stored.');
        }

        return ResponseFactory::json(['name' => $target, 'renamed' => $target !== $name], 201);
    }

    /**
     * A file of the ESD folder as attachment (getEsdDownloadAction), for checking it. "name" as listed.
     */
    #[AdminRoute(path: '/articles/esd-files/download', methods: ['GET'], name: 'articles.esd_files.download', acl: 'article:read', query: ['name'])]
    public function download(Request $request, AdminApiContext $context): Response
    {
        $name = $request->query->get('name');
        if (!\is_string($name) || ArticleEsdInput::fileName($name) !== $name) {
            throw ProblemException::badRequest('"name" must be the name of a file in the ESD folder.');
        }
        $path = $this->folder() . '/' . $name;
        try {
            if (!$this->privateFiles->fileExists($path)) {
                throw ProblemException::notFound('Unknown file.');
            }
            $size = $this->privateFiles->fileSize($path);
            $stream = $this->privateFiles->readStream($path);
        } catch (FilesystemException $exception) {
            $this->logger->error('Admin API: an ESD file could not be read', ['exception' => $exception]);
            throw new ProblemException(500, 'Internal Server Error', 'The file could not be read.');
        }

        $response = new StreamedResponse(static function () use ($stream): void {
            $out = fopen('php://output', 'wb');
            if (\is_resource($out)) {
                stream_copy_to_stream($stream, $out);
                fclose($out);
            }
            fclose($stream);
        }, Response::HTTP_OK, [
            // Always as download, never shown in the browser
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $size,
        ]);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $name) ?? 'download';
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, str_replace('%', '_', $name), $fallback));

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context, string $search): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT e.id, e.articledetailsID AS variant_id, e.file, e.serials, e.datum, d.ordernumber, d.additionaltext, d.kind,
                (SELECT GROUP_CONCAT(o.name ORDER BY g.position, g.id SEPARATOR ' ')
                 FROM s_article_configurator_option_relations r
                 INNER JOIN s_article_configurator_options o ON o.id = r.option_id
                 INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
                 WHERE r.article_id = e.articledetailsID) AS option_text,
                (SELECT COUNT(*) FROM s_articles_esd_serials s WHERE s.esdID = e.id) AS serials_total,
                (SELECT COUNT(*) FROM s_articles_esd_serials s INNER JOIN s_order_esd oe ON oe.serialID = s.id WHERE s.esdID = e.id) AS serials_used,
                (SELECT COUNT(DISTINCT oe.orderdetailsID) FROM s_order_esd oe WHERE oe.esdID = e.id) AS orders
             FROM s_articles_esd e
             LEFT JOIN s_articles_details d ON d.id = e.articledetailsID
             WHERE e.articleID = ?
             ORDER BY d.kind, d.ordernumber, e.id",
            [$id]
        );
        $files = $this->existingFiles(array_map(static fn (array $row): string => (string) $row['file'], $rows));
        $minSerials = (int) $this->config->get('esdMinSerials');

        $esds = [];
        foreach ($rows as $row) {
            $file = (string) $row['file'];
            $total = (int) $row['serials_total'];
            $used = (int) $row['serials_used'];
            $hasSerials = (bool) $row['serials'];
            $esds[] = [
                'id' => (int) $row['id'],
                'variant' => [
                    'id' => (int) $row['variant_id'],
                    'number' => (string) $row['ordernumber'],
                    'text' => self::variantText($row['additionaltext'], $row['option_text']),
                    'main' => (int) $row['kind'] === 1,
                ],
                'file' => $file !== '' ? $file : null,
                'fileExists' => $file !== '' && isset($files[$file]),
                'hasSerials' => $hasSerials,
                'added' => self::dateTime($row['datum']),
                'serials' => ['total' => $total, 'used' => $used, 'free' => $total - $used],
                'orders' => (int) $row['orders'],
                // As the core sends the mail "sNOSERIALS" (sOrder::handleESDOrder): at most esdMinSerials free ones
                'lowSerials' => $hasSerials && $total - $used <= $minSerials,
            ];
        }

        $where = 'd.articleID = :article AND e.id IS NULL';
        $params = ['article' => $id];
        if ($search !== '') {
            $where .= ' AND (d.ordernumber LIKE :search OR d.additionaltext LIKE :search)';
            $params['search'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        $candidatesTotal = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_articles_details d LEFT JOIN s_articles_esd e ON e.articledetailsID = d.id WHERE ' . $where, $params);
        $candidates = [];
        foreach ($this->connection->fetchAllAssociative(
            "SELECT d.id, d.ordernumber, d.additionaltext, d.kind,
                (SELECT GROUP_CONCAT(o.name ORDER BY g.position, g.id SEPARATOR ' ')
                 FROM s_article_configurator_option_relations r
                 INNER JOIN s_article_configurator_options o ON o.id = r.option_id
                 INNER JOIN s_article_configurator_groups g ON g.id = o.group_id
                 WHERE r.article_id = d.id) AS option_text
             FROM s_articles_details d LEFT JOIN s_articles_esd e ON e.articledetailsID = d.id
             WHERE " . $where . ' ORDER BY d.kind, d.ordernumber LIMIT ' . self::CANDIDATE_LIMIT,
            $params
        ) as $row) {
            $candidates[] = [
                'id' => (int) $row['id'],
                'number' => (string) $row['ordernumber'],
                'text' => self::variantText($row['additionaltext'], $row['option_text']),
                'main' => (int) $row['kind'] === 1,
            ];
        }

        return [
            'esds' => $esds,
            'candidates' => $candidates,
            'candidatesTotal' => $candidatesTotal,
            'settings' => ['minSerials' => $minSerials],
            'canSave' => $context->isAllowed('article', 'save'),
        ];
    }

    private function article(int $id): void
    {
        if ($this->connection->fetchOne('SELECT id FROM s_articles WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown article.');
        }
    }

    /**
     * The article id and the ESD of the path; 404 if the ESD does not belong to the article.
     *
     * @return array{0: int, 1: Esd}
     */
    private function esd(Request $request): array
    {
        $id = (int) $request->attributes->get('id');
        $esd = $this->models->find(Esd::class, (int) $request->attributes->get('esdId'));
        if (!$esd instanceof Esd || (int) $esd->getArticleDetail()->getArticleId() !== $id) {
            throw ProblemException::notFound('Unknown ESD.');
        }

        return [$id, $esd];
    }

    /**
     * Unassigned serial numbers of an ESD, as the repository of the core selects them.
     *
     * @return list<EsdSerial>
     */
    private function unusedSerials(int $esdId): array
    {
        $repository = $this->models->getRepository(Article::class);
        if (!$repository instanceof ArticleRepository) {
            return [];
        }
        $serials = [];
        foreach ($repository->getUnusedSerialsByEsdQuery($esdId)->getResult() as $serial) {
            if ($serial instanceof EsdSerial) {
                $serials[] = $serial;
            }
        }

        return $serials;
    }

    /**
     * With serial numbers, the stock of the variant is the number of free ones, as in the Ext JS controller.
     */
    private function syncStock(Esd $esd): void
    {
        if (!$esd->getHasSerials()) {
            return;
        }
        $variant = $esd->getArticleDetail();
        $variant->setInStock($this->serialCounts((int) $esd->getId())['free']);
        $this->models->flush();
    }

    /**
     * @return array{total: int, used: int, free: int}
     */
    private function serialCounts(int $esdId): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS total, COUNT(oe.id) AS used FROM s_articles_esd_serials s LEFT JOIN s_order_esd oe ON oe.serialID = s.id WHERE s.esdID = ?',
            [$esdId]
        );
        $total = (int) ($row['total'] ?? 0);
        $used = (int) ($row['used'] ?? 0);

        return ['total' => $total, 'used' => $used, 'free' => $total - $used];
    }

    /**
     * Folder of the ESD files in the private file system ("esdKey" of the configuration, as in the core).
     */
    private function folder(): string
    {
        $folder = $this->config->get('esdKey');
        if (!\is_string($folder) || trim($folder, '/ ') === '') {
            throw new ProblemException(409, 'Conflict', 'The ESD folder is not configured (esdKey).', extensions: ['code' => 'esd_folder_missing']);
        }

        return trim($folder, '/ ');
    }

    private function fileExists(string $name): bool
    {
        try {
            return $this->privateFiles->fileExists($this->folder() . '/' . $name);
        } catch (FilesystemException) {
            return false;
        }
    }

    /**
     * Which of the given names exist in the ESD folder.
     *
     * @param list<string> $names
     *
     * @return array<string, true>
     */
    private function existingFiles(array $names): array
    {
        $existing = [];
        foreach (array_unique($names) as $name) {
            if ($name !== '' && ArticleEsdInput::fileName($name) === $name && $this->fileExists($name)) {
                $existing[$name] = true;
            }
        }

        return $existing;
    }

    /**
     * Refused extensions, filtered by plugins through the event of the Ext JS controller.
     *
     * @return list<string>
     */
    private function blockedExtensions(): array
    {
        $blocked = $this->events->filter(ArticleEsdInput::BLACKLIST_EVENT, ArticleEsdInput::BLOCKED_EXTENSIONS, new Enlight_Event_EventArgs(['subject' => $this]));
        if (!\is_array($blocked)) {
            return ArticleEsdInput::BLOCKED_EXTENSIONS;
        }

        return array_values(array_map(static fn (mixed $extension): string => strtolower(\is_scalar($extension) ? (string) $extension : ''), $blocked));
    }

    private function rollBack(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->models->clear();
    }

    private static function variantText(mixed $additionalText, mixed $optionText): string
    {
        if (\is_string($additionalText) && trim($additionalText) !== '') {
            return $additionalText;
        }

        return \is_string($optionText) ? $optionText : '';
    }

    private static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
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
