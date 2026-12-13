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

namespace Nuevo5\Components\Validator;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\InvalidOptionsException;

/**
 * Keeps the array of options for constraints of the core, e.g. new CustomerEmail(['shop' => $shop]).
 *
 * Since Symfony 7.4, evaluating options in the base Constraint class is deprecated; it is removed in 8.0.
 * Constraints using this trait evaluate the options themselves and call the base constructor without options,
 * so existing callers (core and plugins) keep working without a deprecation.
 *
 * @mixin Constraint
 */
trait LegacyConstraintOptionsTrait
{
    /**
     * @param array<string, mixed>|null $options
     * @param array<string>|null        $groups
     */
    private function initializeOptions(?array $options, ?array $groups, mixed $payload): void
    {
        $options ??= [];
        $groups ??= $options['groups'] ?? null;
        $payload ??= $options['payload'] ?? null;
        unset($options['groups'], $options['payload']);

        parent::__construct(null, $groups, $payload);

        $knownOptions = get_class_vars(static::class);
        $invalidOptions = array_keys(array_diff_key($options, $knownOptions));
        if ($invalidOptions !== []) {
            throw new InvalidOptionsException(sprintf('The options "%s" do not exist in constraint "%s".', implode('", "', $invalidOptions), static::class), $invalidOptions);
        }

        foreach ($options as $name => $value) {
            $this->$name = $value;
        }
    }
}
