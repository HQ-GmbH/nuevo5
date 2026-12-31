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

use Doctrine\Common\Collections\ArrayCollection;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Payment\PaymentMethodInput;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Backend\InvalidRecordException;
use Nuevo5\Components\Backend\RecordLookup;
use Nuevo5\Components\Model\FieldNames;
use Shopware\Models\Country\Country;
use Shopware\Models\Payment\Payment;
use Shopware\Models\Plugin\Plugin;
use Shopware\Models\Shop\Shop;

class Shopware_Controllers_Backend_Payment extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * @var Shopware\Models\Payment\Repository
     */
    protected $repository;

    /**
     * @var \Shopware\Models\Country\Repository
     */
    protected $countryRepository;

    /**
     * Disable template engine for all actions
     */
    public function preDispatch()
    {
        if (!\in_array($this->Request()->getActionName(), ['index', 'load'])) {
            $this->Front()->Plugins()->Json()->setRenderer(true);
        }
    }

    public function initAcl()
    {
        $this->addAclPermission('getPayments', 'read', "You're not allowed to see the payments.");
        $this->addAclPermission('createPayments', 'create', "You're not allowed to create a payment.");
        $this->addAclPermission('updatePayments', 'update', "You're not allowed to update the payment.");
        $this->addAclPermission('deletePayment', 'delete', "You're not allowed to delete the payment.");
        $this->addAclPermissions('read', ['getCountries']);
    }

    /**
     * Main-Method to get all payments and its countries and subshops
     * The data is additionally formatted, so additional-information are also given
     */
    public function getPaymentsAction()
    {
        $this->repository = $this->get('models')->getRepository(Payment::class);

        $query = $this->repository->getListQuery(null, [
            ['property' => 'payment.active', 'direction' => 'DESC'],
            ['property' => 'payment.position'],
        ]);
        $results = $query->getArrayResult();

        // Translate payments
        // The standard $translationComponent->translatePayments can not be used here since the
        // description may not be overridden. The field is edible and if the translation is
        // shown in the edit field, there is a high chance of a user saving the translation as description.
        $translator = $this->get(\Shopware_Components_Translation::class)->getObjectTranslator('config_payment');
        $results = array_map(function ($payment) use ($translator) {
            return $translator->translateObjectProperty($payment, 'description', 'translatedDescription', $payment['description']);
        }, $results);

        $results = $this->formatResult($results);

        $this->View()->assign(['success' => true, 'data' => $results]);
    }

    /**
     * Function to get all inactive and active countries
     */
    public function getCountriesAction()
    {
        $result = $this->getCountryRepository()
            ->getCountriesQuery(null, $this->Request()->getParam('sort', []))
            ->getArrayResult();
        $this->View()->assign(['success' => true, 'data' => $result]);
    }

    /**
     * Function to create a new payment
     */
    public function createPaymentsAction()
    {
        try {
            $records = new RecordLookup($this->get('models'));
            $params = FieldNames::canonical(Payment::class, $this->Request()->getParams());
            unset($params['action']);
            $records->assertPlainFields(Payment::class, $params);
            $this->assertTechnicalFields($params, null);
            if (trim((string) ($params['name'] ?? '')) === '') {
                throw new InvalidRecordException('name_required', 'Please enter a name.');
            }
            $this->assertNameIsFree($params['name'], null);
            $records->assertReference(Plugin::class, $params['pluginId'] ?? null, null, 'unknown_plugin', 'The plugin does not exist.');
            if (empty($params['source'])) {
                $params['source'] = null;
            }
            foreach (['surcharge', 'debitPercent'] as $field) {
                if (isset($params[$field])) {
                    $params[$field] = str_replace(',', '.', (string) $params[$field]);
                }
            }
            $params['countries'] = $this->findCountries($records, $params['countries'] ?? null);
            $params['shops'] = $this->findShops($records, $params['shops'] ?? null);
            if (isset($params['surchargeString'])) {
                $this->assertSurchargesFit((string) $params['surchargeString']);
            }

            $paymentModel = new Payment();
            $paymentModel->fromArray($params);

            $this->get('models')->persist($paymentModel);
            $this->get('models')->flush();

            $params['id'] = $paymentModel->getId();
            $this->View()->assign(['success' => true, 'data' => $params]);
        } catch (Throwable $e) {
            $this->assignError($e);
        }
    }

    /**
     * Function to update a payment with its countries, shops and surcharges
     * The mapping for the mapping-tables is automatically created
     */
    public function updatePaymentsAction()
    {
        try {
            $records = new RecordLookup($this->get('models'));
            $payment = $this->findPayment($records, $this->Request()->getParam('id'));
            $action = $payment->getAction();
            $data = FieldNames::canonical(Payment::class, $this->Request()->getParams());
            $records->assertPlainFields(Payment::class, $data);
            $this->assertTechnicalFields($data, $payment);
            if (isset($data['name'])) {
                $this->assertNameIsFree($data['name'], $payment);
            }
            $records->assertReference(Plugin::class, $data['pluginId'] ?? null, $payment->getPluginId(), 'unknown_plugin', 'The plugin does not exist.');
            $data['surcharge'] = str_replace(',', '.', (string) ($data['surcharge'] ?? ''));
            $data['debitPercent'] = str_replace(',', '.', (string) ($data['debitPercent'] ?? ''));

            // An empty list removes the assignments, without the field they stay
            $countries = $this->findCountries($records, $data['countries'] ?? null);
            if (isset($data['countries'])) {
                $data['countries'] = $countries === [] ? [] : new ArrayCollection($countries);
            }
            $shops = $this->findShops($records, $data['shops'] ?? null);
            if (isset($data['shops'])) {
                $data['shops'] = $shops === [] ? [] : new ArrayCollection($shops);
            }
            $data['surchargeString'] = $this->filterSurchargeString((string) ($data['surchargeString'] ?? ''), $countries);
            $this->assertSurchargesFit($data['surchargeString']);

            $payment->fromArray($data);

            // A default parameter "action" is sent
            // To prevent "updatePayment" written into the database
            if (empty($action)) {
                $payment->setAction('');
            } else {
                $payment->setAction($action);
            }

            // ExtJS transforms null to 0
            if ($payment->getSource() == 0) {
                $payment->setSource(null);
            }
            if ($payment->getPluginId() == 0) {
                $payment->setPluginId(null);
            }

            $this->get('models')->persist($payment);
            $this->get('models')->flush();

            if (!empty($data['active'])) {
                $data['iconCls'] = 'sprite-tick';
            } else {
                $data['iconCls'] = 'sprite-cross';
            }

            $this->View()->assign(['success' => true, 'data' => $data]);
        } catch (Throwable $e) {
            $this->assignError($e);
        }
    }

    public function deletePaymentAction()
    {
        if (!$this->Request()->isPost()) {
            $this->View()->assign(['success' => false, 'errorMsg' => 'Empty Post Request']);

            return;
        }
        try {
            $model = $this->findPayment(new RecordLookup($this->get('models')), $this->Request()->get('id'));
            if ($model->getSource() != 1) {
                $this->View()->assign(['success' => false, 'errorMsg' => 'Default payments can not be deleted']);

                return;
            }
            $this->get('dbal_connection')->transactional(function () use ($model): void {
                // Orders and customers need their payment method; the same check as in the new backend
                $this->get(UsageCheck::class)->assertDeletable('payment-method', (int) $model->getId(), true);
                $this->get('models')->remove($model);
                $this->get('models')->flush();
            });
            $this->View()->assign(['success' => true]);
        } catch (ProblemException) {
            $this->assignError(new InvalidRecordException('payment_in_use', 'Orders or customers use the payment method. Deactivate it instead.'));
        } catch (Throwable $e) {
            $this->assignError($e);
        }
    }

    private function findPayment(RecordLookup $records, mixed $id): Payment
    {
        return $records->get(Payment::class, $id, 'unknown_payment', 'The payment method does not exist.');
    }

    /**
     * @return list<Country>
     */
    private function findCountries(RecordLookup $records, mixed $rows): array
    {
        return $records->all(Country::class, $rows, 'unknown_country', 'A selected country does not exist.');
    }

    /**
     * @return list<Shop>
     */
    private function findShops(RecordLookup $records, mixed $rows): array
    {
        return $records->all(Shop::class, $rows, 'unknown_shop', 'A selected shop does not exist.');
    }

    /**
     * The column holds 255 characters; cut off, the last countries would lose their surcharge.
     */
    private function assertSurchargesFit(string $surcharges): void
    {
        if (mb_strlen($surcharges) > 255) {
            throw new InvalidRecordException('too_many_surcharges', 'There are too many country surcharges. Remove some of them.');
        }
    }

    /**
     * Technical fields have a fixed format. Values that stay as they are stored are kept, so existing payment methods
     * stay savable.
     *
     * @param array<array-key, mixed> $data
     * @param Payment|null            $payment the stored payment, null for a new one
     */
    private function assertTechnicalFields(array $data, ?Payment $payment): void
    {
        $stored = [
            'class' => $payment?->getClass(),
            'template' => $payment?->getTemplate(),
            'table' => $payment?->getTable(),
            'embedIFrame' => $payment?->getEmbedIFrame(),
        ];
        foreach ($stored as $field => $before) {
            $value = (string) ($data[$field] ?? '');
            if ($value === (string) $before || PaymentMethodInput::isAllowed($field, $value)) {
                continue;
            }
            // Payment modules may also show a page of their provider in the frame
            if ($field === 'embedIFrame' && mb_strlen($value) <= 255 && preg_match('#^https?://[^\s<>"\'\\\\]+$#Di', $value) === 1) {
                continue;
            }
            throw new InvalidRecordException('invalid_values', 'The values are not valid.');
        }
    }

    /**
     * @param Payment|null $payment the payment that gets the name, null for a new one
     */
    private function assertNameIsFree(mixed $name, ?Payment $payment): void
    {
        foreach ($this->get('models')->getRepository(Payment::class)->findBy(['name' => $name]) as $existing) {
            if ($existing !== $payment) {
                throw new InvalidRecordException('name_in_use', 'The name is already in use.');
            }
        }
    }

    /**
     * Unexpected errors go to the log; the user gets a general message.
     */
    private function assignError(Throwable $error): void
    {
        $namespace = $this->get('snippets')->getNamespace('backend/payment/payment');
        if ($error instanceof InvalidRecordException) {
            $message = $namespace->get($error->snippet, $error->getMessage());
        } else {
            $this->get('corelogger')->error($error->getMessage(), ['exception' => $error]);
            // Nothing that is still pending may be saved later in this request
            $this->get('models')->clear();
            $message = $namespace->get('not_saved', 'The change could not be saved. Details are in the log.');
        }
        $this->View()->assign(['success' => false, 'errorMsg' => $message]);
    }

    /**
     * Internal helper function to get access to the country repository.
     *
     * @return \Shopware\Models\Country\Repository
     */
    private function getCountryRepository()
    {
        if ($this->countryRepository === null) {
            $this->countryRepository = $this->get('models')->getRepository(Country::class);
        }

        return $this->countryRepository;
    }

    /**
     * Helper method to
     * - set the correct icon
     * - match the surcharges to the countries
     *
     * @param array $results
     *
     * @return array
     */
    private function formatResult($results)
    {
        $surchargeCollection = [];
        foreach ($results as &$result) {
            if ($result['active'] == 1) {
                $result['iconCls'] = 'sprite-tick-small';
            } else {
                $result['iconCls'] = 'sprite-cross-small';
            }
            $result['text'] = $result['translatedDescription'];
            $result['leaf'] = true;

            // Matches the surcharges with the countries
            if (!empty($result['surchargeString'])) {
                $surchargeString = $result['surchargeString'];
                $surcharges = explode(';', $surchargeString);
                $specificSurcharges = [];
                foreach ($surcharges as $surcharge) {
                    $specificSurcharges[] = explode(':', $surcharge);
                }
                $surchargeCollection[$result['name']] = $specificSurcharges;
            }
            if (empty($surchargeCollection[$result['name']])) {
                $surchargeCollection[$result['name']] = [];
            }
            foreach ($result['countries'] as &$country) {
                foreach ($surchargeCollection[$result['name']] as $singleSurcharge) {
                    if ($country['iso'] == $singleSurcharge[0]) {
                        $country['surcharge'] = $singleSurcharge[1];
                    }
                }
            }
        }

        return $results;
    }

    /**
     * @param string                             $surchargeString
     * @param \Shopware\Models\Country\Country[] $countries
     *
     * @return string
     */
    private function filterSurchargeString($surchargeString, $countries)
    {
        $buffer = [];
        $surcharges = explode(';', $surchargeString);
        $isoCodes = [];

        foreach ($countries as $country) {
            $isoCodes[] = $country->getIso();
        }

        foreach ($surcharges as $surcharge) {
            $keys = explode(':', $surcharge);
            if (\in_array($keys[0], $isoCodes)) {
                $buffer[] = $surcharge;
            }
        }

        return implode(';', $buffer);
    }
}
