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

namespace Shopware\Tests\Functional\AdminApi;

use Doctrine\DBAL\Connection;
use Enlight_Event_EventArgs;
use Enlight_Event_Handler_Default;
use PHPUnit\Framework\TestCase;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Templates of the shopping worlds in the Admin API (docs/backend/emotions.md).
 */
class EmotionTemplateApiTest extends TestCase
{
    use AdminApiBehaviour;

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = $this->getContainer()->get(Connection::class);
    }

    public function testCreatesChangesAndCopies(): void
    {
        $this->signIn();
        $created = $this->requestJson(201, 'POST', '/v1/emotion-templates', ['name' => 'N5 Template', 'file' => 'n5-missing.tpl']);
        static::assertSame(['N5 Template', 'n5-missing.tpl', false, 0], [$created['name'], $created['file'], $created['protected'], $created['usageCount']]);
        // No theme has the file: a hint, not an error
        static::assertNotSame([], $created['missingIn']);
        // Names as in the theme manager, not the placeholders of their text snippets
        static::assertStringNotContainsString('__', implode('', $created['missingIn']));
        $path = '/v1/emotion-templates/' . $created['id'];

        $changed = $this->requestJson(200, 'PUT', $path, ['changed' => $created['changed'], 'file' => 'index.tpl']);
        static::assertSame(['N5 Template', 'index.tpl', []], [$changed['name'], $changed['file'], $changed['missingIn']]);
        $conflict = $this->requestJson(409, 'PUT', $path, ['changed' => $created['changed'], 'name' => 'Other']);
        static::assertSame('changed', $conflict['code']);
        $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'name' => str_repeat('ä', 255)]);
        $problem = $this->requestJson(422, 'PUT', $path, ['changed' => null, 'force' => true, 'name' => '', 'file' => '../index.tpl']);
        static::assertSame([['field' => 'name', 'code' => 'required'], ['field' => 'file', 'code' => 'format']], $problem['errors']);
        $this->requestJson(422, 'POST', '/v1/emotion-templates', ['name' => 'N5']);

        // The same file twice is allowed, the name stays within the column
        $copy = $this->requestJson(201, 'POST', $path . '/duplicate');
        static::assertSame([str_repeat('ä', 247) . ' (Kopie)', 'index.tpl'], [$copy['name'], $copy['file']]);
        static::assertContains($copy['id'], array_column($this->requestJson(200, 'GET', '/v1/emotion-templates')['data'], 'id'));

        $this->requestJson(404, 'GET', '/v1/emotion-templates/987654321');
        $this->requestJson(404, 'POST', '/v1/emotion-templates/987654321/duplicate');
    }

    public function testUsedTemplatesAndTheFirstOneStay(): void
    {
        $this->signIn();
        $ids = [];
        foreach (['Used', 'Preview', 'Free'] as $name) {
            $ids[] = (int) $this->requestJson(201, 'POST', '/v1/emotion-templates', ['name' => 'N5 ' . $name, 'file' => 'index.tpl'])['id'];
        }
        [$used, $preview, $free] = $ids;
        $emotion = $this->emotion(['name' => 'N5 World', 'template_id' => $used]);
        // The copy for the preview does not count
        $this->emotion(['name' => 'N5 World', 'template_id' => $preview, 'preview_id' => $emotion]);

        static::assertSame(1, $this->requestJson(200, 'GET', '/v1/emotion-templates/' . $used)['usageCount']);
        static::assertSame(0, $this->requestJson(200, 'GET', '/v1/emotion-templates/' . $preview)['usageCount']);
        $answer = $this->requestJson(409, 'DELETE', '/v1/emotion-templates/' . $used . '?force=1');
        static::assertSame(['in_use', false, 'reassign'], [$answer['code'], $answer['forceable'], $answer['suggestion']]);
        static::assertSame([['emotion', 1, $emotion]], array_map(static fn (array $usage): array => [$usage['type'], $usage['count'], $usage['examples'][0]['id']], $answer['usages']));
        static::assertSame('protected', $this->requestJson(409, 'DELETE', '/v1/emotion-templates/1')['code']);

        $results = $this->requestJson(200, 'POST', '/v1/emotion-templates/batch-delete', ['ids' => [1, $used, $preview, 987654321]])['results'];
        static::assertSame([1 => 'protected', $used => 'blocked', $preview => 'deleted', 987654321 => 'not_found'], array_column($results, 'status', 'id'));
        static::assertSame(1, $results[1]['usages'][0]['count']);
        $this->requestJson(204, 'DELETE', '/v1/emotion-templates/' . $free);
        static::assertSame([1, $used], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM s_emotion_templates WHERE id IN (1, ?, ?, ?) ORDER BY id', $ids)));
        $this->requestJson(400, 'POST', '/v1/emotion-templates/batch-delete', ['ids' => []]);
    }

    public function testANewFileRenewsThePages(): void
    {
        $this->signIn();
        $template = $this->requestJson(201, 'POST', '/v1/emotion-templates', ['name' => 'N5 Template', 'file' => 'index.tpl']);
        $path = '/v1/emotion-templates/' . $template['id'];
        // The page of a landing page for other devices is that of its master, which has another template
        $master = $this->emotion(['name' => 'N5 Landing', 'is_landingpage' => 1, 'template_id' => 1]);
        $child = $this->emotion(['name' => 'N5 Phone', 'is_landingpage' => 1, 'parent_id' => $master, 'template_id' => (int) $template['id']]);
        $this->emotion(['name' => 'N5 Preview', 'template_id' => (int) $template['id'], 'preview_id' => $child]);

        static::assertSame([], $this->renewedBy(fn () => $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'name' => 'N5 Other', 'file' => 'index.tpl'])));
        $renewed = $this->renewedBy(fn () => $this->requestJson(200, 'PUT', $path, ['changed' => null, 'force' => true, 'file' => 'n5-other.tpl']));
        static::assertEqualsCanonicalizing(['e' . $master, 'e' . $child], $renewed);
    }

    /**
     * @param callable(): mixed $change
     *
     * @return list<string> ids of the renewed pages in the HTTP cache
     */
    private function renewedBy(callable $change): array
    {
        $renewed = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$renewed): void {
            $renewed[] = (string) $args->get('cacheId');
        };
        $events = $this->getContainer()->get('events');
        $handler = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_InvalidateCacheId', $listener);
        $events->registerListener($handler);
        try {
            $change();
        } finally {
            $events->removeListener($handler);
        }

        return $renewed;
    }

    /**
     * @param array<string, int|string|null> $values
     */
    private function emotion(array $values): int
    {
        $this->connection->insert('s_emotion', [
            'name' => 'N5', 'active' => 1, 'cols' => 4, 'cell_spacing' => 10, 'cell_height' => 185, 'article_height' => 2, '`rows`' => 20, 'show_listing' => 0, 'is_landingpage' => 0,
            'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '', 'mode' => 'fluid',
        ]);

        $id = (int) $this->connection->lastInsertId();
        foreach ($values as $column => $value) {
            $this->connection->executeStatement('UPDATE s_emotion SET `' . $column . '` = ? WHERE id = ?', [$value, $id]);
        }

        return $id;
    }
}
