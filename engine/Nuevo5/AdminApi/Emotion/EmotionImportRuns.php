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

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Runs\BackgroundRuns;
use Nuevo5\AdminApi\Runs\OwnedRunProgress;
use Nuevo5\AdminApi\Runs\OwnTableRunHandler;
use Nuevo5\AdminApi\Runs\RunProgress;
use Nuevo5\AdminApi\Runs\RunUsers;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Dbal\ShopLock;
use Nuevo5\PluginMigration\Migration\Workspace;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Shopware\Components\Api\Resource\EmotionPreset as PresetResource;
use Shopware\Components\Api\Resource\Media as MediaResource;
use Shopware\Components\Emotion\EmotionTranslationImporter;
use Shopware\Components\Emotion\Preset\PresetDataSynchronizerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Emotion\Preset;
use Shopware_Components_Translation;
use Throwable;
use UnexpectedValueException;

/**
 * Imports of shopping worlds (docs/backend/emotion-transfer.md, table of migration 3232). The upload is checked and
 * writes nothing into the shop. After the start each step puts the pictures and videos of one element into the media
 * manager; the last one creates the shopping world with everything in one transaction. An import belongs to the user or
 * access key that uploaded the file.
 *
 * @phpstan-import-type Package from EmotionImportPackage
 * @phpstan-import-type Content from EmotionPresetData
 */
class EmotionImportRuns implements OwnTableRunHandler, OwnedRunProgress
{
    public const TYPE = 'emotion_import';
    public const TABLE = 's_nuevo5_emotion_import_runs';

    public const CHECKED = 'checked';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';

    private const LOCK_PREFIX = 'nuevo5_emotion_import_';

    private const DIRECTORY = '/^[0-9]{8}-[0-9]{6}-[0-9a-f]{16}$/D';

    /**
     * Small imports are finished by the request that starts them
     */
    private const DIRECT_SECONDS = 5;

    /**
     * A step that ends PHP itself (memory, time) is repeated by the next worker, but not for ever: all other runs wait
     * behind it
     */
    private const MAX_ATTEMPTS = 3;

    /**
     * How long a cancellation waits for the end of the current step
     */
    private const CANCEL_SECONDS = 15;

    private const KEEP_CHECKED_HOURS = 24;
    private const KEEP_DAYS = 30;
    private const MAX_LISTED = 20;

    /**
     * Album of the media manager for shopping worlds
     */
    private const ALBUM_ID = -3;

    private const OPTIONS = ['name', 'translationShops', 'landingPage', 'categoryIds', 'shopIds'];

