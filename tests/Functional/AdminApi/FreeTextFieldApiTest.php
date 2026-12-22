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
use Nuevo5\AdminApi\FreeText\FieldConversion;
use Nuevo5\AdminApi\FreeText\FieldSchema;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\Components\Dbal\ShopLock;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use Shopware\Bundle\SearchBundle\Condition\ProductAttributeCondition;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Article\Article;
use Shopware\Models\Category\Category;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;

/**
 * Management of the free text fields (docs/admin-api/attributes.md).
 *
 * ALTER TABLE commits the transaction around a test. Tests that change columns therefore call changeColumns() first and
 * remove everything themselves: all their fields start with "n5test_".
 */
class FreeTextFieldApiTest extends TestCase
{
    use AdminApiBehaviour;

    private const PREFIX = 'n5test_';
    private const ARTICLES = '/v1/attribute-tables/s_articles_attributes/fields';
    private const TEMPLATES = 's_article_configurator_templates_attributes';

    /**
     * @var array<string, mixed>|null row of the demo user, set while a test changes columns
     */
    private ?array $demoUser = null;

    protected function tearDown(): void
    {
        if ($this->demoUser === null) {
            return;
        }
        $connection = $this->connection();
        $tables = $connection->fetchAllAssociative("SELECT TABLE_NAME AS name, COLUMN_NAME AS col FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME LIKE 'n5test\\_%'");
        foreach ($tables as $row) {
            $connection->executeStatement(sprintf('ALTER TABLE `%s` DROP `%s`', $row['name'], $row['col']));
        }
        $connection->executeStatement("DELETE FROM s_attribute_configuration WHERE column_name LIKE 'n5test\\_%'");
        $connection->executeStatement("DELETE FROM s_core_snippets WHERE namespace = 'backend/attribute_columns' AND name LIKE '%\\_attributes\\_n5test\\_%'");
        $connection->executeStatement("DELETE FROM s_core_translations WHERE objectdata LIKE '%\\_\\_attribute\\_n5test\\_%'");
        $connection->executeStatement("DELETE FROM s_product_streams WHERE name LIKE 'n5test\\_%'");
        $connection->executeStatement("DELETE FROM s_multi_edit_filter WHERE name LIKE '%n5test\\_%'");
        $columns = array_map(static fn (string $name): string => '`' . $name . '` = ?', array_keys($this->demoUser));
        $connection->executeStatement(sprintf('UPDATE s_core_auth SET %s WHERE id = ?', implode(', ', $columns)), [...array_values($this->demoUser), $this->demoUser['id']]);
        $this->demoUser = null;
        $this->getContainer()->get(ModelManager::class)->clear();
        $this->getContainer()->get(ModelManager::class)->generateAttributeModels(array_values(array_unique(array_filter(
            array_column($tables, 'name'),
            static fn (string $table): bool => str_ends_with($table, '_attributes')
        ))));
        $connection->beginTransaction();
    }

    public function testEndpointsNeedPrivileges(): void
    {
        $this->assertRoutesNeedPrivileges('attributes', ['table' => 's_articles_attributes', 'name' => 'attr1']);
    }

    public function testReadingNeedsOnlyRead(): void
    {
        $this->signInWithPrivileges(['attributes' => ['read']]);
        $this->requestJson(200, 'GET', self::ARTICLES);
        $this->requestJson(403, 'POST', self::ARTICLES, ['name' => self::PREFIX . 'x', 'label' => 'x']);
        $this->requestJson(403, 'POST', self::ARTICLES . '/attr1/reset', ['confirm' => 'attr1']);
    }

