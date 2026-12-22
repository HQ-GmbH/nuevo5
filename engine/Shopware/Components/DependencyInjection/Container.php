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

namespace Shopware\Components\DependencyInjection;

use Enlight_Event_EventArgs;
use Enlight_Event_EventManager;
use Shopware;
use Symfony\Component\DependencyInjection\Container as BaseContainer;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Throwable;
use UnexpectedValueException;

class Container extends BaseContainer
{
    /**
     * Resources that are not objects (e.g. "sessionid" as string). Symfony 6 only allows objects in
     * Container::set() and Container::get() (native return type ?object), so they are kept here.
     *
     * @var array<string, mixed>
     */
    private array $values = [];

    /**
     * @return Container
     */
    public function setApplication(Shopware $application)
    {
        parent::set('application', $application);

        return $this;
    }

    /**
     * Adds the given resource to the internal resource list and sets the STATUS_ASSIGNED status.
     * The given name will be used as identifier.
     *
     * Since Symfony 7 the return type is void; set() can no longer be chained.
     *
     * @param string $name
     * @param mixed  $resource object, null or (legacy) any other value such as the session id string
     * @param string $scope
     */
    public function set($name, $resource, $scope = 'container'): void
    {
        $name = $this->getNormalizedId($name);

        // It's not allowed since Symfony 4 to replace initialized services
        if (isset($this->services[$name])) {
            unset($this->services[$name]);
        }
        unset($this->values[$name]);

        if ($resource === null || \is_object($resource)) {
            parent::set($name, $resource);
        } else {
            // Symfony only accepts objects and null. Shopware has always allowed other values as
            // resources (e.g. "sessionid" as string); read them with getValue().
            $this->values[$name] = $resource;
        }

        $this->getEventManager()->notify(
            'Enlight_Bootstrap_AfterRegisterResource_' . $name,
            [
                'subject' => $this,
                'resource' => $resource,
            ]
        );
    }

    /**
     * Checks if the given resource name is already registered. If not the resource is loaded.
     */
    public function has(string $name): bool
    {
        $fallbackName = $name;
        $name = $this->getNormalizedId($name);

        return isset($this->services[$name]) || \array_key_exists($name, $this->values) || $this->doLoad($name, $fallbackName) !== null;
    }

    /**
     * Checks if the given resource name is already registered.
     * Unlike as the hasResource method is, if the resource does not exist the resource will not even loaded.
     */
    public function initialized(string $name): bool
    {
        $name = $this->getNormalizedId($name);

        return isset($this->services[$name]) || \array_key_exists($name, $this->values);
    }

    /**
     * @param string $id
     *
     * @return string
     */
    public function getNormalizedId($id)
    {
        if (isset($this->aliases[$id])) {
            $id = $this->aliases[$id];
        }

        return $id;
    }

    /**
     * Getter method for a single resource. If the source is not already registered, this function will
     * load the resource automatically. In case the resource is not found the status STATUS_NOT_FOUND is
     * set and an \Exception is thrown.
     *
     * Resources that are not objects (e.g. "sessionid") cannot be returned here since Symfony 6
     * (native return type ?object); use getValue() for them.
     *
     * @param self::*_REFERENCE $invalidBehavior
     *
     * @throws UnexpectedValueException if the resource is not an object
     */
    public function get(string $name, int $invalidBehavior = self::EXCEPTION_ON_INVALID_REFERENCE): ?object
    {
        $fallbackName = $name;
        $name = $this->getNormalizedId($name);

        if (isset($this->services[$name])) {
            return $this->services[$name];
        }

        if (\array_key_exists($name, $this->values)) {
            throw $this->createNonObjectException($name);
        }

        $resource = $this->doLoad($name, $fallbackName, $invalidBehavior);
        if ($resource !== null && !\is_object($resource)) {
            throw $this->createNonObjectException($name);
        }

        return $resource;
    }

    /**
     * Returns a resource of any type, including values that are not objects (e.g. "sessionid" as string).
     * nuevo5 addition (Symfony 6.4); for objects it behaves like get().
     *
     * @param self::*_REFERENCE $invalidBehavior
     */
    public function getValue(string $name, int $invalidBehavior = self::EXCEPTION_ON_INVALID_REFERENCE): mixed
    {
        $fallbackName = $name;
        $name = $this->getNormalizedId($name);

        if (isset($this->services[$name])) {
            return $this->services[$name];
        }

        if (\array_key_exists($name, $this->values)) {
            return $this->values[$name];
        }

        return $this->doLoad($name, $fallbackName, $invalidBehavior);
    }

