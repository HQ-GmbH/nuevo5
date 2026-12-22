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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Tests\Unit\Components\DependencyInjection;

use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Exception;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use RuntimeException;
use Shopware\Components\ContainerAwareEventManager;
use Shopware\Components\DependencyInjection\Container;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use UnexpectedValueException;

class ContainerTest extends TestCase
{
    use ProphecyTrait;

    /**
     * @var Container
     */
    private $container;

    protected function setUp(): void
    {
        $this->container = new ProjectServiceContainer();

        $this->container->set('events', static::createStub(Enlight_Event_EventManager::class));
    }

    public function testSet(): void
    {
        $object = new stdClass();

        $this->container->set('someKey', $object);
        static::assertSame($object, $this->container->get('someKey'));
    }

    /**
     * Symfony only accepts objects in Container::set(); Shopware keeps accepting other values (e.g. "sessionid").
     * Since Symfony 6 (Container::get(): ?object) they are read with getValue().
     */
    public function testSetNonObjectResource(): void
    {
        $this->container->set('sessionid', 'abc123');
        static::assertSame('abc123', $this->container->getValue('sessionid'));
        static::assertTrue($this->container->initialized('sessionid'));
        static::assertTrue($this->container->has('sessionid'));

        $this->container->set('sessionid', ['a', 'b']);
        static::assertSame(['a', 'b'], $this->container->getValue('sessionid'));

        $this->container->reset('sessionid');
        static::assertFalse($this->container->initialized('sessionid'));
    }

    public function testGetNonObjectResourceThrows(): void
    {
        $this->container->set('sessionid', 'abc123');

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Container::getValue("sessionid")');
        $this->container->get('sessionid');
    }

    public function testGetValueReturnsObjects(): void
    {
        $object = new stdClass();
        $this->container->set('someKey', $object);

        static::assertSame($object, $this->container->getValue('someKey'));
    }

    /**
     * The compiled container may contain services that are arrays, e.g. the configuration of a plugin.
     */
    public function testServiceThatIsNoObject(): void
    {
        static::assertInstanceOf(ProjectServiceContainer::class, $this->container);
        static::assertSame(['limit' => 5], $this->container->getValue('plugin.config'));
        static::assertSame(['limit' => 5], $this->container->getValue('plugin.config.alias'));
        static::assertTrue($this->container->has('plugin.config'));
        static::assertTrue($this->container->initialized('plugin.config'));
        static::assertSame(1, $this->container->configCalls);
    }

    public function testGetServiceThatIsNoObjectThrows(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Container::getValue("plugin.config")');
        self::getService($this->container, 'plugin.config');
    }

    public function testFailedServiceIsNotKept(): void
    {
        for ($i = 0; $i < 2; ++$i) {
            try {
                self::getService($this->container, 'broken');
                static::fail('The exception of the service is missing');
            } catch (RuntimeException $e) {
                static::assertSame('broken service', $e->getMessage());
            }
        }
        static::assertFalse($this->container->initialized('broken'));
    }

    public function testGetServiceThatIsNotInitialized(): void
    {
        static::assertNull(self::getService($this->container, 'bar', ContainerInterface::IGNORE_ON_UNINITIALIZED_REFERENCE));
    }

    public function testHas(): void
    {
        static::assertTrue($this->container->has('bar'));
        static::assertTrue($this->container->has('alias'));

        static::assertFalse($this->container->has('some'));
    }

    public function testGetOnNonExistentWithDefaultBehaviour(): void
    {
        $this->expectException(Exception::class);

        $this->container->get('foo');
    }

    public function testGetOnNonExistentWithExceptionBehaviour(): void
    {
        $this->expectException(Exception::class);
        $this->container->get('foo', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE);
    }

    public function testGetOnNonExistentWithNullBehaviour(): void
    {
        static::assertNull(
            $this->container->get('foo', ContainerInterface::NULL_ON_INVALID_REFERENCE)
        );
    }

    public function testGetOnNonExistentWithIgnoreBehaviour(): void
    {
        static::assertNull(
            $this->container->get('foo', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)
        );
    }

    public function testEventsAreEmittedDuringServiceInitialisation(): void
    {
        $service = $this->prophesize(Enlight_Event_EventManager::class);

        $service->notify('Enlight_Bootstrap_AfterRegisterResource_events', Argument::any())->shouldBeCalled();
        $service->notifyUntil('Enlight_Bootstrap_InitResource_bar', Argument::any())->shouldBeCalled();
        $service->notify('Enlight_Bootstrap_AfterInitResource_bar', Argument::any())->shouldBeCalled();

        $service = $service->reveal();
        $this->container->set('events', $service);

        static::assertInstanceOf('stdClass', $this->container->get('bar'));
    }

