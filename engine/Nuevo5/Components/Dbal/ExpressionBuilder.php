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

namespace Nuevo5\Components\Dbal;

use Doctrine\DBAL\Query\Expression\CompositeExpression;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder as DbalExpressionBuilder;
use Nuevo5\Components\BridgeDeprecation;

/**
 * Expression builder of the core connection ({@see Connection::createExpressionBuilder()}).
 *
 * Bridge for plugins: keeps andX() and orX() of Doctrine DBAL 3, which DBAL 4 removed.
 */
class ExpressionBuilder extends DbalExpressionBuilder
{
    /**
     * @deprecated use {@see DbalExpressionBuilder::and()} instead
     */
    public function andX(mixed ...$x): LegacyCompositeExpression
    {
        self::triggerDeprecation('andX', 'and');

        return new LegacyCompositeExpression(CompositeExpression::TYPE_AND, $x);
    }

    /**
     * @deprecated use {@see DbalExpressionBuilder::or()} instead
     */
    public function orX(mixed ...$x): LegacyCompositeExpression
    {
        self::triggerDeprecation('orX', 'or');

        return new LegacyCompositeExpression(CompositeExpression::TYPE_OR, $x);
    }

    private static function triggerDeprecation(string $method, string $replacement): void
    {
        BridgeDeprecation::trigger(
            'dbal-expression-' . strtolower($method),
            'ExpressionBuilder::%s() was removed in Doctrine DBAL 4; nuevo5 keeps it. Use ExpressionBuilder::%s() instead.',
            $method,
            $replacement
        );
    }
}
