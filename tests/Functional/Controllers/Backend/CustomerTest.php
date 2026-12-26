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

namespace Shopware\Tests\Functional\Controllers\Backend;

use Doctrine\DBAL\Connection;
use Enlight_Components_Test_Controller_TestCase;
use Enlight_Event_EventArgs;
use Nuevo5\Components\CustomerLogin\LoginAsCustomerService;
use PHPUnit\Framework\Attributes\Depends;
use ReflectionMethod;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Country\Country;
use Shopware\Models\Customer\Address;
use Shopware\Models\Customer\Customer;
use Shopware\Models\Customer\Group;
use Shopware\Models\Customer\PaymentData;
use Shopware\Models\Customer\Repository;
use Shopware\Models\Payment\Payment;
use Shopware_Controllers_Backend_Customer;

class CustomerTest extends Enlight_Components_Test_Controller_TestCase
{
    /**
     * @var Repository
     */
    protected $repository;

    private ModelManager $manager;

    /**
     * Standard set up for every test - just disable auth
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->manager = Shopware()->Models();
        $this->repository = Shopware()->Models()->getRepository(Customer::class);

        // Disable auth and acl
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
    }

    public function testPerformOrderRequiresItsOwnPrivilege(): void
    {
        $controller = new Shopware_Controllers_Backend_Customer();
        (new ReflectionMethod($controller, 'initAcl'))->invoke($controller);

        static::assertSame('perform_order', $controller->getAclRules()['performOrder']['privilege'] ?? null);
    }

    public function testSensitiveDataIsNotSend(): void
    {
        $customer = $this->createDummyCustomer();

        $params = [
            'customerID' => $customer->getId(),
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch('/backend/Customer/getDetail');

        $body = $this->View()->getAssign();
        static::assertTrue($body['success']);
        static::assertArrayNotHasKey('hashPassword', $body['data']);
        static::assertArrayNotHasKey('sessionId', $body['data']);
        static::assertEquals('test@phpunit.org', $body['data']['email']);
    }

    /**
     * Test saveAction controller action - change payment mean
     *
     * Get a random customer. Change payment method to debit
     */
    public function testChangeCustomerPaymentMean(): void
    {
        $customer = $this->createDummyCustomer();

        static::assertEquals(0, $customer->getPaymentId());

        $debit = $this->manager
            ->getRepository(Payment::class)
            ->findOneBy(['name' => 'debit']);

        static::assertNotNull($customer->getChanged());
        $params = [
            'id' => $customer->getId(),
            'paymentId' => $debit->getId(),
            'changed' => $customer->getChanged()->format('c'),
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch('/backend/Customer/save');
        $jsonBody = $this->View()->getAssign();

        static::assertTrue($this->View()->success);
        static::assertEquals($debit->getId(), $jsonBody['data']['paymentId']);

        $this->manager->refresh($customer);
        static::assertEquals($debit->getId(), $customer->getPaymentId());

        $this->manager->remove($customer);
        $this->manager->flush();
    }

    /**
     * Test saveAction controller action - new customer with debit payment data
     */
    public function testAddCustomerPaymentDataWithDebit(): int
    {
        $debit = $this->manager
            ->getRepository(Payment::class)
            ->findOneBy(['name' => 'debit']);

        $params = [
            'paymentId' => $debit->getId(),
            'email' => 'test@shopware.de',
            'newPassword' => '222',
            'paymentData' => [[
                'accountHolder' => 'Account Holder Name',
                'accountNumber' => '1234567890',
                'bankCode' => '2345678901',
                'bankName' => 'Bank name',
                'bic' => '',
                'iban' => '',
                'useBillingData' => false,
            ]],
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch('/backend/Customer/save');
        $jsonBody = $this->View()->getAssign();

        static::assertTrue($this->View()->success);
        static::assertEquals($debit->getId(), $jsonBody['data']['paymentId']);

        $dummyData = $this->repository->find($this->View()->data['id']);
        static::assertNotNull($dummyData);

        static::assertEquals($debit->getId(), $dummyData->getPaymentId());
        static::assertCount(1, $dummyData->getPaymentData()->toArray());

        $paymentDataArray = $dummyData->getPaymentData()->toArray();
        $paymentData = array_shift($paymentDataArray);
        static::assertInstanceOf(PaymentData::class, $paymentData);
        static::assertEquals('Account Holder Name', $paymentData->getAccountHolder());
        static::assertEquals('1234567890', $paymentData->getAccountNumber());
        static::assertEquals('2345678901', $paymentData->getBankCode());
        static::assertEquals('Bank name', $paymentData->getBankName());
        static::assertEmpty($paymentData->getBic());
        static::assertEmpty($paymentData->getIban());
        static::assertFalse($paymentData->getUseBillingData());

        return $dummyData->getId();
    }

    /**
     * Test create customer with address
     */
    public function testAddCustomerWithAddress(): void
    {
        $debit = $this->manager
            ->getRepository(Payment::class)
            ->findOneBy(['name' => 'debit']);

        $params = [
            'paymentId' => $debit->getId(),
            'email' => 'debit@shopware.de',
            'newPassword' => '222',
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch('/backend/Customer/save');
        $jsonBody = $this->View()->getAssign();

        static::assertTrue($this->View()->success);
        static::assertEquals($debit->getId(), $jsonBody['data']['paymentId']);

        $params = [
            'id' => null,
            'defaultAddress' => '',
            'setDefaultBillingAddress' => true,
            'setDefaultShippingAddress' => true,
            'user_id' => $this->View()->data['id'],
            'company' => 'company',
            'department' => 'department',
            'vatId' => 'vatId',
            'salutation' => 'mr',
            'salutationSnippet' => '',
            'title' => 'title',
            'firstname' => 'firstname',
            'lastname' => 'lastname',
            'street' => 'street',
            'zipcode' => 'zipcode',
            'city' => 'city',
            'additionalAddressLine1' => 'additionalAddressLine1',
            'additionalAddressLine2' => 'additionalAddressLine2',
            'countryId' => 3,
            'stateId' => null,
            'phone' => '',
            'customer' => [],
            'country' => [],
            'state' => [],
        ];

        $this->reset();

        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();

        $this->Request()->setMethod('POST');

        $this->Request()->setPost($params);

        $this->dispatch('/backend/Address/create');

        /** @var Customer $dummyData */
        $dummyData = $this->repository->find($params['user_id']);

        static::assertEquals('firstname', $dummyData->getDefaultBillingAddress()->getFirstname());
        static::assertEquals('lastname', $dummyData->getDefaultBillingAddress()->getLastname());
        static::assertEquals('department', $dummyData->getDefaultBillingAddress()->getDepartment());
        static::assertEquals('vatId', $dummyData->getDefaultBillingAddress()->getVatId());
        static::assertEquals('title', $dummyData->getDefaultBillingAddress()->getTitle());
        static::assertEquals('zipcode', $dummyData->getDefaultBillingAddress()->getZipcode());
        static::assertEquals('city', $dummyData->getDefaultBillingAddress()->getCity());
        static::assertEquals('street', $dummyData->getDefaultBillingAddress()->getStreet());
        static::assertEquals('additionalAddressLine1', $dummyData->getDefaultBillingAddress()->getAdditionalAddressLine1());
        static::assertEquals('additionalAddressLine2', $dummyData->getDefaultBillingAddress()->getAdditionalAddressLine2());

        static::assertEquals('firstname', $dummyData->getDefaultShippingAddress()->getFirstname());
        static::assertEquals('lastname', $dummyData->getDefaultShippingAddress()->getLastname());
        static::assertEquals('department', $dummyData->getDefaultShippingAddress()->getDepartment());
        static::assertEquals('vatId', $dummyData->getDefaultShippingAddress()->getVatId());
        static::assertEquals('title', $dummyData->getDefaultShippingAddress()->getTitle());
        static::assertEquals('zipcode', $dummyData->getDefaultShippingAddress()->getZipcode());
        static::assertEquals('city', $dummyData->getDefaultShippingAddress()->getCity());
        static::assertEquals('street', $dummyData->getDefaultShippingAddress()->getStreet());
        static::assertEquals('additionalAddressLine1', $dummyData->getDefaultShippingAddress()->getAdditionalAddressLine1());
        static::assertEquals('additionalAddressLine2', $dummyData->getDefaultShippingAddress()->getAdditionalAddressLine2());
    }

    /**
     * Test saveAction controller action - Update an existing customer
     */
    #[Depends('testAddCustomerPaymentDataWithDebit')]
    public function testUpdateCustomerPaymentDataWithSepa($dummyDataId): void
    {
        /** @var Customer $dummyData */
        $dummyData = $this->repository->find($dummyDataId);
        $sepa = $this->manager
            ->getRepository(Payment::class)
            ->findOneBy(['name' => 'sepa']);
        $debit = $this->manager
            ->getRepository(Payment::class)
            ->findOneBy(['name' => 'debit']);

        static::assertEquals($debit->getId(), $dummyData->getPaymentId());
        static::assertCount(1, $dummyData->getPaymentData()->toArray());
        static::assertNotNull($dummyData->getChanged());

        $params = [
            'id' => $dummyData->getId(),
            'paymentId' => $sepa->getId(),
            'paymentData' => [[
                'accountHolder' => '',
                'accountNumber' => '',
                'bankCode' => '',
                'bankName' => 'European bank name',
                'bic' => '123bic312',
                'iban' => '456iban654',
                'useBillingData' => true,
            ]],
            'changed' => $dummyData->getChanged()->format('c'),
        ];
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($params);
        $this->dispatch('/backend/Customer/save');
        $jsonBody = $this->View()->getAssign();

        static::assertTrue($this->View()->success);
        static::assertEquals($sepa->getId(), $jsonBody['data']['paymentId']);

        $this->manager->refresh($dummyData);

        static::assertEquals($sepa->getId(), $dummyData->getPaymentId());
        $paymentDataArray = $dummyData->getPaymentData()->toArray();
        static::assertCount(2, $paymentDataArray);

        // Old debit payment data is still there, it's just not used currently
        /** @var PaymentData $paymentData */
        $paymentData = array_shift($paymentDataArray);
        static::assertInstanceOf(PaymentData::class, $paymentData);
        static::assertEquals('Account Holder Name', $paymentData->getAccountHolder());
        static::assertEquals('1234567890', $paymentData->getAccountNumber());
        static::assertEquals('2345678901', $paymentData->getBankCode());
        static::assertEquals('Bank name', $paymentData->getBankName());
        static::assertEmpty($paymentData->getBic());
        static::assertEmpty($paymentData->getIban());
        static::assertFalse($paymentData->getUseBillingData());

        // New SEPA data
        /** @var PaymentData $paymentData */
        $paymentData = array_shift($paymentDataArray);
        static::assertInstanceOf(PaymentData::class, $paymentData);
        static::assertEmpty($paymentData->getAccountHolder());
        static::assertEmpty($paymentData->getAccountNumber());
        static::assertEmpty($paymentData->getBankCode());
        static::assertEquals('European bank name', $paymentData->getBankName());
        static::assertEquals('123bic312', $paymentData->getBic());
        static::assertEquals('456iban654', $paymentData->getIban());
        static::assertTrue($paymentData->getUseBillingData());

        $this->manager->remove($dummyData);
        $this->manager->flush();
    }

    /**
     * The button opens the shop with the one-time link, which signs in as the customer
     */
    public function testPerformOrderAction(): void
    {
        $customer = $this->createDummyCustomer();
        $connection = Shopware()->Container()->get(Connection::class);
        $auth = Shopware()->Container()->get('auth');
        $logins = [];
        $listener = static function (Enlight_Event_EventArgs $args) use (&$logins): void {
            $logins[] = $args->get('user')['id'] ?? null;
        };

        try {
            $connection->update('s_user', ['active' => 1], ['id' => $customer->getId()]);
            $userId = (int) $connection->fetchOne("SELECT id FROM s_core_auth WHERE username = 'demo'");
            $auth->getStorage()->write((object) ['id' => $userId]);
            $location = $this->performOrder((int) $customer->getId());
            static::assertStringContainsString('/loginascustomer?customerId=' . $customer->getId() . '&token=', $location);

            $this->reset();
            Shopware()->Events()->addListener('Shopware_Modules_Admin_Login_Successful', $listener);
            $parts = parse_url($location);
            static::assertIsArray($parts);
            $this->dispatch('/loginascustomer?' . ($parts['query'] ?? ''));
            static::assertSame(302, $this->Response()->getStatusCode());
            static::assertSame($customer->getId(), Shopware()->Session()->offsetGet('sUserId'));
            static::assertEquals([$customer->getId()], $logins);

            // An inactive customer cannot sign in, the shop opens as for a guest
            $connection->update('s_user', ['active' => 0], ['id' => $customer->getId()]);
            static::assertStringNotContainsString('loginascustomer', $this->performOrder((int) $customer->getId()));
        } finally {
            $auth->clearIdentity();
            foreach (['sUserId', 'sUserMail', 'sUserPasswordChangeDate', 'Admin'] as $key) {
                Shopware()->Session()->offsetUnset($key);
            }
            $connection->delete('s_core_optin', ['type' => LoginAsCustomerService::OPTIN_TYPE]);
        }
    }

    /**
     * Tests whether a customer cannot be overwritten by a save request that bases on outdated data. (The customer in the
     * database is newer than that one the request body is based on.)
     */
    public function testSaveCustomerOverwriteProtection(): void
    {
        // Prepare data for the test
        $customer = $this->createDummyCustomer();
        static::assertNotNull($customer->getChanged());

        // Prepare post data for request
        $postData = [
            'id' => $customer->getId(),
            'changed' => $customer->getChanged()->format('c'),
        ];

        // Try to change the entity with the correct timestamp. This should work
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($postData);
        $this->dispatch('backend/Customer/save');
        static::assertTrue($this->View()->success);

        // Now use an outdated timestamp. The controller should detect this and fail.
        $postData['changed'] = '2008-08-07 18:11:31';
        $this->Request()->setMethod('POST');
        $this->Request()->setPost($postData);
        $this->dispatch('backend/Customer/save');
        static::assertFalse($this->View()->success);
    }

    /**
     * SW-6667 Tests if the customer has an id to check if lazy loading was fetching the data
     */
    public function testCustomerId(): void
    {
        $dummy = $this->createDummyCustomer();

        $customer = Shopware()->Models()->find(Customer::class, $dummy->getId());

        static::assertInstanceOf(Customer::class, $customer);
        static::assertEquals('1', $customer->getGroup()->getId());
    }

    private function createDummyCustomer(): Customer
    {
        $dummyData = new Customer();
        $dummyData->setEmail('test@phpunit.org');
        $dummyData->setGroup($this->manager->find(Group::class, 1));
        $this->manager->persist($dummyData);
        $this->manager->flush();

        $address = new Address();
        $address->fromArray([
            'firstname' => 'test',
            'lastname' => 'test',
            'zipcode' => 'test',
            'city' => 'test',
            'customer' => $dummyData,
            'country' => $this->manager->find(Country::class, 2),
        ]);
        $this->manager->persist($address);
        $this->manager->flush();

        $dummyData->setDefaultBillingAddress($address);

        $this->manager->persist($dummyData);
        $this->manager->flush();

        return $dummyData;
    }

    private function performOrder(int $customerId): string
    {
        $this->reset();
        Shopware()->Plugins()->Backend()->Auth()->setNoAuth();
        Shopware()->Plugins()->Backend()->Auth()->setNoAcl();
        $this->Request()->setMethod('POST');
        $this->Request()->setPost(['id' => $customerId]);
        $this->dispatch('backend/Customer/performOrder');
        $location = $this->Response()->getHeader('Location');
        static::assertIsString($location);
        static::assertNotSame('', $location);

        return $location;
    }
}
