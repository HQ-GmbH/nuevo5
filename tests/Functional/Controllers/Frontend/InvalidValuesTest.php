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

namespace Shopware\Tests\Functional\Controllers\Frontend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Event_Handler_Default;
use Enlight_Exception;
use Exception;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;
use Shopware\Components\ErrorSubscriber;
use Shopware\Tests\Functional\Traits\ContainerTrait;
use Shopware\Tests\Functional\Traits\CustomerLoginTrait;
use Shopware\Tests\Functional\Traits\DatabaseTransactionBehaviour;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Values in addresses and forms that no page of the shop would send.
 */
class InvalidValuesTest extends Enlight_Components_Test_Controller_TestCase
{
    use ContainerTrait;
    use CustomerLoginTrait;
    use DatabaseTransactionBehaviour;

    private const HUGE = '1000000000000000000';

    private ?Enlight_Event_Handler_Default $listener = null;

    private TestHandler $log;

    protected function setUp(): void
    {
        parent::setUp();
        $this->showErrorPages();
        $this->log = new TestHandler();
        $this->logger()->pushHandler($this->log);
    }

    protected function tearDown(): void
    {
        $this->logger()->popHandler();
        if ($this->listener !== null) {
            $this->getContainer()->get('events')->removeListener($this->listener);
        }
        $this->showErrorPages();
        $this->Front()->throwExceptions(true);
        $this->logOutCustomer();
        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('addresses')]
    public function testStatusAndLog(string $url, array $query, int $status): void
    {
        $this->Request()->setQuery($query);
        $this->dispatch($url);

        static::assertSame($status, $this->Response()->getHttpResponseCode());
        $this->assertNoErrorLogged();
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, int}>
     */
    public static function addresses(): iterable
    {
        foreach (['0', '-3', 'abc', self::HUGE] as $page) {
            yield 'newsletters, page ' . $page => ['newsletter/listing', ['sPage' => $page], 200];
        }
        $slider = 'widgets/emotion/emotionArticleSlider';
        yield 'slider without a page' => [$slider, ['category' => '3'], 200];
        yield 'slider, limit 0' => [$slider, ['category' => '3', 'limit' => '0'], 200];
        yield 'slider, negative' => [$slider, ['category' => '3', 'limit' => '-1', 'start' => '-5'], 200];
        yield 'slider, huge' => [$slider, ['category' => '3', 'limit' => self::HUGE, 'pages' => self::HUGE], 200];
        $stream = 'widgets/emotion/productStreamArticleSlider';
        yield 'stream, negative' => [$stream, ['streamId' => '1', 'limit' => '-1', 'pages' => '-1'], 200];
        yield 'stream, huge' => [$stream, ['streamId' => '1', 'start' => self::HUGE, 'limit' => self::HUGE], 200];
        foreach (['sSupplier', 'categoryFilter', 'rating'] as $filter) {
            yield 'category, ' . $filter => ['listing/index/sCategory/3', [$filter => 'abc'], 200];
            yield 'search, ' . $filter => ['search', ['sSearch' => 'korn', $filter => 'abc'], 200];
        }
        yield 'search, category' => ['search', ['sSearch' => 'korn', 'sCategory' => 'abc'], 200];
        yield 'search, huge page' => ['search', ['sSearch' => 'korn', 'sPage' => self::HUGE], 200];
        yield 'category, huge page' => ['listing/index/sCategory/3', ['sPage' => self::HUGE], 404];
        yield 'number of products' => ['widgets/listing/listingCount', ['sCategory' => 'abc', 'sSupplier' => 'abc'], 200];
        yield 'registration for an unknown group' => ['register', ['sValidation' => 'n5missing'], 404];
        yield 'blog without an article' => ['blog/detail', [], 404];
        yield 'unknown blog article' => ['blog/detail', ['blogArticle' => '999999'], 404];
        yield 'basket by GET' => ['checkout/addArticle', ['sAdd' => 'SW10178'], 405];
        yield 'basket of the page by GET' => ['checkout/ajaxAddArticleCart', ['sAdd' => 'SW10178'], 405];
        yield 'deleting by GET' => ['checkout/ajaxDeleteArticleCart', ['sDelete' => '1'], 405];
    }

    public function testAllowedMethodIsNamed(): void
    {
        $this->dispatch('checkout/addArticle');

        static::assertSame('POST', $this->Response()->getHeader('allow'));
        static::assertTrue($this->log->hasWarningThatContains('This action only admits post requests'));
    }

    public function testSliderKeepsItsRange(): void
    {
        $this->Request()->setQuery(['category' => '3', 'limit' => '2', 'pages' => '2', 'max' => '20']);
        $this->dispatch('widgets/emotion/emotionArticleSlider');
        static::assertSame(2, $this->View()->getAssign('sPerPage'));
        $second = array_column($this->View()->getAssign('articles'), 'ordernumber');
        static::assertCount(2, $second);

        $this->reset();
        $this->Request()->setQuery(['category' => '3', 'limit' => '150', 'start' => '0', 'max' => '300']);
        $this->dispatch('widgets/emotion/emotionArticleSlider');
        static::assertSame(150, $this->View()->getAssign('sPerPage'));
        $all = array_column($this->View()->getAssign('articles'), 'ordernumber');
        static::assertGreaterThan(100, \count($all));
        static::assertSame(\array_slice($all, 2, 2), $second);

        $this->reset();
        $this->Request()->setQuery(['category' => '3', 'limit' => '5000']);
        $this->dispatch('widgets/emotion/emotionArticleSlider');
        static::assertSame(1000, $this->View()->getAssign('sPerPage'));
    }

