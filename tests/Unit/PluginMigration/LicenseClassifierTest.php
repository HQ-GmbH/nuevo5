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

namespace Shopware\Tests\Unit\PluginMigration;

use Nuevo5\PluginMigration\Plugin\LicenseClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LicenseClassifierTest extends TestCase
{
    #[DataProvider('statementProvider')]
    public function testIsOpenSource(string $statement, bool $expected): void
    {
        static::assertSame($expected, LicenseClassifier::isOpenSource($statement));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statementProvider(): iterable
    {
        yield 'MIT' => ['MIT', true];
        yield 'lower case' => ['mit', true];
        yield 'MIT License' => ['MIT License', true];
        yield 'deprecated SPDX identifier' => ['GPL-3.0', true];
        yield 'or expression' => ['proprietary OR MIT', true];
        yield 'and expression' => ['MIT AND proprietary', false];
        yield 'and of open-source licences' => ['(MIT AND BSD-3-Clause)', true];
        yield 'nuevo5 licence with plugin exception' => ['LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception', true];
        yield 'nuevo5 licence in other case' => ['licenseref-NUEVO5-agpl-3.0-only-with-plugin-exception', true];
        yield 'nuevo5 licence in an expression' => ['(MIT AND LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception)', true];
        yield 'other licence reference' => ['LicenseRef-acme-proprietary', false];
        yield 'proprietary' => ['proprietary', false];
        yield 'empty' => ['', false];
        yield 'unknown' => ['Fixture Licence 1.0', false];
    }

    public function testNormalizeMapsTheNuevo5LicenceToAgpl(): void
    {
        static::assertSame('AGPL-3.0-only', LicenseClassifier::normalize('LicenseRef-nuevo5-AGPL-3.0-only-with-plugin-exception'));
    }

    #[DataProvider('textProvider')]
    public function testFromLicenseText(string $text, ?string $expected): void
    {
        static::assertSame($expected, LicenseClassifier::fromLicenseText($text));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function textProvider(): iterable
    {
        yield 'MIT' => ["The MIT License\n\nPermission is hereby granted, free of charge, to any person", 'MIT'];
        yield 'GPL 3' => ["GNU GENERAL PUBLIC LICENSE\nVersion 3, 29 June 2007", 'GPL-3.0-only'];
        yield 'AGPL 3' => ["GNU AFFERO GENERAL PUBLIC LICENSE\nVersion 3, 19 November 2007", 'AGPL-3.0-only'];
        yield 'LGPL 2.1' => ["GNU LESSER GENERAL PUBLIC LICENSE\nVersion 2.1, February 1999", 'LGPL-2.1-only'];
        yield 'BSD 3' => ['Redistribution and use in source and binary forms ... Neither the name of', 'BSD-3-Clause'];
        yield 'commercial' => ['All rights reserved. Use only with a valid licence.', null];
    }
}
