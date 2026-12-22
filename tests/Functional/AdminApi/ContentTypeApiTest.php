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
use Nuevo5\AdminApi\ContentType\TypeSchema;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Services\AclSynchronizerInterface;
use Shopware\Bundle\ContentTypeBundle\Services\MenuSynchronizerInterface;
use Shopware\Bundle\ContentTypeBundle\Services\SynchronizerService;
use Shopware\Bundle\ContentTypeBundle\Services\TypeBuilder;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Management of the content types (docs/admin-api/content-types.md).
 *
 * CREATE and ALTER TABLE commit the transaction around a test. Tests that change tables therefore call changeTables()
 * first and remove everything themselves: all their types start with "n5test".
 */
class ContentTypeApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const NAME = 'n5testfaq';
    private const PATH = '/v1/content-types/' . self::NAME;

    /**
     * @var array<string, mixed>|null row of the demo user, set while a test changes tables
     */
    private ?array $demoUser = null;

    protected function tearDown(): void
    {
        $this->getContainer()->get(ShopRegistrationServiceInterface::class)->registerShop($this->getContainer()->get(ModelManager::class)->getRepository(Shop::class)->getActiveDefault());
        if ($this->demoUser === null) {
            return;
        }
        // The container outlives the test; later tests must not find the types there
        $provider = $this->getContainer()->get(TypeProvider::class);
        foreach (array_keys($provider->getTypes()) as $type) {
            if (str_starts_with((string) $type, 'n5test')) {
                $provider->removeType((string) $type);
            }
        }
        $connection = $this->connection();
        $tables = $connection->fetchFirstColumn("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND (TABLE_NAME LIKE 's\\_custom\\_n5test%' OR TABLE_NAME LIKE 'nuevo5\\_deleted\\_n5test%')");
        foreach ($tables as $table) {
            $connection->executeStatement(sprintf('DROP TABLE `%s`', $table));
        }
        $connection->executeStatement("DELETE FROM s_content_types WHERE internalName LIKE 'n5test%'");
        $connection->executeStatement("DELETE FROM s_core_menu WHERE content_type LIKE 'n5test%'");
        $connection->executeStatement("DELETE r FROM s_core_acl_roles r INNER JOIN s_core_acl_resources a ON a.id = r.resourceID WHERE a.name LIKE 'customn5test%'");
        $connection->executeStatement("DELETE p FROM s_core_acl_privileges p INNER JOIN s_core_acl_resources a ON a.id = p.resourceID WHERE a.name LIKE 'customn5test%'");
        $connection->executeStatement("DELETE FROM s_core_acl_resources WHERE name LIKE 'customn5test%'");
        $connection->executeStatement("DELETE FROM s_core_snippets WHERE namespace LIKE '%/customn5test%' OR name LIKE 'CustomN5test%'");
        $connection->executeStatement("DELETE FROM s_core_translations WHERE objecttype LIKE 's\\_custom\\_n5test%'");
        $connection->executeStatement("DELETE FROM s_core_rewrite_urls WHERE org_path LIKE 'sViewport=CustomN5test%'");
        $connection->executeStatement("DELETE FROM s_attribute_configuration WHERE entity LIKE 'n5test%'");
        $columns = array_map(static fn (string $name): string => '`' . $name . '` = ?', array_keys($this->demoUser));
        $connection->executeStatement(sprintf('UPDATE s_core_auth SET %s WHERE id = ?', implode(', ', $columns)), [...array_values($this->demoUser), $this->demoUser['id']]);
        $this->demoUser = null;
        $this->getContainer()->get(ModelManager::class)->clear();
        $this->getContainer()->reset('acl');
        $connection->beginTransaction();
    }

    public function testEndpointsNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('content-types', ['name' => self::NAME]);
    }

    public function testEditingDoesNotAllowDeleting(): void
    {
        $this->signInWithPrivileges(['contenttypemanager' => ['read', 'edit']]);
        $this->requestJson(200, 'GET', '/v1/content-types');
        $this->requestJson(403, 'GET', self::PATH . '/delete-preview');
        $this->requestJson(403, 'DELETE', self::PATH);
        $this->requestJson(404, 'GET', self::PATH);
    }

    public function testOptions(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/content-type-options');

        $kinds = array_column($options['fieldTypes'], 'kind', 'name');
        static::assertSame('text', $kinds['text'] ?? null);
        static::assertSame('record', $kinds['product-field'] ?? null);
        static::assertNotContains('other', $kinds, 'Every kind of input of the core is known');
        static::assertContains('Content', array_column($options['menuParents'], 'controller'));
        static::assertContains('select', $options['reservedFieldNames']);
        // "product-field" of such a type would replace the choice of products in all types
        static::assertSame([], array_diff(['er', 'product', 'media', 'shop'], $options['reservedNames']));
    }

    public function testInputIsChecked(): void
    {
        $this->signIn();
        static::assertSame([['field' => 'name', 'code' => 'reserved']], $this->requestJson(422, 'POST', '/v1/content-types', ['name' => 'er'] + $this->body())['errors']);
        static::assertSame([['field' => 'name', 'code' => 'invalid']], $this->requestJson(422, 'POST', '/v1/content-types', ['name' => 'x`; DROP'] + $this->body())['errors']);
        static::assertSame([['field' => 'urlTemplate', 'code' => 'syntax']], $this->requestJson(422, 'POST', '/v1/content-type-preview', ['urlTemplate' => '{$type.name'] + $this->body())['errors']);
        static::assertSame([['field' => 'urlTemplate', 'code' => 'syntax']], $this->requestJson(422, 'POST', '/v1/content-type-preview', ['urlTemplate' => '{php}echo 1;{/php}'] + $this->body())['errors']);

        // A name can stand only once below a menu entry
        $menu = $this->connection()->fetchOne("SELECT c.name FROM s_core_menu c INNER JOIN s_core_menu p ON p.id = c.parent WHERE p.controller = 'Content' LIMIT 1");
        static::assertSame([['field' => 'label', 'code' => 'taken']], $this->requestJson(422, 'POST', '/v1/content-types', ['label' => $menu] + $this->body())['errors']);
        static::assertFalse($this->hasTable($this->table()));
    }

    public function testCreatePreviewAndCreate(): void
    {
        $this->changeTables();
        $preview = $this->requestJson(200, 'POST', '/v1/content-type-preview', $this->body());
        static::assertSame(['question', 'answer', 'picture', 'amount', 'topic'], array_column($preview['added'], 'name'));
        static::assertFalse($preview['losesData']);
        static::assertNull($preview['confirm']);
        static::assertSame('n5test-fragen/frage', strtolower((string) $preview['urlExample']));
        static::assertSame([], $preview['warnings']);
        static::assertFalse($this->hasTable($this->table()), 'A preview changes nothing');
        static::assertSame(['same_address'], $this->requestJson(200, 'POST', '/v1/content-type-preview', ['urlTemplate' => 'faq'] + $this->body())['warnings']);

        $created = $this->create();
        static::assertSame('own', $created['origin']);
        static::assertSame('CustomN5testfaq', $created['controller']);
        static::assertSame(['name' => $this->table(), 'state' => 'ok', 'differences' => [], 'restorable' => false], $created['table']);
        static::assertSame(0, $created['entries']);
        static::assertTrue($created['notices']['cachesCleared']);
        static::assertTrue($created['notices']['addressesWritten']);
        static::assertTrue($created['addresses'][0]['seo'] ?? null);
        static::assertStringContainsString('n5test-fragen', strtolower($created['addresses'][0]['url']));

        static::assertSame(['id', 'question', 'answer', 'picture', 'amount', 'topic', 'created_at', 'updated_at'], $this->columnNames());
        static::assertSame(['varchar(255)', 'NO'], $this->column('question'));
        $menu = $this->connection()->fetchAssociative('SELECT m.id, m.name, m.controller, m.action, m.active, p.controller AS parent FROM s_core_menu m INNER JOIN s_core_menu p ON p.id = m.parent WHERE m.content_type = ?', [self::NAME]);
        static::assertIsArray($menu);
        static::assertSame(['N5test Fragen', 'CustomN5testfaq', 'index', 'Content'], [$menu['name'], $menu['controller'], $menu['action'], $menu['parent']]);
        static::assertSame((int) $menu['id'], $created['menuId']);
        static::assertSame(['create', 'delete', 'edit', 'read'], $this->connection()->fetchFirstColumn("SELECT p.name FROM s_core_acl_privileges p INNER JOIN s_core_acl_resources r ON r.id = p.resourceID WHERE r.name = 'customn5testfaq' ORDER BY p.name"));

        static::assertSame([['field' => 'name', 'code' => 'taken']], array_values(array_filter($this->requestJson(422, 'POST', '/v1/content-types', ['label' => 'N5test other'] + $this->body())['errors'], static fn (array $error): bool => $error['field'] === 'name')));
        $listed = array_column($this->requestJson(200, 'GET', '/v1/content-types')['types'], null, 'name');
        static::assertSame(5, $listed[self::NAME]['fields'] ?? null);
    }

    /**
     * The next synchronization of the core (e.g. installing a plugin) must find nothing to change.
     */
    public function testTableIsTheOneOfTheCore(): void
    {
        $this->changeTables();
        $this->create();
        $this->addEntry();
        $before = $this->connection()->fetchAllAssociative('SHOW COLUMNS FROM ' . $this->table());

        $this->synchronize();
        static::assertSame($before, $this->connection()->fetchAllAssociative('SHOW COLUMNS FROM ' . $this->table()));
        static::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $this->table()));

        // And the synchronization of the core creates the same table: text columns need a length
        $this->connection()->executeStatement('DROP TABLE ' . $this->table());
        $this->synchronize();
        static::assertSame($before, $this->connection()->fetchAllAssociative('SHOW COLUMNS FROM ' . $this->table()));
    }

    public function testChangeWithoutLossKeepsValues(): void
    {
        $this->changeTables();
        $created = $this->create();
        $this->addEntry();

        // Rights, texts, translations and a menu entry somebody has switched off stay
        $translation = serialize(['question' => 'How?']);
        $this->connection()->insert('s_core_translations', ['objecttype' => $this->table(), 'objectkey' => 1, 'objectlanguage' => '2', 'objectdata' => $translation, 'dirty' => 1]);
        $this->connection()->update('s_core_menu', ['active' => 0], ['content_type' => self::NAME]);
        $fields = $created['fields'];
        $fields[0]['label'] = 'Deine Frage';
        // Longer text, one more field and another order
        $fields[0]['type'] = 'textarea';
        $fields[] = ['name' => 'hint', 'label' => 'Hinweis', 'type' => 'text', 'required' => true];
        $fields = [$fields[1], $fields[0], ...\array_slice($fields, 2)];

        $changed = $this->requestJson(200, 'PUT', self::PATH, ['label' => 'N5test Hilfe', 'fields' => $fields, 'menuPosition' => 7, 'changed' => $created['changed']]);
        static::assertSame(['answer', 'question', 'picture', 'amount', 'topic', 'hint'], array_column($changed['fields'], 'name'));
        static::assertSame('ok', $changed['table']['state']);
        static::assertTrue($changed['notices']['addressRunNeeded']);
        static::assertSame($created['menuId'], $changed['menuId']);
        static::assertSame(['Wie?', 'So.', '12', 'Versand', ''], array_map(strval(...), array_values($this->row(['question', 'answer', 'amount', 'topic', 'hint']))));
        static::assertSame(['longtext', 'NO'], $this->column('question'));
        static::assertSame($translation, $this->connection()->fetchOne('SELECT objectdata FROM s_core_translations WHERE objecttype = ?', [$this->table()]));
        static::assertSame(['varchar(255)', 'NO'], $this->column('hint'));
        static::assertSame(['N5test Hilfe', '0', '7'], array_map(strval(...), array_values((array) $this->connection()->fetchAssociative('SELECT name, active, position FROM s_core_menu WHERE content_type = ?', [self::NAME]))));
        static::assertSame('N5test Hilfe', $this->connection()->fetchOne("SELECT value FROM s_core_snippets WHERE namespace = 'backend/index/view/main' AND name = 'CustomN5testfaq/index'"));

        static::assertSame('changed', $this->requestJson(409, 'PUT', self::PATH, ['label' => 'x', 'changed' => $created['changed']])['code']);
        static::assertSame([['field' => 'name', 'code' => 'readOnly']], $this->requestJson(422, 'PUT', self::PATH, ['name' => 'n5testother', 'changed' => $changed['changed']])['errors']);
    }

    public function testLossNeedsConfirmationAndPassword(): void
    {
        $this->changeTables();
        $created = $this->create();
        $table = $this->table();
        $this->addEntry();
        $this->addEntry(['question' => '15', 'answer' => null]);
        $this->connection()->insert('s_core_translations', ['objecttype' => $table, 'objectkey' => 1, 'objectlanguage' => '2', 'objectdata' => serialize(['answer' => 'Like this', 'question' => 'How?']), 'dirty' => 1]);

        // "answer" goes, "question" becomes a number
        $fields = $created['fields'];
        $fields[0]['type'] = 'integer';
        unset($fields[1]);
        $body = ['fields' => array_values($fields), 'descriptionField' => 'question', 'changed' => $created['changed']];

        $preview = $this->requestJson(200, 'POST', self::PATH . '/change-preview', $body);
        static::assertTrue($preview['losesData']);
        static::assertSame(2, $preview['entries']);
        static::assertSame([['answer', 1]], array_map(static fn (array $item): array => [$item['name'], $item['values']], $preview['removed']));
        static::assertSame([['question', 2, 1]], array_map(static fn (array $item): array => [$item['name'], $item['values'], $item['lost']], $preview['changed']));
        static::assertSame(1, $preview['translations']);
        static::assertSame(['varchar(255)', 'NO'], $this->column('question'), 'A preview changes nothing');

        static::assertSame('confirmation_required', $this->requestJson(409, 'PUT', self::PATH, $body)['code']);
        static::assertSame('confirmation_required', $this->requestJson(409, 'PUT', self::PATH, $body + ['confirm' => 'old'])['code']);
        static::assertSame('password_required', $this->requestJson(403, 'PUT', self::PATH, $body + ['confirm' => $preview['confirm']])['code']);
        static::assertContains('answer', $this->columnNames());

        $this->confirmPassword();
        // One more entry in the meantime: other numbers, so the confirmation does not count any more
        $this->addEntry();
        static::assertSame('confirmation_required', $this->requestJson(409, 'PUT', self::PATH, $body + ['confirm' => $preview['confirm']])['code']);

        $preview = $this->requestJson(200, 'POST', self::PATH . '/change-preview', $body);
        $changed = $this->requestJson(200, 'PUT', self::PATH, $body + ['confirm' => $preview['confirm']]);
        static::assertSame('ok', $changed['table']['state']);
        static::assertNotContains('answer', $this->columnNames());
        static::assertSame([0, 15, 0], array_map(intval(...), $this->connection()->fetchFirstColumn('SELECT question FROM ' . $table . ' ORDER BY id')));
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_translations WHERE objecttype = ?', [$table]));
    }

    public function testRequiredDateNeedsAValueInEveryEntry(): void
    {
        $this->changeTables();
        $created = $this->create();
        $body = ['fields' => [...$created['fields'], ['name' => 'day', 'label' => 'Tag', 'type' => 'date', 'required' => true]], 'changed' => $created['changed']];
        $this->requestJson(200, 'POST', self::PATH . '/change-preview', $body);

        $this->addEntry();
        static::assertSame([['field' => 'fields.5.required', 'code' => 'entries_empty']], $this->requestJson(422, 'PUT', self::PATH, $body)['errors']);
        static::assertNotContains('day', $this->columnNames());
    }

    public function testRemovedChoicesAreReported(): void
    {
        $this->changeTables();
        $created = $this->create();
        $this->addEntry();
        $fields = $created['fields'];
        $fields[4]['options'] = [['value' => 'Zahlung', 'label' => 'Zahlung']];

        $preview = $this->requestJson(200, 'POST', self::PATH . '/change-preview', ['fields' => $fields]);
        static::assertFalse($preview['losesData']);
        static::assertSame([['name' => 'topic', 'label' => 'Thema', 'values' => [['value' => 'Versand', 'count' => 1]]]], $preview['choices']);
    }

    /**
     * The second half of a change fails: table, definition and menu entry must be the old ones.
     */
    public function testFailedChangeIsTakenBack(): void
    {
        $this->changeTables();
        $created = $this->create();
        $table = $this->table();
        $this->addEntry();
        $columns = $this->connection()->fetchAllAssociative('SHOW COLUMNS FROM ' . $table);
        // The last step drops "answer", which the index of a plugin needs together with a check
        $this->connection()->executeStatement('ALTER TABLE ' . $table . ' ADD CONSTRAINT n5test_check CHECK (answer <> topic)');

        $fields = $created['fields'];
        $fields[0]['type'] = 'textarea';
        unset($fields[1]);
        $body = ['label' => 'N5test Neu', 'fields' => array_values($fields), 'descriptionField' => 'question', 'changed' => $created['changed']];
        $this->confirmPassword();
        $confirm = $this->requestJson(200, 'POST', self::PATH . '/change-preview', $body)['confirm'];
        static::assertSame('schema_failed', $this->requestJson(409, 'PUT', self::PATH, $body + ['confirm' => $confirm])['code']);

        static::assertSame($columns, $this->connection()->fetchAllAssociative('SHOW COLUMNS FROM ' . $table));
        static::assertSame(['Wie?', 'So.'], array_values($this->row(['question', 'answer'])));
        $current = $this->requestJson(200, 'GET', self::PATH);
        static::assertSame($created['changed'], $current['changed']);
        static::assertSame('N5test Fragen', $this->connection()->fetchOne('SELECT name FROM s_core_menu WHERE content_type = ?', [self::NAME]));
    }

    public function testRepair(): void
    {
        $this->changeTables();
        $this->create();
        $table = $this->table();
        $this->addEntry();

        // As after a crash in the middle of a change
        $this->connection()->executeStatement('ALTER TABLE ' . $table . ' ADD nuevo5_new_0 TEXT NULL, ADD foreign_column INT NULL, DROP amount');
        $broken = $this->requestJson(200, 'GET', self::PATH);
        static::assertSame('differs', $broken['table']['state']);
        static::assertSame(['amount' => 'missing', 'foreign_column' => 'unknown', 'nuevo5_new_0' => 'unknown'], array_column($broken['table']['differences'], 'problem', 'column'));
        $repaired = $this->requestJson(200, 'POST', self::PATH . '/repair', []);
        static::assertSame('ok', $repaired['table']['state']);
        static::assertSame('Wie?', $this->row(['question'])['question']);

        // Values in a column nobody knows are not dropped without asking
        $this->connection()->executeStatement('ALTER TABLE ' . $table . ' ADD foreign_column INT NULL DEFAULT 5');
        static::assertSame('confirmation_required', $this->requestJson(409, 'POST', self::PATH . '/repair', [])['code']);
        $this->connection()->executeStatement('ALTER TABLE ' . $table . ' DROP foreign_column');

        // As after a crash while deleting
        $this->connection()->executeStatement('RENAME TABLE ' . $table . ' TO ' . TypeSchema::deletedTable(self::NAME));
        $missing = $this->requestJson(200, 'GET', self::PATH);
        static::assertSame(['missing', true], [$missing['table']['state'], $missing['table']['restorable']]);
        static::assertSame('table_missing', $this->requestJson(409, 'PUT', self::PATH, ['label' => 'x', 'changed' => $missing['changed']])['code']);
        $this->requestJson(200, 'POST', self::PATH . '/repair', []);
        static::assertSame('Wie?', $this->row(['question'])['question']);

        $this->connection()->executeStatement('DROP TABLE ' . $table);
        static::assertSame('ok', $this->requestJson(200, 'POST', self::PATH . '/repair', [])['table']['state']);
    }

    public function testDelete(): void
    {
        $this->changeTables();
        $created = $this->create();
        $table = $this->table();
        $this->addEntry();
        $this->connection()->insert('s_attribute_configuration', ['table_name' => 's_articles_attributes', 'column_name' => 'n5test_link', 'column_type' => 'single_selection', 'entity' => self::NAME, 'label' => 'Link', 'translatable' => 0, 'display_in_backend' => 0, 'position' => 0, 'custom' => 0]);

        // Another type links to this one
        $other = ['name' => 'n5testother', 'label' => 'N5test other', 'showInFrontend' => false, 'fields' => [['name' => 'link', 'label' => 'Frage', 'type' => self::NAME . '-field']]];
        $this->requestJson(201, 'POST', '/v1/content-types', $other);
        $preview = $this->requestJson(200, 'GET', self::PATH . '/delete-preview');
        static::assertFalse($preview['forceable']);
        static::assertSame(1, $preview['entries']);
        static::assertSame(['content-type', 'free-text-field'], array_column($preview['usages'], 'type'));
        static::assertSame('in_use', $this->requestJson(409, 'DELETE', self::PATH . '?confirm=' . $preview['confirm'])['code']);

        // A link to itself does not prevent deleting
        $linked = $this->requestJson(200, 'PUT', self::PATH, ['fields' => [...$created['fields'], ['name' => 'related', 'label' => 'Verwandt', 'type' => self::NAME . '-grid']], 'changed' => $created['changed']]);
        static::assertSame('ok', $linked['table']['state']);

        $otherPreview = $this->requestJson(200, 'GET', '/v1/content-types/n5testother/delete-preview');
        static::assertSame('password_required', $this->requestJson(403, 'DELETE', '/v1/content-types/n5testother?confirm=' . $otherPreview['confirm'])['code']);
        $this->confirmPassword();
        $this->requestJson(200, 'DELETE', '/v1/content-types/n5testother?confirm=' . $otherPreview['confirm']);

        static::assertSame('confirmation_required', $this->requestJson(409, 'DELETE', self::PATH)['code']);
        static::assertTrue($this->hasTable($table));
        $preview = $this->requestJson(200, 'GET', self::PATH . '/delete-preview');
        $deleted = $this->requestJson(200, 'DELETE', self::PATH . '?confirm=' . $preview['confirm']);
        static::assertTrue($deleted['notices']['cleanedUp']);
        $this->requestJson(404, 'GET', self::PATH);
        static::assertFalse($this->hasTable($table));
        static::assertFalse($this->hasTable(TypeSchema::deletedTable(self::NAME)));
        foreach ([
            "SELECT COUNT(*) FROM s_core_menu WHERE content_type = 'n5testfaq'",
            "SELECT COUNT(*) FROM s_core_acl_resources WHERE name = 'customn5testfaq'",
            "SELECT COUNT(*) FROM s_core_rewrite_urls WHERE org_path LIKE 'sViewport=CustomN5testfaq%'",
            "SELECT COUNT(*) FROM s_core_snippets WHERE name = 'CustomN5testfaq/index'",
        ] as $query) {
            static::assertSame(0, (int) $this->connection()->fetchOne($query), $query);
        }
    }

    public function testTypesOfPluginsAreReadOnly(): void
    {
        $this->changeTables();
        $this->create();
        $this->connection()->update('s_content_types', ['source' => 'N5TestPlugin'], ['internalName' => self::NAME]);
        $this->confirmPassword();

        $type = $this->requestJson(200, 'GET', self::PATH);
        static::assertSame(['plugin', 'N5TestPlugin'], [$type['origin'], $type['plugin']]);
        static::assertSame('plugin_type', $this->requestJson(409, 'PUT', self::PATH, ['label' => 'x', 'changed' => $type['changed']])['code']);
        static::assertSame('plugin_type', $this->requestJson(409, 'POST', self::PATH . '/change-preview', ['label' => 'x'])['code']);
        static::assertSame('plugin_type', $this->requestJson(409, 'GET', self::PATH . '/delete-preview')['code']);
        static::assertSame('plugin_type', $this->requestJson(409, 'DELETE', self::PATH . '?confirm=x')['code']);
        static::assertSame('plugin_type', $this->requestJson(409, 'POST', self::PATH . '/repair', [])['code']);
    }

    /**
     * Entries of a type nobody knows any more are never overwritten.
     */
    public function testTableWithEntriesIsNotOverwritten(): void
    {
        $this->changeTables();
        $table = $this->table();
        $this->connection()->executeStatement('CREATE TABLE ' . $table . ' (id INT PRIMARY KEY)');
        $this->connection()->executeStatement('INSERT INTO ' . $table . ' VALUES (1)');
        static::assertSame([['field' => 'name', 'code' => 'table_exists']], $this->requestJson(422, 'POST', '/v1/content-types', $this->body())['errors']);

        $this->connection()->executeStatement('DELETE FROM ' . $table);
        static::assertSame('ok', $this->create()['table']['state']);
        static::assertTrue(ShopLock::acquire($this->connection(), 'content_types', 0), 'The lock is free again');
        ShopLock::release($this->connection(), 'content_types');
    }

    /**
     * Not a constant: PHPStan would look for the table in the database.
     */
    private function table(): string
    {
        return TypeSchema::table(self::NAME);
    }

    /**
     * @return array<string, mixed>
     */
    private function create(): array
    {
        return $this->requestJson(201, 'POST', '/v1/content-types', $this->body());
    }

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        return [
            'name' => self::NAME,
            'label' => 'N5test Fragen',
            'showInFrontend' => true,
            'titleField' => 'question',
            'descriptionField' => 'answer',
            'imageField' => 'picture',
            'fields' => [
                ['name' => 'question', 'label' => 'Frage', 'type' => 'text', 'required' => true, 'showListing' => true, 'translatable' => true],
                ['name' => 'answer', 'label' => 'Antwort', 'type' => 'tinymce', 'translatable' => true],
                ['name' => 'picture', 'label' => 'Bild', 'type' => 'media'],
                ['name' => 'amount', 'label' => 'Anzahl', 'type' => 'integer', 'min' => 1, 'max' => 20],
                ['name' => 'topic', 'label' => 'Thema', 'type' => 'combobox', 'options' => [['value' => 'Versand', 'label' => 'Versand'], ['value' => 'Zahlung', 'label' => 'Zahlung']]],
            ],
        ];
    }

    /**
     * @param array<string, string|null> $values
     */
    private function addEntry(array $values = []): void
    {
        $values += ['question' => 'Wie?', 'answer' => 'So.', 'picture' => null, 'amount' => '12', 'topic' => 'Versand', 'created_at' => '2026-01-01', 'updated_at' => '2026-01-01'];
        $this->connection()->executeStatement(
            sprintf('INSERT INTO %s (%s) VALUES (%s)', $this->table(), implode(', ', array_keys($values)), implode(', ', array_fill(0, \count($values), '?'))),
            array_values($values)
        );
    }

    /**
     * Creates the tables as the core does, for the type of this test only.
     */
    private function synchronize(): void
    {
        /** @var array<string, class-string<\Shopware\Bundle\ContentTypeBundle\Field\FieldInterface>> $alias */
        $alias = $this->getContainer()->getParameter('shopware.bundle.content_type.field_alias');
        $config = json_decode((string) $this->connection()->fetchOne('SELECT config FROM s_content_types WHERE internalName = ?', [self::NAME]), true, 512, \JSON_THROW_ON_ERROR);
        $provider = new TypeProvider([self::NAME => $config], new TypeBuilder($alias, [self::NAME => true]));
        (new SynchronizerService(
            $this->getContainer()->get(ModelManager::class),
            $provider,
            static::createStub(MenuSynchronizerInterface::class),
            static::createStub(AclSynchronizerInterface::class)
        ))->sync();
    }

    /**
     * @param list<string> $columns
     *
     * @return array<string, mixed> of the first entry
     */
    private function row(array $columns): array
    {
        $row = $this->connection()->fetchAssociative('SELECT ' . implode(', ', $columns) . ' FROM ' . $this->table() . ' ORDER BY id LIMIT 1');
        static::assertIsArray($row);

        return $row;
    }

    /**
     * @return array{string, string} type and whether it can be NULL
     */
    private function column(string $name): array
    {
        $row = $this->connection()->fetchAssociative('SELECT COLUMN_TYPE AS type, IS_NULLABLE AS nullable FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$this->table(), $name]);
        static::assertIsArray($row);

        return [(string) $row['type'], (string) $row['nullable']];
    }

    /**
     * @return list<string>
     */
    private function columnNames(): array
    {
        return array_map(strval(...), $this->connection()->fetchFirstColumn('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', [$this->table()]));
    }

    private function hasTable(string $table): bool
    {
        return (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$table]) > 0;
    }

    private function changeTables(): void
    {
        $this->connection()->rollBack();
        $user = $this->connection()->fetchAssociative("SELECT * FROM s_core_auth WHERE username = 'demo'");
        static::assertIsArray($user);
        $this->demoUser = $user;
        $this->signIn();
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }
}
