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

namespace Shopware\Models\Order;

use DateTimeInterface;
use Doctrine\ORM\Mapping as ORM;
use Shopware\Components\Model\ModelEntity;
use Shopware\Models\Article\EsdSerial;
use Shopware\Models\Customer\Customer;

#[ORM\Table(name: 's_order_esd')]
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Esd extends ModelEntity
{
    /**
     * OWNING SIDE
     *
     * @var EsdSerial
     */
    #[ORM\JoinColumn(name: 'serialID', referencedColumnName: 'id', nullable: false)]
    #[ORM\OneToOne(targetEntity: \Shopware\Models\Article\EsdSerial::class, inversedBy: 'esdOrder')]
    protected $serial;

    /**
     * OWNING SIDE
     *
     * @var Order
     */
    #[ORM\JoinColumn(name: 'orderID', referencedColumnName: 'id', nullable: false)]
    #[ORM\OneToOne(targetEntity: \Shopware\Models\Order\Order::class, inversedBy: 'esd')]
    protected $order;

    /**
     * OWNING SIDE
     *
     * @var Detail
     */
    #[ORM\JoinColumn(name: 'orderdetailsID', referencedColumnName: 'id', nullable: false)]
    #[ORM\OneToOne(targetEntity: \Shopware\Models\Order\Detail::class, inversedBy: 'esd')]
    protected $orderDetail;

    /**
     * @var Customer
     */
    #[ORM\JoinColumn(name: 'userID', referencedColumnName: 'id', nullable: false)]
    #[ORM\ManyToOne(targetEntity: \Shopware\Models\Customer\Customer::class)]
    protected $customer;

    /**
     * @var int
     */
    #[ORM\Column(name: 'id', type: 'integer', nullable: false)]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private $id;

    /**
     * @var DateTimeInterface|null
     */
    #[ORM\Column(name: 'datum', type: 'datetime', nullable: true)]
    private $date;

    /**
     * @return int
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * @param Order $order
     */
    public function setOrder($order)
    {
        $this->order = $order;
    }

    /**
     * @return Order
     */
    public function getOrder()
    {
        return $this->order;
    }

    /**
     * @param Detail $orderDetail
     */
    public function setOrderDetail($orderDetail)
    {
        $this->orderDetail = $orderDetail;
    }

    /**
     * @return Detail
     */
    public function getOrderDetail()
    {
        return $this->orderDetail;
    }

    /**
     * @return DateTimeInterface|null
     */
    public function getDate()
    {
        return $this->date;
    }

    /**
     * @param DateTimeInterface $date
     */
    public function setDate($date)
    {
        $this->date = $date;
    }
}