    public function testEventsAreEmitedDuringServiceInitialisationWhenUsingAlias(): void
    {
        $service = $this->prophesize(Enlight_Event_EventManager::class);

        $service->notify('Enlight_Bootstrap_AfterRegisterResource_events', Argument::any())->shouldBeCalled();
        $service->notifyUntil('Enlight_Bootstrap_InitResource_bar', Argument::any())->shouldBeCalled();
        $service->notifyUntil('Enlight_Bootstrap_InitResource_alias', Argument::any())->shouldBeCalled();
        $service->notify('Enlight_Bootstrap_AfterInitResource_bar', Argument::any())->shouldBeCalled();
        $service->notify('Enlight_Bootstrap_AfterInitResource_alias', Argument::any())->shouldBeCalled();

        $service = $service->reveal();
        $this->container->set('events', $service);

        static::assertInstanceOf('stdClass', $this->container->get('alias'));
    }

    public function testEventsAreEmitedDuringServiceInitialisationWhenUsingUnknownServices(): void
    {
        $service = $this->prophesize(Enlight_Event_EventManager::class);

        $service->notify('Enlight_Bootstrap_AfterRegisterResource_events', Argument::any())->shouldBeCalled();
        $service->notifyUntil('Enlight_Bootstrap_InitResource_foo', Argument::any())->shouldBeCalled();
        $service->notify('Enlight_Bootstrap_AfterInitResource_foo', Argument::any())->shouldBeCalled();

        $service = $service->reveal();
        $this->container->set('events', $service);

        $this->expectException(Exception::class);

        $this->container->get('foo');
    }

    public function testAfterInitEventDecorator(): void
    {
        $this->container = new ProjectServiceContainer();
        $eventManager = new ContainerAwareEventManager($this->container);
        $this->container->set('events', $eventManager);

        $class = new stdClass();
        $class->name = 'decorated';

        $this->container->get('events')->addListener(
            'Enlight_Bootstrap_AfterInitResource_bar',
            function (Enlight_Event_EventArgs $e) use ($class) {
                /** @var ProjectServiceContainer $container */
                $container = $e->getSubject();
                $container->set('bar', $class);
            }
        );

        static::assertSame($class, $this->container->get('bar'));
    }

    public function testAfterInitEventDecoratorService(): void
    {
        $this->container = new ProjectServiceContainer();
        $eventManager = new ContainerAwareEventManager($this->container);
        $this->container->set('events', $eventManager);

        $class = new stdClass();
        $class->name = 'decorated';

        $this->container->set('service.listener', new Service($class));

        $this->container->get('events')->addListenerService(
            'Enlight_Bootstrap_AfterInitResource_bar',
            ['service.listener', 'onEvent']
        );

        static::assertSame($class, $this->container->get('bar'));
    }

    public function testServiceCircularReferenceExceptionException(): void
    {
        $this->container = new ProjectServiceContainer();
        $eventManager = new ContainerAwareEventManager($this->container);
        $this->container->set('events', $eventManager);

        $this->container->get('events')->addListener(
            'Enlight_Bootstrap_InitResource_child',
            function (Enlight_Event_EventArgs $e) {
                /** @var ProjectServiceContainer $container */
                $container = $e->getSubject();

                // Cause circular reference
                $container->get('parent');
            }
        );

        $this->container->get('events')->addListener(
            'Enlight_Bootstrap_AfterInitResource_parent',
            function (Enlight_Event_EventArgs $e) {
                /** @var ProjectServiceContainer $container */
                $container = $e->getSubject();

                $coreParent = $container->get('parent');

                $decoratedParent = new stdClass();
                $decoratedParent->name = 'decorated_parent';
                $decoratedParent->coreParent = $coreParent;

                $container->set('parent', $decoratedParent);
            }
        );

        $this->expectException(ServiceCircularReferenceException::class);

        $this->container->get('parent');
    }

    /**
     * The services of the test container are unknown to the container of the shop, which static analysis knows.
     *
     * @param ContainerInterface::* $invalidBehavior
     */
    private static function getService(Container $container, string $id, int $invalidBehavior = ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE): ?object
    {
        return $container->get($id, $invalidBehavior);
    }
}