    public function testTables(): void
    {
        $this->signIn();
        $tables = array_column($this->requestJson(200, 'GET', '/v1/attribute-tables')['tables'], null, 'name');

        static::assertSame('articles', $tables['s_articles_attributes']['group'] ?? null);
        static::assertSame([self::TEMPLATES], $tables['s_articles_attributes']['sharedWith']);
        static::assertSame(['s_order_basket_attributes'], $tables['s_order_details_attributes']['sharedWith'] ?? null);
        static::assertArrayNotHasKey('s_articles_translations', $tables);
        static::assertNotContains('other', array_column($tables, 'group'), 'Every table has a group');

        $this->requestJson(404, 'GET', '/v1/attribute-tables/s_core_auth/fields');
        $this->requestJson(404, 'GET', '/v1/attribute-tables/s_articles_translations/fields');
        $this->requestJson(404, 'GET', '/v1/attribute-tables/s_unknown_attributes/fields');
    }

    public function testOptions(): void
    {
        $this->signIn();
        $options = $this->requestJson(200, 'GET', '/v1/attribute-options');

        static::assertCount(11, $options['types']);
        $entities = array_column($options['entities'], 'type', 'name');
        static::assertSame('article', $entities[Article::class] ?? null);
        static::assertNotSame([], $options['locales']);
        static::assertContains('select', $options['reservedNames']);
    }

    public function testKindsAndLocks(): void
    {
        $this->signIn();
        $fields = array_column($this->requestJson(200, 'GET', self::ARTICLES)['fields'], null, 'name');
        static::assertArrayNotHasKey('id', $fields);
        static::assertArrayNotHasKey('articledetailsID', $fields);
        static::assertSame('core', $fields['attr1']['kind'] ?? null);
        static::assertNotContains('NULL', array_column($fields, 'entity'), 'Settings of the demo data');
        static::assertSame(['edit' => true, 'rename' => false, 'changeType' => true, 'delete' => false], $fields['attr1']['permissions']);

        $attr1 = $this->requestJson(200, 'GET', self::ARTICLES . '/attr1');
        static::assertSame([['field' => 'name', 'code' => 'readOnly']], $this->requestJson(422, 'PUT', self::ARTICLES . '/attr1', ['name' => 'colour', 'label' => 'x', 'changed' => $attr1['changed']])['errors']);
        static::assertSame('field_locked', $this->requestJson(409, 'DELETE', self::ARTICLES . '/attr1?confirm=attr1')['code']);

        // Created by a migration of nuevo5, not in the free text field management
        $payment = '/v1/attribute-tables/s_core_paymentmeans_attributes/fields/nuevo5_e_invoice_payment_means';
        $system = $this->requestJson(200, 'GET', $payment);
        static::assertSame('system', $system['kind']);
        static::assertSame('field_locked', $this->requestJson(409, 'PUT', $payment, ['label' => 'x', 'changed' => $system['changed']])['code']);
        static::assertSame('field_locked', $this->requestJson(409, 'DELETE', $payment . '?confirm=nuevo5_e_invoice_payment_means')['code']);
        static::assertSame('field_locked', $this->requestJson(409, 'POST', $payment . '/reset', ['confirm' => 'nuevo5_e_invoice_payment_means'])['code']);

        $this->requestJson(404, 'GET', self::ARTICLES . '/id');
        $this->requestJson(404, 'DELETE', self::ARTICLES . '/unknown_field?confirm=unknown_field');
    }

