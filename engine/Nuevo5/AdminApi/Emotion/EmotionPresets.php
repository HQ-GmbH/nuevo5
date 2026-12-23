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

use Closure;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Media\MediaLibrary;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\Components\Dbal\ShopLock;
use Psr\Log\LoggerInterface;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Resource\EmotionPreset as PresetResource;
use Shopware\Components\Emotion\Preset\Exception\PresetAssetImportException;
use Shopware\Components\Emotion\Preset\PresetDataSynchronizerInterface;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Slug\SlugInterface;
use Shopware\Models\Emotion\Preset;
use Shopware\Models\Media\Media;
use Shopware\Models\Shop\Locale;
use Throwable;
use UnexpectedValueException;

/**
 * Presets of shopping worlds (s_emotion_presets), those of the user and those of plugins. Hidden ones belong to an
 * import or export and are not found.
 *
 * @phpstan-import-type Plugin from EmotionPlugins
 *
 * @phpstan-type Text array{locale: string, label: string, description: string}
 */
final class EmotionPresets
{
    private const LOCK_PREFIX = 'nuevo5_emotion_preset_';

    private const FALLBACK_LOCALE = 'de_DE';

    private const COLUMNS = 'id, name, premium, custom, thumbnail, preview, required_plugins, assets_imported';

    private const FIELDS = ['label', 'description', 'thumbnail', 'preview', 'source', 'translations'];

    private const MAX_LABEL = 255;
    private const MAX_DESCRIPTION = 10000;
    private const MAX_TRANSLATIONS = 100;

    /**
     * Elements whose files are already in the media manager (list of the keys "syncKey"), as long as not all are
     */
    private const DONE = 'nuevo5Done';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly PresetResource $resource,
        private readonly PresetDataSynchronizerInterface $synchronizer,
        private readonly SlugInterface $slug,
        private readonly EmotionPresetSource $source,
        private readonly EmotionPresetData $data,
        private readonly EmotionPlugins $plugins,
        private readonly EmotionPresetImage $images,
        private readonly MediaLibrary $media,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param string|null $search part of the name or description
     * @param bool|null   $usable only those whose plugins are there, or only the others
     *
     * @return list<array<string, mixed>>
     */
    public function list(?string $search, ?bool $usable, AdminApiContext $context): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT ' . self::COLUMNS . ' FROM s_emotion_presets WHERE hidden = 0 ORDER BY id');
        $presets = $this->present($rows, self::locale($context));
        $search = mb_strtolower(trim((string) $search));
        $presets = array_values(array_filter($presets, static fn (array $preset): bool => ($usable === null || $preset['usable'] === $usable)
            && ($search === '' || str_contains(mb_strtolower($preset['label'] . "\n" . $preset['description']), $search))));
        usort($presets, static fn (array $a, array $b): int => [$b['custom'], mb_strtolower($a['label']), $a['id']] <=> [$a['custom'], mb_strtolower($b['label']), $b['id']]);

