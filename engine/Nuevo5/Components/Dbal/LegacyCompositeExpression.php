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
use Nuevo5\Components\BridgeDeprecation;

/**
 * Bridge for plugins: composite expression as created by ExpressionBuilder::andX() and orX() of Doctrine DBAL 3,
 * which could start empty and be extended with add() and addMultiple(). Doctrine DBAL 4 removed these methods; its
 * composite expressions are immutable and need at least one part.
 *
 * @internal created by {@see ExpressionBuilder::andX()} and {@see ExpressionBuilder::orX()}
 */
final class LegacyCompositeExpression extends CompositeExpression
{
    private readonly string $legacyType;

    /**
     * @var list<CompositeExpression|string>
     */
    private array $legacyParts = [];

    /**
     * @param array<mixed> $parts
     */
    public function __construct(string $type, array $parts = [])
    {
        // The parts of the parent class are not used, all public methods work on $legacyParts.
        parent::__construct($type, '1 = 1'); // @phpstan-ignore method.internal (DBAL 3 bridge: the class extends CompositeExpression so that type checks of callers keep working)
        $this->legacyType = $type;
        foreach ($parts as $part) {
            $this->addPart($part);
        }
    }

    public function __toString(): string
    {
        if (\count($this->legacyParts) === 1) {
            return (string) $this->legacyParts[0];
        }

        return '(' . implode(') ' . $this->legacyType . ' (', $this->legacyParts) . ')';
    }

    /**
     * @deprecated use {@see CompositeExpression::with()} instead
     */
    public function add(mixed $part): self
    {
        self::triggerDeprecation();
        $this->addPart($part);

        return $this;
    }

    /**
     * @deprecated use {@see CompositeExpression::with()} instead
     *
     * @param array<mixed> $parts
     */
    public function addMultiple(array $parts = []): self
    {
        self::triggerDeprecation();
        foreach ($parts as $part) {
            $this->addPart($part);
        }

        return $this;
    }

    public function with(CompositeExpression|string $part, CompositeExpression|string ...$parts): self
    {
        $that = clone $this;
        $that->legacyParts = array_merge($that->legacyParts, [$part], array_values($parts));

        return $that;
    }

    public function count(): int
    {
        return \count($this->legacyParts);
    }

    public function getType(): string
    {
        return $this->legacyType;
    }

    /**
     * Same rules as CompositeExpression::add() of Doctrine DBAL 3: null and empty composite expressions are ignored.
     */
    private function addPart(mixed $part): void
    {
        if ($part === null) {
            return;
        }

        if ($part instanceof CompositeExpression && \count($part) === 0) {
            return;
        }

        $this->legacyParts[] = $part instanceof CompositeExpression ? $part : (string) $part;
    }

    private static function triggerDeprecation(): void
    {
        BridgeDeprecation::trigger(
            'dbal-composite-add',
            'CompositeExpression::add() and addMultiple() were removed in Doctrine DBAL 4; nuevo5 keeps them for expressions created with andX()/orX(). Use ExpressionBuilder::and()/or() and CompositeExpression::with() instead.'
        );
    }
}
