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
use DateTime;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Bundle\AccountBundle\Constraint\CustomerEmail;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\ValidationException;
use Shopware\Components\Api\Resource\Customer as CustomerResource;
use Shopware\Components\NumberRangeIncrementerInterface;
use Shopware\Components\Validator\EmailValidatorInterface;
use Shopware\Models\Shop\Locale;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\Choice;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Throwable;

/**
 * Customer detail (step C3a2, docs/BACKEND-ARCHITEKTUR.md): reading, changing and creating a customer with the
 * fields of the detail window of the Ext JS backend (Shopware_Controllers_Backend_Customer), the key figures of
 * the side panel, the customer streams and the free text fields of s_user_attributes.
 *
 * Saving goes through the customer resource of the REST API, which checks the customer (CustomerValidator: name,
 * salutation, e-mail address) and its default addresses on the server; the Ext JS backend only checked in the
 * browser. Like the Ext JS backend: protection against overwriting changes of others (field "changed"), setting
 * the first login when an account is activated, customer number from the number range if the shop manages them.
 *
 * Privileges of the resource "customer": "detail" to read, "update" to change, "create" to create.
 */
final class CustomerDetailController
{
    public const ATTRIBUTE_TABLE = 's_user_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    /**
     * Fields of the address of a new customer and their maximum length (columns of s_user_addresses).
     */
    private const ADDRESS_TEXT = [
        'salutation' => 30, 'title' => 100, 'company' => 255, 'department' => 35, 'vatId' => 50,
        'firstname' => 50, 'lastname' => 60, 'street' => 255, 'additionalAddressLine1' => 255,
        'additionalAddressLine2' => 255, 'zipcode' => 50, 'city' => 70, 'phone' => 40,
    ];