    #[DataProvider('exceptions')]
    public function testStatusOfExceptions(Exception $exception, int $status, bool $isLogged): void
    {
        $this->listener = new Enlight_Event_Handler_Default('Enlight_Controller_Action_PreDispatch_Frontend_Index', static function () use ($exception): void {
            throw $exception;
        });
        $this->getContainer()->get('events')->registerListener($this->listener);

        $this->dispatch('/');

        static::assertSame($status, $this->Response()->getHttpResponseCode());
        static::assertSame($isLogged, $this->log->hasCriticalThatContains('n5 problem'));
    }

    /**
     * @return iterable<string, array{Exception, int, bool}>
     */
    public static function exceptions(): iterable
    {
        yield 'error' => [new RuntimeException('n5 problem'), 503, true];
        yield 'answer of another server' => [new RuntimeException('n5 problem', 405), 503, true];
        yield 'code of an extension' => [new RuntimeException('n5 problem', 400), 400, true];
        yield 'missing property' => [new Enlight_Exception('n5 problem', Enlight_Exception::PROPERTY_NOT_FOUND), 404, true];
        yield 'not found' => [new NotFoundHttpException('n5 problem'), 404, false];
    }

    public function testOrdersOfTheCustomer(): void
    {
        foreach (['orders', 'downloads'] as $action) {
            foreach (['-1', '0', self::HUGE] as $page) {
                $this->nextPage();
                $this->Request()->setQuery(['sPage' => $page]);
                $this->dispatch('account/' . $action);
                static::assertSame(200, $this->Response()->getHttpResponseCode(), $action . ' ' . $page);
                static::assertStringContainsString('account--welcome', $this->body());
            }
        }
        $this->assertNoErrorLogged();
    }

    public function testAddressWithoutACountryIsReported(): void
    {
        $this->loginCustomer();
        $connection = $this->getContainer()->get(Connection::class);
        $id = (int) $connection->fetchOne('SELECT default_shipping_address_id FROM s_user WHERE id = 1');
        $before = $connection->fetchAssociative('SELECT * FROM s_user_addresses WHERE id = ?', [$id]);
        $address = ['salutation' => 'mr', 'firstname' => 'N5', 'lastname' => 'Test', 'street' => 'Weg 1', 'zipcode' => '12345', 'city' => 'Ort', 'country' => '', 'additional' => ['customer_type' => 'private']];

        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['address' => $address]);
        $this->dispatch('address/edit/id/' . $id);

        static::assertSame(200, $this->Response()->getHttpResponseCode());
        $this->assertOnlyTheCountryIsMarked();
        static::assertSame($before, $connection->fetchAssociative('SELECT * FROM s_user_addresses WHERE id = ?', [$id]));

        $this->nextPage();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['address' => $address]);
        $this->dispatch('address/create');
        static::assertSame(200, $this->Response()->getHttpResponseCode());
        $this->assertOnlyTheCountryIsMarked();

        $this->nextPage();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['address' => ['country' => '23'] + $address]);
        $this->dispatch('address/edit/id/' . $id);
        static::assertSame(302, $this->Response()->getHttpResponseCode());
        static::assertSame(23, (int) $connection->fetchOne('SELECT country_id FROM s_user_addresses WHERE id = ?', [$id]));
        $this->assertNoErrorLogged();
    }

    public function testDefaultAddressIsNotDeleted(): void
    {
        $this->loginCustomer();
        $connection = $this->getContainer()->get(Connection::class);
        $id = (int) $connection->fetchOne('SELECT default_billing_address_id FROM s_user WHERE id = 1');

        $this->Request()->setMethod('POST');
        $this->dispatch('address/delete/id/' . $id);

        static::assertSame(302, $this->Response()->getHttpResponseCode());
        $location = $this->Response()->getHeader('location');
        static::assertIsString($location);
        static::assertStringContainsString('error', $location);
        static::assertSame($id, (int) $connection->fetchOne('SELECT id FROM s_user_addresses WHERE id = ?', [$id]));
        $this->assertNoErrorLogged();

        $this->nextPage();
        $this->Request()->setQuery(['error' => 'delete']);
        $this->dispatch('address/index');
        static::assertStringContainsString('account--error', $this->body());
    }

    private function assertOnlyTheCountryIsMarked(): void
    {
        preg_match_all('/aria-describedby="[a-z_-]*?([a-z0-9]+)--error"/i', $this->body(), $fields);
        static::assertSame(['country'], $fields[1]);
        static::assertDoesNotMatchRegularExpression('/<option value="2" selected/', $this->body());
    }

    private function body(): string
    {
        $body = $this->Response()->getBody();
        static::assertIsString($body);

        return $body;
    }

    /**
     * Another request of the signed-in customer
     */
    private function nextPage(): void
    {
        $this->reset();
        $this->showErrorPages();
        $this->loginCustomer();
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
