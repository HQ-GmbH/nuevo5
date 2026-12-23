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

use Doctrine\Common\EventManager;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Enlight_Event_EventManager;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Psr\Log\LoggerInterface;
use Shopware\Components\Model\Configuration;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Emotion\Emotion;
use Shopware_Components_Translation;
use Throwable;

/**
 * Deletes shopping worlds with their elements, assignments, free text fields, translations and the copy made for the
 * preview. SEO URLs stay, as with the Ext JS module.
 *
 * @phpstan-import-type Pages from EmotionRefresh
 *
 * @phpstan-type Result array{id: int, status: 'blocked'|'deleted'|'failed'|'not_found', forceable?: bool, suggestion?: string|null, usages?: list<array<string, mixed>>}
 */
final class EmotionRemoval
{
    /**
     * Event after the commit, with "emotionId"
     */
    public const EVENT_DELETED = 'Nuevo5_AdminApi_Emotion_Deleted';

    public function __construct(
        private readonly Connection $connection,
        private ModelManager $models,
        private readonly UsageCheck $usages,
        private readonly Shopware_Components_Translation $translation,
        private readonly EmotionRefresh $refresh,
        private readonly Enlight_Event_EventManager $events,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * 409 with the usages; $force permits those that do not block.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->refresh->renew([$this->remove($id, $force, $context)]);
    }

    /**
     * Deletes each shopping world on its own: one that stays does not stop the others.
     *
     * @param list<int> $ids
     *
     * @return list<Result> in the order of the ids
     */
    public function deleteMany(array $ids, bool $force, AdminApiContext $context): array
    {
        $results = [];
        $changes = [];
        try {
            foreach ($this->childrenFirst($ids) as $id) {
                try {
                    $changes[] = $this->remove($id, $force, $context);
                    $results[$id] = ['id' => $id, 'status' => 'deleted'];
                } catch (ProblemException $problem) {
                    $results[$id] = self::result($id, $problem);
                } catch (Throwable $exception) {
                    // Without the message: it can contain texts of the record
                    $this->logger->error('Deleting a shopping world failed.', ['id' => $id, 'exception' => $exception::class, 'at' => basename($exception->getFile()) . ':' . $exception->getLine()]);
                    $results[$id] = ['id' => $id, 'status' => 'failed'];
                }
            }
        } finally {
            if ($changes !== []) {
                $this->refresh->renew($changes);
            }
        }

        return array_map(static fn (int $id): array => $results[$id], $ids);
    }

