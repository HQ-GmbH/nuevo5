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
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Emotion\Emotion;
use Shopware\Models\User\User;
use Throwable;

/**
 * Switches a shopping world on or off and changes its position, from the list.
 */
final class EmotionStatus
{
    private const MAX_POSITION = 2147483647;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly EmotionReader $reader,
        private readonly ComponentLibrary $components,
        private readonly EmotionWarnings $warnings,
        private readonly EmotionRefresh $refresh,
    ) {
    }

    /**
     * Changes the fields sent. "changed" is "statusChanged" of the last read.
     *
     * @param array<string, mixed> $body
     *
     * @return list<array<string, mixed>> warnings as after saving
     */
    public function change(int $id, array $body, AdminApiContext $context): array
    {
        $this->connection->beginTransaction();
        try {
            $row = $this->connection->fetchAssociative('SELECT id, active, position, is_landingpage, parent_id FROM s_emotion WHERE id = ? AND preview_id IS NULL FOR UPDATE', [$id]);
            if ($row === false) {
                throw ProblemException::notFound('Unknown shopping world.');
            }
            $body = ChangeGuard::check(EmotionList::statusChanged($row), $body, 'The shopping world was changed in the meantime.');
            ['active' => $active, 'position' => $position] = $this->check($body, $row);
            $write = $active !== ((int) $row['active'] === 1) || $position !== (int) $row['position'];
            if ($write) {
                $emotion = $this->models->find(Emotion::class, $id) ?? throw ProblemException::notFound('Unknown shopping world.');
                // Another request may have changed a shopping world that is already loaded
                $this->models->refresh($emotion);
                $emotion->setActive($active);
                $emotion->setPosition($position);
                $emotion->setModified(new DateTime());
                $userId = RunUsers::of($context)['userId'];
                $emotion->setUser($userId !== null ? $this->models->find(User::class, $userId) : null);
                $this->models->flush();
            }
            $after = $this->reader->raw($id);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
        $warnings = $this->warnings->find($after, array_column($this->components->all(null), null, 'id'));
        if ($write) {
            $this->refresh->afterSave(['emotion' => $row + $after['emotion']] + $after, $after);
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $row
     *
     * @return array{active: bool, position: int}
     */
    private function check(array $body, array $row): array
    {
        if ($body === []) {
            throw ProblemException::badRequest('"active" or "position" is required.');
        }
        $stored = ['active' => (int) $row['active'] === 1, 'position' => (int) $row['position']];
        $fields = new BodyFields($body, array_keys($stored));
        $active = \array_key_exists('active', $body) ? $fields->flag('active') : $stored['active'];
        // A stored position outside the limits stays valid until someone changes it
        $position = \array_key_exists('position', $body) && $body['position'] !== $stored['position'] ? $fields->integer('position', 1, self::MAX_POSITION) : $stored['position'];
        if ($active && !$stored['active'] && (int) $row['is_landingpage'] === 1 && (int) $row['parent_id'] === 0
            && $this->connection->fetchOne('SELECT 1 FROM s_emotion_shops WHERE emotion_id = ? LIMIT 1', [$row['id']]) === false
        ) {
            // Without a shop the landing page would be nowhere
            $fields->error('shopIds', 'required');
        }
        $fields->assertValid();

        return ['active' => $active, 'position' => $position];
    }
}
