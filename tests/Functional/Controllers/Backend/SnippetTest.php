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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Shopware\Tests\Functional\Traits\ClassicBackendTrait;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;

class SnippetTest extends Enlight_Components_Test_Controller_TestCase
{
    use ClassicBackendTrait;
    use ContainerTrait;
    use DatabaseTransactionBehaviour;

    public function testSeveralSnippetsWithADeletedOne(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $connection->insert('s_core_snippets', ['namespace' => 'test/reste', 'name' => 'eins', 'shopID' => 1, 'localeID' => 1, 'value' => 'alt', 'dirty' => 0, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        $id = (int) $connection->lastInsertId();

        $result = $this->callBackend('snippet/updateSnippet', ['snippets' => [['id' => 99999999, 'value' => 'x'], ['id' => $id, 'value' => 'neu']]]);

        static::assertTrue($result['success']);
        static::assertEquals(['value' => 'neu', 'dirty' => 1], $connection->fetchAssociative('SELECT value, dirty FROM s_core_snippets WHERE id = ?', [$id]));
    }

    public function testRemovingANamespace(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        foreach (['n5_test', 'n5_test/a', 'n5_test/a/b', 'n5_tests', 'n5xtest/a'] as $namespace) {
            $connection->insert('s_core_snippets', ['namespace' => $namespace, 'name' => 'n5', 'shopID' => 1, 'localeID' => 1, 'value' => 'x', 'dirty' => 0, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        }

        foreach (['n5_test😀' => 0, 'n5_test' => 3] as $namespace => $deleted) {
            $answer = $this->callBackend('snippet/removeNamespace', ['id' => $namespace]);
            static::assertSame([true, $deleted], [$answer['success'], $answer['data']]);
        }
        static::assertSame(['n5_tests', 'n5xtest/a'], $connection->fetchFirstColumn("SELECT namespace FROM s_core_snippets WHERE name = 'n5' ORDER BY namespace"));
    }

    /**
     * The export writes a file for each namespace.
     */
    public function testNamespaceHasToFitAFile(): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        $rows = static fn (): array => $connection->fetchAllAssociative("SELECT id, namespace, name, value, dirty FROM s_core_snippets WHERE name LIKE 'n5marker%' ORDER BY id");
        $snippet = ['name' => 'n5marker', 'shopId' => 1, 'localeId' => 1, 'value' => 'neu'];

        $result = $this->callBackend('snippet/createSnippet', $snippet + ['namespace' => 'test/../marker']);
        static::assertFalse($result['success']);
        static::assertContains($result['message'], ['The namespace is not valid.', 'Der Namespace ist nicht gültig.']);
        // One of several
        $result = $this->callBackend('snippet/createSnippet', [$snippet + ['namespace' => 'test/marker'], $snippet + ['namespace' => '../marker']]);
        static::assertFalse($result['success']);
        static::assertSame([], $rows());

        $result = $this->callBackend('snippet/createSnippet', $snippet + ['namespace' => 'test/marker']);
        static::assertTrue($result['success']);
        $stored = $rows();
        static::assertCount(1, $stored);

        $id = (int) $stored[0]['id'];
        $result = $this->callBackend('snippet/updateSnippet', ['id' => $id, 'namespace' => '../marker', 'value' => 'anders'] + $snippet);
        static::assertFalse($result['success']);
        static::assertSame($stored, $rows());

        // A stored namespace may stay
        $connection->update('s_core_snippets', ['namespace' => 'test/../old'], ['id' => $id]);
        $result = $this->callBackend('snippet/updateSnippet', ['id' => $id, 'namespace' => 'test/../old', 'value' => 'anders'] + $snippet);
        static::assertTrue($result['success']);
        static::assertSame('anders', $rows()[0]['value']);
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('listParameterProvider')]
    public function testListAcceptsOnlyKnownSorting(array $params, string $firstName): void
    {
        $connection = $this->getContainer()->get(Connection::class);
        foreach (['a' => 'zwei', 'b' => 'eins'] as $name => $value) {
            $connection->insert('s_core_snippets', ['namespace' => 'test/liste/' . $name, 'name' => $name, 'shopID' => 1, 'localeID' => 1, 'value' => $value, 'dirty' => 0, 'created' => '2026-01-01', 'updated' => '2026-01-01']);
        }

        $result = $this->callBackend('snippet/getSnippets', $params + ['namespace' => 'test/liste', 'localeId' => 1, 'shopId' => 1]);

        static::assertTrue($result['success']);
        static::assertEquals(2, $result['total']);
        static::assertSame($firstName, $result['data'][0]['name']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function listParameterProvider(): iterable
    {
        yield 'no parameters' => [[], 'a'];
        yield 'known column' => [['sort' => [['property' => 'value', 'direction' => 'ASC']]], 'b'];
        yield 'descending' => [['sort' => [['property' => 'name', 'direction' => 'desc']]], 'b'];
        yield 'column of the result only' => [['sort' => [['property' => 'defaultValue', 'direction' => 'ASC']]], 'b'];
        yield 'as JSON' => [['sort' => '[{"property":"value","direction":"ASC"}]', 'filter' => '[{"property":"search","value":"test/liste"}]'], 'b'];
        yield 'unknown column' => [['sort' => [['property' => 'created', 'direction' => 'DESC']]], 'a'];
        yield 'unknown direction' => [['sort' => [['property' => 'name', 'direction' => 'down']]], 'a'];
        yield 'missing direction' => [['sort' => [['property' => 'value']]], 'b'];
        yield 'no lists' => [['sort' => '"name"', 'filter' => '1'], 'a'];
        yield 'incomplete entries' => [['sort' => ['property' => 'name'], 'filter' => ['x', ['property' => 'search'], ['value' => 'x']]], 'a'];
    }
}