    /**
     * @param Closure(): CustomerResource $customers
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly Closure $customers,
        private readonly AttributeForm $attributeForm,
        private readonly Shopware_Components_Config $config,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly EmailValidatorInterface $emailValidator,
        private readonly NumberRangeIncrementerInterface $numberIncrementer,
    ) {
    }

    /**
     * Choices and settings for the customer form.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customers/form-options', methods: ['GET'], name: 'customers.form_options', acl: 'customer:read')]
    public function formOptions(Request $request, AdminApiContext $context): array
    {
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
        }
        $salutationSnippets = $this->snippets->getNamespace('frontend/salutation');
        $salutations = [];
        foreach (self::salutationKeys($this->config) as $key) {
            $label = $salutationSnippets->get($key);
            $salutations[] = ['value' => $key, 'label' => \is_string($label) && $label !== '' ? $label : $key];
        }

        $states = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, countryID, name, active FROM s_core_countries_states ORDER BY position, name, id') as $row) {
            $states[(int) $row['countryID']][] = ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'active' => (int) $row['active'] === 1];
        }

        return [
            'customerGroups' => array_map(
                static fn (array $row): array => ['key' => (string) $row['groupkey'], 'name' => (string) $row['description']],
                $this->connection->fetchAllAssociative('SELECT groupkey, description FROM s_core_customergroups ORDER BY description, id')
            ),
            'shops' => array_map(
                static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'active' => (int) $row['active'] === 1],
                $this->connection->fetchAllAssociative('SELECT id, name, active FROM s_core_shops ORDER BY position, name, id')
            ),
            'countries' => array_map(
                static fn (array $row): array => [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['name'],
                    'active' => (int) $row['active'] === 1,
                    'stateRequired' => (int) $row['force_state_in_registration'] === 1,
                    'states' => $states[(int) $row['id']] ?? [],
                ],
                $this->connection->fetchAllAssociative('SELECT id, countryname AS name, active, force_state_in_registration FROM s_core_countries ORDER BY active DESC, position, countryname, id')
            ),
            'salutations' => $salutations,
            'settings' => [
                'salutationRequired' => (bool) $this->config->get('shopsalutationrequired'),
                'managedNumbers' => (bool) $this->config->get('shopwareManagedCustomerNumbers'),
                'minPasswordLength' => self::minPasswordLength($this->config),
                'showPhone' => (bool) $this->config->get('showphonenumberfield'),
                'phoneRequired' => (bool) $this->config->get('showphonenumberfield') && (bool) $this->config->get('requirePhoneField'),
                'showAdditionalAddressLine1' => (bool) $this->config->get('showAdditionAddressLine1'),
                'additionalAddressLine1Required' => (bool) $this->config->get('showAdditionAddressLine1') && (bool) $this->config->get('requireAdditionAddressLine1'),
                'showAdditionalAddressLine2' => (bool) $this->config->get('showAdditionAddressLine2'),
                'additionalAddressLine2Required' => (bool) $this->config->get('showAdditionAddressLine2') && (bool) $this->config->get('requireAdditionAddressLine2'),
            ],
            'attributes' => $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $locale),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customers/{id}', methods: ['GET'], name: 'customers.detail', acl: 'customer:detail', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Changes a customer. Only the fields sent are changed. "changed" must be the value of the last read; if the
     * customer was saved in the meantime, the answer is 409 unless "force" is true ("Overwrite changes?" in the Ext
     * JS backend).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/customers/{id}', methods: ['PUT'], name: 'customers.update', acl: 'customer:update', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $body = JsonBody::decode($request);
        $current = $this->connection->fetchAssociative('SELECT customernumber, changed, paymentID, active, firstlogin FROM s_user WHERE id = ?', [$id]);
        if ($current === false) {
            throw ProblemException::notFound('Unknown customer.');
        }

        if (!\array_key_exists('changed', $body) || ($body['changed'] !== null && !\is_string($body['changed']))) {
            throw ProblemException::badRequest('"changed" is required: the value of the last read, or null.');
        }
        $force = $body['force'] ?? false;
        if (!\is_bool($force)) {
            throw ProblemException::badRequest('"force" must be true or false.');
        }
        $stored = self::dateTime($current['changed']);
        if (!$force && $stored !== null && $stored !== $body['changed']) {
            throw new ProblemException(409, 'Conflict', 'The customer was changed in the meantime.', 'about:blank', [], null, ['code' => 'changed', 'changed' => $stored]);
        }
        unset($body['changed'], $body['force']);

        $managedNumbers = (bool) $this->config->get('shopwareManagedCustomerNumbers');
        $checked = $this->check($body, $id, false, $managedNumbers ? (string) $current['customernumber'] : null);

        $params = $checked['customer'];
        $params['paymentId'] = (int) $current['paymentID'];
        $activates = ($params['active'] ?? (bool) $current['active']) === true;
        if ($activates && self::dateTime($current['firstlogin']) === null) {
            // Completes a double opt-in registration, as in the Ext JS backend
            $params['firstLogin'] = new DateTime();
        }

        $this->connection->beginTransaction();
        try {
            $this->save(static function (CustomerResource $resource) use ($id, $params) {
                if (isset($params['languageShopId'])) {
                    // Sets the shop of the customer to the main shop of the language shop, as in the Ext JS backend
                    $params['languageSubShop'] = $resource->getManager()->find(Shop::class, $params['languageShopId']);
                    unset($params['languageShopId']);
                }

                return $resource->update($id, $params);
            }, 'defaultAddress.');
            $this->afterSave($id, $checked['attributes'], $managedNumbers);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return $this->load($id, $context);
    }

    /**
     * Creates a customer account with its first address, which becomes the default billing and shipping address.
     * No e-mail is sent, as in the Ext JS backend. Answers 201 with the customer as GET /customers/{id}.
     */
    #[AdminRoute(path: '/customers', methods: ['POST'], name: 'customers.create', acl: 'customer:create')]
    public function create(Request $request, AdminApiContext $context): Response
    {
        $body = JsonBody::decode($request);
        $managedNumbers = (bool) $this->config->get('shopwareManagedCustomerNumbers');
        $checked = $this->check($body, null, true, $managedNumbers ? '' : null);

        $params = $checked['customer'];
        $active = $params['active'] ?? true;
        unset($params['active']);
        $params['shopId'] = $params['languageShopId'];
        unset($params['languageShopId']);
        $params['billing'] = $checked['address'];
        $params['shipping'] = null;
        $params['sendOptinMail'] = false;

        $this->connection->beginTransaction();
        try {
            $customer = $this->save(static fn (CustomerResource $resource) => $resource->create($params), 'billingAddress.');
            $id = (int) $customer->getId();
            if (!$active) {
                $this->connection->executeStatement('UPDATE s_user SET active = 0 WHERE id = ?', [$id]);
            }
            $this->afterSave($id, $checked['attributes'], $managedNumbers);
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            throw $exception;
        }

        return ResponseFactory::json($this->load($id, $context), 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT u.id, u.customernumber, u.email, u.active, u.accountmode, u.customergroup, u.language, u.subshopID,
                    u.salutation, u.title, u.firstname, u.lastname, u.birthday, u.internalcomment, u.newsletter,
                    u.lockeduntil, u.firstlogin, u.lastlogin, u.changed, u.default_billing_address_id,
                    u.default_shipping_address_id, ls.name AS language_shop, s.name AS shop, l.language AS language,
                    NOW() AS now
             FROM s_user u
             LEFT JOIN s_core_shops ls ON ls.id = u.language
             LEFT JOIN s_core_shops s ON s.id = u.subshopID
             LEFT JOIN s_core_locales l ON l.id = ls.locale_id
             WHERE u.id = ?',
            [$id]
        );
        if ($row === false) {
            throw ProblemException::notFound('Unknown customer.');
        }

        // Key figures of the side panel "Further information": orders except cancelled (-1) and status 4, and the
        // amount of orders with payment status 16 ("payment failure"), like Customer\Repository::getCustomerDetailQueryBuilder
        $orders = $this->connection->fetchAssociative(
            'SELECT COUNT(*) AS count, SUM(invoice_amount) AS amount FROM s_order WHERE userID = ? AND status NOT IN (-1, 4)',
            [$id]
        ) ?: ['count' => 0, 'amount' => null];
        $failed = $this->connection->fetchOne('SELECT SUM(invoice_amount) FROM s_order WHERE userID = ? AND cleared = 16', [$id]);

        $lockedUntil = self::dateTime($row['lockeduntil']);
        if ($lockedUntil !== null && $lockedUntil <= (string) $row['now']) {
            $lockedUntil = null;
        }

        $attributes = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, $context->getIdentity()->locale ?? null)['fields'];

