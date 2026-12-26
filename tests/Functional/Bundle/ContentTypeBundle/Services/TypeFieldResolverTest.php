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

namespace Shopware\Tests\Functional\Bundle\ContentTypeBundle\Services;

use PHPUnit\Framework\TestCase;
use Shopware\Bundle\ContentTypeBundle\Field\MediaField;
use Shopware\Bundle\ContentTypeBundle\Field\MediaGrid;
use Shopware\Bundle\ContentTypeBundle\Field\TextField;
use Shopware\Bundle\ContentTypeBundle\Services\TypeFieldResolver;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Tests\Functional\Traits\ContainerTrait;

class TypeFieldResolverTest extends TestCase
{
    use ContainerTrait;

    public function testFieldsWithoutSelection(): void
    {
        $fields = [];
        foreach (['image' => new MediaField(), 'images' => new MediaGrid(), 'text' => new TextField()] as $name => $type) {
            $fields[] = (new Field())->setName($name)->setType($type);
        }
        $type = (new Type())->setFields($fields);
        $resolver = $this->getContainer()->get(TypeFieldResolver::class);

        foreach (['0', ''] as $empty) {
            $items = $resolver->resolveFields($type, [['image' => $empty, 'images' => $empty, 'text' => $empty], ['image' => null, 'images' => null, 'text' => null]]);

            static::assertSame([['image' => null, 'images' => [], 'text' => $empty], ['image' => null, 'images' => null, 'text' => null]], $items);
        }
    }
}
