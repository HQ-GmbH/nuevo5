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

namespace Shopware\Tests\Functional\Bundle\ContentTypeBundle\Controller;

use Enlight_Components_Test_Controller_TestCase;
use Enlight_Controller_Dispatcher_Default;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Shopware\Bundle\ContentTypeBundle\Controller\Frontend\ContentType;
use Shopware\Bundle\ContentTypeBundle\Services\RepositoryInterface;
use Shopware\Bundle\ContentTypeBundle\Structs\Criteria;
use Shopware\Bundle\ContentTypeBundle\Structs\SearchResult;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Components\ErrorSubscriber;
use Shopware\Tests\Functional\Traits\ContainerTrait;

/**
 * List and entry of a content type in the shop, here with twelve entries.
 */
class FrontendPagesTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;

    private const SERVICE = 'n5test.content_type.controller';

    private ReflectionProperty $controllers;

    /**
     * @var array<string, string>
     */
    private array $originalControllers;

    private ?Criteria $criteria = null;

    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();
        $type = (new Type())->setInternalName('n5test')->setName('N5 test')->setFields([])
            ->setViewTitleFieldName('title')->setViewDescriptionFieldName('text')->setViewImageFieldName('image');
        $repository = static::createStub(RepositoryInterface::class);
        $repository->method('findAll')->willReturnCallback(function (Criteria $criteria): SearchResult {
            $this->criteria = $criteria;
            $ids = range(12, 1);
            if ($criteria->filter !== []) {
                $ids = array_intersect($ids, [$criteria->filter[0]['value']]);
            }
            $result = new SearchResult();
            $result->total = \count($ids);
            $result->items = array_map(
                static fn (int $id): array => ['id' => $id, 'title' => 'Entry ' . $id, 'text' => 'Text', 'image' => null],
                \array_slice($ids, $criteria->offset, $criteria->limit)
            );

            return $result;
        });
        $this->getContainer()->set(self::SERVICE, new ContentType($repository, $type));

        $dispatcher = $this->getContainer()->get('dispatcher');
        static::assertInstanceOf(Enlight_Controller_Dispatcher_Default::class, $dispatcher);
        $this->controllers = new ReflectionProperty(Enlight_Controller_Dispatcher_Default::class, 'controllers');
        $this->originalControllers = $this->controllers->getValue($dispatcher);
        $this->controllers->setValue($dispatcher, ['frontend_customn5test' => self::SERVICE] + $this->originalControllers);

        $this->showErrorPages();
        $this->log = new TestHandler();
        $this->logger()->pushHandler($this->log);
    }

    protected function tearDown(): void
    {
        $this->logger()->popHandler();
        $this->showErrorPages();
        $this->Front()->throwExceptions(true);
        $this->controllers->setValue($this->getContainer()->get('dispatcher'), $this->originalControllers);
        $this->getContainer()->set(self::SERVICE, null);
        parent::tearDown();
    }

    /**
     * @param list<int> $ids
     */
    #[DataProvider('pages')]
    public function testList(mixed $number, int $page, array $ids): void
    {
        $this->Request()->setQuery($number === null ? [] : ['p' => $number]);
        $this->dispatch('customn5test');

        static::assertSame(200, $this->Response()->getHttpResponseCode());
        static::assertSame(($page - 1) * 10, $this->criteria?->offset);
        static::assertSame($ids, $this->shownEntries());
        static::assertStringContainsString('is--active">' . $page . '</a>', $this->body());
        $this->assertNoErrorLogged();
    }

    /**
     * @return iterable<string, array{mixed, int, list<int>}>
     */
    public static function pages(): iterable
    {
        yield 'none' => [null, 1, range(12, 3)];
        yield 'second' => ['2', 2, [2, 1]];
        yield 'behind the last' => ['3', 3, []];
        yield 'zero' => ['0', 1, range(12, 3)];
        yield 'negative' => ['-4', 1, range(12, 3)];
        yield 'text' => ['abc', 1, range(12, 3)];
        yield 'list' => [['2'], 1, range(12, 3)];
        yield 'huge' => ['1000000000000000000', 214748364, []];
        yield 'longer than a number' => ['99999999999999999999', 214748364, []];
    }

    public function testEntry(): void
    {
        $this->Request()->setQuery(['id' => '5']);
        $this->dispatch('customn5test/detail');

        static::assertSame(200, $this->Response()->getHttpResponseCode());
        static::assertSame([5], $this->shownEntries());
        static::assertSame([['property' => 'id', 'value' => 5]], $this->criteria?->filter);
        $this->assertNoErrorLogged();
    }

    #[DataProvider('missingEntries')]
    public function testMissingEntry(mixed $id): void
    {
        $this->Request()->setQuery(['id' => $id]);
        $this->dispatch('customn5test/detail');

        static::assertSame(404, $this->Response()->getHttpResponseCode());
        $this->assertNoErrorLogged();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function missingEntries(): iterable
    {
        yield 'unknown' => ['999999'];
        yield 'zero' => ['0'];
        yield 'text' => ['abc'];
        yield 'list' => [['5']];
        yield 'longer than a number' => ['99999999999999999999'];
    }

    /**
     * @return list<int>
     */
    private function shownEntries(): array
    {
        preg_match_all('/Entry (\d+)/', $this->body(), $entries);

        return array_values(array_unique(array_map('\intval', $entries[1])));
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    private function assertNoErrorLogged(): void
    {
        $messages = [];
        foreach ($this->log->getRecords() as $record) {
            if ($record['level'] >= Logger::ERROR) {
                $messages[] = $record['message'];
            }
        }
        static::assertSame([], $messages);
    }

    private function logger(): Logger
    {
        $logger = $this->getContainer()->get('corelogger');
        static::assertInstanceOf(Logger::class, $logger);

        return $logger;
    }

    /**
     * As in the shop, tests otherwise get the exception. The subscriber handles one error per process.
     */
    private function showErrorPages(): void
    {
        $this->Front()->throwExceptions(false);
        (new ReflectionProperty(ErrorSubscriber::class, 'isInsideErrorHandlerLoop'))->setValue($this->getContainer()->get('errorsubscriber'), false);
    }
}