        return [
            'id' => (int) $row['id'],
            'number' => (string) $row['customernumber'],
            'email' => (string) $row['email'],
            'active' => (int) $row['active'] === 1,
            'guest' => (int) $row['accountmode'] === 1,
            'customerGroupKey' => (string) $row['customergroup'],
            'languageShopId' => (int) $row['language'],
            'languageShop' => $row['language_shop'] !== null ? (string) $row['language_shop'] : null,
            'shopId' => (int) $row['subshopID'],
            'shop' => $row['shop'] !== null ? (string) $row['shop'] : null,
            'language' => $row['language'] !== null ? (string) $row['language'] : null,
            'salutation' => (string) $row['salutation'],
            'title' => $row['title'] !== null ? (string) $row['title'] : null,
            'firstname' => (string) $row['firstname'],
            'lastname' => (string) $row['lastname'],
            'birthday' => self::date($row['birthday']),
            'internalComment' => (string) $row['internalcomment'],
            'newsletter' => (int) $row['newsletter'] === 1,
            'lockedUntil' => self::iso($lockedUntil),
            'firstLogin' => self::iso(self::dateTime($row['firstlogin'])),
            'lastLogin' => self::iso(self::dateTime($row['lastlogin'])),
            'changed' => self::dateTime($row['changed']),
            'stats' => [
                'orderCount' => (int) $orders['count'],
                'amount' => round((float) $orders['amount'], 2),
                'paymentFailureAmount' => round((float) $failed, 2),
            ],
            'streams' => array_map(
                static fn (array $stream): array => ['id' => (int) $stream['id'], 'name' => (string) $stream['name']],
                $this->connection->fetchAllAssociative(
                    'SELECT s.id, s.name FROM s_customer_streams_mapping m INNER JOIN s_customer_streams s ON s.id = m.stream_id WHERE m.customer_id = ? ORDER BY s.name, s.id',
                    [$id]
                )
            ),
            'defaultBillingAddress' => $this->address((int) $row['default_billing_address_id']),
            'defaultShippingAddress' => $this->address((int) $row['default_shipping_address_id']),
            'attributes' => $this->attributeForm->values(self::ATTRIBUTE_TABLE, $id, $attributes),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function address(int $id): ?array
    {
        if ($id === 0) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT a.id, a.company, a.department, a.salutation, a.title, a.firstname, a.lastname, a.street,
                    a.additional_address_line1, a.additional_address_line2, a.zipcode, a.city, a.phone, a.ustid,
                    c.countryname AS country, st.name AS state
             FROM s_user_addresses a
             LEFT JOIN s_core_countries c ON c.id = a.country_id
             LEFT JOIN s_core_countries_states st ON st.id = a.state_id
             WHERE a.id = ?',
            [$id]
        );
        if ($row === false) {
            return null;
        }
        $text = static fn (mixed $value): ?string => \is_string($value) && $value !== '' ? $value : null;

        return [
            'id' => (int) $row['id'],
            'company' => $text($row['company']),
            'department' => $text($row['department']),
            'salutation' => $text($row['salutation']),
            'title' => $text($row['title']),
            'firstname' => (string) $row['firstname'],
            'lastname' => (string) $row['lastname'],
            'street' => $text($row['street']),
            'additionalAddressLine1' => $text($row['additional_address_line1']),
            'additionalAddressLine2' => $text($row['additional_address_line2']),
            'zipcode' => $text($row['zipcode']),
            'city' => $text($row['city']),
            'state' => $text($row['state']),
            'country' => $text($row['country']),
            'phone' => $text($row['phone']),
            'vatId' => $text($row['ustid']),
        ];
    }

