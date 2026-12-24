<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeSizeAdvisor;

use Shopware\Bundle\EmotionBundle\ComponentHandler\ComponentHandlerInterface;
use Shopware\Bundle\EmotionBundle\Struct\Collection\PrepareDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Collection\ResolvedDataCollection;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;

/**
 * Data of the element for the shop. A table that is gone leaves the element empty.
 */
final class SizeTableHandler implements ComponentHandlerInterface
{
    public function __construct(private readonly SizeTables $tables)
    {
    }

    public function supports(Element $element): bool
    {
        return $element->getComponent()->getType() === 'acme-size-table';
    }

    public function prepare(PrepareDataCollection $collection, Element $element, ShopContextInterface $context): void
    {
    }

    public function handle(ResolvedDataCollection $collection, Element $element, ShopContextInterface $context): void
    {
        $element->getData()->set('sizeTable', $this->tables->find((int) $element->getConfig()->get('table_id')));
    }
}
