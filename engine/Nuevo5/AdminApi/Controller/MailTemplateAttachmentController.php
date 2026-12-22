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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Mail\Attachment;
use Shopware\Models\Mail\Mail;
use Shopware\Models\Media\Media;
use Shopware\Models\Shop\Shop;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

/**
 * Attachments of a mail template: files of the media manager, for the mails of all shops or of one shop.
 */
final class MailTemplateAttachmentController
{
    private const ID = '[1-9][0-9]{0,9}';
    private const MAX_ADD = 20;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly MediaLibrary $media,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/attachments', methods: ['GET'], name: 'mail_templates.attachments', acl: 'mail:read', requirements: ['id' => self::ID])]
    public function list(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        if ($this->connection->fetchOne('SELECT 1 FROM s_core_config_mails WHERE id = ?', [$id]) === false) {
            throw ProblemException::notFound('Unknown mail template.');
        }

        return $this->load($id);
    }

    /**
     * Adds files; those already attached for the same shop are left out.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/attachments', methods: ['POST'], name: 'mail_templates.attachments_add', acl: 'mail:update', requirements: ['id' => self::ID])]
    public function add(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        self::assertKnown($body, ['mediaIds', 'shopId']);
        $mediaIds = JsonBody::ids(['ids' => $body['mediaIds'] ?? null], self::MAX_ADD);

        return $this->change($id, function (Mail $mail) use ($id, $body, $mediaIds): void {
            $shop = $this->shop($body);
            $known = $this->media->byIds($mediaIds);
            foreach ($mediaIds as $mediaId) {
                if (!isset($known[$mediaId]) || $known[$mediaId]['albumId'] === MediaLibrary::TRASH_ALBUM_ID) {
                    throw ProblemException::invalidFields([['field' => 'mediaIds', 'code' => 'not_found']]);
                }
                if ($this->isAttached($id, $mediaId, $shop?->getId(), 0)) {
                    continue;
                }
                $medium = $this->models->find(Media::class, $mediaId);
                if ($medium !== null) {
                    $this->models->persist(new Attachment($mail, $medium, $shop));
                }
            }
        });
    }

    /**
     * Assigns a file to one shop, or with null to all shops.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/attachments/{attachmentId}', methods: ['PUT'], name: 'mail_templates.attachments_move', acl: 'mail:update', requirements: ['id' => self::ID, 'attachmentId' => self::ID])]
    public function move(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $attachmentId = (int) $request->attributes->get('attachmentId');
        $body = JsonBody::decode($request);
        self::assertKnown($body, ['shopId']);
        if (!\array_key_exists('shopId', $body)) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'required']]);
        }

        return $this->change($id, function (Mail $mail) use ($id, $attachmentId, $body): void {
            $shop = $this->shop($body);
            $attachment = $this->models->find(Attachment::class, $attachmentId);
            if (!$attachment instanceof Attachment || $attachment->getMail()->getId() !== $id) {
                throw ProblemException::notFound('Unknown attachment.');
            }
            if ($this->isAttached($id, (int) $attachment->getMedia()?->getId(), $shop?->getId(), $attachmentId)) {
                throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'duplicate']]);
            }
            $attachment->setShop($shop);
        });
    }

    /**
     * Removes the attachments from the template; the files stay in the media manager.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/mail-templates/{id}/attachments/delete', methods: ['POST'], name: 'mail_templates.attachments_delete', acl: 'mail:update', requirements: ['id' => self::ID])]
    public function delete(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        self::assertKnown($body, ['ids']);
        $ids = JsonBody::ids($body, 100);

        return $this->change($id, function (Mail $mail) use ($id, $ids): void {
            foreach ($ids as $attachmentId) {
                $attachment = $this->models->find(Attachment::class, $attachmentId);
                // Already removed by someone else: nothing left to do
                if ($attachment instanceof Attachment && $attachment->getMail()->getId() === $id) {
                    $this->models->remove($attachment);
                }
            }
        });
    }

    /**
     * Changes run one after the other, since the database allows duplicates for "all shops".
     *
     * @param callable(Mail): void $change
     *
     * @return array<string, mixed>
     */
    private function change(int $id, callable $change): array
    {
        $this->connection->beginTransaction();
        try {
            $mail = $this->connection->fetchOne('SELECT id FROM s_core_config_mails WHERE id = ? FOR UPDATE', [$id]) !== false
                ? $this->models->find(Mail::class, $id)
                : null;
            if (!$mail instanceof Mail) {
                throw ProblemException::notFound('Unknown mail template.');
            }
            $change($mail);
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
        // The collection of the loaded template does not know the change
        $this->models->refresh($mail);

        return $this->load($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT a.id, a.mediaID, a.shopID, s.name AS shop
             FROM s_core_config_mails_attachments a LEFT JOIN s_core_shops s ON s.id = a.shopID
             WHERE a.mailID = ? ORDER BY a.shopID, a.id',
            [$id]
        );
        $media = $this->media->byIds(array_values(array_unique(array_map(static fn (array $row): int => (int) $row['mediaID'], $rows))));

        return ['data' => array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'shopId' => $row['shopID'] !== null ? (int) $row['shopID'] : null,
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            // null: the file is gone, the shop sends the mail without it
            'medium' => $media[(int) $row['mediaID']] ?? null,
        ], $rows)];
    }

    private function isAttached(int $id, int $mediaId, ?int $shopId, int $exceptId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM s_core_config_mails_attachments WHERE mailID = ? AND mediaID = ? AND shopID <=> ? AND id <> ?',
            [$id, $mediaId, $shopId, $exceptId]
        ) !== false;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function shop(array $body): ?Shop
    {
        $shopId = $body['shopId'] ?? null;
        if ($shopId === null) {
            return null;
        }
        $shop = \is_int($shopId) && $shopId > 0 ? $this->models->find(Shop::class, $shopId) : null;
        if (!$shop instanceof Shop) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
        }

        return $shop;
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string>         $known
     */
    private static function assertKnown(array $body, array $known): void
    {
        foreach (array_keys($body) as $field) {
            if (!\in_array($field, $known, true)) {
                throw ProblemException::invalidFields([['field' => $field, 'code' => 'unknown']]);
            }
        }
    }
}
