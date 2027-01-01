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

namespace Shopware\Tests\Unit\Components\Http;

use Enlight_Controller_Exception;
use Enlight_Exception;
use LogicException;
use Nuevo5\Components\Http\ClientError;
use Nuevo5\Components\Http\PostOnlyException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;
use TypeError;

class ClientErrorTest extends TestCase
{
    #[DataProvider('exceptions')]
    public function testStatus(Throwable $exception, ?int $status, bool $isNotFound = false): void
    {
        static::assertSame($status, ClientError::status($exception));
        static::assertSame($isNotFound, ClientError::isNotFound($exception));
    }

    /**
     * @return iterable<string, array{0: Throwable, 1: int|null, 2?: bool}>
     */
    public static function exceptions(): iterable
    {
        yield 'GET instead of POST' => [new PostOnlyException(), 405];
        yield 'missing page' => [new NotFoundHttpException(), 404, true];
        yield 'invalid request' => [new BadRequestException(), 400];
        yield 'missing parameter of a page' => [new Enlight_Controller_Exception('x', Enlight_Controller_Exception::PROPERTY_NOT_FOUND), null, true];
        yield 'missing property in the program' => [new Enlight_Exception('x', Enlight_Exception::PROPERTY_NOT_FOUND), null];
        yield 'status of another kind' => [new AccessDeniedHttpException(), null];
        yield 'out of order' => [new ServiceUnavailableHttpException(), null];
        yield 'answer of another server' => [new RuntimeException('x', 405), null];
        yield 'error' => [new TypeError('x'), null];
    }

    public function testPostOnlyStaysALogicException(): void
    {
        static::assertContains(LogicException::class, class_parents(PostOnlyException::class));
        static::assertSame(['Allow' => 'POST'], (new PostOnlyException())->getHeaders());
    }
}