    /**
     * Loads the given resource.
     *
     * Overrides the protected Symfony\Component\DependencyInjection\Container::load(string $file): mixed
     * (native return type since Symfony 7); Shopware's public load() keeps its own meaning.
     *
     * @param string $name
     *
     * @return bool
     */
    public function load($name): mixed
    {
        $fallbackName = $name;
        $name = $this->getNormalizedId($name);

        if (isset($this->services[$name])) {
            return true;
        }

        return $this->doLoad($name, $fallbackName) !== null;
    }

    /**
     * If the given resource is set, the resource and the resource status are removed from the list properties.
     *
     * Since Symfony 7 the return type is void; reset() can no longer be chained.
     *
     * @param string|null $name
     */
    public function reset($name = null): void
    {
        if ($name === null) {
            parent::reset();
            $this->values = [];

            return;
        }

        $name = $this->getNormalizedId($name);

        if (isset($this->services[$name])) {
            unset($this->services[$name]);
        }
        unset($this->values[$name]);
    }

    /**
     * @param string            $id              already normalized
     * @param string            $fallbackName    already normalized, to fire Events for the original servicename
     * @param self::*_REFERENCE $invalidBehavior
     *
     * @throws ServiceCircularReferenceException
     */
    private function doLoad($id, $fallbackName = null, $invalidBehavior = self::NULL_ON_INVALID_REFERENCE)
    {
        $eventManager = $this->getEventManager();

        /** @var Enlight_Event_EventArgs|null $event */
        $event = $eventManager->notifyUntil(
            'Enlight_Bootstrap_InitResource_' . $id,
            ['subject' => $this]
        );

        if ($fallbackName !== null && !$event && $fallbackName !== $id) {
            $event = $eventManager->notifyUntil(
                'Enlight_Bootstrap_InitResource_' . $fallbackName,
                ['subject' => $this]
            );
        }

        $circularReference = false;

        try {
            $resource = $event ? $event->getReturn() : $this->createResource($id, $invalidBehavior);
            if ($resource === null || \is_object($resource)) {
                $this->services[$id] = $resource;
            } else {
                // The generated factory method may have stored the value as service
                unset($this->services[$id]);
                $this->values[$id] = $resource;
            }
        } catch (ServiceCircularReferenceException $e) {
            $circularReference = true;
            throw $e;
        } finally {
            if ($circularReference === false) {
                $eventManager->notify(
                    'Enlight_Bootstrap_AfterInitResource_' . $id,
                    ['subject' => $this]
                );

                if ($fallbackName !== null && $fallbackName !== $id) {
                    $eventManager->notify(
                        'Enlight_Bootstrap_AfterInitResource_' . $fallbackName,
                        ['subject' => $this]
                    );
                }
            }
        }

        return $this->services[$id] ?? $this->values[$id] ?? null;
    }

    /**
     * Creates a service of the compiled container. Unlike Symfony's Container::get() (native return type ?object) the
     * factory method may return any value, e.g. the array of
     * <factory service="shopware.plugin.cached_config_reader" method="getByPluginName"/> in a public service.
     *
     * @param self::*_REFERENCE $invalidBehavior
     *
     * @throws ServiceCircularReferenceException
     */
    private function createResource(string $id, int $invalidBehavior): mixed
    {
        if (!isset($this->methodMap[$id]) || isset($this->services[$id]) || isset($this->factories[$id]) || isset($this->fileMap[$id])) {
            return parent::get($id, $invalidBehavior);
        }

        if (isset($this->loading[$id])) {
            throw new ServiceCircularReferenceException($id, array_merge(array_keys($this->loading), [$id]));
        }

        if ($invalidBehavior === self::IGNORE_ON_UNINITIALIZED_REFERENCE) {
            return null;
        }

        $this->loading[$id] = true;

        try {
            return $this->{$this->methodMap[$id]}($this);
        } catch (Throwable $e) {
            unset($this->services[$id], $this->privates[$id]);

            throw $e;
        } finally {
            unset($this->loading[$id]);
        }
    }

    private function getEventManager(): Enlight_Event_EventManager
    {
        $eventManager = parent::get('events');
        \assert($eventManager instanceof Enlight_Event_EventManager);

        return $eventManager;
    }

    private function createNonObjectException(string $name): UnexpectedValueException
    {
        return new UnexpectedValueException(sprintf('The resource "%s" is not an object. Since Symfony 6, Container::get() only returns objects; use Container::getValue("%s") instead.', $name, $name));
    }
}