    /**
     * Checks the request body. Returns the parameters for the customer resource, the free text values and, when
     * creating, the address.
     *
     * @param array<string, mixed> $body
     * @param string|null          $lockedNumber the stored number if the shop manages customer numbers ("" when creating)
     *
     * @return array{customer: array<string, mixed>, attributes: array<string, mixed>, address: array<string, mixed>}
     */
    private function check(array $body, ?int $id, bool $creating, ?string $lockedNumber): array
    {
        $errors = [];
        $customer = [];
        $required = $creating ? ['email', 'customerGroupKey', 'languageShopId', 'firstname', 'lastname', 'newPassword', 'billingAddress'] : [];
        if ($creating && $this->config->get('shopsalutationrequired')) {
            $required[] = 'salutation';
        }
        foreach ($required as $name) {
            if (!\array_key_exists($name, $body)) {
                $errors[] = ['field' => $name, 'code' => 'required'];
            }
        }

        $known = ['email', 'active', 'customerGroupKey', 'languageShopId', 'number', 'salutation', 'title', 'firstname', 'lastname', 'birthday', 'internalComment', 'newPassword', 'attributes'];
        if ($creating) {
            $known[] = 'billingAddress';
        }
        foreach (array_keys($body) as $name) {
            if (!\in_array($name, $known, true)) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            }
        }

        $text = function (string $name, int $maxLength, bool $notBlank) use ($body, &$errors): ?string {
            $value = $body[$name];
            if ($value === null && !$notBlank) {
                return '';
            }
            if (!\is_string($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];

                return null;
            }
            $value = trim($value);
            if ($notBlank && $value === '') {
                $errors[] = ['field' => $name, 'code' => 'required'];

                return null;
            }
            if (mb_strlen($value) > $maxLength) {
                $errors[] = ['field' => $name, 'code' => 'length'];

                return null;
            }

            return $value;
        };

