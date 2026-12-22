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

use Enlight_Event_Handler_Default;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ListExport\ListExportRuns;
use Nuevo5\AdminApi\Translation\TranslationTypeRegistry;
use Nuevo5\AdminApi\Usage\UsageCheck;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Shopware\Bundle\ContentTypeBundle\Services\Repository;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Services\TypeBuilder;
use Shopware\Bundle\ContentTypeBundle\Services\TypeFieldResolver;
use Shopware\Bundle\ContentTypeBundle\Services\TypeProvider;
use Shopware\Bundle\ContentTypeBundle\Structs\Criteria;
use Shopware\Bundle\ContentTypeBundle\Structs\SearchResult;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Tests\Functional\Traits\AdminApiBehaviour;
use Shopware\Tests\Functional\Traits\ContentTypeBehaviour;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Entries of the content types (docs/admin-api/content-entries.md).
 */
class ContentEntryApiTest extends TestCase
{
    use AdminApiBehaviour;
    use ContentTypeBehaviour {
        tearDown as private removeTypes;
    }

    private const FAQ = '/v1/content-entries/n5testfaq';
    private const TEAM = '/v1/content-entries/n5testteam';

    private int $cleared = 0;

    private ?Enlight_Event_Handler_Default $listener = null;

    protected function tearDown(): void
    {
        if ($this->listener !== null) {
            $this->getContainer()->get('events')->removeListener($this->listener);
            $this->listener = null;
        }
        foreach (['n5testfaq', 'n5testteam'] as $name) {
            $this->getContainer()->set('shopware.bundle.content_type.' . $name, null);
        }
        $created = $this->demoUser !== null;
        $this->removeTypes();
        if ($created) {
            $this->forgetTypes();
        }
    }

    public function testEndpointsNeedASession(): void
    {
        $this->assertRoutesNeedPrivileges('content-entries', ['name' => 'n5testfaq']);
        // Whoever has no right does not learn whether the type exists
        $this->requestJson(403, 'GET', '/v1/content-entries/n5testunknown');
        // The administrator manages the types: a wrong address is not a question of rights
        $this->signIn();
        foreach (['', '/form', '/schema', '/1'] as $path) {
            $this->requestJson(404, 'GET', '/v1/content-entries/n5testunknown' . $path);
        }
    }

    /**
     * On the web, no shop is registered when a request of the Admin API starts, unlike in the other tests.
     */
    public function testWorksWithoutARegisteredShop(): void
    {
        $this->createTypes();
        $id = $this->create(['question' => 'Wie?', 'amount' => 1]);
        $path = self::FAQ . '/' . $id;
        $picture = (int) $this->connection()->fetchOne('SELECT id FROM s_media WHERE albumID <> -13 ORDER BY id LIMIT 1');
        $requests = [
            [200, 'GET', self::FAQ], [200, 'GET', self::FAQ . '/form'], [200, 'GET', self::FAQ . '/schema'], [200, 'GET', $path],
            [200, 'GET', '/v1/entities/content-type-n5testfaq'], [200, 'GET', '/v1/usages/content-type-n5testfaq?ids[]=' . $id],
            [200, 'GET', '/v1/translations/content-type-n5testfaq/' . $id . '/2'], [201, 'POST', self::FAQ, ['values' => ['question' => 'Neu?', 'amount' => 2, 'picture' => $picture]]],
            [200, 'PUT', $path, ['values' => ['question' => 'Wann?'], 'changed' => null, 'force' => true]], [204, 'DELETE', $path],
        ];
        $container = $this->getContainer();
        foreach ($requests as $request) {
            foreach (['shop', 'shopware_storefront.context_service', 'translation', 'shopware.bundle.content_type.n5testfaq'] as $service) {
                $container->reset($service);
            }
            $container->set('shopware.bundle.content_type.n5testfaq', $this->repository());
            static::assertFalse($container->initialized('shop'));
            $answer = $this->requestJson(...$request);
            if (isset($answer['addresses'])) {
                static::assertSame($request[1] !== 'GET', $answer['addresses'][0]['seo'], 'Saving also writes the address, with the linked records');
            }
        }
    }