        return $presets;
    }

    /**
     * @return array<string, mixed>
     */
    public function get(int $id, AdminApiContext $context): array
    {
        $row = $this->row($id);
        $texts = $this->texts([$id])[$id] ?? [];

        return $this->present([$row], self::locale($context))[0] + ['translations' => $texts, 'changed' => self::fingerprint($row, $texts)];
    }

    /**
     * @param array<string, mixed> $body
     */
    public function create(array $body, AdminApiContext $context): int
    {
        $values = $this->check($body, null, [], $context);
        $name = $this->name((string) $values['label']);
        $source = $this->source->read($body['source'] ?? null, $context);

        try {
            return $this->transactional(fn (): int => (int) $this->resource->create([
                'name' => $name,
                'thumbnail' => $values['thumbnail'],
                'preview' => $values['preview'],
                'translations' => $values['texts'],
                'custom' => true,
                'hidden' => false,
                'assetsImported' => true,
                'emotionTranslations' => '[]',
            ] + $source, self::locale($context))->getId());
        } catch (CustomValidationException|UniqueConstraintViolationException) {
            // Somebody else was faster with the same name
            throw ProblemException::invalidFields([['field' => 'label', 'code' => 'exists']]);
        }
    }

    /**
     * Changes the fields sent; texts of languages that are not sent stay. "changed" is the value of the last read.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body, AdminApiContext $context): void
    {
        $this->transactional(function () use ($id, $body, $context): void {
            $row = $this->row($id, true);
            self::assertOwn($row);
            $texts = $this->texts([$id])[$id] ?? [];
            $body = ChangeGuard::check(self::fingerprint($row, $texts), $body, 'The preset was changed in the meantime.');
            $values = $this->check($body, $row, $texts, $context);
            $source = isset($body['source']) ? $this->source->read($body['source'], $context) + ['assetsImported' => true, 'emotionTranslations' => '[]'] : [
                'requiredPlugins' => json_decode((string) $row['required_plugins'], true) ?? [],
            ];
            $this->models->clear();
            // The service of the core removes all texts first, so all of them go with it
            $this->resource->update($id, [
                'name' => (string) $row['name'],
                'thumbnail' => $values['thumbnail'],
                'preview' => $values['preview'],
                'translations' => $values['texts'],
            ] + $source, self::locale($context));
        });
    }

    public function delete(int $id): void
    {
        $this->transactional(function () use ($id): void {
            self::assertOwn($this->row($id, true));
            $this->resource->delete($id);
        });
    }

    /**
     * Puts the pictures and videos of the next element into the media manager; to be repeated until "finished". What is
     * done is kept in the preset, so that it can go on after an interruption.
     *
     * @return array{done: int, total: int, finished: bool}
     */
    public function importAssets(int $id): array
    {
        $this->row($id);
        $lock = self::LOCK_PREFIX . $id;
        if (!ShopLock::acquire($this->connection, $lock)) {
            throw new ProblemException(409, 'Conflict', 'Another request works on this preset.', extensions: ['code' => 'busy']);
        }
        try {
            return $this->transactional(fn (): array => $this->nextAsset($id));
        } catch (PresetAssetImportException $exception) {
            $this->logger->error('The files of a preset could not be imported.', ['preset' => $id, 'exception' => $exception]);
            throw new ProblemException(409, 'Conflict', 'A file of the preset could not be read.', extensions: ['code' => 'assets_failed']);
        } finally {
            ShopLock::release($this->connection, $lock);
        }
    }

    /**
     * Content of the preset as a client sends it for a new shopping world. Changes nothing.
     *
     * @return array<string, mixed>
     */
    public function draft(int $id, AdminApiContext $context): array
    {
        $row = $this->row($id);
        $plugins = $this->plugins->status([json_decode((string) $row['required_plugins'], true)])[0];
        if (!EmotionPlugins::areUsable($plugins)) {
            throw self::pluginsMissing($plugins, []);
        }
        $data = $this->presetData($id);
        if ((int) $row['assets_imported'] !== 1 && self::hasAssets($data)) {
            throw new ProblemException(409, 'Conflict', 'Import the files of the preset first.', extensions: ['code' => 'assets_open']);
        }
        try {
            $content = $this->data->read($data, $context->getIdentity()->locale ?? null);
        } catch (UnexpectedValueException) {
            throw self::unreadable();
        }
        if ($content['missing'] !== []) {
            throw self::pluginsMissing($plugins, $content['missing']);
        }

        return $this->data->draft($content);
    }

    /**
     * @param list<Plugin> $plugins
     * @param list<string> $components kinds of elements this shop does not have
     */
    public static function pluginsMissing(array $plugins, array $components): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'Plugins or elements are missing in this shop.', extensions: [
            'code' => 'plugins_missing',
            'plugins' => array_values(array_filter($plugins, static fn (array $plugin): bool => $plugin['status'] !== 'ok')),
            'components' => $components,
        ]);
    }

    private static function unreadable(): ProblemException
    {
        return new ProblemException(409, 'Conflict', 'The preset cannot be read.', extensions: ['code' => 'preset_invalid']);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function hasAssets(array $data): bool
    {
        return \is_array($data['syncData'] ?? null) && ($data['syncData']['assets'] ?? []) !== [];
    }

    /**
     * @return array{done: int, total: int, finished: bool}
     */
    private function nextAsset(int $id): array
    {
        $preset = $this->models->find(Preset::class, $id) ?? throw ProblemException::notFound('Unknown preset.');
        $this->models->refresh($preset);
        $data = $this->presetData($id);
        $elements = \is_array($data['elements'] ?? null) ? $data['elements'] : throw self::unreadable();
        if ($preset->getAssetsImported() || !self::hasAssets($data)) {
            // Presets of plugins without files may lack the keys below
            if (!$preset->getAssetsImported()) {
                $preset->setAssetsImported(true);
                $this->models->flush();
            }

            return ['done' => \count($elements), 'total' => \count($elements), 'finished' => true];
        }
        $keys = [];
        foreach ($elements as $element) {
            $keys[] = \is_array($element) && \is_string($element['syncKey'] ?? null) ? $element['syncKey'] : throw self::unreadable();
        }
        $keys = array_values(array_unique($keys));
        $total = \count($keys);
        $done = array_values(array_intersect(\is_array($data['syncData'][self::DONE] ?? null) ? $data['syncData'][self::DONE] : [], $keys));
        $next = array_values(array_diff($keys, $done))[0] ?? null;
        if ($next !== null) {
            $this->synchronizer->importElementAssets($preset, $next);
            $done[] = $next;
        }
        $isFinished = \count($done) >= $total;
        $data = json_decode((string) $preset->getPresetData(), true);
        if ($isFinished) {
            unset($data['syncData'][self::DONE]);
            $preset->setAssetsImported(true);
        } else {
            $data['syncData'][self::DONE] = $done;
        }
        $preset->setPresetData(json_encode($data, \JSON_THROW_ON_ERROR));
        $this->models->flush();

        return ['done' => \count($done), 'total' => $total, 'finished' => $isFinished];
    }

    /**
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $row   null for a new preset
     * @param list<Text>                $texts stored ones
     *
     * @return array{label: string|null, thumbnail: string|null, preview: string|null, texts: list<Text>}
     */
    private function check(array $body, ?array $row, array $texts, AdminApiContext $context): array
    {
        $fields = new BodyFields($body, self::FIELDS);
        $locale = self::locale($context);
        $byLocale = array_column($texts, null, 'locale');
        $label = null;
        if ($row === null || \array_key_exists('label', $body)) {
            $label = $fields->text('label', self::MAX_LABEL);
        }
        if ($label !== null || \array_key_exists('description', $body)) {
            $stored = self::text($texts, $locale) ?? ['label' => (string) ($row['name'] ?? ''), 'description' => ''];
            $byLocale[$locale] = [
                'locale' => $locale,
                'label' => $label ?? $stored['label'],
                'description' => \array_key_exists('description', $body) ? $fields->optionalText('description', self::MAX_DESCRIPTION) : $stored['description'],
            ];
        }
        foreach ($this->translations($body['translations'] ?? [], $fields) as $text) {
            $byLocale[$text['locale']] = $text;
        }
        foreach (['label', 'description'] as $name) {
            if (!TranslationStore::isStorable($body[$name] ?? '')) {
                $fields->error($name, 'characters');
            }
        }
        $images = [];
        foreach (['thumbnail', 'preview'] as $name) {
            $images[$name] = \array_key_exists($name, $body) ? $this->image($body[$name], $row[$name] ?? null, $name, $fields) : $row[$name] ?? null;
        }
        $fields->assertValid();

        return ['label' => $label, 'texts' => array_values($byLocale)] + $images;
    }

    /**
     * @return list<Text>
     */
    private function translations(mixed $sent, BodyFields $fields): array
    {
        if (!\is_array($sent) || !array_is_list($sent) || \count($sent) > self::MAX_TRANSLATIONS) {
            $fields->error('translations', 'type');

            return [];
        }
        $known = $sent === [] ? [] : $this->connection->fetchFirstColumn('SELECT locale FROM s_core_locales');
        $texts = [];
        foreach ($sent as $index => $entry) {
            $path = 'translations.' . $index;
            $locale = \is_array($entry) ? $entry['locale'] ?? null : null;
            $label = \is_array($entry) ? $entry['label'] ?? null : null;
            $description = \is_array($entry) ? $entry['description'] ?? '' : null;
            if (!\is_array($entry) || !\is_string($locale) || !\is_string($label) || !\is_string($description) || array_diff(array_keys($entry), ['locale', 'label', 'description']) !== []) {
                $fields->error($path, 'type');
                continue;
            }
            $label = trim($label);
            $code = match (true) {
                !\in_array($locale, $known, true) => ['locale', 'option'],
                isset($texts[$locale]) => ['locale', 'duplicate'],
                $label === '' => ['label', 'required'],
                mb_strlen($label) > self::MAX_LABEL => ['label', 'length'],
                mb_strlen($description) > self::MAX_DESCRIPTION => ['description', 'length'],
                !TranslationStore::isStorable($label) => ['label', 'characters'],
                !TranslationStore::isStorable($description) => ['description', 'characters'],
                default => null,
            };
            if ($code !== null) {
                $fields->error($path . '.' . $code[0], $code[1]);
                continue;
            }
            $texts[$locale] = ['locale' => $locale, 'label' => $label, 'description' => trim($description)];
        }

        return array_values($texts);
    }

    /**
     * Only pictures of the media manager can be chosen; a stored value stays.
     */
    private function image(mixed $value, mixed $stored, string $name, BodyFields $fields): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value)) {
            $fields->error($name, 'type');

            return null;
        }
        if ($value === $stored) {
            return $value;
        }
        $type = $this->media->typesByPath([$value])[$value] ?? null;
        if (!\in_array($type, [Media::TYPE_IMAGE, Media::TYPE_VECTOR], true)) {
            $fields->error($name, $type === null ? 'not_found' : 'option');

            return null;
        }

        return $this->media->storedPath($value);
    }

    /**
     * Technical name; the database compares it without regard to case.
     */
    private function name(string $label): string
    {
        // "ä" becomes "ae": longer than the label, and the column would cut it
        $name = rtrim(substr($this->slug->slugify($label), 0, self::MAX_LABEL), '-');
        if ($name === '') {
            throw ProblemException::invalidFields([['field' => 'label', 'code' => 'format']]);
        }
        if ($this->connection->fetchOne('SELECT 1 FROM s_emotion_presets WHERE name = ?', [$name]) !== false) {
            throw ProblemException::invalidFields([['field' => 'label', 'code' => 'exists']]);
        }

        return $name;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function present(array $rows, string $locale): array
    {
        $texts = $this->texts(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $plugins = $this->plugins->status(array_map(static fn (array $row): mixed => json_decode((string) $row['required_plugins'], true), $rows));
        $images = $this->images->sources(array_merge(array_column($rows, 'thumbnail'), array_column($rows, 'preview')));

        return array_map(static function (array $row, array $required) use ($texts, $images, $locale): array {
            $text = self::text($texts[(int) $row['id']] ?? [], $locale);
            $isOwn = (int) $row['custom'] === 1;
            $path = static fn (mixed $image): ?string => \is_string($image) && str_starts_with($image, 'media/') ? $image : null;

            return [
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'label' => ($text['label'] ?? '') !== '' ? $text['label'] : (string) $row['name'],
                'description' => $text['description'] ?? '',
                'thumbnail' => $images[(string) $row['thumbnail']] ?? null,
                'thumbnailPath' => $path($row['thumbnail']),
                'preview' => $images[(string) $row['preview']] ?? null,
                'previewPath' => $path($row['preview']),
                'custom' => $isOwn,
                'premium' => (int) $row['premium'] === 1,
                'assetsImported' => (int) $row['assets_imported'] === 1,
                'requiredPlugins' => $required,
                'usable' => EmotionPlugins::areUsable($required),
                'editable' => $isOwn,
            ];
        }, $rows, $plugins);
    }

    /**
     * Text in the language of the user, else in German, else the first one.
     *
     * @param list<Text> $texts
     *
     * @return Text|null
     */
    private static function text(array $texts, string $locale): ?array
    {
        $byLocale = array_column($texts, null, 'locale');

        return $byLocale[$locale] ?? $byLocale[self::FALLBACK_LOCALE] ?? $texts[0] ?? null;
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, list<Text>> by id of the preset
     */
    private function texts(array $ids): array
    {
        $texts = [];
        foreach ($ids === [] ? [] : $this->connection->fetchAllAssociative(
            'SELECT presetID, locale, label, description FROM s_emotion_preset_translations WHERE presetID IN (?) ORDER BY id',
            [$ids],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $texts[(int) $row['presetID']][] = ['locale' => (string) $row['locale'], 'label' => (string) $row['label'], 'description' => (string) $row['description']];
        }

        return $texts;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        return $this->connection->fetchAssociative(
            'SELECT ' . self::COLUMNS . ', SHA1(preset_data) AS data_hash FROM s_emotion_presets WHERE id = ? AND hidden = 0' . ($lock ? ' FOR UPDATE' : ''),
            [$id]
        ) ?: throw ProblemException::notFound('Unknown preset.');
    }

    /**
     * @return array<array-key, mixed>
     */
    private function presetData(int $id): array
    {
        $data = json_decode((string) $this->connection->fetchOne('SELECT preset_data FROM s_emotion_presets WHERE id = ?', [$id]), true);

        return \is_array($data) ? $data : throw self::unreadable();
    }

    /**
     * @param array<string, mixed> $row
     * @param list<Text>           $texts
     */
    private static function fingerprint(array $row, array $texts): string
    {
        return ChangeGuard::fingerprint(['row' => array_map(static fn (mixed $value): ?string => $value !== null ? (string) $value : null, $row), 'texts' => $texts]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function assertOwn(array $row): void
    {
        if ((int) $row['custom'] !== 1) {
            throw new ProblemException(409, 'Conflict', 'The preset belongs to a plugin.', extensions: ['code' => 'protected']);
        }
    }

    private static function locale(AdminApiContext $context): string
    {
        $locale = $context->getIdentity()->locale ?? null;

        return $locale instanceof Locale ? $locale->getLocale() : self::FALLBACK_LOCALE;
    }

    /**
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function transactional(Closure $work): mixed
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