        if (\array_key_exists('email', $body) && ($email = $text('email', 70, true)) !== null) {
            if (!$this->emailValidator->isValid($email)) {
                $errors[] = ['field' => 'email', 'code' => 'format'];
            } else {
                $customer['email'] = $email;
            }
        }
        if (\array_key_exists('active', $body)) {
            if (\is_bool($body['active'])) {
                $customer['active'] = $body['active'];
            } else {
                $errors[] = ['field' => 'active', 'code' => 'type'];
            }
        }
        if (\array_key_exists('customerGroupKey', $body)) {
            $key = $body['customerGroupKey'];
            if (!\is_string($key) || $this->connection->fetchOne('SELECT 1 FROM s_core_customergroups WHERE groupkey = ?', [$key]) === false) {
                $errors[] = ['field' => 'customerGroupKey', 'code' => 'option'];
            } else {
                $customer['groupKey'] = $key;
            }
        }
        if (\array_key_exists('languageShopId', $body)) {
            $shopId = $body['languageShopId'];
            if (!\is_int($shopId) || $this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ? AND active = 1', [$shopId]) === false) {
                $errors[] = ['field' => 'languageShopId', 'code' => 'option'];
            } else {
                $customer['languageShopId'] = $shopId;
            }
        }
        if (\array_key_exists('number', $body) && ($number = $text('number', 30, false)) !== null) {
            if ($lockedNumber !== null && $number !== $lockedNumber) {
                // The shop assigns numbers from the number range; the field is read-only, as in the Ext JS backend
                $errors[] = ['field' => 'number', 'code' => 'readOnly'];
            } elseif ($lockedNumber === null) {
                $customer['number'] = $number;
            }
        }
        if (\array_key_exists('salutation', $body)) {
            $salutation = $body['salutation'];
            $choices = self::salutationKeys($this->config);
            if (!\is_string($salutation) || ($salutation !== '' && !\in_array($salutation, $choices, true))) {
                $errors[] = ['field' => 'salutation', 'code' => 'option'];
            } elseif ($salutation === '' && $this->config->get('shopsalutationrequired')) {
                $errors[] = ['field' => 'salutation', 'code' => 'required'];
            } else {
                $customer['salutation'] = $salutation;
            }
        }
        foreach (['title' => [100, false], 'firstname' => [255, true], 'lastname' => [255, true], 'internalComment' => [65535, false]] as $name => [$maxLength, $notBlank]) {
            if (\array_key_exists($name, $body) && ($value = $text($name, $maxLength, $notBlank)) !== null) {
                $customer[$name] = $value;
            }
        }
        if (\array_key_exists('birthday', $body)) {
            $birthday = $body['birthday'];
            if ($birthday === null) {
                $customer['birthday'] = null;
            } elseif (!\is_string($birthday) || !self::isDate($birthday) || $birthday > date('Y-m-d')) {
                $errors[] = ['field' => 'birthday', 'code' => 'type'];
            } else {
                $customer['birthday'] = $birthday;
            }
        }
        if (\array_key_exists('newPassword', $body) && $body['newPassword'] !== null && $body['newPassword'] !== '') {
            $password = $body['newPassword'];
            if (!\is_string($password)) {
                $errors[] = ['field' => 'newPassword', 'code' => 'type'];
            } elseif (mb_strlen($password) < self::minPasswordLength($this->config)) {
                $errors[] = ['field' => 'newPassword', 'code' => 'length'];
            } elseif (\strlen($password) > 1024) {
                $errors[] = ['field' => 'newPassword', 'code' => 'length'];
            } else {
                $customer['password'] = $password;
            }
        } elseif ($creating && \array_key_exists('newPassword', $body)) {
            $errors[] = ['field' => 'newPassword', 'code' => 'required'];
        }

        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $fields = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $result = $this->attributeForm->validate($fields, $body['attributes']);
            $attributes = $result['values'];
            array_push($errors, ...$result['errors']);
        }

        $address = [];
        if ($creating && \array_key_exists('billingAddress', $body)) {
            $address = $this->checkAddress($body['billingAddress'], $errors);
        }

        // E-mail addresses are unique among accounts (not guests), per shop if the shop has its own customers;
        // the customer resource checks this again
        if (isset($customer['email']) && $this->emailTaken($customer['email'], $id, $customer['languageShopId'] ?? null)) {
            $errors[] = ['field' => 'email', 'code' => 'taken'];
        }

        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return ['customer' => $customer, 'attributes' => $attributes, 'address' => $address];
    }

    /**
     * Address of a new customer, with the rules of the AddressValidator of the shop.
     *
     * @param list<array{field: string, code: string}> $errors
     *
     * @return array<string, mixed>
     */
    private function checkAddress(mixed $input, array &$errors): array
    {
        if (!\is_array($input) || ($input !== [] && array_is_list($input))) {
            $errors[] = ['field' => 'billingAddress', 'code' => 'type'];

            return [];
        }
        $required = ['firstname', 'lastname', 'street', 'zipcode', 'city'];
        if ($this->config->get('shopsalutationrequired')) {
            $required[] = 'salutation';
        }
        if ($this->config->get('showphonenumberfield') && $this->config->get('requirePhoneField')) {
            $required[] = 'phone';
        }
        foreach ([1, 2] as $line) {
            if ($this->config->get('showAdditionAddressLine' . $line) && $this->config->get('requireAdditionAddressLine' . $line)) {
                $required[] = 'additionalAddressLine' . $line;
            }
        }

        $address = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            if ($name === 'countryId' || $name === 'stateId') {
                continue;
            }
            if (!isset(self::ADDRESS_TEXT[$name])) {
                $errors[] = ['field' => 'billingAddress.' . $name, 'code' => 'unknown'];
                continue;
            }
            if ($value !== null && !\is_string($value)) {
                $errors[] = ['field' => 'billingAddress.' . $name, 'code' => 'type'];
                continue;
            }
            $value = trim((string) $value);
            if (mb_strlen($value) > self::ADDRESS_TEXT[$name]) {
                $errors[] = ['field' => 'billingAddress.' . $name, 'code' => 'length'];
                continue;
            }
            $address[$name] = $value;
        }
        foreach ($required as $name) {
            if (($address[$name] ?? '') === '' && !\in_array(['field' => 'billingAddress.' . $name, 'code' => 'length'], $errors, true)) {
                $errors[] = ['field' => 'billingAddress.' . $name, 'code' => 'required'];
            }
        }
        if (($address['salutation'] ?? '') !== '' && !\in_array($address['salutation'], self::salutationKeys($this->config), true)) {
            $errors[] = ['field' => 'billingAddress.salutation', 'code' => 'option'];
        }

        $countryId = $input['countryId'] ?? null;
        $country = \is_int($countryId)
            ? $this->connection->fetchAssociative('SELECT id, force_state_in_registration FROM s_core_countries WHERE id = ?', [$countryId])
            : false;
        if ($country === false) {
            $errors[] = ['field' => 'billingAddress.countryId', 'code' => $countryId === null ? 'required' : 'option'];
        } else {
            $address['country'] = (int) $country['id'];
            $stateId = $input['stateId'] ?? null;
            if ($stateId !== null) {
                if (!\is_int($stateId) || $this->connection->fetchOne('SELECT 1 FROM s_core_countries_states WHERE id = ? AND countryID = ?', [$stateId, $country['id']]) === false) {
                    $errors[] = ['field' => 'billingAddress.stateId', 'code' => 'option'];
                } else {
                    $address['state'] = $stateId;
                }
            } elseif ((int) $country['force_state_in_registration'] === 1) {
                $errors[] = ['field' => 'billingAddress.stateId', 'code' => 'required'];
            }
        }

        return $address;
    }

    /**
     * Runs the customer resource and turns its checks into 422 answers.
     *
     * @template T
     *
     * @param Closure(CustomerResource): T $action
     *
     * @return T
     */
    private function save(Closure $action, string $addressPrefix): mixed
    {
        $resource = ($this->customers)();
        try {
            return $action($resource);
        } catch (NotFoundException) {
            throw ProblemException::notFound('Unknown customer.');
        } catch (ValidationException $exception) {
            $resource->getManager()->clear();
            $errors = [];
            foreach ($exception->getViolations() ?? [] as $violation) {
                $errors[] = self::violation($violation, $addressPrefix);
            }
            throw ProblemException::invalidFields($errors !== [] ? $errors : [['field' => '', 'code' => 'invalid']]);
        } catch (CustomValidationException $exception) {
            $resource->getManager()->clear();
            // E.g. "Customer with ID … has no default billing address": data the form cannot fix
            throw new ProblemException(422, 'Unprocessable Content', 'The customer cannot be saved: ' . $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function afterSave(int $id, array $attributes, bool $managedNumbers): void
    {
        if ($attributes !== []) {
            $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $id, $attributes);
        }
        // Like the Ext JS backend, a customer without number gets one when saved if the shop manages the numbers
        if ($managedNumbers && (string) $this->connection->fetchOne('SELECT customernumber FROM s_user WHERE id = ?', [$id]) === '') {
            $this->connection->executeStatement('UPDATE s_user SET customernumber = ? WHERE id = ?', [(string) $this->numberIncrementer->increment('user'), $id]);
        }
    }

    /**
     * @return array{field: string, code: string}
     */
    private static function violation(ConstraintViolationInterface $violation, string $addressPrefix): array
    {
        $path = $violation->getPropertyPath();
        // Fields only the AddressValidator checks; the name fields of both are reported for the customer, which
        // check() and checkAddress() already cover for new addresses
        $addressFields = ['street', 'zipcode', 'city', 'country', 'state', 'phone', 'additionalAddressLine1', 'additionalAddressLine2', 'company', 'vatId'];
        $field = \in_array($path, $addressFields, true) ? $addressPrefix . $path : $path;
        $constraint = $violation instanceof ConstraintViolation ? $violation->getConstraint() : null;

        return ['field' => $field, 'code' => match (true) {
            $constraint instanceof NotBlank => 'required',
            $constraint instanceof Choice => 'option',
            $constraint instanceof CustomerEmail => 'email',
            default => 'invalid',
        }];
    }

    private function emailTaken(string $email, ?int $id, ?int $languageShopId): bool
    {
        $sql = 'SELECT 1 FROM s_user WHERE email = ? AND accountmode = 0';
        $params = [$email];
        if ($id !== null) {
            $sql .= ' AND id <> ?';
            $params[] = $id;
            $languageShopId ??= (int) $this->connection->fetchOne('SELECT language FROM s_user WHERE id = ?', [$id]);
        }
        $shop = $languageShopId !== null
            ? $this->connection->fetchAssociative('SELECT COALESCE(main_id, id) AS main, customer_scope FROM s_core_shops WHERE id = COALESCE((SELECT main_id FROM s_core_shops WHERE id = ?), ?)', [$languageShopId, $languageShopId])
            : false;
        if ($shop !== false && (int) $shop['customer_scope'] === 1) {
            $sql .= ' AND subshopID = ?';
            $params[] = (int) $shop['main'];
        }

        return $this->connection->fetchOne($sql, $params) !== false;
    }

    /**
     * @return list<string>
     */
    private static function salutationKeys(Shopware_Components_Config $config): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $config->get('shopsalutations'))), static fn (string $key): bool => $key !== ''));
    }

    private static function minPasswordLength(Shopware_Components_Config $config): int
    {
        return max(1, (int) $config->get('minpassword'));
    }

    private static function isDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private static function date(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 10) : null;
    }

    /**
     * Date with time as stored ("YYYY-MM-DD HH:MM:SS"), null for empty and "zero" dates.
     */
    private static function dateTime(mixed $value): ?string
    {
        return \is_string($value) && $value !== '' && !str_starts_with($value, '0000-00-00') ? substr($value, 0, 19) : null;
    }

    private static function iso(?string $value): ?string
    {
        $date = $value !== null ? date_create_immutable($value) : false;

        return $date !== false ? $date->format(DATE_ATOM) : null;
    }
}
