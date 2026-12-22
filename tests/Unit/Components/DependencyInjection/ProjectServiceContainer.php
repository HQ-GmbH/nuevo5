<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-22; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Components\DependencyInjection;

use RuntimeException;
use Shopware\Components\DependencyInjection\Container;
use stdClass;

class ProjectServiceContainer extends Container
{
    public $__bar;

    public $__parent;

    public $__child;

    public int $configCalls = 0;

    public function __construct()
    {
        parent::__construct();

        $this->__bar = new stdClass();

        $this->methodMap = [
            'parent' => 'getParentService',
            'child' => 'getChildService',
            'bar' => 'getBarService',
            'plugin.config' => 'getPluginConfigService',
            'broken' => 'getBrokenService',
        ];

        $this->aliases = ['alias' => 'bar', 'plugin.config.alias' => 'plugin.config'];

        $this->__parent = new stdClass();
        $this->__child = new stdClass();
    }

    protected function getBarService(): stdClass
    {
        return $this->__bar;
    }

    /**
     * Like the generated method of a public service with a factory that returns an array.
     */
    protected function getPluginConfigService(): mixed
    {
        ++$this->configCalls;

        return $this->services['plugin.config'] = ['limit' => 5];
    }

    protected function getBrokenService(): mixed
    {
        $this->services['broken'] = new stdClass();

        throw new RuntimeException('broken service');
    }

    protected function getParentService(): stdClass
    {
        $this->__parent->child = $this->get('child');

        return $this->__parent;
    }

    protected function getChildService(): stdClass
    {
        return $this->__child;
    }
}
