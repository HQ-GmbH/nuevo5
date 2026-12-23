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

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cache\ContentRefresh;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Theme\ThemeNames;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Inheritance;
use Shopware\Models\Emotion\Template as EmotionTemplate;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template as Theme;
use Throwable;

/**
 * Templates of the shopping worlds (s_emotion_templates): a name for a file in "widgets/emotion/" of the theme.
 *
 * @phpstan-type Template array{id: int, name: string, file: string, protected: bool, usageCount: int, missingIn: list<string>, changed: string}
 */
final class EmotionTemplates
{
    /**
     * Template every shopping world without a choice uses
     */
    public const DEFAULT_ID = 1;

    private const MAX_NAME = 255;

    /**
     * Only a name, never a path: the shop puts it behind "widgets/emotion/"
     */
    private const FILE = '/^[A-Za-z0-9_-]{1,100}\.tpl$/D';

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Inheritance $inheritance,
        private readonly ThemeNames $themeNames,
        private readonly UsageCheck $usages,
        private readonly ContentRefresh $refresh,
    ) {
    }

    /**
     * @return list<Template>
     */
    public function all(): array
    {
        return $this->present($this->connection->fetchAllAssociative('SELECT * FROM s_emotion_templates ORDER BY id'));
    }

    /**
     * @return Template
     */
    public function get(int $id): array
    {
        return $this->present([$this->row($id)])[0];
    }

    /**
     * @param array<string, mixed> $body
     */
    public function create(array $body): int
    {
        $values = self::check($body, null);

        return $this->transactional(fn (): int => $this->insert($values['name'], $values['file']));
    }

    /**
     * Changes the fields sent. "changed" is the value of the last read.
     *
     * @param array<string, mixed> $body
     */
    public function update(int $id, array $body): void
    {
        $fileChanged = $this->transactional(function () use ($id, $body): bool {
            $row = $this->row($id, true);
            $values = self::check(ChangeGuard::check(ChangeGuard::fingerprint($row), $body, 'The template was changed in the meantime.'), $row);
            $template = $this->model($id);
            $template->setName($values['name']);
            $template->setFile($values['file']);
            $this->models->flush();

            return $values['file'] !== $row['file'];
        });
        if ($fileChanged) {
            $this->refreshPages($id);
        }
    }

    /**
     * Copy with the same file, which can be changed afterwards.
     */
    public function duplicate(int $id): int
    {
        return $this->transactional(function () use ($id): int {
            $row = $this->row($id, true);
            $suffix = ' (Kopie)';

            return $this->insert(rtrim(mb_substr((string) $row['name'], 0, self::MAX_NAME - mb_strlen($suffix))) . $suffix, (string) $row['file']);
        });
    }

    /**
     * Deletes a template no shopping world uses.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->transactional(function () use ($id, $force, $context): void {
            $this->row($id, true);
            if ($id === self::DEFAULT_ID) {
                throw new ProblemException(409, 'Conflict', 'The shop needs this template.', 'about:blank', [], null, ['code' => 'protected']);
            }
            $this->usages->assertDeletable(EmotionTemplateUsages::TYPE, $id, $force, $context);
            $this->models->remove($this->model($id));
            $this->models->flush();
        });
    }

    /**
     * Fields of a template; those that are not sent keep the stored value.
     *
     * @param array<string, mixed>      $body
     * @param array<string, mixed>|null $stored null for a new template
     *
     * @return array{name: string, file: string}
     */
    public static function check(array $body, ?array $stored): array
    {
        $fields = new BodyFields($body, ['name', 'file']);
        // Stored values stay valid until someone changes them, e.g. a file with a path from before the check
        $sent = static fn (string $field): bool => $stored === null || (\array_key_exists($field, $body) && $body[$field] !== $stored[$field]);
        $name = $sent('name') ? $fields->text('name', self::MAX_NAME) : (string) ($stored['name'] ?? '');
        $file = $sent('file') ? $fields->text('file', self::MAX_NAME) : (string) ($stored['file'] ?? '');
        $errors = array_column($fields->errors(), 'field');
        if (!\in_array('name', $errors, true) && $name !== ($stored['name'] ?? null) && !TranslationStore::isStorable($name)) {
            $fields->error('name', 'characters');
        }
        if (!\in_array('file', $errors, true) && $file !== ($stored['file'] ?? null) && preg_match(self::FILE, $file) !== 1) {
            $fields->error('file', 'format');
        }
        $fields->assertValid();

        return ['name' => $name, 'file' => $file];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<Template>
     */
    private function present(array $rows): array
    {
        $usages = $this->connection->fetchAllKeyValue('SELECT template_id, COUNT(*) FROM s_emotion WHERE template_id IS NOT NULL AND preview_id IS NULL GROUP BY template_id');
        $themes = $this->themes();

        return array_map(static function (array $row) use ($usages, $themes): array {
            $id = (int) $row['id'];
            $file = (string) $row['file'];

            return [
                'id' => $id,
                'name' => (string) $row['name'],
                'file' => $file,
                'protected' => $id === self::DEFAULT_ID,
                'usageCount' => (int) ($usages[$id] ?? 0),
                'missingIn' => array_values(array_unique(array_column(array_filter($themes, static fn (array $theme): bool => !self::exists($theme['directories'], $file)), 'name'))),
                'changed' => ChangeGuard::fingerprint($row),
            ];
        }, $rows);
    }

    /**
     * Themes of the active shops with their template directories, by id: several themes can have the same name.
     *
     * @return array<int, array{name: string, directories: list<string>}>
     */
    private function themes(): array
    {
        $themes = [];
        foreach ($this->models->getRepository(Shop::class)->findBy(['active' => true]) as $shop) {
            $theme = ($shop->getMain() ?? $shop)->getTemplate();
            if ($theme instanceof Theme && !isset($themes[(int) $theme->getId()])) {
                $themes[(int) $theme->getId()] = [
                    'name' => $this->themeNames->name($theme),
                    'directories' => array_map(strval(...), array_values($this->inheritance->getTemplateDirectories($theme))),
                ];
            }
        }

        return $themes;
    }

    /**
     * @param list<string> $directories
     */
    private static function exists(array $directories, string $file): bool
    {
        // Old entries can contain a path; it must not lead to another directory
        if ($file === '' || str_contains($file, '..')) {
            return false;
        }
        foreach ($directories as $directory) {
            if (is_file(rtrim($directory, '/') . '/widgets/emotion/' . $file)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The shopping worlds with the template look different now. A landing page for other devices is part of the page of
     * its master.
     */
    private function refreshPages(int $id): void
    {
        $ids = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, parent_id FROM s_emotion WHERE template_id = ? AND preview_id IS NULL', [$id]) as $row) {
            $ids[(int) $row['id']] = true;
            $ids[(int) $row['parent_id']] = true;
        }
        unset($ids[0]);
        if (\count($ids) > ContentRefresh::MAX_SINGLE) {
            $this->refresh->everything();

            return;
        }
        foreach (array_keys($ids) as $emotionId) {
            $this->refresh->emotion($emotionId);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id, bool $lock = false): array
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM s_emotion_templates WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id]);

        return $row !== false ? $row : throw ProblemException::notFound('Unknown template.');
    }

    private function insert(string $name, string $file): int
    {
        $template = new EmotionTemplate();
        $template->setName($name);
        $template->setFile($file);
        $this->models->persist($template);
        $this->models->flush();

        return (int) $template->getId();
    }

    private function model(int $id): EmotionTemplate
    {
        $template = $this->models->find(EmotionTemplate::class, $id) ?? throw ProblemException::notFound('Unknown template.');
        // Another request may have changed a template that is already loaded
        $this->models->refresh($template);

        return $template;
    }

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $this->connection->beginTransaction();
        try {
            $result = $work();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }

        return $result;
    }
}
