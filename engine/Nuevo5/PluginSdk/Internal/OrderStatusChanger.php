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

namespace Nuevo5\PluginSdk\Internal;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\LockMode;
use Nuevo5\Components\Dbal\Connection as ShopConnection;
use Nuevo5\PluginSdk\Event\StatusChange;
use Nuevo5\PluginSdk\Order\OrderStatusResult;
use Nuevo5\PluginSdk\Order\OrderStatusUpdate;
use Nuevo5\PluginSdk\Order\OrderStatusWriter;
use Nuevo5\PluginSdk\Order\StatusMail;
use Nuevo5\PluginSdk\Order\UnknownOrderException;
use Nuevo5\PluginSdk\Order\UnknownOrderStatusException;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilder;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Status;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Modules;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Saves the status through Doctrine, for plugins and for the Admin API: the history (OrderHistorySubscriber), the time of
 * the last change, the search index of the backend and the events after saving follow from that. As everywhere in the
 * core, a status does not change the stock.
 */
final class OrderStatusChanger implements OrderStatusWriter
{
    /**
     * @param Closure(): Shopware_Components_Modules $modules needs the mail settings of the shop, which may be broken
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly OriginStack $origins,
        private readonly Closure $modules,
        private readonly ContainerInterface $container,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function change(string $plugin, int $orderId, OrderStatusUpdate $update): OrderStatusResult
    {
        return $this->origins->during(OriginStack::plugin($plugin), fn (): OrderStatusResult => $this->apply($orderId, $update));
    }

    /**
     * With the current origin, for the core.
     */
    public function apply(int $orderId, OrderStatusUpdate $update): OrderStatusResult
    {
        $orderStatus = $this->status($update->orderStatusId, Status::GROUP_STATE);
        $paymentStatus = $this->status($update->paymentStatusId, Status::GROUP_PAYMENT);
        $result = $this->connection->transactional(fn (): OrderStatusResult => $this->save($orderId, $orderStatus, $paymentStatus, $update));

        $statusId = $result->status->orderTo ?? $result->status->paymentTo ?? null;
        if (!$update->sendMail || $statusId === null) {
            return $result;
        }
        $mail = StatusMail::AfterCommit;
        ShopConnection::runAfterCommit($this->connection, function () use ($orderId, $statusId, &$mail): void {
            $mail = $this->sendMail($orderId, $statusId);
        });

        return new OrderStatusResult($orderId, $result->orderStatusId, $result->paymentStatusId, $result->status, $result->trackingCodeChanged, $mail);
    }

    private function save(int $orderId, ?Status $orderStatus, ?Status $paymentStatus, OrderStatusUpdate $update): OrderStatusResult
    {
        // Locked, so that of two equal changes at the same time only the first one counts
        $row = $this->connection->fetchAssociative(
            'SELECT status, cleared, trackingcode FROM s_order WHERE id = ? AND ordernumber IS NOT NULL AND status <> ? FOR UPDATE',
            [$orderId, CancelledOrders::STATUS]
        );
        if ($row === false) {
            throw new UnknownOrderException($orderId);
        }
        $order = [(int) $row['status'], $orderStatus?->getId() ?? (int) $row['status']];
        $payment = [(int) $row['cleared'], $paymentStatus?->getId() ?? (int) $row['cleared']];
        $trackingCodeChanged = $update->trackingCode !== null && $update->trackingCode !== (string) $row['trackingcode'];
        $status = $order[0] === $order[1] && $payment[0] === $payment[1] ? null : new StatusChange(
            $order[0] !== $order[1] ? $order[0] : null,
            $order[0] !== $order[1] ? $order[1] : null,
            $payment[0] !== $payment[1] ? $payment[0] : null,
            $payment[0] !== $payment[1] ? $payment[1] : null,
        );
        $result = new OrderStatusResult($orderId, $order[1], $payment[1], $status, $trackingCodeChanged);
        if (!$result->changed()) {
            return $result;
        }

        // With a lock Doctrine reads the current values, also into an object that was loaded before
        $model = $this->models->find(Order::class, $orderId, LockMode::PESSIMISTIC_WRITE);
        if (!$model instanceof Order) {
            throw new UnknownOrderException($orderId);
        }
        if ($orderStatus !== null && $status?->orderTo !== null) {
            $model->setOrderStatus($orderStatus);
        }
        if ($paymentStatus !== null && $status?->paymentTo !== null) {
            $model->setPaymentStatus($paymentStatus);
        }
        if ($trackingCodeChanged) {
            $model->setTrackingCode($update->trackingCode);
        }
        $this->models->flush();
        if ($status !== null && $update->comment !== '') {
            // The subscriber that writes the history knows no comment
            $this->connection->executeStatement(
                'UPDATE s_order_history SET comment = ? WHERE orderID = ? AND order_status_id = ? AND payment_status_id = ? ORDER BY id DESC LIMIT 1',
                [$update->comment, $orderId, $order[1], $payment[1]]
            );
        }

        return $result;
    }

    private function status(?int $id, string $group): ?Status
    {
        if ($id === null) {
            return null;
        }
        // "Cancelled" (-1) belongs to orders that were not completed in the checkout
        $status = $group === Status::GROUP_STATE && $id === CancelledOrders::STATUS ? null : $this->models->find(Status::class, $id);
        if (!$status instanceof Status || $status->getGroup() !== $group) {
            throw new UnknownOrderStatusException($id, $group === Status::GROUP_PAYMENT);
        }

        return $status;
    }

    /**
     * The status is saved by then, so an error is only logged.
     */
    private function sendMail(int $orderId, int $statusId): StatusMail
    {
        $shop = $this->container->initialized('shop') ? $this->container->get('shop') : null;
        try {
            $orders = ($this->modules)()->Order();
            $mail = $orders->createStatusMail($orderId, $statusId);
            if ($mail === null) {
                return StatusMail::NoTemplate;
            }
            $mail->setAssociation(LogEntryBuilder::ORDER_ID_ASSOCIATION, $orderId);
            $orders->sendStatusMail($mail);

            return StatusMail::Sent;
        } catch (Throwable $exception) {
            $this->logger->error('The status mail of an order could not be sent.', ['order' => $orderId, 'status' => $statusId, 'exception' => $exception]);

            return StatusMail::Failed;
        } finally {
            $this->restoreShop($shop);
        }
    }

    /**
     * Creating the mail registers the shop of the order; the rest of the request goes on in the shop of the visitor.
     */
    private function restoreShop(mixed $shop): void
    {
        if (!$shop instanceof Shop || $this->container->get('shop') === $shop) {
            return;
        }
        try {
            $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
        } catch (Throwable $exception) {
            $this->logger->error('The shop could not be restored after a status mail.', ['exception' => $exception]);
        }
    }
}
