<?php
/**
 * Enlight
 *
 * LICENSE
 *
 * This source file is subject to the new BSD license that is bundled
 * with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://enlight.de/license
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@shopware.de so we can send you a copy immediately.
 *
 * @category   Enlight
 * @copyright  Copyright (c) 2011, shopware AG (http://www.shopware.de)
 * @license    http://enlight.de/license     New BSD License
 */

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;

/**
 * Basic class for each specified test case.
 *
 * The Enlight_Components_Test_TestCase is the basic class for all specified test cases.
 * The enlight test case basic class extends PHPUnit\Framework\TestCase and sets the database link automatically.
 */
abstract class Enlight_Components_Test_TestCase extends TestCase
{
    /**
     * Number of active error handlers before the test, see removeShopErrorHandlers().
     */
    private ?int $errorHandlerCount = null;

    /**
     * Sets up the fixture, for example, open a network connection.
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Clear entitymanager to prevent weird 'model shop not persisted' errors.
        Shopware()->Models()->clear();
    }

    /**
     * Performs operation returned by getSetUpOperation().
     */
    protected function tearDown(): void
    {
        set_time_limit(0);
        ini_restore('memory_limit');
    }

    /**
     * Runs before setUp(), also when a subclass does not call parent::setUp().
     */
    #[Before]
    public function countErrorHandlersBeforeTest(): void
    {
        $this->errorHandlerCount = self::countErrorHandlers();
    }

    /**
     * Runs after tearDown(), also when a subclass does not call parent::tearDown().
     */
    #[After]
    public function removeShopErrorHandlersAfterTest(): void
    {
        if ($this->errorHandlerCount !== null) {
            self::removeShopErrorHandlers($this->errorHandlerCount);
        }
    }

    /**
     * Number of active error handlers; used to remove the error handlers that the ErrorHandler plugin of the shop
     * registers during a test.
     *
     * The plugin registers its error handler on every dispatch (in production once per request). Tests dispatch
     * several requests in one process; since PHPUnit 11 a test that leaves an error handler behind is reported as
     * risky ("did not remove its own error handlers").
     */
    public static function countErrorHandlers(): int
    {
        $handlers = [];
        while (true) {
            $current = set_error_handler(null);
            restore_error_handler();
            if ($current === null) {
                break;
            }
            $handlers[] = $current;
            restore_error_handler();
        }

        foreach (array_reverse($handlers) as $handler) {
            set_error_handler($handler);
        }

        return \count($handlers);
    }

    /**
     * Removes error handlers of the ErrorHandler plugin that are on top of the stack and were registered after
     * the stack had $countBefore entries (see countErrorHandlers()). Other handlers stay.
     */
    public static function removeShopErrorHandlers(int $countBefore): void
    {
        $count = self::countErrorHandlers();
        while ($count > $countBefore) {
            $current = set_error_handler(null);
            restore_error_handler();

            if (!\is_array($current) || !$current[0] instanceof Shopware_Plugins_Core_ErrorHandler_Bootstrap) {
                return;
            }

            restore_error_handler();
            --$count;
        }
    }

    /**
     * Allows to set a Shopware config
     *
     * @param bool|float|int|string|null $value
     */
    protected function setConfig(string $name, $value): void
    {
        Shopware()->Container()->get('config_writer')->save($name, $value);
        Shopware()->Container()->get(Zend_Cache_Core::class)->clean();
        Shopware()->Container()->get(Shopware_Components_Config::class)->setShop(Shopware()->Shop());
    }
}
