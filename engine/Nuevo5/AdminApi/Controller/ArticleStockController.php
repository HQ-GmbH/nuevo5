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

namespace Nuevo5\AdminApi\Controller;

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\PluginSdk\Internal\StockChanger;
use Nuevo5\PluginSdk\Stock\BookingKeyConflictException;
use Nuevo5\PluginSdk\Stock\StockChange;
use Nuevo5\PluginSdk\Stock\StockLimitException;
use Nuevo5\PluginSdk\Stock\UnknownVariantException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Changes the stock of a variant by a quantity, for external systems: unlike saving a stock that was read before, it does
 * not undo orders that came in meanwhile. The same as the service of the plugin SDK
 * ({@see \Nuevo5\PluginSdk\Stock\StockWriter}).
 *
 * Needs the privilege "save" of the resource "article", as saving a variant does.
 */
final class ArticleStockController
{
    private const MAX_QUANTITY = 1000000000;

    public function __construct(private readonly StockChanger $stock)
    {
    }

    /**
     * Either "variantId" or "number". 409 with code "stock_limit" and the current "stock" if it would fall below
     * "minimum", with code "booking_key_used" if the caller has used "bookingKey" for another booking. A repeated booking
     * with the same key changes nothing and answers as the first time, with "repeated".
     *
     * @return array{variantId: int, number: string, before: int, after: int, repeated?: bool}
     */
    #[AdminRoute(path: '/articles/stock', methods: ['POST'], name: 'articles.stock', acl: 'article:save')]
    public function change(Request $request, AdminApiContext $context): array
    {
        $body = JsonBody::decode($request);
        $errors = [];
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, ['variantId', 'number', 'quantity', 'minimum', 'bookingKey'], true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }
        $variantId = $body['variantId'] ?? null;
        $number = $body['number'] ?? null;
        if ($variantId !== null && (!\is_int($variantId) || $variantId < 1)) {
            $errors[] = ['field' => 'variantId', 'code' => 'type'];
        }
        if ($number !== null && (!\is_string($number) || $number === '')) {
            $errors[] = ['field' => 'number', 'code' => 'type'];
        }
        if ($variantId === null && $number === null) {
            $errors[] = ['field' => 'number', 'code' => 'required'];
        } elseif ($variantId !== null && $number !== null) {
            $errors[] = ['field' => 'variantId', 'code' => 'option'];
        }
        $quantity = $body['quantity'] ?? null;
        if ($quantity === null) {
            $errors[] = ['field' => 'quantity', 'code' => 'required'];
        } elseif (!\is_int($quantity)) {
            $errors[] = ['field' => 'quantity', 'code' => 'type'];
        } elseif ($quantity === 0 || abs($quantity) > self::MAX_QUANTITY) {
            $errors[] = ['field' => 'quantity', 'code' => 'range'];
        }
        $minimum = $body['minimum'] ?? null;
        if ($minimum !== null && !\is_int($minimum)) {
            $errors[] = ['field' => 'minimum', 'code' => 'type'];
        }
        $bookingKey = $body['bookingKey'] ?? null;
        if ($bookingKey !== null && !\is_string($bookingKey)) {
            $errors[] = ['field' => 'bookingKey', 'code' => 'type'];
        } elseif ($bookingKey !== null && preg_match(StockChange::BOOKING_KEY_PATTERN, $bookingKey) !== 1) {
            $errors[] = ['field' => 'bookingKey', 'code' => 'format'];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $variant = $variantId ?? $number;
        \assert((\is_int($variant) || \is_string($variant)) && \is_int($quantity) && ($minimum === null || \is_int($minimum)) && ($bookingKey === null || \is_string($bookingKey)));

        try {
            $result = $this->stock->apply($variant, new StockChange($quantity, $minimum, $bookingKey), self::source($context));
        } catch (UnknownVariantException) {
            throw ProblemException::notFound('Unknown variant.');
        } catch (StockLimitException $exception) {
            throw new ProblemException(409, 'Conflict', 'The stock would leave the allowed range. Nothing was changed.', extensions: ['code' => 'stock_limit', 'stock' => $exception->stock]);
        } catch (BookingKeyConflictException $exception) {
            throw new ProblemException(409, 'Conflict', 'The booking key was used for another booking. Nothing was changed.', extensions: ['code' => 'booking_key_used', 'variantId' => $exception->variantId, 'quantity' => $exception->quantity]);
        }
        $answer = ['variantId' => $result->variantId, 'number' => $result->number, 'before' => $result->before, 'after' => $result->after];

        return $bookingKey === null ? $answer : $answer + ['repeated' => $result->repeated];
    }

    /**
     * Every caller has its own booking keys. No technical name of a plugin contains a colon.
     */
    private static function source(AdminApiContext $context): string
    {
        $tokenId = $context->getIntegrationTokenId();

        return $tokenId !== null ? 'api:t' . $tokenId : 'api:u' . (int) ($context->getIdentity()->id ?? 0);
    }
}