    /**
     * Deletes a copy made for the preview, never a shopping world itself. Without usages and events: nobody else knows it.
     *
     * @param string|null $before only if it was written before this time or its original is gone
     *
     * @return bool false if there is none with this id
     */
    public function deletePreview(int $copyId, ?string $before = null): bool
    {
        // Before the transaction: its first plain read fixes the state for all later ones, which must be that after the lock
        $originalId = (int) $this->connection->fetchOne('SELECT preview_id FROM s_emotion WHERE id = ?', [$copyId]);
        if ($originalId === 0) {
            return false;
        }
        $this->reopenModels();
        $this->connection->beginTransaction();
        try {
            // The original first, as when the preview is written: otherwise someone could renew the copy while it is deleted
            $hasOriginal = $this->connection->fetchOne('SELECT id FROM s_emotion WHERE id = ? FOR UPDATE', [$originalId]) !== false;
            $modified = $this->connection->fetchFirstColumn('SELECT modified FROM s_emotion WHERE id = ? AND preview_id = ? FOR UPDATE', [$copyId, $originalId]);
            $isDue = $modified !== [] && ($before === null || !$hasOriginal || $modified[0] === null || (string) $modified[0] < $before);
            if ($isDue) {
                $this->removeWithElements($copyId);
                $this->models->flush();
            }
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
        if ($isDue) {
            $this->refresh->renew([['emotions' => [$copyId], 'categories' => []]]);
        }

        return $isDue;
    }

    /**
     * @return Result
     */
    private static function result(int $id, ProblemException $problem): array
    {
        $answer = $problem->toArray();
        if ($problem->getStatus() === 404) {
            return ['id' => $id, 'status' => 'not_found'];
        }
        if (($answer['code'] ?? null) !== 'in_use') {
            throw $problem;
        }

        return ['id' => $id, 'status' => 'blocked', 'forceable' => $answer['forceable'], 'suggestion' => $answer['suggestion'], 'usages' => $answer['usages']];
    }

    /**
     * @return Pages pages that showed the shopping world
     */
    private function remove(int $id, bool $force, AdminApiContext $context): array
    {
        $this->reopenModels();
        $this->connection->beginTransaction();
        try {
            if ($this->connection->fetchOne('SELECT id FROM s_emotion WHERE id = ? AND preview_id IS NULL FOR UPDATE', [$id]) === false) {
                throw ProblemException::notFound('Unknown shopping world.');
            }
            $this->usages->assertDeletable(EmotionUsages::TYPE, $id, $force, $context);
            $pages = $this->refresh->pages($id);
            $this->removeReferences($id);
            foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE id = ? OR preview_id = ? ORDER BY id DESC', [$id, $id]) as $emotionId) {
                $this->removeWithElements((int) $emotionId);
            }
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
        $this->notify($id);

        return $pages;
    }

    /**
     * An error while writing closes the entity manager for good. The next shopping world gets a new one with the same
     * connection and listeners.
     */
    private function reopenModels(): void
    {
        $configuration = $this->models->getConfiguration();
        $listeners = $this->models->getEventManager();
        if (!$this->models->isOpen() && $configuration instanceof Configuration && $listeners instanceof EventManager) {
            $this->models = ModelManager::createInstance($this->connection, $configuration, $listeners);
        }
    }

    /**
     * Elements, views, values, assignments and free text fields go with the model, which finds them by the element: the
     * column emotionID of views can name another shopping world.
     */
    private function removeWithElements(int $id): void
    {
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_emotion_element WHERE emotionID = ?', [$id]) as $elementId) {
            $this->translation->delete(null, 'emotionElement', (int) $elementId);
        }
        $this->translation->delete(null, 'emotion', $id);
        $this->translation->delete(null, EmotionReader::ATTRIBUTE_TABLE, $id);
        $emotion = $this->models->find(Emotion::class, $id);
        if ($emotion !== null) {
            $this->models->remove($emotion);
        }
    }

    /**
     * Shopping worlds that replace this one for customer streams, and a master that is still stored at a shopping world
     * which is no landing page any more.
     */
    private function removeReferences(int $id): void
    {
        // Both columns have no index: search without a lock, then lock and read again only the rows that change
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE id <> ? AND ' . EmotionUsages::REPLACES . ' ORDER BY id', [$id, $id]) as $otherId) {
            $stored = EmotionFormat::numbers($this->connection->fetchOne('SELECT replacement FROM s_emotion WHERE id = ? FOR UPDATE', [$otherId]));
            $left = array_diff($stored, [$id]);
            if (\count($left) !== \count($stored)) {
                // Without a shopping world the shop expects NULL, not an empty text
                $this->connection->update('s_emotion', ['replacement' => $left !== [] ? '|' . implode('|', $left) . '|' : null], ['id' => (int) $otherId]);
            }
        }
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_emotion WHERE parent_id = ? AND is_landingpage = 0 ORDER BY id', [$id]) as $otherId) {
            $this->connection->update('s_emotion', ['parent_id' => null], ['id' => (int) $otherId, 'parent_id' => $id]);
        }
    }

    private function notify(int $id): void
    {
        try {
            $this->events->notify(self::EVENT_DELETED, ['emotionId' => $id]);
        } catch (Throwable $exception) {
            // The shopping world is gone already
            $this->logger->error('A listener of ' . self::EVENT_DELETED . ' failed.', ['id' => $id, 'exception' => $exception::class, 'at' => basename($exception->getFile()) . ':' . $exception->getLine()]);
        }
    }

    /**
     * A master can be deleted together with its landing pages for other devices.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function childrenFirst(array $ids): array
    {
        $children = array_map(intval(...), $this->connection->createQueryBuilder()
            ->select('id')
            ->from('s_emotion')
            ->where('id IN (:ids)')
            ->andWhere('parent_id IS NOT NULL')
            ->setParameter('ids', $ids, ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchFirstColumn());

        return [...array_values(array_intersect($ids, $children)), ...array_values(array_diff($ids, $children))];
    }
}