    /**
     * The routes are open to every signed-in user; the right belongs to the type and is checked by the controller.
     */
    public function testEveryTypeHasItsOwnRights(): void
    {
        $this->createTypes();
        $id = $this->create(['question' => 'Wie?', 'amount' => 1]);
        $record = '/content-type-n5testfaq/' . $id;
        $requests = [
            'read' => [
                ['GET', self::FAQ], ['GET', self::FAQ . '/schema'], ['GET', self::FAQ . '/form'], ['GET', self::FAQ . '/' . $id],
                ['GET', '/v1/entities/content-type-n5testfaq'], ['GET', '/v1/usages/content-type-n5testfaq?ids[]=' . $id],
                ['GET', '/v1/translations' . $record], ['GET', '/v1/translations' . $record . '/2'],
            ],
            'create' => [['POST', self::FAQ, ['values' => ['question' => 'Neu?', 'amount' => 2]], 201]],
            'edit' => [
                ['PUT', self::FAQ . '/' . $id, ['values' => ['question' => 'Wann?'], 'changed' => null, 'force' => true]],
                ['PUT', '/v1/translations' . $record . '/2', ['values' => ['question' => 'When?'], 'changed' => null]],
            ],
            'delete' => [['POST', self::FAQ . '/delete', ['ids' => [999999]]], ['DELETE', self::FAQ . '/' . $id, null, 204]],
        ];
        foreach (array_keys($requests) as $granted) {
            // All rights of the other type do not help
            $this->signInWithPrivileges(['customn5testteam' => ['read', 'create', 'edit', 'delete'], 'customn5testfaq' => [$granted]]);
            foreach ($requests as $needed => $list) {
                foreach ($list as $request) {
                    $this->requestJson($needed === $granted ? $request[3] ?? 200 : 403, $request[0], $request[1], $request[2] ?? null);
                }
            }
        }
        static::assertSame(1, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM ' . $this->table()), 'Only the entry created with the right');
    }

    public function testExportNeedsTheRightOfTheType(): void
    {
        $this->createTypes();
        $long = str_repeat('Lang ', 100);
        $this->create(['question' => 'Wie?', 'amount' => 1, 'answer' => '<p>Eins</p><p>' . $long . '</p>', 'topic' => 'pay']);
        $body = ['list' => '/content-entries/n5testfaq', 'columns' => [['name' => 'field.question', 'title' => 'Frage'], ['name' => 'field.answer', 'title' => 'Antwort'], ['name' => 'field.topic', 'title' => 'Thema'], ['name' => 'field.top', 'title' => 'Oben']]];
        $this->signInWithPrivileges(['customn5testteam' => ['read'], 'customn5testfaq' => ['create', 'edit', 'delete']]);
        $this->requestJson(403, 'POST', '/v1/list-exports', $body);

        $user = $this->signInWithPrivileges(['customn5testfaq' => ['read']]);
        $export = $this->requestJson(201, 'POST', '/v1/list-exports', $body);
        static::assertSame(['done', 1], [$export['status'], $export['total']]);
        $download = '/v1/list-exports/' . $export['id'] . '/download';
        $file = $this->request('GET', $download);
        static::assertInstanceOf(BinaryFileResponse::class, $file);
        $content = (string) file_get_contents($file->getFile()->getPathname());
        static::assertStringContainsString('Wie?', $content);
        static::assertStringContainsString(trim($long), $content, 'The whole text, not the short one of the list');
        static::assertStringContainsString('Zahlung;nein', $content);

        // Without the right, the user does not get the file any more either
        $this->connection()->executeStatement("DELETE r FROM s_core_acl_roles r INNER JOIN s_core_auth a ON a.roleID = r.roleID INNER JOIN s_core_acl_resources s ON s.id = r.resourceID WHERE a.id = ? AND s.name = 'customn5testfaq'", [$user]);
        $this->getContainer()->reset('acl');
        $status = $this->request('GET', $download)->getStatusCode();
        $this->getContainer()->get(ListExportRuns::class)->delete((int) $export['id']);
        static::assertSame(403, $status);
    }

    public function testCreateAndChangeKeepTheFormatOfTheTable(): void
    {
        $this->createTypes();
        $connection = $this->connection();
        /** @var list<string> $numbers */
        $numbers = $connection->fetchFirstColumn('SELECT ordernumber FROM s_articles_details ORDER BY id LIMIT 2');
        /** @var list<int> $media */
        $media = array_map(intval(...), $connection->fetchFirstColumn('SELECT id FROM s_media WHERE albumID <> -13 ORDER BY id LIMIT 2'));
        $values = [
            'question' => 'Wie lange?', 'answer' => '<p>Zwei Tage</p>', 'amount' => 0, 'day' => '2026-12-24', 'top' => true, 'topic' => 'pay',
            'picture' => $media[0], 'gallery' => array_reverse($media), 'product' => $numbers[0], 'products' => array_reverse($numbers), 'shops' => [1],
        ];
        $this->countClearedCaches();
        $created = $this->requestJson(201, 'POST', self::FAQ, ['values' => $values]);
        static::assertSame(1, $this->cleared);
        static::assertEquals($values, $created['values']);
        static::assertSame(['Wie lange?', []], [$created['label'], $created['classicFilled']]);
        $table = $this->row((int) $created['id']);
        static::assertSame(
            [
                'question' => 'Wie lange?', 'answer' => '<p>Zwei Tage</p>', 'amount' => '0', 'day' => '2026-12-24', 'top' => '1', 'topic' => 'pay', 'picture' => (string) $media[0],
                'gallery' => '|' . $media[1] . '|' . $media[0] . '|', 'product' => $numbers[0], 'products' => '|' . $numbers[1] . '|' . $numbers[0] . '|', 'shops' => '|1|', 'special' => '',
            ],
            array_map(strval(...), array_diff_key($table, ['id' => 0, 'created_at' => 0, 'updated_at' => 0]))
        );

        // Fields of a plugin and records that are gone stay, and only the values sent change
        $connection->executeStatement('UPDATE ' . $this->table() . " SET special = '{\"a\":1}', topic = 'gone', gallery = '|999999|', updated_at = '2020-01-01' WHERE id = ?", [$created['id']]);
        $path = self::FAQ . '/' . $created['id'];
        $read = $this->requestJson(200, 'GET', $path);
        static::assertSame([['special'], 'gone', [999999]], [$read['classicFilled'], $read['values']['topic'], $read['values']['gallery']]);
        static::assertSame('changed', $this->requestJson(409, 'PUT', $path, ['values' => ['question' => 'x'], 'changed' => $created['changed']])['code']);
        $changed = $this->requestJson(200, 'PUT', $path, ['values' => ['question' => 'Bis wann?', 'products' => []] + $read['values'], 'changed' => $read['changed']]);
        static::assertSame('Bis wann?', $changed['label']);
        $after = $this->row((int) $created['id']);
        static::assertSame(['{"a":1}', 'gone', '|999999|', null], [$after['special'], $after['topic'], $after['gallery'], $after['products']]);
        static::assertGreaterThan('2026-01-01', $after['updated_at']);
        static::assertSame(2, $this->cleared);
        // Nothing to change: neither the time nor the cache
        $this->requestJson(200, 'PUT', $path, ['values' => $changed['values'], 'changed' => $changed['changed']]);
        static::assertSame(2, $this->cleared);
    }

    public function testInputIsChecked(): void
    {
        $this->createTypes();
        $errors = fn (array $values): array => array_column($this->requestJson(422, 'POST', self::FAQ, ['values' => $values])['errors'], 'code', 'field');
        static::assertSame(['values.question' => 'required', 'values.amount' => 'required'], $errors(['answer' => '']));
        $valid = ['question' => 'Wie?', 'amount' => 3];
        static::assertSame(['values.password' => 'unknown'], $errors($valid + ['password' => 'x']));
        static::assertSame(['values.special' => 'readOnly'], $errors($valid + ['special' => 'x']));
        static::assertSame(['values.amount' => 'max', 'values.day' => 'type', 'values.topic' => 'option', 'values.product' => 'not_found'], $errors(['amount' => 21, 'day' => '24.12.2026', 'topic' => 'x', 'product' => 'N5-does-not-exist'] + $valid));
        static::assertSame(['values.question' => 'length'], $errors(['question' => str_repeat('x', 256)] + $valid));
        $this->requestJson(400, 'POST', self::FAQ, ['values' => $valid, 'id' => 5]);
        $this->requestJson(400, 'POST', self::FAQ, ['values' => ['x']]);
        $this->requestJson(404, 'GET', self::FAQ . '/999999');
        $this->requestJson(404, 'PUT', self::FAQ . '/999999', ['values' => $valid, 'changed' => null]);
        $this->requestJson(404, 'DELETE', self::FAQ . '/999999');

        // A link needs the right to read its records
        $this->signInWithPrivileges(['customn5testteam' => ['read', 'create', 'edit']]);
        static::assertSame([['field' => 'values.faq', 'code' => 'forbidden']], $this->requestJson(422, 'POST', self::TEAM, ['values' => ['name' => 'Ada', 'faq' => 1]])['errors']);

        // A required field of a plugin can only be filled in the classic backend
        $this->signIn();
        $this->changeField('n5testfaq', 'special', ['required' => true]);
        static::assertSame(['values.special' => 'classicRequired'], $errors($valid));
    }

    public function testFormFollowsTheDefinition(): void
    {
        $this->createTypes();
        $this->changeField('n5testfaq', 'question', ['helpText' => '<b>Kurz</b>']);
        $this->connection()->insert('s_core_snippets', ['namespace' => 'backend/customn5testfaq/main', 'shopID' => 1, 'localeID' => 1, 'name' => 'answer_label', 'value' => 'Unsere Antwort', 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        $this->getContainer()->reset('snippets');
        $form = $this->requestJson(200, 'GET', self::FAQ . '/form');
        static::assertSame(['n5testfaq', 'N5test Fragen', 'content-type-n5testfaq', 'question', true], [$form['name'], $form['label'], $form['recordType'], $form['titleField'], $form['translatable']]);
        static::assertSame((int) $this->connection()->fetchOne("SELECT id FROM s_core_menu WHERE content_type = 'n5testfaq'"), $form['menuId']);
        $fields = array_column($form['fields'], null, 'name');
        static::assertSame(['Kurz', true, true], [$fields['question']['help'], $fields['question']['required'], $fields['question']['listed']]);
        static::assertSame(['variant', 'number'], [$fields['products']['entity']['type'], $fields['products']['entity']['key']]);
        static::assertSame([['name' => 'special', 'label' => 'Spezial', 'type' => 'n5-plugin-kind', 'known' => false, 'required' => false, 'listed' => true]], $form['classicFields']);
        static::assertArrayNotHasKey('special', $fields);

        // The menu tells the new backend which type an entry belongs to
        $menu = $this->requestJson(200, 'GET', '/v1/menu')['items'];
        $found = null;
        array_walk_recursive($menu, static function (mixed $value, string|int $key) use (&$found): void {
            $found = $key === 'contentType' && $value === 'n5testfaq' ? $value : $found;
        });
        static::assertSame('n5testfaq', $found);

        $this->connection()->rollBack();
        $this->connection()->executeStatement('ALTER TABLE s_custom_n5testfaq DROP COLUMN special');
        static::assertSame('table_differs', $this->requestJson(409, 'GET', self::FAQ)['code']);
        $this->connection()->executeStatement('DROP TABLE s_custom_n5testfaq');
        static::assertSame('table_missing', $this->requestJson(409, 'GET', self::FAQ)['code']);
    }

    public function testList(): void
    {
        $this->createTypes();
        $number = (string) $this->connection()->fetchOne('SELECT ordernumber FROM s_articles_details ORDER BY id LIMIT 1');
        $first = $this->create(['question' => 'Bezahlung?', 'amount' => 5, 'topic' => 'pay', 'product' => $number, 'answer' => '<p>' . str_repeat('Rechnung ', 60) . '</p>']);
        $second = $this->create(['question' => 'Anfahrt?', 'amount' => 0, 'top' => true]);
        $member = $this->requestJson(201, 'POST', self::TEAM, ['values' => ['name' => 'Ada', 'faq' => $first, 'more' => [$second, $first]]])['id'];

        $list = $this->requestJson(200, 'GET', self::FAQ);
        static::assertSame([$second, $first], array_column($list['data'], 'id'), 'Newest first');
        $row = $list['data'][1];
        static::assertSame(['Bezahlung?', 'Zahlung', 5, false], [$row['label'], $row['field.topic'], $row['field.amount'], $row['field.top']]);
        static::assertStringEndsWith('(' . $number . ')', $row['field.product']);
        static::assertSame(200, mb_strlen($row['field.answer']));
        $ids = fn (string $query): array => array_column($this->requestJson(200, 'GET', self::FAQ . '?' . $query)['data'], 'id');
        static::assertSame([$first], $ids('q=rechnung'));
        static::assertSame([$second], $ids('filter[field.top]=true'));
        static::assertSame([$first], $ids('filter[field.topic]=pay'));
        static::assertSame([$second, $first], $ids('sort=field.question'));
        static::assertSame([$first, $second], $ids('sort=-field.amount'));
        foreach (['sort=password', 'sort=field.answer', 'filter[field.product]=1', 'unknown=1'] as $query) {
            $this->requestJson(400, 'GET', self::FAQ . '?' . $query);
        }

        // Older definitions also search linked records: the order number is worth it, an id is not
        $this->changeField('n5testfaq', 'product', ['searchAble' => true]);
        $this->changeField('n5testfaq', 'picture', ['searchAble' => true]);
        static::assertSame([$first], $ids('q=' . $number));
        $searchable = array_column($this->requestJson(200, 'GET', self::FAQ . '/schema')['columns'], 'searchable', 'name');
        static::assertSame([true, false], [$searchable['field.product'], $searchable['field.picture']]);

        $names = $this->requestJson(200, 'GET', self::TEAM)['data'][0];
        static::assertSame([$member, 'Bezahlung?', 'Anfahrt?, Bezahlung?'], [$names['id'], $names['field.faq'], $names['field.more']]);
        // Names of entries the user may not read stay numbers
        $this->signInWithPrivileges(['customn5testteam' => ['read']]);
        static::assertSame((string) $first, $this->requestJson(200, 'GET', self::TEAM)['data'][0]['field.faq']);
    }

    public function testDeleteNamesUsagesAndLeavesNothingBehind(): void
    {
        $this->createTypes();
        $connection = $this->connection();
        $id = $this->create(['question' => 'Wie?', 'amount' => 1]);
        $other = $this->create(['question' => 'Wo?', 'amount' => 1]);
        $this->requestJson(201, 'POST', self::TEAM, ['values' => ['name' => 'Ada', 'more' => [$other, $id]]]);
        $emotion = $this->addToEmotion($other);
        $connection->insert('s_attribute_configuration', ['table_name' => 's_articles_attributes', 'column_name' => 'attr20', 'column_type' => 'multi_selection', 'entity' => 'n5testfaq', 'label' => 'Passende Fragen', 'position' => 1, 'display_in_backend' => 1, 'custom' => 0, 'translatable' => 0]);
        $connection->executeStatement('UPDATE s_articles_attributes SET attr20 = ? ORDER BY id LIMIT 1', ['|' . $other . '|']);
        foreach ([$id, $other] as $entry) {
            $connection->insert('s_core_translations', ['objecttype' => 's_custom_n5testfaq', 'objectkey' => $entry, 'objectlanguage' => '2', 'objectdata' => serialize(['question' => 'How?', 'special' => 'x']), 'dirty' => 1]);
            $connection->insert('s_core_rewrite_urls', ['org_path' => 'sViewport=CustomN5testfaq&sAction=detail&id=' . $entry, 'path' => 'n5test/' . $entry, 'main' => 1, 'subshopID' => 1]);
        }
        static::assertStringEndsWith('/n5test/' . $id, $this->requestJson(200, 'GET', self::FAQ . '/' . $id)['addresses'][0]['url']);

        $usages = $this->requestJson(409, 'DELETE', self::FAQ . '/' . $other);
        static::assertSame(['in_use', true], [$usages['code'], $usages['forceable']]);
        $found = array_column($usages['usages'], null, 'type');
        static::assertSame(['Ada'], array_column($found['content-type-n5testteam']['examples'] ?? [], 'label'));
        static::assertSame([$emotion], array_column($found['emotion']['examples'] ?? [], 'id'));
        static::assertContains('Passende Fragen', array_column($usages['usages'], 'label'));

        $this->countClearedCaches();
        $free = $this->create(['question' => 'Frei?', 'amount' => 1]);
        $this->cleared = 0;
        $result = $this->requestJson(200, 'POST', self::FAQ . '/delete', ['ids' => [$free, 999999, $id]]);
        static::assertSame([[$free], [999999], [['id' => $id, 'name' => 'Wie?', 'forceable' => true]]], [$result['deleted'], $result['notFound'], $result['inUse']]);
        static::assertSame(1, $this->cleared);
        $this->requestJson(204, 'DELETE', self::FAQ . '/' . $id . '?force=1');
        static::assertSame(2, $this->cleared);
        static::assertSame([(string) $other], array_map(strval(...), $connection->fetchFirstColumn("SELECT objectkey FROM s_core_translations WHERE objecttype = 's_custom_n5testfaq'")));
        static::assertSame(['n5test/' . $other], $connection->fetchFirstColumn("SELECT path FROM s_core_rewrite_urls WHERE org_path LIKE 'sViewport=CustomN5testfaq&sAction=detail&id=%'"));
    }

    /**
     * Neither the filter nor saving may lose entries and values that older versions of the type left behind.
     */
    public function testOlderEntriesAndColumns(): void
    {
        $this->createTypes();
        $id = $this->create(['question' => 'Wie?', 'amount' => 1, 'answer' => '<p>Alt</p>', 'topic' => 'pay']);
        // The checkbox came after the entry
        $this->connection()->executeStatement('UPDATE ' . $this->table() . ' SET top = NULL');
        static::assertSame([$id], array_column($this->requestJson(200, 'GET', self::FAQ . '?filter[field.top]=false')['data'], 'id'));
        static::assertSame([], $this->requestJson(200, 'GET', self::FAQ . '?filter[field.top]=true')['data']);

        // An optional choice can be emptied
        $path = self::FAQ . '/' . $id;
        static::assertNull($this->requestJson(200, 'PUT', $path, ['values' => ['topic' => ''], 'changed' => null, 'force' => true])['values']['topic']);

        // A plugin changed the spelling of a name, the column kept it
        $this->changeField('n5testfaq', 'answer', ['name' => 'Answer']);
        static::assertSame('<p>Alt</p>', $this->requestJson(200, 'GET', $path)['values']['Answer']);
        static::assertSame('Alt', $this->requestJson(200, 'GET', self::FAQ)['data'][0]['field.Answer']);
        $this->requestJson(200, 'PUT', $path, ['values' => ['question' => 'Wann?'], 'changed' => null, 'force' => true]);
        static::assertSame(['Wann?', '<p>Alt</p>'], [$this->row($id)['question'], $this->row($id)['answer']]);

        // A name of digits, made by the classic backend from the label "2026"
        $this->connection()->rollBack();
        $this->connection()->executeStatement('ALTER TABLE ' . $this->table() . ' ADD `2026` VARCHAR(255) NULL');
        $this->connection()->beginTransaction();
        $this->changeField('n5testfaq', 'special', ['name' => '2026', 'type' => 'text']);
        $this->getContainer()->set('shopware.bundle.content_type.n5testfaq', $this->repository());
        $created = $this->requestJson(201, 'POST', self::FAQ, ['values' => ['question' => 'Wo?', 'amount' => 1, '2026' => 'Ja']]);
        static::assertSame('Ja', $created['values']['2026']);
        static::assertSame('Ja', $this->requestJson(200, 'GET', self::FAQ . '?q=Ja')['data'][0]['field.2026']);
    }

    /**
     * Saving must write the address the core writes when it renews all of them.
     */
    public function testAddressIsThatOfTheCore(): void
    {
        $this->createTypes();
        $connection = $this->connection();
        $config = json_decode((string) $connection->fetchOne("SELECT config FROM s_content_types WHERE internalName = 'n5testfaq'"), true, 512, \JSON_THROW_ON_ERROR);
        $config['seoUrlTemplate'] = '{$type.name}/{$item.picture.id}-{$item.picture.extension}/{$item.question}';
        $connection->update('s_content_types', ['config' => json_encode($config, \JSON_THROW_ON_ERROR)], ['internalName' => 'n5testfaq']);
        $connection->insert('s_core_snippets', ['namespace' => 'frontend/customn5testfaq/main', 'shopID' => 1, 'localeID' => 2, 'name' => 'name', 'value' => 'N5test Help', 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        $this->getContainer()->reset('snippets');
        $this->registerTypes();
        $this->getContainer()->set('shopware.bundle.content_type.n5testfaq', $this->repository());
        $picture = (int) $connection->fetchOne("SELECT id FROM s_media WHERE albumID <> -13 AND extension = 'jpg' ORDER BY id LIMIT 1");
        $created = $this->requestJson(201, 'POST', self::FAQ, ['values' => ['question' => 'Wie', 'amount' => 1, 'picture' => $picture]]);
        // The second time, the name must not come from the shop written last
        $this->requestJson(200, 'PUT', self::FAQ . '/' . $created['id'], ['values' => ['question' => 'Wo'], 'changed' => $created['changed']]);
        $target = 'sViewport=CustomN5testfaq&sAction=detail&id=' . $created['id'];
        $path = (string) $connection->fetchOne('SELECT path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 AND subshopID = 1', [$target]);
        static::assertSame('n5test-fragen/' . $picture . '-jpg/wo', strtolower($path));
    }

    /**
     * Plugins decorate the repository of a type. If it fails half way, the entries deleted before are gone from the shop.
     */
    public function testDecoratedRepositoryIsUsedAndPagesAreRenewedAfterAFailure(): void
    {
        $this->createTypes();
        $first = $this->create(['question' => 'Eins?', 'amount' => 1]);
        $second = $this->create(['question' => 'Zwei?', 'amount' => 1]);
        $this->getContainer()->set('shopware.bundle.content_type.n5testfaq', new class($this->repository(), $second) implements RepositoryInterface {
            public function __construct(private readonly RepositoryInterface $inner, private readonly int $locked)
            {
            }

            public function findAll(Criteria $criteria): SearchResult
            {
                return $this->inner->findAll($criteria);
            }

            /**
             * @param array<string, mixed> $data
             */
            public function save(array $data, ?int $id = null): int
            {
                return $this->inner->save($data, $id);
            }

            public function delete(int $id): bool
            {
                return $id === $this->locked ? throw new ProblemException(409, 'Conflict', 'Locked by the test') : $this->inner->delete($id);
            }
        });
        $this->countClearedCaches();
        $this->requestJson(409, 'POST', self::FAQ . '/delete', ['ids' => [$first, $second]]);
        static::assertSame(1, $this->cleared);
        static::assertSame([$second], array_column($this->requestJson(200, 'GET', self::FAQ)['data'], 'id'));
    }

    public function testSavingAndTranslatingRenewTheAddress(): void
    {
        $this->createTypes();
        $this->getContainer()->set('shopware.bundle.content_type.n5testfaq', $this->repository());
        $created = $this->requestJson(201, 'POST', self::FAQ, ['values' => ['question' => 'Erste Frage', 'amount' => 1]]);
        static::assertTrue($created['addresses'][0]['seo']);
        static::assertStringEndsWith('/n5test-fragen/erste-frage', strtolower($created['addresses'][0]['url']));
        $changed = $this->requestJson(200, 'PUT', self::FAQ . '/' . $created['id'], ['values' => ['question' => 'Zweite Frage'], 'changed' => $created['changed']]);
        static::assertStringEndsWith('/n5test-fragen/zweite-frage', strtolower($changed['addresses'][0]['url']));
        static::assertSame(1, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM s_core_rewrite_urls WHERE path LIKE 'n5test-fragen/erste-frage%' AND main = 0 AND subshopID = 1"), 'The old address leads to the new one');

        $this->countClearedCaches();
        $path = '/v1/translations/content-type-n5testfaq/' . $created['id'] . '/2';
        $fields = array_column($this->requestJson(200, 'GET', \dirname($path))['fields'], null, 'name');
        static::assertArrayNotHasKey('special', $fields, 'Only the classic backend knows the input of a plugin');
        static::assertSame(['select', 'variant', 'number'], [$fields['topic']['type'], $fields['products']['entity']['type'], $fields['products']['entity']['key']]);
        $translation = $this->requestJson(200, 'GET', $path);
        $number = (string) $this->connection()->fetchOne('SELECT ordernumber FROM s_articles_details ORDER BY id LIMIT 1');
        $this->requestJson(200, 'PUT', $path, ['values' => ['question' => 'Second question', 'products' => [$number]], 'changed' => $translation['changed']]);
        static::assertSame(1, $this->cleared);
        $stored = unserialize((string) $this->connection()->fetchOne("SELECT objectdata FROM s_core_translations WHERE objecttype = 's_custom_n5testfaq' AND objectkey = ?", [$created['id']]), ['allowed_classes' => false]);
        static::assertSame(['question' => 'Second question', 'products' => '|' . $number . '|'], $stored);
        static::assertSame(1, (int) $this->connection()->fetchOne("SELECT COUNT(*) FROM s_core_rewrite_urls WHERE path LIKE 'n5test-fragen/second-question%' AND main = 1 AND subshopID = 2"));
    }

    /**
     * Creates two content types; from then on, everything happens in a transaction again.
     */
    private function createTypes(): void
    {
        $this->changeTables();
        $type = static fn (string $name, string $label, array $shop, array $fields): array => $shop + ['name' => $name, 'label' => $label, 'fields' => array_map(
            static fn (array $field): array => array_combine(['name', 'label', 'type'], \array_slice($field, 0, 3)) + ($field[3] ?? []),
            $fields
        )];
        $this->requestJson(201, 'POST', '/v1/content-types', $type('n5testfaq', 'N5test Fragen', ['showInFrontend' => true, 'titleField' => 'question', 'descriptionField' => 'answer', 'imageField' => 'picture'], [
            ['question', 'Frage', 'text', ['required' => true, 'showListing' => true, 'searchable' => true, 'translatable' => true]],
            ['answer', 'Antwort', 'tinymce', ['searchable' => true, 'translatable' => true]],
            ['amount', 'Anzahl', 'integer', ['required' => true, 'min' => 0, 'max' => 20]],
            ['day', 'Tag', 'date'],
            ['top', 'Oben zeigen', 'checkbox'],
            ['topic', 'Thema', 'combobox', ['options' => [['value' => 'ship', 'label' => 'Versand'], ['value' => 'pay', 'label' => 'Zahlung']]]],
            ['picture', 'Bild', 'media'],
            ['gallery', 'Bilder', 'media-grid'],
            ['product', 'Artikel', 'product-field'],
            ['products', 'Weitere Artikel', 'product-grid', ['translatable' => true]],
            ['shops', 'Shops', 'shop-grid'],
            ['special', 'Spezial', 'text', ['translatable' => true]],
        ]));
        $this->requestJson(201, 'POST', '/v1/content-types', $type('n5testteam', 'N5test Team', ['titleField' => 'name'], [
            ['name', 'Name', 'text', ['required' => true]],
            ['faq', 'Frage', 'n5testfaq-field'],
            ['more', 'Weitere Fragen', 'n5testfaq-grid'],
        ]));
        $this->connection()->beginTransaction();
        // A kind of input of a plugin that is not there any more
        $this->changeField('n5testfaq', 'special', ['type' => 'n5-plugin-kind']);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function changeField(string $type, string $field, array $changes): void
    {
        $config = json_decode((string) $this->connection()->fetchOne('SELECT config FROM s_content_types WHERE internalName = ?', [$type]), true, 512, \JSON_THROW_ON_ERROR);
        foreach ($config['fieldSets'] as $group => $set) {
            foreach ($set['fields'] as $index => $definition) {
                if ($definition['name'] === $field) {
                    $config['fieldSets'][$group]['fields'][$index] = $changes + $definition;
                }
            }
        }
        $this->connection()->update('s_content_types', ['config' => json_encode($config, \JSON_THROW_ON_ERROR)], ['internalName' => $type]);
        $this->registerTypes();
    }

    /**
     * As if the container had been built after creating the types.
     */
    private function registerTypes(): void
    {
        /** @var array<string, class-string<\Shopware\Bundle\ContentTypeBundle\Field\FieldInterface>> $alias */
        $alias = $this->getContainer()->getParameter('shopware.bundle.content_type.field_alias');
        $configs = $this->connection()->fetchAllKeyValue("SELECT internalName, config FROM s_content_types WHERE internalName LIKE 'n5test%'");
        $builder = new TypeBuilder($alias, $configs);
        foreach ($configs as $name => $config) {
            $this->getContainer()->get(TypeProvider::class)->addType((string) $name, $builder->createType((string) $name, json_decode((string) $config, true, 512, \JSON_THROW_ON_ERROR)));
        }
        $this->forgetTypes();
        // The rights of the new types
        $this->getContainer()->reset('acl');
    }

    private function forgetTypes(): void
    {
        foreach ([[EntityTypeRegistry::class, 'types'], [TranslationTypeRegistry::class, 'types'], [UsageCheck::class, 'byType']] as [$class, $property]) {
            (new ReflectionProperty($class, $property))->setValue($this->getContainer()->get($class), null);
        }
    }

    private function repository(): Repository
    {
        $container = $this->getContainer();

        return new Repository(
            $this->connection(),
            $container->get(TypeProvider::class)->getType('n5testfaq'),
            $container->get('translation'),
            $container->get(ContextServiceInterface::class),
            $container->get(TypeFieldResolver::class)
        );
    }

    /**
     * @param array<string, mixed> $values
     */
    private function create(array $values): int
    {
        return (int) $this->requestJson(201, 'POST', self::FAQ, ['values' => $values])['id'];
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        $row = $this->connection()->fetchAssociative('SELECT * FROM ' . $this->table() . ' WHERE id = ?', [$id]);
        static::assertIsArray($row);

        return $row;
    }

    /**
     * Exists only during the test
     */
    private function table(string $type = 'n5testfaq'): string
    {
        return 's_custom_' . $type;
    }

    private function countClearedCaches(): void
    {
        $this->listener = new Enlight_Event_Handler_Default('Shopware_Plugins_HttpCache_ClearCache', function (): void {
            ++$this->cleared;
        });
        $this->getContainer()->get('events')->registerListener($this->listener);
    }

    /**
     * @return int id of the shopping world
     */
    private function addToEmotion(int $entry): int
    {
        $connection = $this->connection();
        $fields = $connection->fetchAllKeyValue("SELECT f.name, f.id FROM s_library_component_field f INNER JOIN s_library_component c ON c.id = f.componentID WHERE c.x_type = 'emotion-components-content-type'");
        $component = (int) $connection->fetchOne("SELECT id FROM s_library_component WHERE x_type = 'emotion-components-content-type'");
        $emotion = (int) $connection->fetchOne('SELECT id FROM s_emotion ORDER BY id LIMIT 1');
        $connection->insert('s_emotion_element', ['emotionID' => $emotion, 'componentID' => $component, 'start_row' => 1, 'start_col' => 1, 'end_row' => 1, 'end_col' => 1]);
        $element = (int) $connection->lastInsertId();
        foreach (['content_type' => 'n5testfaq', 'mode' => '2', 'ids' => '|' . $entry . '|'] as $name => $value) {
            $connection->insert('s_emotion_element_value', ['emotionID' => $emotion, 'elementID' => $element, 'componentID' => $component, 'fieldID' => (int) $fields[$name], 'value' => $value]);
        }

        return $emotion;
    }
}