    public function testInputIsChecked(): void
    {
        $this->signIn();
        $codes = [
            'attr1' => 'taken',
            'attr_1' => 'similar',
            'articledetailsid' => 'taken',
            // Property and methods of the generated model: twice, and PHP could not load it
            'articledetail' => 'taken',
            'article_detail' => 'similar',
            'article_detail_id' => 'similar',
            // Column of s_articles_translations, which gets every field of the articles
            'description_long' => 'taken',
            'keywords' => 'taken',
            'select' => 'reserved',
            'Farbe' => 'invalid',
            'x`; DROP TABLE s_user; --' => 'invalid',
        ];
        foreach ($codes as $name => $code) {
            static::assertSame([['field' => 'name', 'code' => $code]], $this->requestJson(422, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'x'])['errors'], $name);
        }
        $this->requestJson(400, 'GET', self::ARTICLES . '/attr1/impact?type=blob');
    }

    public function testCreateChangeRenameAndDelete(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'size';
        $created = $this->requestJson(201, 'POST', self::ARTICLES, [
            'name' => $name,
            'type' => 'combobox',
            'label' => 'Größe',
            'options' => [['value' => 's', 'label' => 'Klein'], ['value' => 'm', 'label' => 'Mittel']],
            'translations' => [['localeId' => 2, 'label' => 'Size', 'options' => [['value' => 's', 'label' => 'Small']]]],
            'translatable' => true,
            'position' => 90,
        ]);
        static::assertTrue($created['notices']['modelsGenerated']);
        static::assertSame('own', $created['kind']);
        static::assertSame('s_articles_attributes', $created['table']);
        foreach (['s_articles_attributes', self::TEMPLATES, 's_articles_translations'] as $table) {
            static::assertSame('mediumtext', $this->columnType($table, $name), $table);
            static::assertSame('Größe', $this->connection()->fetchOne('SELECT label FROM s_attribute_configuration WHERE table_name = ? AND column_name = ?', [$table, $name]));
        }
        static::assertStringContainsString("'" . $name . "'", $this->model('Article'));
        static::assertSame('Größe', $this->describedLabel($name));

        // Another user changed the field
        static::assertSame('changed', $this->requestJson(409, 'PUT', self::ARTICLES . '/' . $name, ['label' => 'x', 'changed' => 'h:old'])['code']);

        $changed = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, ['label' => 'Kleidergröße', 'helpText' => 'Hilfe', 'readOnly' => true, 'changed' => $created['changed']]);
        static::assertSame('Kleidergröße', $changed['label']);
        static::assertTrue($changed['readOnly']);
        static::assertSame($created['options'], $changed['options']);
        static::assertSame($created['translations'], $changed['translations'], 'Not sent: stays');

        [$detailId] = $this->variants(1);
        $this->store($name, $detailId, 's');
        $this->connection()->insert('s_core_translations', ['objecttype' => 'variant', 'objectkey' => 99999991, 'objectlanguage' => '2', 'objectdata' => serialize(['additionalText' => 'x', '__attribute_' . $name => 's']), 'dirty' => 1]);

        $renamed = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, ['name' => self::PREFIX . 'dress_size', 'changed' => $changed['changed']]);
        $newName = self::PREFIX . 'dress_size';
        static::assertSame($newName, $renamed['name']);
        static::assertSame($created['translations'], $renamed['translations']);
        static::assertNull($this->columnType('s_articles_attributes', $name));
        static::assertSame('s', $this->value('s_articles_attributes', $newName, $detailId));
        static::assertSame('mediumtext', $this->columnType(self::TEMPLATES, $newName));
        static::assertStringNotContainsString("'" . $name . "'", $this->model('Article'));
        static::assertSame(
            ['additionalText' => 'x', '__attribute_' . $newName => 's'],
            unserialize((string) $this->connection()->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'variant' AND objectkey = 99999991"), ['allowed_classes' => false])
        );
        $this->requestJson(404, 'GET', self::ARTICLES . '/' . $name);

        $impact = $this->requestJson(200, 'GET', self::ARTICLES . '/' . $newName . '/impact');
        static::assertSame(1, $impact['values']);
        static::assertSame(1, $impact['translatedValues']);
        static::assertSame([['value' => 's', 'count' => 1]], $impact['options']);

        // A stream that filters by the field
        $this->connection()->insert('s_product_streams', [
            'name' => self::PREFIX . 'stream',
            'type' => 1,
            'conditions' => json_encode([ProductAttributeCondition::class . '|' . $newName => ['field' => $newName, 'operator' => '=', 'value' => 's']], \JSON_THROW_ON_ERROR),
        ]);
        $inUse = $this->requestJson(409, 'DELETE', self::ARTICLES . '/' . $newName . '?confirm=' . $newName);
        static::assertSame('in_use', $inUse['code']);
        static::assertSame('product-stream', $inUse['usages'][0]['type'] ?? null);
        static::assertSame(self::PREFIX . 'stream', $inUse['usages'][0]['examples'][0]['label'] ?? null);
        static::assertSame('in_use', $this->requestJson(409, 'PUT', self::ARTICLES . '/' . $newName, ['name' => $name, 'changed' => $renamed['changed']])['code']);
        $this->connection()->delete('s_product_streams', ['name' => self::PREFIX . 'stream']);

        $unconfirmed = $this->requestJson(409, 'DELETE', self::ARTICLES . '/' . $newName);
        static::assertSame('confirmation_required', $unconfirmed['code']);
        static::assertSame(1, $unconfirmed['impact']['values'] ?? null);
        static::assertSame('mediumtext', $this->columnType('s_articles_attributes', $newName));

        $deleted = $this->requestJson(200, 'DELETE', self::ARTICLES . '/' . $newName . '?confirm=' . $newName);
        static::assertTrue($deleted['notices']['modelsGenerated']);
        foreach (['s_articles_attributes', self::TEMPLATES, 's_articles_translations'] as $table) {
            static::assertNull($this->columnType($table, $newName), $table);
        }
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_attribute_configuration WHERE column_name = ?', [$newName]));
        static::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM s_core_snippets WHERE name LIKE ?', ['%' . $newName . '%']));
        static::assertSame(
            ['additionalText' => 'x'],
            unserialize((string) $this->connection()->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 'variant' AND objectkey = 99999991"), ['allowed_classes' => false])
        );
        $this->connection()->delete('s_core_translations', ['objecttype' => 'variant', 'objectkey' => 99999991]);
    }

    /**
     * Saving gives every table of the field the same type, so values can get lost although the type of the open table
     * does not change.
     */
    public function testSharedTableWithAnotherTypeNeedsConfirmation(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'mixed';
        $path = '/v1/attribute-tables/' . self::TEMPLATES . '/fields/' . $name;
        $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'Zahl', 'type' => 'integer']);
        $this->connection()->executeStatement('ALTER TABLE s_articles_attributes CHANGE `' . $name . '` `' . $name . '` TEXT NULL');
        $this->connection()->update('s_attribute_configuration', ['column_type' => 'string'], ['table_name' => 's_articles_attributes', 'column_name' => $name]);
        [$first, $second] = $this->variants(2);
        $this->store($name, $first, 'rot');
        $this->store($name, $second, '12');

        $body = ['label' => 'Neu', 'changed' => $this->requestJson(200, 'GET', $path)['changed']];
        static::assertSame(1, $this->requestJson(200, 'GET', $path . '/impact?type=integer')['lost']);
        $refused = $this->requestJson(409, 'PUT', $path, $body);
        static::assertSame('confirmation_required', $refused['code']);
        static::assertSame(1, $refused['impact']['lost'] ?? null);
        static::assertSame('rot', $this->value('s_articles_attributes', $name, $first));

        $this->requestJson(200, 'PUT', $path, $body + ['confirm' => $name]);
        static::assertNull($this->value('s_articles_attributes', $name, $first));
        static::assertSame(12, (int) $this->value('s_articles_attributes', $name, $second));
        static::assertSame('int', $this->columnType('s_articles_attributes', $name));
    }

    public function testTextsOfAPluginInASharedTableStay(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'plugin';
        $path = '/v1/attribute-tables/' . self::TEMPLATES . '/fields/' . $name;
        $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'Feld']);
        $this->connection()->update('s_attribute_configuration', ['custom' => 0], ['table_name' => 's_articles_attributes', 'column_name' => $name]);
        $this->insertText('s_articles_attributes_' . $name . '_label', 2, 'Plugin');

        $changed = $this->requestJson(200, 'GET', $path)['changed'];
        $this->requestJson(200, 'PUT', $path, ['label' => 'Neu', 'translations' => [['localeId' => 2, 'label' => 'New']], 'changed' => $changed]);
        static::assertSame('Plugin', $this->text('s_articles_attributes_' . $name . '_label', 2));
        static::assertSame('New', $this->text(self::TEMPLATES . '_' . $name . '_label', 2));
        static::assertSame('Feld', $this->connection()->fetchOne("SELECT label FROM s_attribute_configuration WHERE table_name = 's_articles_attributes' AND column_name = ?", [$name]));
    }

    public function testRenamingKeepsTextsOfLanguagesTheBackendDoesNotOffer(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'colour';
        $path = '/v1/attribute-tables/s_core_countries_attributes/fields';
        $created = $this->requestJson(201, 'POST', $path, ['name' => $name, 'label' => 'Farbe', 'type' => 'combobox', 'options' => [['value' => 'R', 'label' => 'Rot']]]);
        $locales = array_column($this->requestJson(200, 'GET', '/v1/attribute-options')['locales'], 'id');
        $other = (int) $this->connection()->fetchOne("SELECT id FROM s_core_locales WHERE locale = 'nl_NL'");
        static::assertNotContains($other, $locales);
        $this->insertText('s_core_countries_attributes_' . $name . '_label', $other, 'Kleur');
        $this->insertText('s_core_countries_attributes_' . $name . '_options_store_r', $other, 'Rood');

        $this->requestJson(200, 'PUT', $path . '/' . $name, ['name' => $name . '_new', 'changed' => $created['changed']]);
        static::assertSame('Kleur', $this->text('s_core_countries_attributes_' . $name . '_new_label', $other));
        static::assertSame('Rood', $this->text('s_core_countries_attributes_' . $name . '_new_options_store_r', $other));
        static::assertNull($this->text('s_core_countries_attributes_' . $name . '_label', $other));
    }

    public function testValuesAndClassicFiltersAreFound(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'cut_size';
        $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'Schnitt', 'type' => 'combobox', 'options' => [['value' => 'S', 'label' => 'Schmal']]]);
        [$first, $second, $third] = $this->variants(3);
        $this->store($name, $first, 's');
        $this->store($name, $second, 'S');
        $this->store($name, $third, 'S');
        $this->connection()->insert('s_multi_edit_filter', ['name' => '<b>' . $name . '</b><br>klein', 'filter_string' => 'ismain and ATTRIBUTE.N5TESTCUTSIZE = "S"', 'description' => '']);

        $impact = $this->requestJson(200, 'GET', self::ARTICLES . '/' . $name . '/impact');
        static::assertSame([['value' => 'S', 'count' => 2], ['value' => 's', 'count' => 1]], $impact['options']);
        static::assertSame(['article-filter-template'], array_column($impact['usages'], 'type'));
        static::assertSame($name . ' klein', $impact['usages'][0]['examples'][0]['label'] ?? null);
    }

    /**
     * Without the text of the field for the other languages, users of the German backend would see the English one.
     */
    public function testEnglishTextDoesNotReplaceTheTextOfOtherLanguages(): void
    {
        $this->changeColumns();
        $path = '/v1/attribute-tables/s_core_countries_attributes/fields';
        $name = self::PREFIX . 'hint';
        $created = $this->requestJson(201, 'POST', $path, ['name' => $name, 'label' => 'Hinweis', 'translations' => [['localeId' => 2, 'label' => 'Note']]]);
        $snippets = fn (): array => $this->connection()->fetchAllKeyValue('SELECT localeID, value FROM s_core_snippets WHERE name = ? ORDER BY localeID', ['s_core_countries_attributes_' . $name . '_label']);
        static::assertSame([1 => 'Hinweis', 2 => 'Note'], $snippets());
        static::assertSame([2], array_column($created['translations'], 'localeId'), 'The copy is no translation');

        $changed = $this->requestJson(200, 'PUT', $path . '/' . $name, ['label' => 'Achtung', 'changed' => $created['changed']]);
        static::assertSame([1 => 'Achtung', 2 => 'Note'], $snippets());

        $this->requestJson(200, 'PUT', $path . '/' . $name, ['translations' => [], 'changed' => $changed['changed']]);
        static::assertSame([], $snippets());
    }

    public function testDefaultValue(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'points';
        $created = $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'type' => 'integer', 'label' => 'Punkte', 'defaultValue' => 5]);
        static::assertSame(5, $created['defaultValue']);
        [$id] = $this->variants(1);
        static::assertSame(5, (int) $this->value('s_articles_attributes', $name, $id), 'Existing records get the default');

        // From 5 to 0 and from 0 to none: CrudService takes both for the same
        $zero = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, ['defaultValue' => 0, 'changed' => $created['changed']]);
        static::assertSame(0, $zero['defaultValue']);
        static::assertSame('0', trim((string) $this->columnDefault($name), "'"));
        $none = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, ['defaultValue' => null, 'changed' => $zero['changed']]);
        static::assertNull($none['defaultValue']);
        static::assertNull($this->columnDefault($name));
        static::assertSame(5, (int) $this->value('s_articles_attributes', $name, $id), 'Stored values stay');
    }

    public function testTypeChangeEmptiesWhatDoesNotFit(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'value';
        $field = $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'Wert']);
        $ids = $this->variants(7);

        $steps = [
            // type, stored before => expected after, lost, shortened
            ['integer', ['12' => '12', '-3' => '-3', '3000000000' => null, 'rot' => null, '1,5' => null, '' => null, '007' => '7'], 3, 0],
            ['string', ['12' => '12'], 0, 0],
            ['float', ['1.5' => '1.5', '2' => '2', '1,5' => null, '-0.25' => '-0.25'], 1, 0],
            ['integer', ['1.5' => '2', '2' => '2'], 0, 1],
            ['string', [], 0, 0],
            ['date', ['2026-12-24' => '2026-12-24', '24.12.2026' => null, '2026-02-30' => null, '2026-12-24 18:30:00' => '2026-12-24', '' => null, '2024-02-29' => '2024-02-29'], 2, 1],
            ['string', [], 0, 0],
            ['datetime', ['2026-12-24' => '2026-12-24 00:00:00', '2026-12-24 18:30' => '2026-12-24 18:30:00', '2026-12-24 25:00' => null], 1, 0],
            ['date', ['2026-12-24 18:30:00' => '2026-12-24', '2026-12-25 00:00:00' => '2026-12-25'], 0, 1],
            ['string', [], 0, 0],
            ['boolean', ['1' => '1', '0' => '0', 'ja' => null], 1, 0],
        ];
        foreach ($steps as $number => [$type, $values, $lost, $shortened]) {
            $this->connection()->executeStatement('UPDATE s_articles_attributes SET `' . $name . '` = NULL');
            $position = 0;
            foreach (array_keys($values) as $stored) {
                $this->store($name, $ids[$position++], (string) $stored);
            }
            $message = sprintf('Step %d, %s to %s', $number, $field['type'], $type);
            $impact = $this->requestJson(200, 'GET', self::ARTICLES . '/' . $name . '/impact?type=' . $type);
            static::assertSame([$lost, $shortened], [$impact['lost'], $impact['shortened']], $message);

            $body = ['type' => $type, 'changed' => $field['changed']];
            if ($lost + $shortened > 0) {
                $refused = $this->requestJson(409, 'PUT', self::ARTICLES . '/' . $name, $body);
                static::assertSame('confirmation_required', $refused['code'], $message);
                static::assertSame($lost, $refused['impact']['lost'] ?? null);
                $this->requestJson(409, 'PUT', self::ARTICLES . '/' . $name, $body + ['confirm' => 'wrong']);
                $body['confirm'] = $name;
            }
            $field = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, $body);
            static::assertSame($type, $field['type'], $message);
            $position = 0;
            foreach ($values as $stored => $expected) {
                $value = $this->value('s_articles_attributes', $name, $ids[$position++]);
                static::assertSame($expected, $value !== null ? (string) $value : null, $message . ': ' . $stored);
            }
        }
    }

    public function testSelectionsKeepTheirRecords(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'categories';
        $field = $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'Kategorien', 'type' => 'single_selection', 'entity' => Category::class]);
        [$first, $second] = $this->variants(2);
        $this->store($name, $first, '5');

        $multiple = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, ['type' => 'multi_selection', 'changed' => $field['changed']]);
        static::assertSame('|5|', $this->value('s_articles_attributes', $name, $first));

        $this->store($name, $second, '|8|9|');
        $body = ['type' => 'single_selection', 'changed' => $multiple['changed']];
        static::assertSame(1, $this->requestJson(409, 'PUT', self::ARTICLES . '/' . $name, $body)['impact']['shortened'] ?? null);
        $single = $this->requestJson(200, 'PUT', self::ARTICLES . '/' . $name, $body + ['confirm' => $name]);
        static::assertSame(['5', '8'], [$this->value('s_articles_attributes', $name, $first), $this->value('s_articles_attributes', $name, $second)]);

        // Other records: the ids stay, but are not the same records any more
        static::assertSame(2, $this->requestJson(200, 'GET', self::ARTICLES . '/' . $name . '/impact?type=single_selection&entity=' . rawurlencode(Article::class))['unfit']);
        static::assertSame(0, $this->requestJson(200, 'GET', self::ARTICLES . '/' . $name . '/impact')['unfit']);
        static::assertSame(Category::class, $single['entity']);
    }

    public function testReset(): void
    {
        $this->changeColumns();
        $path = '/v1/attribute-tables/s_order_details_attributes/fields';
        $name = self::PREFIX . 'note';
        $this->requestJson(201, 'POST', $path, ['name' => $name, 'label' => 'Notiz']);
        static::assertSame('text', $this->columnType('s_order_basket_attributes', $name));
        $this->connection()->executeStatement('UPDATE s_order_details_attributes SET `' . $name . "` = 'x' ORDER BY id LIMIT 1");
        $filled = $this->requestJson(200, 'GET', $path . '/' . $name . '/impact')['values'];

        static::assertSame($filled, $this->requestJson(409, 'POST', $path . '/' . $name . '/reset', [])['impact']['values'] ?? null);
        $this->requestJson(200, 'POST', $path . '/' . $name . '/reset', ['confirm' => $name]);
        static::assertSame(0, $this->requestJson(200, 'GET', $path . '/' . $name . '/impact')['values']);
        static::assertSame('text', $this->columnType('s_order_details_attributes', $name), 'The field stays');
    }

    public function testFailedChangeIsTakenBack(): void
    {
        $this->changeColumns();
        $name = self::PREFIX . 'undo';
        $this->requestJson(201, 'POST', self::ARTICLES, ['name' => $name, 'label' => 'Rückgängig']);
        [$id] = $this->variants(1);
        $this->store($name, $id, 'rot');
        $before = $this->connection()->fetchAllAssociative('SELECT * FROM s_attribute_configuration WHERE column_name = ? ORDER BY id', [$name]);

        $container = $this->getContainer();
        $schema = new FieldSchema(
            $this->connection(),
            $container->get('shopware_attribute.crud_service'),
            $container->get('shopware_attribute.schema_operator'),
            $container->get('shopware_attribute.type_mapping'),
            $container->get(ModelManager::class),
            new NullLogger()
        );
        $code = self::problemCode(static fn () => $schema->run(static function () use ($schema, $name): void {
            $conversion = FieldConversion::between('string', 'integer');
            $schema->change('s_articles_attributes', $name, $name . '_new', 'integer', ['label' => 'Neu'], 3, $conversion);
            $schema->create('s_core_countries_attributes', $name . '_more', 'string', ['label' => 'Neu', 'position' => 1], null);
            throw new RuntimeException('The second table fails');
        }));

        static::assertSame('schema_failed', $code);
        static::assertSame('text', $this->columnType('s_articles_attributes', $name));
        static::assertNull($this->columnType('s_articles_attributes', $name . '_new'));
        static::assertNull($this->columnType('s_core_countries_attributes', $name . '_more'));
        static::assertSame('rot', $this->value('s_articles_attributes', $name, $id));
        static::assertEquals($before, $this->connection()->fetchAllAssociative('SELECT * FROM s_attribute_configuration WHERE column_name LIKE ? ORDER BY id', [$name . '%']));
        static::assertTrue(ShopLock::acquire($this->connection(), 'free_text_fields'), 'The lock is released');
        ShopLock::release($this->connection(), 'free_text_fields');
    }

    public function testGenerateModels(): void
    {
        $this->signIn();
        static::assertTrue($this->requestJson(200, 'POST', '/v1/attribute-models/generate')['modelsGenerated']);
        static::assertStringContainsString("'attr1'", $this->model('Article'));
    }

    /**
     * Ends the transaction of the test, see the comment of the class, and signs in.
     */
    private function changeColumns(): void
    {
        $this->connection()->rollBack();
        $user = $this->connection()->fetchAssociative("SELECT * FROM s_core_auth WHERE username = 'demo'");
        static::assertIsArray($user);
        $this->demoUser = $user;
        $this->signIn();
    }

    private function insertText(string $name, int $locale, string $value): void
    {
        $this->connection()->insert('s_core_snippets', ['namespace' => 'backend/attribute_columns', 'shopID' => 1, 'localeID' => $locale, 'name' => $name, 'value' => $value, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
    }

    private function text(string $name, int $locale): ?string
    {
        $value = $this->connection()->fetchOne("SELECT value FROM s_core_snippets WHERE namespace = 'backend/attribute_columns' AND shopID = 1 AND name = ? AND localeID = ?", [$name, $locale]);

        return $value !== false ? (string) $value : null;
    }

    private function connection(): Connection
    {
        return $this->getContainer()->get(Connection::class);
    }

    private function columnType(string $table, string $column): ?string
    {
        $type = $this->connection()->fetchOne('SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);

        return $type !== false ? (string) $type : null;
    }

    private function columnDefault(string $column): ?string
    {
        $default = $this->connection()->fetchOne("SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 's_articles_attributes' AND COLUMN_NAME = ?", [$column]);

        return $default !== null && $default !== false && $default !== 'NULL' ? (string) $default : null;
    }

    private function value(string $table, string $column, int $detailId): mixed
    {
        return $this->connection()->fetchOne(sprintf('SELECT `%s` FROM `%s` WHERE articledetailsID = ?', $column, $table), [$detailId]);
    }

    /**
     * @param callable(): mixed $action
     */
    private static function problemCode(callable $action): mixed
    {
        try {
            $action();
        } catch (ProblemException $exception) {
            return $exception->toArray()['code'] ?? null;
        }

        return null;
    }

    private function store(string $column, int $detailId, string $value): void
    {
        $this->connection()->executeStatement(sprintf('UPDATE s_articles_attributes SET `%s` = ? WHERE articledetailsID = ?', $column), [$value, $detailId]);
    }

    /**
     * @return list<int> ids of variants with free text fields
     */
    private function variants(int $count): array
    {
        $ids = array_map(intval(...), $this->connection()->fetchFirstColumn('SELECT articledetailsID FROM s_articles_attributes WHERE articledetailsID IS NOT NULL ORDER BY id LIMIT ' . $count));
        static::assertCount($count, $ids);

        return $ids;
    }

    private function model(string $class): string
    {
        $file = $this->getContainer()->get(ModelManager::class)->createModelGenerator()->getPath() . $class . '.php';
        static::assertFileExists($file);

        return (string) file_get_contents($file);
    }

    /**
     * Label in the forms of the articles.
     */
    private function describedLabel(string $name): ?string
    {
        foreach ($this->requestJson(200, 'GET', '/v1/attributes/s_articles_attributes')['fields'] as $field) {
            if ($field['name'] === $name) {
                return $field['label'];
            }
        }

        return null;
    }
}
