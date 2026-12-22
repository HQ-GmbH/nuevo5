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

namespace Nuevo5\AdminApi\Partner;

use DateTime;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Entity\EntityTypeRegistry;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Security\RegisteredRights;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Dbal\ShopLock;
use Shopware\Components\Model\ModelManager;
use Shopware\Models\Partner\Partner;
use Throwable;

/**
 * Saves and deletes partners through the model, so the Doctrine events of plugins run as before.
 *
 * @phpstan-import-type Values from PartnerInput
 */
class PartnerWriter
{
    private const LOCK = 'nuevo5_partner_save';

    private const LOCK_SECONDS = 5;

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly AttributeForm $attributes,
        private readonly PartnerDetails $details,
        private readonly EntityTypeRegistry $entities,
        private readonly UsageCheck $usages,
    ) {
    }

    /**
     * @param int|null             $id   null for a new partner
     * @param array<string, mixed> $body
     *
     * @return int id of the partner
     */
    public function save(?int $id, array $body, AdminApiContext $context): int
    {
        // The database does not keep tracking codes and customers unique
        if (!ShopLock::acquire($this->connection, self::LOCK, self::LOCK_SECONDS)) {
            throw new ProblemException(409, 'Conflict', 'Another partner is being saved. Try again in a moment.', extensions: ['code' => 'busy']);
        }
        try {
            $this->connection->beginTransaction();
            try {
                $id = $this->write($id, $body, $context);
                $this->connection->commit();

                return $id;
            } catch (Throwable $exception) {
                $this->connection->rollBack();
                $this->models->clear();
                throw $exception;
            }
        } finally {
            ShopLock::release($this->connection, self::LOCK);
        }
    }

    /**
     * 409 (in_use) without $force if there are orders or customers of the partner.
     */
    public function delete(int $id, bool $force, AdminApiContext $context): void
    {
        $this->connection->beginTransaction();
        try {
            $this->details->row($id, true);
            $partner = $this->models->find(Partner::class, $id) ?? throw ProblemException::notFound('Unknown partner.');
            $this->usages->assertDeletable('partner', $id, $force, $context);
            $this->models->remove($partner);
            $this->models->flush();
            $this->connection->commit();
        } catch (Throwable $exception) {
            $this->connection->rollBack();
            $this->models->clear();
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function write(?int $id, array $body, AdminApiContext $context): int
    {
        if ($id !== null) {
            $row = $this->details->row($id, true);
            $body = ChangeGuard::check($this->details->fingerprint($row), $body, 'The partner was changed in the meantime.');
            $stored = PartnerDetails::fields($row);
            // Values of older modules stay valid until they are changed
            $body = array_filter($body, static fn (mixed $value, string $name): bool => !\array_key_exists($name, $stored) || $value !== $stored[$name], ARRAY_FILTER_USE_BOTH);
        }
        ['values' => $values, 'attributes' => $input, 'errors' => $errors] = PartnerInput::check($body, $id === null);
        $attributes = $this->attributes->validate($this->details->attributeFields($context), $input, 'attributes.', PartnerDetails::ATTRIBUTES, $id ?? 0, $context);
        $errors = [...$errors, ...$attributes['errors']];
        if (isset($values['trackingCode']) && !\in_array('trackingCode', array_column($errors, 'field'), true)
            && $this->connection->fetchOne('SELECT 1 FROM s_emarketing_partner WHERE idcode = ? AND id <> ?', [$values['trackingCode'], $id ?? 0]) !== false) {
            $errors[] = ['field' => 'trackingCode', 'code' => 'taken'];
        }
        $customerError = isset($values['customerId']) ? $this->customerError($values['customerId'], $id, $context) : null;
        if ($customerError !== null) {
            $errors[] = ['field' => 'customerId', 'code' => $customerError];
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $partner = $id !== null ? $this->models->find(Partner::class, $id) : new Partner();
        if (!$partner instanceof Partner) {
            throw ProblemException::notFound('Unknown partner.');
        }
        if ($id !== null) {
            $this->models->refresh($partner);
        } else {
            $partner->setDate(new DateTime());
            $values += ['active' => true, 'percent' => 0.0, 'cookieLifeTime' => 0, 'customerId' => null] + array_fill_keys(array_keys(PartnerInput::TEXTS), null);
        }
        self::fill($partner, $values);
        $this->models->persist($partner);
        $this->models->flush();
        $id = (int) $partner->getId();
        $this->models->detach($partner);
        if ($attributes['values'] !== []) {
            $this->attributes->persist(PartnerDetails::ATTRIBUTES, $id, $attributes['values']);
        }

        return $id;
    }

    /**
     * @param Values $values
     */
    private static function fill(Partner $partner, array $values): void
    {
        foreach ($values as $name => $value) {
            match ($name) {
                'company' => $partner->setCompany((string) $value),
                'trackingCode' => $partner->setIdCode((string) $value),
                'contact' => $partner->setContact((string) $value),
                'street' => $partner->setStreet((string) $value),
                'zipCode' => $partner->setZipCode((string) $value),
                'city' => $partner->setCity((string) $value),
                'country' => $partner->setCountryName((string) $value),
                'phone' => $partner->setPhone((string) $value),
                'fax' => $partner->setFax((string) $value),
                'email' => $partner->setEmail((string) $value),
                'web' => $partner->setWeb((string) $value),
                'profile' => $partner->setProfile((string) $value),
                'active' => $partner->setActive((int) $value),
                'percent' => $partner->setPercent($value),
                'cookieLifeTime' => $partner->setCookieLifeTime($value),
                'customerId' => $partner->setCustomerId($value),
            };
        }
    }

    /**
     * The customer sees the statistic in the account, so it needs an account and can belong to one partner only.
     */
    private function customerError(int $customerId, ?int $partnerId, AdminApiContext $context): ?string
    {
        if (!RegisteredRights::isAllowed($context, $this->entities->get('customer')?->rights())) {
            return 'forbidden';
        }
        $guest = $this->connection->fetchOne('SELECT accountmode FROM s_user WHERE id = ?', [$customerId]);

        return match (true) {
            $guest === false => 'not_found',
            (int) $guest !== 0 => 'guest',
            $this->connection->fetchOne('SELECT 1 FROM s_emarketing_partner WHERE userID = ? AND id <> ?', [$customerId, $partnerId ?? 0]) !== false => 'taken',
            default => null,
        };
    }
}