    /**
     * Pictures without a component handler that are in the media manager already: id by the value in the file
     */
    private const ADOPTED = 'nuevo5Adopted';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly EmotionImportPackage $packages,
        private readonly EmotionPresetData $data,
        private readonly EmotionPlugins $plugins,
        private readonly EmotionInput $input,
        private readonly EmotionWriter $writer,
        private readonly EmotionReader $reader,
        private readonly PresetResource $presets,
        private readonly PresetDataSynchronizerInterface $synchronizer,
        private readonly MediaResource $media,
        private readonly EmotionTranslationImporter $translations,
        private readonly Shopware_Components_Translation $translation,
        private readonly RunUsers $users,
        private readonly LoggerInterface $logger,
        private readonly string $directory,
    ) {
    }

    /**
     * Checks an uploaded file. The file itself is not kept, only what was extracted from it.
     */
    public function upload(string $zipFile, string $fileName, AdminApiContext $context): int
    {
        $this->cleanup();
        $workspace = $this->workspace();
        $directory = $workspace->create();
        try {
            $package = $this->packages->open($zipFile, $directory);
            try {
                $content = $this->read($package, $context);
            } catch (UnexpectedValueException) {
                throw EmotionImportPackage::unreadable();
            }
            $sent = $package['presetData']['name'] ?? null;
            $cleaned = \is_string($sent) && EmotionPresetData::storable($sent) !== $sent;
            $user = RunUsers::of($context);
            $fileName = mb_scrub($fileName, 'UTF-8');
            $name = $content['name'] !== '' ? $content['name'] : mb_substr(pathinfo($fileName, \PATHINFO_FILENAME), 0, 255);
            $this->connection->insert(self::TABLE, [
                'user_id' => $user['userId'],
                'token_id' => $user['tokenId'],
                'directory' => basename($directory),
                'file_name' => mb_substr($fileName, 0, 255),
                'package' => json_encode($package, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
                'options' => json_encode(['name' => EmotionPresetData::storable($name), 'nameCleaned' => $cleaned || EmotionPresetData::storable($name) !== $name], \JSON_THROW_ON_ERROR),
                'total' => \count($package['presetData']['elements']) + 1,
                'warnings' => json_encode($content['warnings'], \JSON_THROW_ON_ERROR),
                'status' => self::CHECKED,
                'created_at' => self::now(),
            ]);

            return (int) $this->connection->lastInsertId();
        } catch (Throwable $exception) {
            $workspace->remove($directory);
            throw $exception;
        }
    }

    /**
     * Own imports that are still running, the latest first.
     *
     * @return list<array{id: int, fileName: string, name: string, done: int, total: int, createdAt: string}>
     */
    public function running(AdminApiContext $context): array
    {
        $user = RunUsers::of($context);

        return array_map(
            static fn (array $run): array => [
                'id' => (int) $run['id'],
                'fileName' => (string) $run['file_name'],
                'name' => (string) (self::decode($run['options'])['name'] ?? ''),
                'done' => (int) $run['done'],
                'total' => (int) $run['total'],
                'createdAt' => (string) $run['created_at'],
            ],
            $this->connection->fetchAllAssociative(
                'SELECT id, file_name, options, done, total, created_at FROM ' . self::TABLE . ' WHERE status = ? AND user_id <=> ? AND token_id <=> ? ORDER BY id DESC LIMIT ' . self::MAX_LISTED,
                [self::RUNNING, $user['userId'], $user['tokenId']]
            )
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id, AdminApiContext $context): array
    {
        $run = $this->own($id, $context);
        $options = self::decode($run['options']);
        $answer = [
            'id' => (int) $run['id'],
            'status' => (string) $run['status'],
            'fileName' => (string) $run['file_name'],
            'name' => (string) ($options['name'] ?? ''),
            'elementCount' => (int) $run['total'] - 1,
            'done' => (int) $run['done'],
            'total' => (int) $run['total'],
            'emotionId' => $run['emotion_id'] !== null ? (int) $run['emotion_id'] : null,
            // Pictures and videos that are in the media manager, also after an error
            'mediaCount' => (int) ($options['mediaCount'] ?? 0),
            'warnings' => self::decode($run['warnings']),
            'createdAt' => (string) $run['created_at'],
            'finishedAt' => $run['finished_at'] !== null ? (string) $run['finished_at'] : null,
        ] + BackgroundRuns::present($run);
        if ($run['status'] !== self::CHECKED) {
            return $answer;
        }
        $package = self::package($run);
        $content = $this->read($package, $context);
        $plugins = $this->plugins->status([$package['requiredPlugins']])[0];
        $mapping = $this->translations->getLocaleMapping();
        $shops = $this->shops();

        return [
            'landingPage' => $content['settings']['landingPage'] === true,
            'assetCount' => \count(array_unique(self::assets($package['presetData']))),
            'plugins' => $plugins,
            'components' => ['missing' => $content['missing']],
            'translations' => array_map(static function (array $translation) use ($mapping, $shops): array {
                $shopId = (int) ($mapping[$translation['locale']][$translation['shop']] ?? 0);

                return [
                    'key' => $translation['key'],
                    'locale' => $translation['locale'],
                    'shopName' => $translation['shop'],
                    'suggestedShopId' => \in_array($shopId, array_column($shops, 'id'), true) ? $shopId : null,
                ];
            }, $package['translations']),
            'shops' => $shops,
            'startable' => EmotionPlugins::areUsable($plugins) && $content['missing'] === [],
            'warnings' => [
                ...(($options['nameCleaned'] ?? false) === true ? [['code' => EmotionPresetData::CHARACTERS_REMOVED, 'names' => ['name']]] : []),
                ...$content['warnings'],
                ...self::cleaned($package['translations']),
            ],
        ] + $answer;
    }

    /**
     * @param array<string, mixed> $body
     */
    public function start(int $id, array $body, AdminApiContext $context): void
    {
        $this->own($id, $context);
        $this->locked($id, function () use ($id, $body, $context): void {
            $run = $this->own($id, $context);
            if ($run['status'] !== self::CHECKED) {
                throw new ProblemException(409, 'Conflict', 'The import was started already.', extensions: ['code' => 'closed']);
            }
            $package = self::package($run);
            $content = $this->read($package, $context);
            $options = $this->options($body, $package, $content, self::decode($run['options']));
            $plugins = $this->plugins->status([$package['requiredPlugins']])[0];
            if (!EmotionPlugins::areUsable($plugins) || $content['missing'] !== []) {
                throw EmotionPresets::pluginsMissing($plugins, $content['missing']);
            }
            // The services of the core that adopt the media work on a preset
            $data = $package['presetData'];
            foreach (['assets', 'nuevo5Media'] as $name) {
                foreach ($data['syncData'][$name] ?? [] as $key => $path) {
                    $data['syncData'][$name][$key] = 'file://' . $this->path((string) $run['directory']) . '/' . EmotionImportPackage::FILES . '/' . $path;
                }
            }
            $name = self::presetName($id, (string) $run['directory']);
            $this->connection->executeStatement('DELETE FROM s_emotion_presets WHERE name = ? AND hidden = 1', [$name]);
            $preset = $this->presets->create([
                'name' => $name,
                'hidden' => true,
                'custom' => true,
                'assetsImported' => false,
                'requiredPlugins' => [],
                'presetData' => json_encode($data, \JSON_THROW_ON_ERROR),
                'emotionTranslations' => '[]',
            ]);
            $this->connection->update(self::TABLE, [
                'options' => json_encode($options, \JSON_THROW_ON_ERROR),
                'preset_id' => (int) $preset->getId(),
                'status' => self::RUNNING,
                'background' => 1,
            ], ['id' => $id]);
        });

        $until = microtime(true) + self::DIRECT_SECONDS;
        try {
            while (microtime(true) < $until && $this->runStatus($id) === self::RUNNING) {
                $this->work($id, $context);
                $this->clearModels();
            }
        } catch (ProblemException) {
            // The worker was faster and goes on
        }
    }

    /**
     * Cancels an import or removes it from the list. A shopping world that was created and pictures in the media manager
     * stay.
     */
    public function delete(int $id, AdminApiContext $context): void
    {
        $this->own($id, $context);
        $this->locked($id, function () use ($id, $context): void {
            $this->remove($this->own($id, $context));
        }, self::CANCEL_SECONDS);
    }

    /**
     * Deletes files nobody imported after a day, finished imports after 30 days, and what an aborted request left.
     */
    public function cleanup(): int
    {
        $count = 0;
        foreach ($this->connection->fetchAllAssociative(
            'SELECT id FROM ' . self::TABLE . ' WHERE (status = ? AND created_at < ?) OR (status IN (?) AND (finished_at < ? OR directory IS NOT NULL))',
            [self::CHECKED, self::before(self::KEEP_CHECKED_HOURS . ' hours'), [self::DONE, self::FAILED], self::before(self::KEEP_DAYS . ' days')],
            [2 => ArrayParameterType::STRING]
        ) as $run) {
            try {
                $this->locked((int) $run['id'], function () use ($run): void {
                    // Read again: it may have been started since
                    $run = $this->connection->fetchAssociative('SELECT id, directory, preset_id, status, finished_at FROM ' . self::TABLE . ' WHERE id = ?', [(int) $run['id']]);
                    if ($run === false || $run['status'] === self::RUNNING) {
                        return;
                    }
                    if ($run['status'] === self::CHECKED || (string) $run['finished_at'] < self::before(self::KEEP_DAYS . ' days')) {
                        $this->remove($run);
                    } else {
                        $this->removeFiles($run);
                    }
                });
                ++$count;
            } catch (Throwable $exception) {
                $this->logger->warning('An import of a shopping world could not be cleaned up.', ['run' => (int) $run['id'], 'exception' => $exception::class]);
            }
        }
        $known = $this->connection->fetchFirstColumn('SELECT directory FROM ' . self::TABLE . ' WHERE directory IS NOT NULL');
        foreach (glob($this->directory . '/*', \GLOB_ONLYDIR) ?: [] as $directory) {
            if (preg_match(self::DIRECTORY, basename($directory)) === 1 && !\in_array(basename($directory), $known, true) && filemtime($directory) < time() - self::KEEP_CHECKED_HOURS * 3600) {
                $this->workspace()->remove($directory);
            }
        }

        return $count;
    }

    public function runType(): string
    {
        return self::TYPE;
    }

    public function workingStatuses(): array
    {
        return [self::RUNNING];
    }

    public function workStep(int $runId, string $status): int
    {
        return $this->work($runId, null);
    }

    public function pendingRuns(int $limit): array
    {
        return array_map(
            static fn (mixed $id): array => ['id' => (int) $id, 'status' => self::RUNNING],
            $this->connection->fetchFirstColumn('SELECT id FROM ' . self::TABLE . ' WHERE background = 1 AND status = ? ORDER BY id LIMIT ' . max(1, $limit), [self::RUNNING])
        );
    }

    public function pendingCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE background = 1 AND status = ?', [self::RUNNING]);
    }

    public function runStatus(int $runId): ?string
    {
        $status = $this->connection->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $status !== false ? (string) $status : null;
    }

    public function stopRun(int $runId, string $reason): void
    {
        $this->fail($runId, $reason);
    }

    public function runRights(): array
    {
        return [['emotion', 'create']];
    }

    public function isOwnRun(int $runId, AdminApiContext $context): bool
    {
        return $this->find($runId, $context) !== null;
    }

    public function runProgress(int $runId): ?RunProgress
    {
        $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$runId]);

        return $run !== false ? RunProgress::ofRow(
            $run,
            (int) $run['done'],
            (int) $run['total'],
            $run['status'] !== self::RUNNING,
            $run['emotion_id'] !== null ? ['emotionId' => (int) $run['emotion_id']] : null
        ) : null;
    }

    /**
     * @param AdminApiContext|null $context of the request that starts the import; the worker acts for the user of the run
     */
    private function work(int $id, ?AdminApiContext $context): int
    {
        return $this->locked($id, function () use ($id, $context): int {
            $run = $this->connection->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);
            if ($run === false || $run['status'] !== self::RUNNING) {
                throw new ProblemException(409, 'Conflict', 'The import is finished.', extensions: ['code' => 'closed']);
            }
            if ((int) $run['attempts'] >= self::MAX_ATTEMPTS) {
                $this->fail($id, 'aborted');

                return 1;
            }
            // Before the step and outside of its transaction, so that it also counts if PHP ends in the step
            $this->connection->update(self::TABLE, ['attempts' => (int) $run['attempts'] + 1], ['id' => $id]);
            try {
                if ((int) $run['done'] < (int) $run['total'] - 1) {
                    $this->adoptMedia($run);
                } else {
                    $this->finish($run, $context ?? $this->users->context(
                        $run['user_id'] !== null ? (int) $run['user_id'] : null,
                        $run['token_id'] !== null ? (int) $run['token_id'] : null
                    ));
                }
            } catch (Throwable $exception) {
                $code = $exception instanceof ProblemException ? $exception->toArray()['code'] ?? null : null;
                $this->logger->error('The import of a shopping world failed.', ['run' => $id, 'exception' => $exception]);
                $this->fail($id, \is_string($code) ? $code : 'error');
            }

            return 1;
        });
    }

    /**
     * Pictures and videos of the next element. Together with the progress in one transaction, so that a step that was
     * aborted adopts nothing twice.
     *
     * @param array<string, mixed> $run
     */
    private function adoptMedia(array $run): void
    {
        $index = (int) $run['done'];
        $this->transactional(function () use ($run, $index): void {
            $preset = $this->preset($run);
            $this->synchronizer->importElementAssets($preset, 'nuevo5-' . $index);
            $data = self::decode($preset->getPresetData());
            foreach ($data['elements'][$index]['data'] ?? [] as $number => $row) {
                $value = \is_array($row) ? $row['value'] ?? null : null;
                $file = \is_string($value) ? $data['syncData']['nuevo5Media'][$value] ?? null : null;
                if (!\is_string($file)) {
                    continue;
                }
                if (!isset($data['syncData'][self::ADOPTED][$value])) {
                    $medium = $this->media->internalCreateMediaByFileLink($file, self::ALBUM_ID);
                    $this->models->flush();
                    $data['syncData'][self::ADOPTED][$value] = ['id' => (int) $medium->getId(), 'path' => (string) $medium->getPath()];
                }
                $data['elements'][$index]['data'][$number]['value'] = $data['syncData'][self::ADOPTED][$value]['path'];
            }
            $preset->setPresetData(json_encode($data, \JSON_THROW_ON_ERROR));
            $this->models->flush();
            $options = ['mediaCount' => \count(self::adopted($data))] + self::decode($run['options']);
            $this->connection->update(self::TABLE, ['done' => $index + 1, 'attempts' => 0, 'options' => json_encode($options, \JSON_THROW_ON_ERROR)], ['id' => (int) $run['id']]);
        });
    }

    /**
     * Creates the shopping world: always inactive, without a time range and without a master.
     *
     * @param array<string, mixed> $run
     */
    private function finish(array $run, AdminApiContext $context): void
    {
        if (!$context->isAllowed('emotion', 'create')) {
            throw new ProblemException(409, 'Conflict', 'The user may no longer create shopping worlds.', extensions: ['code' => 'forbidden']);
        }
        $id = (int) $run['id'];
        $data = self::decode($this->preset($run)->getPresetData());
        $ids = self::adopted($data);
        $paths = $ids === [] ? [] : array_map(strval(...), $this->connection->fetchFirstColumn('SELECT path FROM s_media WHERE id IN (?)', [$ids], [ArrayParameterType::INTEGER]));
        $content = $this->data->read($data, $context->getIdentity()->locale ?? null, $paths, true);
        if ($content['missing'] !== []) {
            throw EmotionPresets::pluginsMissing([], $content['missing']);
        }
        $options = self::decode($run['options']);
        $settings = array_intersect_key($options, ['name' => true, 'landingPage' => true, 'categoryIds' => true, 'shopIds' => true]);
        // A shop can be deleted while the import runs
        $existing = array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_core_shops'));
        $settings['shopIds'] = array_values(array_intersect($settings['shopIds'] ?? [], $existing));
        $shops = array_intersect($options['translationShops'] ?? [], $existing);
        $chosen = array_values(array_filter(self::package($run)['translations'], static fn (array $translation): bool => isset($shops[$translation['key']])));
        $warnings = [...$content['warnings'], ...self::cleaned($chosen)];
        $translations = $this->translated($chosen, $shops, $content, $warnings);
        $saved = $this->writer->createPlanned(
            EmotionPresetData::plan($content, ['active' => false] + $settings),
            $context,
            function (int $emotionId, array $created) use ($id, $run, $translations, $warnings): void {
                foreach ($translations as $translation) {
                    if ($translation['emotion'] !== []) {
                        $this->translation->write((string) $translation['shopId'], 'emotion', $emotionId, $translation['emotion']);
                    }
                    foreach ($translation['elements'] as $index => $texts) {
                        if (isset($created['e' . $index]) && $texts !== []) {
                            $this->translation->write((string) $translation['shopId'], 'emotionElement', $created['e' . $index], $texts);
                        }
                    }
                }
                // In the same transaction, so that the shopping world is never created twice
                $this->connection->update(self::TABLE, [
                    'status' => self::DONE,
                    'done' => (int) $run['total'],
                    'background' => 0,
                    'emotion_id' => $emotionId,
                    'warnings' => json_encode($warnings, \JSON_THROW_ON_ERROR),
                    'finished_at' => self::now(),
                ], ['id' => $id]);
            }
        );
        $this->connection->update(self::TABLE, ['warnings' => json_encode([...$warnings, ...$saved['warnings']], \JSON_THROW_ON_ERROR)], ['id' => $id]);
        $this->removeFiles($run);
    }

    /**
     * Names the translations whose texts lost characters the shop cannot store.
     *
     * @param list<array<string, mixed>> $translations
     *
     * @return list<array{code: string, names: list<string>}>
     */
    private static function cleaned(array $translations): array
    {
        $names = array_map(
            static fn (array $translation): string => $translation['shop'] . ' (' . $translation['locale'] . ')',
            array_values(array_filter($translations, static fn (array $translation): bool => ($translation['cleaned'] ?? false) === true))
        );

        return $names !== [] ? [['code' => EmotionPresetData::CHARACTERS_REMOVED, 'names' => $names]] : [];
    }

    /**
     * Translations for the chosen shops. Pictures of a translation are not part of the file, so only those this shop has
     * are kept.
     *
     * @param list<array<string, mixed>> $translations
     * @param array<string, int|null>    $shops        by key of the translation
     * @param Content                    $content
     * @param list<array<string, mixed>> $warnings
     *
     * @return list<array{shopId: int, emotion: array<string, string>, elements: array<int, array<string, string>>}>
     */
    private function translated(array $translations, array $shops, array $content, array &$warnings): array
    {
        $types = $this->reader->mediaTypes();
        $chosen = [];
        foreach ($translations as $translation) {
            $shopId = $shops[$translation['key']] ?? null;
            if ($shopId === null) {
                continue;
            }
            $elements = [];
            foreach ($translation['elements'] as $index => $texts) {
                $element = $content['elements'][$index] ?? null;
                $lost = [];
                foreach ($element !== null ? $element['component']['fields'] : [] as $field) {
                    $value = $texts[$field['name']] ?? '';
                    if ($value !== '' && EmotionPresetData::isMedia($field, $types) && $this->reader->media([$value]) === []) {
                        unset($texts[$field['name']]);
                        $lost[] = (string) ($field['form']['label'] ?? $field['label']);
                    }
                }
                if ($lost !== [] && $element !== null) {
                    $warnings[] = ['code' => EmotionPresetData::ASSET_MISSING, 'element' => (int) $index + 1, 'component' => (string) $element['component']['name'], 'fields' => $lost, 'shopId' => $shopId];
                }
                $elements[(int) $index] = $texts;
            }
            $chosen[] = ['shopId' => $shopId, 'emotion' => $translation['emotion'], 'elements' => $elements];
        }

        return $chosen;
    }

    /**
     * @param array<string, mixed>    $body
     * @param Package                 $package
     * @param Content                 $content
     * @param array<array-key, mixed> $stored
     *
     * @return array<string, mixed>
     */
    private function options(array $body, array $package, array $content, array $stored): array
    {
        $errors = [];
        foreach (array_diff(array_keys($body), self::OPTIONS) as $name) {
            $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
        }
        $settings = ['name' => (string) ($stored['name'] ?? ''), 'landingPage' => $content['settings']['landingPage'], 'categoryIds' => [], 'shopIds' => []];
        $checked = $this->input->settings(array_diff_key(array_intersect_key($body, array_flip(self::OPTIONS)), ['translationShops' => true]), $settings + $content['settings'] + ['active' => false]);
        foreach ($checked['errors'] as $error) {
            $errors[] = ['field' => substr($error['field'], \strlen('settings.')), 'code' => $error['code']];
        }
        $settings = array_intersect_key($checked['values'], $settings) + $settings;
        if ($settings['name'] === '' && $checked['errors'] === []) {
            $errors[] = ['field' => 'name', 'code' => 'required'];
        }

        $sent = $body['translationShops'] ?? [];
        $keys = array_column($package['translations'], 'key');
        if (!\is_array($sent) || ($sent !== [] && array_is_list($sent))) {
            $errors[] = ['field' => 'translationShops', 'code' => 'type'];
            $sent = array_fill_keys($keys, null);
        }
        foreach (array_diff(array_keys($sent), $keys) as $key) {
            $errors[] = ['field' => 'translationShops.' . $key, 'code' => 'unknown'];
        }
        $shopIds = array_column($this->shops(), 'id');
        $chosen = [];
        foreach ($keys as $key) {
            $shopId = $sent[$key] ?? null;
            $code = match (true) {
                // Skipping a translation has to be said
                !\array_key_exists($key, $sent) => 'required',
                $shopId === null => null,
                !\is_int($shopId) => 'type',
                !\in_array($shopId, $shopIds, true) => 'not_found',
                \in_array($shopId, $chosen, true) => 'duplicate',
                default => null,
            };
            if ($code !== null) {
                $errors[] = ['field' => 'translationShops.' . $key, 'code' => $code];
            }
            $chosen[$key] = $code === null ? $shopId : null;
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $settings + ['translationShops' => $chosen];
    }

    /**
     * @param Package $package
     *
     * @return Content
     */
    private function read(array $package, AdminApiContext $context): array
    {
        return $this->data->read($package['presetData'], $context->getIdentity()->locale ?? null, array_map(strval(...), array_keys(self::assets($package['presetData']))), true);
    }

    /**
     * Files of the package by the value that names them.
     *
     * @param array<string, mixed> $data
     *
     * @return array<array-key, string>
     */
    private static function assets(array $data): array
    {
        return $data['syncData']['assets'] + ($data['syncData']['nuevo5Media'] ?? []);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return list<int> ids of the media that were adopted
     */
    private static function adopted(array $data): array
    {
        return array_values(array_unique(array_map(intval(...), [
            ...array_values($data['syncData']['importedAssets'] ?? []),
            ...array_column($data['syncData'][self::ADOPTED] ?? [], 'id'),
        ])));
    }

    /**
     * Shops that can have a translation; the default shop shows the original.
     *
     * @return list<array{id: int, name: string, locale: string}>
     */
    private function shops(): array
    {
        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'locale' => (string) $row['locale']],
            $this->connection->fetchAllAssociative('SELECT s.id, s.name, l.locale FROM s_core_shops s LEFT JOIN s_core_locales l ON l.id = s.locale_id WHERE s.`default` = 0 ORDER BY s.`position`, s.id')
        );
    }

    /**
     * The import of this user or access key; those of others do not exist for it.
     *
     * @return array<string, mixed>
     */
    private function own(int $id, AdminApiContext $context): array
    {
        return $this->find($id, $context) ?? throw ProblemException::notFound('Unknown import.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function find(int $id, AdminApiContext $context): ?array
    {
        $user = RunUsers::of($context);

        return $this->connection->fetchAssociative(
            'SELECT * FROM ' . self::TABLE . ' WHERE id = ? AND user_id <=> ? AND token_id <=> ?',
            [$id, $user['userId'], $user['tokenId']]
        ) ?: null;
    }

    /**
     * @param array<string, mixed> $run
     */
    private function preset(array $run): Preset
    {
        $preset = $run['preset_id'] !== null ? $this->models->find(Preset::class, (int) $run['preset_id']) : null;
        if (!$preset instanceof Preset) {
            throw new RuntimeException('The data of the import is gone.');
        }
        $this->models->refresh($preset);

        return $preset;
    }

    private function fail(int $id, string $reason): void
    {
        $run = $this->connection->fetchAssociative('SELECT id, directory, preset_id FROM ' . self::TABLE . ' WHERE id = ? AND status = ?', [$id, self::RUNNING]);
        if ($run === false) {
            return;
        }
        $this->connection->update(self::TABLE, [
            'status' => self::FAILED,
            'background' => 0,
            'background_error' => mb_substr($reason, 0, 255),
            'finished_at' => self::now(),
        ], ['id' => $id]);
        $this->removeFiles($run);
    }

    /**
     * @param array<string, mixed> $run
     */
    private function remove(array $run): void
    {
        $this->removeFiles($run);
        $this->connection->delete(self::TABLE, ['id' => (int) $run['id']]);
    }

    /**
     * Files, hidden preset and content. Without the models, which cannot be used after an error of the database.
     *
     * @param array<string, mixed> $run
     */
    private function removeFiles(array $run): void
    {
        if ($run['preset_id'] !== null) {
            $this->connection->executeStatement('DELETE FROM s_emotion_presets WHERE id = ? AND hidden = 1', [(int) $run['preset_id']]);
        }
        $directory = (string) $run['directory'];
        if ($directory !== '') {
            // Also one whose id is not in the run, because the request ended in between
            $this->connection->executeStatement('DELETE FROM s_emotion_presets WHERE name = ? AND hidden = 1', [self::presetName((int) $run['id'], $directory)]);
        }
        if (preg_match(self::DIRECTORY, $directory) === 1 && is_dir($this->path($directory))) {
            $this->workspace()->remove($this->path($directory));
        }
        $this->connection->update(self::TABLE, ['directory' => null, 'preset_id' => null, 'package' => null], ['id' => (int) $run['id']]);
    }

    /**
     * Name of the hidden preset; the random part keeps it apart from a preset somebody calls "Import 5".
     */
    private static function presetName(int $id, string $directory): string
    {
        return 'import-' . $id . '-' . substr($directory, -16);
    }

    private function path(string $directory): string
    {
        return $this->directory . '/' . $directory;
    }

    private function workspace(): Workspace
    {
        return new Workspace($this->directory);
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return Package
     */
    private static function package(array $run): array
    {
        /** @var Package $package */
        $package = self::decode($run['package']);

        return $package;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function decode(mixed $json): array
    {
        $data = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($data) ? $data : [];
    }

    private static function now(): string
    {
        return (new DateTimeImmutable())->format('Y-m-d H:i:s');
    }

    private static function before(string $span): string
    {
        return (new DateTimeImmutable('-' . $span))->format('Y-m-d H:i:s');
    }

    private function clearModels(): void
    {
        if ($this->models->isOpen()) {
            $this->models->clear();
        }
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function locked(int $id, callable $work, int $seconds = 0): mixed
    {
        if (!ShopLock::acquire($this->connection, self::LOCK_PREFIX . $id, $seconds)) {
            throw new ProblemException(409, 'Conflict', 'Another process works on this import.', extensions: ['code' => 'busy']);
        }
        try {
            return $work();
        } finally {
            ShopLock::release($this->connection, self::LOCK_PREFIX . $id);
        }
    }

    /**
     * @param callable(): void $work
     */
    private function transactional(callable $work): void
    {
        $this->connection->beginTransaction();
        try {
            $work();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }
    }
}
