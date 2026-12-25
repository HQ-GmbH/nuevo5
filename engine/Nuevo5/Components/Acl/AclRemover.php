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

namespace Nuevo5\Components\Acl;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\PersistentCollection;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\User\Privilege;
use Shopware\Models\User\Resource as UserResource;
use Shopware\Models\User\Rule;

/**
 * Removes rights with their assignments to roles and their requirements, in the database and in the entity manager.
 *
 * The ACL loads all assignments in every backend request. If one of them stays managed while its right is removed,
 * the next flush() fails and closes the entity manager.
 */
final class AclRemover
{
    public function __construct(private readonly ModelManager $models)
    {
    }

    public function removeResource(UserResource $resource): void
    {
        $this->models->wrapInTransaction(function () use ($resource): void {
            $this->removeRules($this->models->getRepository(Rule::class)->findBy(['resourceId' => $resource->getId()]));
            $this->unlinkAndRemove($this->models->getRepository(Privilege::class)->findBy(['resourceId' => $resource->getId()]));
            $this->models->remove($resource);
        });
    }

    /**
     * @param Privilege[] $privileges
     */
    public function removePrivileges(array $privileges): void
    {
        if ($privileges !== []) {
            $this->models->wrapInTransaction(function () use ($privileges): void {
                $this->unlinkAndRemove($privileges);
            });
        }
    }

    /**
     * @param Privilege[] $privileges
     */
    private function unlinkAndRemove(array $privileges): void
    {
        $ids = array_map(static fn (Privilege $privilege): int => $privilege->getId(), $privileges);
        if ($ids === []) {
            return;
        }
        $this->removeRules($this->models->getRepository(Rule::class)->findBy(['privilegeId' => $ids]));

        // Rights of other resources stay, but no longer require the removed ones
        $dependents = $this->models->createQuery(
            'SELECT privilege FROM ' . Privilege::class . ' privilege INNER JOIN privilege.requirements required WHERE required.id IN (:ids)'
        )->setParameter('ids', $ids)->getResult();
        foreach ($dependents as $dependent) {
            foreach ($privileges as $privilege) {
                $dependent->getRequirements()->removeElement($privilege);
            }
        }

        foreach ($privileges as $privilege) {
            if ($this->isLoaded($privilege->getResource())) {
                $this->removeFrom($privilege->getResource()->getPrivileges(), $privilege);
            }
            $this->models->remove($privilege);
        }
    }

    /**
     * @param Rule[] $rules
     */
    private function removeRules(array $rules): void
    {
        foreach ($rules as $rule) {
            if ($this->isLoaded($rule->getRole())) {
                $this->removeFrom($rule->getRole()->getRules(), $rule);
            }
            $this->models->remove($rule);
        }
    }

    /**
     * The role or the resource of an old row can be missing in the database.
     */
    private function isLoaded(?object $entity): bool
    {
        return $entity !== null && !$this->models->getUnitOfWork()->isUninitializedObject($entity);
    }

    /**
     * @template T of object
     *
     * @param Collection<int, T> $collection
     * @param T                  $entity
     */
    private function removeFrom(Collection $collection, object $entity): void
    {
        // Removing from a collection that is not loaded would only load it
        if (!$collection instanceof PersistentCollection || $collection->isInitialized()) {
            $collection->removeElement($entity);
        }
    }
}
