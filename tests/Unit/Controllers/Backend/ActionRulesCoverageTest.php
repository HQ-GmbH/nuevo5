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

namespace Shopware\Tests\Unit\Controllers\Backend;

use Enlight_Components_Snippet_Namespace;
use Nuevo5\Components\Acl\ActionRules;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Shopware;
use Shopware\Controllers\Backend\OrderProductSearch;
use Shopware_Components_Snippet_Manager;

/**
 * Every action of the classic backend needs a rule. A new action without one makes this test fail.
 *
 * Some rules read their message from the snippets of the global application, hence the separate processes.
 */
#[PreserveGlobalState(false)]
#[RunTestsInSeparateProcesses]
class ActionRulesCoverageTest extends TestCase
{
    /**
     * Controllers whose actions are open on purpose: lists for selection fields of all modules, sign-in, token.
     */
    private const OPEN_CONTROLLERS = [
        'Shopware_Controllers_Backend_Base',
        'Shopware_Controllers_Backend_CSRFToken',
        'Shopware_Controllers_Backend_Login',
    ];

    /**
     * Actions that every signed-in user may call. Those that load or save records of other modules check the right
     * for the requested record.
     */
    private const SIGNED_IN = [
        'Shopware\\Controllers\\Backend\\PluginManager::checkSecret',
        'Shopware\\Controllers\\Backend\\PluginManager::getPluginInformation',
        'Shopware_Controllers_Backend_AttributeData::list',
        'Shopware_Controllers_Backend_AttributeData::loadData',
        'Shopware_Controllers_Backend_AttributeData::saveData',
        'Shopware_Controllers_Backend_Customer::performOrderRedirect',
        'Shopware_Controllers_Backend_EntitySearch::search',
        'Shopware_Controllers_Backend_Log::createLog',
        'Shopware_Controllers_Backend_Search::index',
        'Shopware_Controllers_Backend_Search::search',
        'Shopware_Controllers_Backend_Translation::getLanguages',
        'Shopware_Controllers_Backend_Translation::readTranslation',
        'Shopware_Controllers_Backend_Translation::saveTranslation',
        'Shopware_Controllers_Backend_UserConfig::get',
        'Shopware_Controllers_Backend_UserConfig::save',
    ];

    /**
     * Old rules whose action no longer exists. Do not add new ones.
     */
    private const WITHOUT_ACTION = [
        'Shopware_Controllers_Backend_Analytics::conversionRate',
        'Shopware_Controllers_Backend_Analytics::orderAnalytics',
        'Shopware_Controllers_Backend_Analytics::orderDetailAnalytics',
        'Shopware_Controllers_Backend_Analytics::searchAnalytics',
        'Shopware_Controllers_Backend_Analytics::sourceList',
        'Shopware_Controllers_Backend_Analytics::visits',
        'Shopware_Controllers_Backend_Banner::getBanner',
        'Shopware_Controllers_Backend_Cache::config',
        'Shopware_Controllers_Backend_Customer::getList',
        'Shopware_Controllers_Backend_Emotion::fill',
        'Shopware_Controllers_Backend_NewsletterManager::getPreviewNewsletters',
        'Shopware_Controllers_Backend_Systeminfo::getEnconder',
        'Shopware_Controllers_Backend_UserManager::getPrivilegeNode',
        'Shopware_Controllers_Backend_UserManager::getResourceNode',
    ];

    protected function setUp(): void
    {
        $namespace = static::createStub(Enlight_Components_Snippet_Namespace::class);
        $namespace->method('get')->willReturn('');
        $snippets = static::createStub(Shopware_Components_Snippet_Manager::class);
        $snippets->method('getNamespace')->willReturn($namespace);
        $application = static::createStub(Shopware::class);
        $application->method('Snippets')->willReturn($snippets);
        Shopware($application);
    }

    public function testEveryActionHasARule(): void
    {
        $missing = [];
        $count = 0;
        foreach (ControllerRules::all() as $class => $controller) {
            if (\in_array($class, self::OPEN_CONTROLLERS, true)) {
                continue;
            }
            foreach ($controller['actions'] as $action) {
                ++$count;
                if (!\in_array($action, ControllerRules::MODULE_ACTIONS, true) && ActionRules::find($controller['rules'], $action) === null) {
                    // selection lists inherited from the base controller; here they need the privilege "read"
                    if ($class === OrderProductSearch::class && method_exists('Shopware_Controllers_Backend_Base', $action . 'Action')) {
                        continue;
                    }
                    $missing[] = $class . '::' . $action;
                }
            }
        }

        static::assertSame([], $missing);
        static::assertGreaterThan(500, $count);
    }

    public function testEveryRuleBelongsToAnAction(): void
    {
        $unknown = [];
        foreach (ControllerRules::all() as $class => $controller) {
            $actions = array_map(ActionRules::normalizeName(...), $controller['actions']);
            foreach (array_keys($controller['rules']) as $name) {
                if (!\in_array(ActionRules::normalizeName($name), $actions, true)) {
                    $unknown[] = $class . '::' . $name;
                }
            }
        }
        sort($unknown);

        static::assertSame(self::WITHOUT_ACTION, $unknown);
    }

    public function testActionsForAllSignedInUsersAreListed(): void
    {
        $open = [];
        foreach (ControllerRules::all() as $class => $controller) {
            foreach ($controller['actions'] as $action) {
                if (!empty(ActionRules::find($controller['rules'], $action)['signedIn'])) {
                    $open[] = $class . '::' . $action;
                }
            }
        }
        sort($open);

        static::assertSame(self::SIGNED_IN, $open);
    }
}
