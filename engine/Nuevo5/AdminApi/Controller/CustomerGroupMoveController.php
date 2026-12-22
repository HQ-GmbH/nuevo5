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

namespace Nuevo5\AdminApi\Controller;

use Closure;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Customer as CustomerResource;
use Symfony\Component\HttpFoundation\Request;

/**
 * Moves the customers of a customer group to another one in steps, e.g. before the group is deleted. Every customer is
 * saved with the customer resource of the REST API, so plugins learn about it like for a single change.
 *
 * Needs the privilege to change customers; the page also needs config/read for the group itself.
 */
final class CustomerGroupMoveController
{
    public const STEP = 50;

    /**
     * @param Closure(): CustomerResource $customers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $customers,
    ) {
    }

    /**
     * One step: the next customers after "afterId". The client repeats with "lastId" until "finished". Customers whose
     * data the shop refuses (e.g. an invalid mail address) keep their group and are named in "failed".
     *
     * @return array{moved: int, failed: list<array{id: int, number: string}>, lastId: int, remaining: int, finished: bool}
     */
    #[AdminRoute(path: '/customer-groups/{id}/customers/move', methods: ['POST'], name: 'customer_groups.move_customers', acl: 'customer:update', requirements: ['id' => '[1-9][0-9]{0,9}'])]
    public function move(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $key = $this->connection->fetchOne('SELECT groupkey FROM s_core_customergroups WHERE id = ?', [$id]);
        if ($key === false) {
            throw ProblemException::notFound('Unknown customer group.');
        }
        $body = JsonBody::decode($request);
        $fields = new BodyFields($body, ['targetId', 'afterId']);
        $targetId = $fields->id('targetId', true);
        $afterId = $body['afterId'] ?? 0;
        if (!\is_int($afterId) || $afterId < 0) {
            $fields->error('afterId', 'type');
        }
        $target = $targetId !== null ? $this->connection->fetchOne('SELECT groupkey FROM s_core_customergroups WHERE id = ?', [$targetId]) : false;
        if ($targetId !== null && ($target === false || $targetId === $id)) {
            $fields->error('targetId', 'option');
        }
        $fields->assertValid();

        $customers = $this->connection->fetchAllAssociative(
            'SELECT id, customernumber FROM s_user WHERE customergroup = ? AND id > ? ORDER BY id LIMIT ' . self::STEP,
            [$key, $afterId]
        );
        $moved = 0;
        $failed = [];
        $lastId = $afterId;
        foreach ($customers as $customer) {
            $lastId = (int) $customer['id'];
            $resource = ($this->customers)();
            try {
                $resource->update($lastId, ['groupKey' => (string) $target]);
                ++$moved;
            } catch (ValidationException|CustomValidationException) {
                $resource->getManager()->clear();
                $failed[] = ['id' => $lastId, 'number' => (string) $customer['customernumber']];
            }
        }
        $remaining = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM s_user WHERE customergroup = ? AND id > ?', [$key, $lastId]);

        return ['moved' => $moved, 'failed' => $failed, 'lastId' => $lastId, 'remaining' => $remaining, 'finished' => $remaining === 0];
    }
}
