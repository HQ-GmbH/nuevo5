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
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components\Model;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Persistence\Proxy;
use Exception;
use Nuevo5\Components\Model\ClassUtils;
use Throwable;

#[ORM\MappedSuperclass]
#[ORM\HasLifecycleCallbacks]
abstract class LazyFetchModelEntity extends ModelEntity
{
    /**
     * @var EntityManagerInterface|null
     */
    private static $em;

    public static function setEntityManager(EntityManagerInterface $em)
    {
        self::$em = $em;
    }

    /**
     * Returns true for proxies and lazy objects of Doctrine (up to PHP 8.3 generated proxy classes, since PHP 8.4
     * native lazy objects of the entity class) that are not initialized yet.
     *
     * @param object $object
     *
     * @return bool
     */
    public function isProxy($object)
    {
        if ($object instanceof Proxy) {
            return true;
        }

        return self::$em !== null && self::$em->isUninitializedObject($object);
    }

    /**
     * Loads an association that references a column other than the primary key (e.g. the customer group by its key).
     * Doctrine creates a proxy (lazy object) without primary key for such references; it is loaded by the given
     * condition instead.
     *
     * @template TModel of object
     *
     * @param TModel|null $object
     * @param array       $condition
     *
     * @throws Exception
     *
     * @return TModel|null
     */
    public function fetchLazy($object, $condition, ?EntityManagerInterface $em = null)
    {
        if ($object === null || !$this->getId() || !method_exists($object, 'getId')) {
            return $object;
        }

        if ($em === null) {
            $em = self::$em;
        }

        if ($em === null) {
            if (!$object instanceof Proxy || $object->__isInitialized()) {
                return $object;
            }

            throw new Exception('Lazy fetch class not supported.');
        }

        if (!$em->isUninitializedObject($object)) {
            return $object;
        }

        /** @var class-string<TModel> $class */
        $class = ClassUtils::getClass($object);

        if ($this->hasPrimaryKey($em, $object, $class)) {
            $em->initializeObject($object);

            return $object;
        }

        return $em->getRepository($class)->findOneBy($condition);
    }

    /**
     * @param class-string $class
     */
    private function hasPrimaryKey(EntityManagerInterface $em, object $object, string $class): bool
    {
        try {
            $identifier = $em->getUnitOfWork()->getEntityIdentifier($object);
        } catch (Throwable $e) {
            return false;
        }

        foreach ($em->getClassMetadata($class)->getIdentifierFieldNames() as $field) {
            if (!isset($identifier[$field])) {
                return false;
            }
        }

        return true;
    }
}
