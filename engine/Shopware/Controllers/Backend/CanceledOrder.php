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
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\DBAL\Connection;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Order\CancelledOrders;
use Nuevo5\Components\Acl\EntityAccess;
use Nuevo5\Components\Dbal\RequestedSorting;
use Nuevo5\Components\ResultLimit;
use Shopware\Bundle\MailBundle\Service\LogEntryBuilder;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Order\Order;
use Shopware\Models\Order\Status;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Voucher\Code;
use Shopware\Models\Voucher\Voucher;

/**
 * Backend for various ajax queries
 */
class Shopware_Controllers_Backend_CanceledOrder extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * @return void
     */
    public function convertOrderAction()
    {
        if (!($orderId = $this->Request()->getParam('orderId'))) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noOrderId', 'No orderId passed.'),
            ]);

            return;
        }

        // nuevo5: the same conversion as in the new backend; it takes the number from the range in one step
        if ($this->get(Connection::class)->fetchOne("SELECT 1 FROM s_order_number WHERE name = 'invoice'") === false) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noOrdernumber', 'Could not get ordernumber.'),
            ]);

            return;
        }

        try {
            $this->get(CancelledOrders::class)->convert((int) $orderId, (bool) $this->Request()->getParam('refreshInStock'));
        } catch (ProblemException $exception) {
            $problem = $exception->toArray();
            $this->View()->assign([
                'success' => false,
                'message' => match ($problem['code'] ?? null) {
                    'not_enough_stock' => $this->translateMessage('errorMessage/notEnoughStock', "The following products haven't enough stock") . implode(', ', $problem['numbers']),
                    'customer_missing' => $this->translateMessage('errorMessage/noCustomerData', 'Could not get required customer data.'),
                    'negative_amount' => $this->translateMessage('errorMessage/negativeAmount', 'The total of the order is below zero. It cannot be converted.'),
                    default => $this->translateMessage('errorMessage/noCanceledOrder', 'This order has not been canceled.'),
                },
            ]);

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * Get last viewports/exit pages. This way you can determine, where the customers do have
     * problems with the shop system.
     *
     * @return void
     */
    public function getViewportsAction()
    {
        $startDate = $this->getStartDate();
        $endDate = $this->Request()->getParam('toDate', date('Y-m-d'));
        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort');

        $params = [
            'endDate' => $endDate,
            'startDate' => $startDate,
        ];

        $sql = 'SELECT id
            FROM s_order_basket
            WHERE modus = 0
            AND datum >= :startDate AND datum < DATE_ADD(:endDate, INTERVAL 1 DAY)
            GROUP BY sessionID';
        $result = Shopware()->Db()->query($sql, $params);
        $total = $result->rowCount();

        if (\is_array($filter) && isset($filter[0]['value'])) {
            $params['filter'] = '%' . $filter[0]['value'] . '%';
            $filter = 'AND lastviewport LIKE :filter';
        } else {
            $filter = '';
        }

        $sort = $this->getOrderBy($sort, ['number' => 'number', 'percent' => 'number', 'name' => 'name']);

        $sql = "
            SELECT  lastviewport as name, COUNT(lastviewport) as number
            FROM
            (
                SELECT lastviewport, sessionID
                FROM s_order_basket
                WHERE modus = 0
                AND datum >= :startDate AND datum < DATE_ADD(:endDate, INTERVAL 1 DAY)
                $filter
                GROUP BY sessionID
            ) as b1
            GROUP BY b1.lastviewport
            $sort";

        $data = Shopware()->Db()->fetchAll($sql, $params);

        // Insert the percentage into each field manually
        if ($data !== null) {
            for ($i = 0, $iMax = \count($data); $i < $iMax; ++$i) {
                if ($total !== 0) {
                    $data[$i]['percent'] = round($data[$i]['number'] / $total * 100, 1);
                } else {
                    $data[$i]['percent'] = 0;
                }
            }
        }

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Get available vouchers for a customer who canceled his order.
     *
     * @return void
     */
    public function getVoucherAction()
    {
        $sql = 'SELECT s_emarketing_vouchers.id, s_emarketing_vouchers.description, s_emarketing_vouchers.value, s_emarketing_vouchers.percental
            FROM s_emarketing_vouchers
            WHERE  s_emarketing_vouchers.modus = 1 AND (s_emarketing_vouchers.valid_to >= CURDATE() OR s_emarketing_vouchers.valid_to is NULL)
            AND (s_emarketing_vouchers.valid_from <= CURDATE() OR s_emarketing_vouchers.valid_from is NULL)
            AND (
                SELECT s_emarketing_voucher_codes.id
                FROM s_emarketing_voucher_codes
                WHERE s_emarketing_voucher_codes.voucherID = s_emarketing_vouchers.id
                AND s_emarketing_voucher_codes.userID is NULL
                AND s_emarketing_voucher_codes.cashed = 0
                LIMIT 1
            )';

        $data = Shopware()->Db()->fetchAll($sql);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Sends a CanceledQuestion Mail to a given mail-address
     *
     * @return void
     */
    public function sendCanceledQuestionMailAction()
    {
        $mailTo = $this->Request()->getParam('mail');
        if (!$mailTo) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noMail', 'No mail passed.'),
            ]);

            return;
        }

        $template = $this->Request()->getParam('template');
        if (!\in_array($template, ['sCANCELEDQUESTION', 'sCANCELEDVOUCHER'], true)) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noTemplate', 'No template passed.'),
            ]);

            return;
        }

        $voucherId = (int) $this->Request()->getParam('voucherId');
        if (($template === 'sCANCELEDVOUCHER') && $voucherId === 0) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noVoucherId', 'No voucherId passed.'),
            ]);

            return;
        }

        $customerId = $this->Request()->getParam('customerId');
        if (!$customerId) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noCustomerId', 'No customerId passed.'),
            ]);

            return;
        }

        $orderId = $this->Request()->getParam('orderId');
        if (!$orderId) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noOrderId', 'No orderId passed.'),
            ]);

            return;
        }

        // The mail goes to the customer of the canceled order.
        $orderModel = $this->get('models')->find(Order::class, (int) $orderId);
        $customer = $orderModel instanceof Order && $orderModel->getOrderStatus()->getId() === Status::ORDER_STATE_CANCELLED
            ? $orderModel->getCustomer()
            : null;
        if (!$customer instanceof Customer || $customer->getId() !== (int) $customerId) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/noCustomerData', 'Could not get required customer data.'),
            ]);

            return;
        }
        $mailTo = $customer->getEmail();

        $code = null;
        // Set the template depending on the voucherId. -1 is a special ID, which defines the 'Ask for Reason' question.
        if ($template === 'sCANCELEDQUESTION') {
            $context = [];
        } else {
            $code = $this->getFreeVoucherCode($voucherId);
            if ($code === null) {
                $this->View()->assign([
                    'success' => false,
                    'message' => $this->translateMessage('errorMessage/noVoucherCodes', 'No more free codes available.'),
                ]);

                return;
            }
            if ($code['validTo'] !== null) {
                $code['validTo'] = $code['validTo']->format('Y-m-d');
            }
            if ($code['validFrom'] !== null) {
                $code['validFrom'] = $code['validFrom']->format('Y-m-d');
            }
            $context = [
                'sVouchercode' => $code['code'],
                'sVouchervalue' => $code['value'],
                'sVouchervalidto' => $code['validTo'],
                'sVouchervalidfrom' => $code['validFrom'],
                'sVoucherpercental' => $code['percental'],
            ];
        }

        // Find the shop matching the order
        $shop = $orderModel->getLanguageSubShop();

        $this->get(ShopRegistrationServiceInterface::class)->registerShop($shop);

        // Try to send the actual mail
        try {
            $mail = Shopware()->TemplateMail()->createMail($template, $context, $shop);
            $mail->addTo($mailTo);

            $mail->setAssociation(LogEntryBuilder::ORDER_ASSOCIATION, $orderModel);

            $mail->send();
        } catch (Exception $e) {
            $this->View()->assign(['success' => false, 'message' => $e->getMessage()]);

            return;
        }

        // Mark the used voucher-code as reserved for our user
        if (\is_array($code)) {
            $builder = $this->get('models')->createQueryBuilder();
            $builder->update(Code::class, 'code')
                ->set('code.customerId', $customerId)
                ->where('code.id = ?1')
                ->andWhere('code.customerId is NULL')
                ->setParameter(1, $code['id'])
                ->getQuery()
                ->execute();
        }

        // Write to db that Voucher/Mail was already sent
        // For compatibility reason this is done the same way it was done in Shopware 3
        if ($template === 'sCANCELEDQUESTION') {
            // 'Frage gesendet' marks an order, when its customer got an "Ask Reason" mail
            // Compatible with Shopware 3

            $orderRepository = $this->get('models')->getRepository(Order::class);
            $model = $orderRepository->find($orderId);
            $model->setComment(trim($model->getComment() . ' Frage gesendet'));
            $this->get('models')->flush();
        } else {
            $orderRepository = $this->get('models')->getRepository(Order::class);
            $model = $orderRepository->find($orderId);
            $model->setComment(trim($model->getComment() . ' Gutschein gesendet'));
            $this->get('models')->flush();
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * Get data for the statistics view
     *
     * @return void
     */
    public function getStatisticsAction()
    {
        $startDate = $this->getStartDate();
        $endDate = $this->Request()->getParam('toDate', date('Y-m-d'));
        $filter = $this->Request()->getParam('filter');

        $params = [
            'endDate' => $endDate,
            'startDate' => $startDate,
        ];

        if (\is_array($filter) && isset($filter[0]['value'])) {
            $params['filter'] = '%' . $filter[0]['value'] . '%';
            $filter = 'AND s_core_paymentmeans.description LIKE :filter';
        } else {
            $filter = '';
        }

        // Get payment for all orders with order status -1
        $sql = "SELECT s_core_paymentmeans.description AS paymentName, COUNT(invoice_amount) as number, s_core_paymentmeans.id as id
        FROM s_order
        LEFT JOIN s_core_paymentmeans ON s_order.paymentID = s_core_paymentmeans.id
        WHERE s_order.status = -1
            AND s_order.ordertime >= :startDate AND s_order.ordertime < DATE_ADD(:endDate, INTERVAL 1 DAY)
            $filter
        GROUP BY s_order.paymentID";

        $paymentMethods = Shopware()->Db()->fetchAll($sql, $params);

        // Translate payment method names.
        $translator = $this->get(Shopware_Components_Translation::class)->getObjectTranslator('config_payment');
        foreach ($paymentMethods as &$paymentMethod) {
            $paymentMethod = $translator->translateObjectProperty($paymentMethod, 'description', 'paymentName');
        }

        $this->View()->assign([
            'success' => true,
            'data' => $paymentMethods,
            'total' => \count($paymentMethods),
        ]);
    }

    /**
     * Gert articles from canceled orders
     *
     * @return void
     */
    public function getArticleAction()
    {
        $startDate = $this->getStartDate();
        $endDate = $this->Request()->getParam('toDate', date('Y-m-d'));
        $filter = $this->Request()->getParam('filter');
        $sort = $this->Request()->getParam('sort');

        $params = [
            'endDate' => $endDate,
            'startDate' => $startDate,
        ];

        if (\is_array($filter) && isset($filter[0]['value'])) {
            $params['filter'] = '%' . $filter[0]['value'] . '%';
            $filter = 'AND (s_articles.name LIKE :filter OR s_order_basket.ordernumber LIKE :filter)';
        } else {
            $filter = '';
        }

        $sort = $this->getOrderBy($sort, ['number' => 'b1.number', 'ordernumber' => 'b1.ordernumber', 'article' => 'b1.article']);

        $sql = "SELECT b1.number AS number, b1.id, b1.article, b1.ordernumber
                FROM
                (
                    SELECT COUNT( s_order_basket.ordernumber ) AS number, s_articles.id, s_articles.name AS article, MIN(s_order_basket.ordernumber) AS ordernumber
                    FROM s_order_basket
                    LEFT JOIN s_articles ON s_order_basket.articleID = s_articles.id
                    WHERE s_order_basket.modus = 0 AND s_order_basket.datum >= :startDate AND s_order_basket.datum < DATE_ADD(:endDate, INTERVAL 1 DAY)
                    $filter
                    GROUP BY s_articles.id, s_articles.name
                ) AS b1
                $sort";

        $data = Shopware()->Db()->fetchAll($sql, $params);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Read canceled baskets
     *
     * @return void
     */
    public function getBasketAction()
    {
        $startDate = $this->getStartDate();
        $endDate = $this->Request()->getParam('toDate', date('Y-m-d'));
        $sort = $this->Request()->getParam('sort');
        $filter = $this->Request()->getParam('filter');

        $params = [
            'endDate' => $endDate,
            'startDate' => $startDate,
        ];

        if (\is_array($filter) && isset($filter[0]['value'])) {
            $params['filter'] = '%' . $filter[0]['value'] . '%';
            $filter = 'AND s_order_basket.datum LIKE :filter';
        } else {
            $filter = '';
        }

        $sort = $this->getOrderBy($sort, ['basket.date' => 'date', 'basket.price' => 'price', 'average' => 'average', 'number' => 'number']);

        // if modus = 0 turns out to be wrong, this statement might me helpful
        //        WHERE s_order_basket.ordernumber = s_order.ordernumber AND s_order.status = -1
        $sql = "SELECT  date, price, average, number, year, month FROM
        (
        SELECT DATE_FORMAT(datum, '%Y-%m-%d') as date, sum(price) as price, AVG(price) as average,
                  COUNT(DiSTINCT sessionID) as number, YEAR(datum) as year, MONTH(datum) as month
                FROM `s_order_basket`
                WHERE s_order_basket.modus = 0
                    AND datum >= :startDate AND datum < DATE_ADD(:endDate, INTERVAL 1 DAY)
                    $filter
                GROUP BY DAY(datum), MONTH(datum), YEAR(datum)
        ) AS derived
        $sort";

        $data = Shopware()->Db()->fetchAll($sql, $params);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Read canceled orders from database
     *
     * @return void
     */
    public function getOrderAction()
    {
        $limit = $this->Request()->getParam('limit', 20);
        $offset = $this->Request()->getParam('start', 0);
        $filter = $this->Request()->getParam('filter');
        $filter = $filter[0]['value'];
        $sort = EntityAccess::removeSecretConditions(Order::class, $this->Request()->getParam('sort', [['property' => 'orders.orderTime', 'direction' => 'DESC']]));

        $startDate = $this->getStartDate();
        $endDate = $this->Request()->getParam('toDate', date('Y-m-d'));

        $builder = $this->get('models')->createQueryBuilder();
        $builder->select(['orders', 'customer', 'billing', 'payment', 'details'])
                ->from(Order::class, 'orders')
                ->leftJoin('orders.details', 'details')
                ->leftJoin('orders.customer', 'customer')
                ->leftJoin('orders.payment', 'payment')
                ->leftJoin('customer.defaultBillingAddress', 'billing')
                ->where("orders.status = ?1 AND orders.orderTime >= ?2 AND orders.orderTime < DATE_ADD(?3, 1, 'DAY')")
                ->setParameter(1, -1)
                ->setParameter(2, $startDate)
                ->setParameter(3, $endDate);

        if ($filter !== null) {
            $builder->andWhere('customer.lastname LIKE ?4 OR customer.firstname LIKE ?4 OR payment.description LIKE ?4 OR orders.invoiceAmount LIKE ?4')
                    ->setParameter(4, $filter . '%');
        }

        $builder->addOrderBy($sort);

        $builder->setFirstResult((int) $offset)
                ->setMaxResults(ResultLimit::toNullableInt($limit));

        /** @var Query<array<string, mixed>> $query */
        $query = $builder->getQuery();
        $query->setHydrationMode(AbstractQuery::HYDRATE_ARRAY);
        $paginator = $this->getModelManager()->createPaginator($query);
        $total = $paginator->count();
        $orders = iterator_to_array($paginator);

        // Translate payment and dispatch method names.
        $translationComponent = $this->get(Shopware_Components_Translation::class);
        $orders = EntityAccess::removeSecretFields(Order::class, $translationComponent->translateOrders($orders));

        $this->View()->assign([
            'success' => true,
            'data' => $orders,
            'total' => $total,
        ]);
    }

    /**
     * Delete an order
     *
     * @return void
     */
    public function deleteOrderAction()
    {
        $orders = $this->Request()->getParam('orders', [['id' => $this->Request()->getParam('id')]]);

        if (empty($orders)) {
            $this->View()->assign([
                'success' => false,
                'noId' => true,
            ]);

            return;
        }

        // nuevo5: as in the new backend only orders that are still cancelled, and none with accounting documents
        $kept = false;
        foreach ($orders as $order) {
            if (empty($order['id'])) {
                continue;
            }
            $kept = $this->get(CancelledOrders::class)->delete((int) $order['id']) === 'accounting_documents' || $kept;
        }
        if ($kept) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->translateMessage('errorMessage/accountingDocuments', 'Orders with invoices or other accounting documents cannot be deleted.'),
            ]);

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * Method to define acl dependencies in backend controllers
     *
     * <code>
     * $this->addAclPermission("name_of_action_with_action_prefix","name_of_assigned_privilege","optionally error message");
     * // $this->addAclPermission("indexAction","read","Ops. You have no permission to view that...");
     * </code>
     */
    protected function initAcl()
    {
        // Read
        $this->addAclPermission('getStatistics', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getArticle', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getBasket', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getOrder', 'read', 'Insufficient Permissions');

        // Delete
        $this->addAclPermission('deleteOrder', 'delete', 'Insufficient Permissions');

        $this->addAclPermissions('read', ['getViewports', 'getVoucher']);
        $this->addAclPermissions('update', ['sendCanceledQuestionMail']);
        // The order module offers the conversion as well.
        $this->addAclPermissionAnyOf([['canceledorder', 'update'], ['order', 'update']], ['convertOrder']);
    }

    /**
     * Read free codes from the database. If no free codes are available, null will be returned
     *
     * @return array<string, mixed>|null
     */
    private function getFreeVoucherCode(int $voucherId): ?array
    {
        return $this->get('models')->createQueryBuilder()
            ->select([
                'voucherCodes.id',
                'voucherCodes.code',
                'voucher.validTo',
                'voucher.value',
                'voucher.percental',
                'voucher.validFrom',
            ])
            ->from(Voucher::class, 'voucher')
            ->leftJoin('voucher.codes', 'voucherCodes')
            ->where('voucher.modus = 1')
            ->andWhere('voucher.id = :voucherId')
            ->andWhere('voucher.validTo >= CURRENT_DATE() OR voucher.validTo is NULL')
            ->andWhere('voucherCodes.customerId is NULL')
            ->andWhere('voucherCodes.cashed = 0')
            ->setParameter('voucherId', $voucherId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult(AbstractQuery::HYDRATE_ARRAY);
    }

    /**
     * The first known column counts: a grid with groups sends the group before the column the user has chosen.
     *
     * @param array<string, string> $columns name of the grid => column
     */
    private function getOrderBy(mixed $sort, array $columns): string
    {
        $order = RequestedSorting::of($sort, $columns)[0] ?? null;

        return $order !== null ? 'ORDER BY ' . $order['column'] . ' ' . $order['direction'] : '';
    }

    /**
     * Helper function to get the correct translation
     */
    private function translateMessage(string $name, string $default): string
    {
        $namespace = Shopware()->Snippets()->getNamespace('backend/canceled_order/controller/main');

        return $namespace->get($name, $default);
    }

    private function getStartDate(): string
    {
        $timeStamp = (int) mktime(0, 0, 0, 1, 1, (int) date('Y'));

        return $this->Request()->getParam('fromDate', date('Y-m-d', $timeStamp));
    }
}
