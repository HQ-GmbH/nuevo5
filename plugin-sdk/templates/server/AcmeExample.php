<?php
// SPDX-License-Identifier: MIT-0

declare(strict_types=1);

namespace AcmeExample;

use Shopware\Components\Plugin;
use Shopware\Components\Plugin\Context\ActivateContext;
use Shopware\Components\Plugin\Context\DeactivateContext;

class AcmeExample extends Plugin
{
    /**
     * The shop uses Resources/views/ only with this
     */
    protected $autoloadViews = true;

    public function activate(ActivateContext $context): void
    {
        $context->scheduleClearCache(ActivateContext::CACHE_LIST_ALL);
    }

    public function deactivate(DeactivateContext $context): void
    {
        $context->scheduleClearCache(DeactivateContext::CACHE_LIST_ALL);
    }
}
