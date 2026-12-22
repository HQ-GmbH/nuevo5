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

namespace Nuevo5\AdminApi\Form;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use SensitiveParameter;
use Shopware\Components\Validator\EmailValidatorInterface;
use Shopware_Components_Config;

/**
 * Checks the input for backend users and passwords, for the user management and the own profile.
 *
 * @phpstan-type FieldError array{field: string, code: string}
 */
final class BackendUserInput
{
    public const ATTRIBUTE_TABLE = 's_core_auth_attributes';

    public const MIN_PASSWORD_LENGTH = 8;

    private const MAX_PASSWORD_LENGTH = 255;

    public function __construct(
        private readonly Connection $connection,
        private readonly EmailValidatorInterface $emailValidator,
        private readonly Shopware_Components_Config $config,
        private readonly AttributeForm $attributeForm,
    ) {
    }

    /**
     * Only the fields sent are checked and returned; a new user needs user name, name, e-mail address, role, language
     * and password. Values that did not change are accepted as they are stored.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $current stored values with the names of the API, empty for a new user
     *
     * @return array{user: array<string, mixed>, attributes: array<string, mixed>, errors: list<FieldError>}
     */
    public function check(array $body, ?int $id, array $current, AdminApiContext $context): array
    {
        $user = [];
        $errors = [];
        $fields = ['username' => 255, 'name' => 255, 'email' => 120];
        foreach ($fields as $field => $length) {
            if (!\array_key_exists($field, $body)) {
                if ($id === null) {
                    $errors[] = ['field' => $field, 'code' => 'required'];
                }
                continue;
            }
            $value = \is_string($body[$field]) ? trim($body[$field]) : $body[$field];
            if ($id !== null && $value === ($current[$field] ?? null)) {
                continue;
            }
            $code = match (true) {
                !\is_string($value) => 'type',
                $value === '' => 'required',
                mb_strlen($value) > $length => 'length',
                preg_match('/[\x00-\x1F\x7F]/', $value) === 1 => 'invalid',
                $field === 'email' && !$this->emailValidator->isValid($value) => 'invalid',
                $field === 'username' && $this->usernameTaken($value, $id) => 'taken',
                default => null,
            };
            if ($code !== null) {
                $errors[] = ['field' => $field, 'code' => $code];
            } else {
                $user[$field] = $value;
            }
        }

        foreach (['active', 'extendedEditor', 'disabledCache'] as $field) {
            if (!\array_key_exists($field, $body)) {
                continue;
            }
            if (!\is_bool($body[$field])) {
                $errors[] = ['field' => $field, 'code' => 'type'];
            } else {
                $user[$field] = $body[$field];
            }
        }

        if (\array_key_exists('roleId', $body)) {
            if (!\is_int($body['roleId'])) {
                $errors[] = ['field' => 'roleId', 'code' => 'type'];
            } elseif ($this->connection->fetchOne('SELECT id FROM s_core_auth_roles WHERE id = ?', [$body['roleId']]) === false) {
                $errors[] = ['field' => 'roleId', 'code' => 'unknown'];
            } else {
                $user['roleId'] = $body['roleId'];
            }
        } elseif ($id === null) {
            $errors[] = ['field' => 'roleId', 'code' => 'required'];
        }

        if (\array_key_exists('localeId', $body)) {
            $code = $this->localeError($body['localeId'], isset($current['localeId']) ? (int) $current['localeId'] : null);
            if ($code !== null) {
                $errors[] = ['field' => 'localeId', 'code' => $code];
            } else {
                $user['localeId'] = $body['localeId'];
            }
        } elseif ($id === null) {
            $errors[] = ['field' => 'localeId', 'code' => 'required'];
        }

        if (($body['password'] ?? null) !== null && $body['password'] !== '') {
            $code = self::passwordError($body['password']);
            if ($code !== null) {
                $errors[] = ['field' => 'password', 'code' => $code];
            } else {
                $user['password'] = $body['password'];
            }
        } elseif ($id === null) {
            $errors[] = ['field' => 'password', 'code' => 'required'];
        }

        $attributes = [];
        if (\array_key_exists('attributes', $body)) {
            $described = $this->attributeForm->describe(self::ATTRIBUTE_TABLE, null)['fields'];
            $result = $this->attributeForm->validate($described, $body['attributes'], table: self::ATTRIBUTE_TABLE, foreignKey: $id, context: $context);
            $attributes = $result['values'];
            array_push($errors, ...$result['errors']);
        }

        return ['user' => $user, 'attributes' => $attributes, 'errors' => $errors];
    }

    /**
     * @return string|null code of the error
     */
    public static function passwordError(#[SensitiveParameter] mixed $password): ?string
    {
        return match (true) {
            !\is_string($password) => 'type',
            mb_strlen($password) < self::MIN_PASSWORD_LENGTH, mb_strlen($password) > self::MAX_PASSWORD_LENGTH => 'length',
            preg_match('/[\x00-\x1F\x7F]/', $password) === 1 => 'invalid',
            default => null,
        };
    }

    /**
     * @return string|null code of the error; the language a user has already is always possible
     */
    public function localeError(mixed $localeId, ?int $current): ?string
    {
        if (!\is_int($localeId)) {
            return 'type';
        }

        return $localeId === $current || \in_array($localeId, array_column($this->locales(), 'id'), true) ? null : 'unknown';
    }

    /**
     * Languages of the backend (basic setting "backendLocales").
     *
     * @return list<array{id: int, locale: string, name: string}>
     */
    public function locales(): array
    {
        $ids = $this->config->get('backendLocales', [1]);
        if (\is_object($ids) && method_exists($ids, 'toArray')) {
            $ids = $ids->toArray();
        }
        $ids = array_map(intval(...), array_values(array_filter(\is_array($ids) ? $ids : [$ids], is_numeric(...))));

        return array_map(
            static fn (array $row): array => ['id' => (int) $row['id'], 'locale' => (string) $row['locale'], 'name' => $row['language'] . ' (' . $row['territory'] . ')'],
            $this->connection->fetchAllAssociative('SELECT id, locale, language, territory FROM s_core_locales WHERE id IN (?) ORDER BY id', [$ids !== [] ? $ids : [1]], [ArrayParameterType::INTEGER])
        );
    }

    private function usernameTaken(string $username, ?int $id): bool
    {
        return $this->connection->fetchOne('SELECT id FROM s_core_auth WHERE username = ? AND id <> ?', [$username, $id ?? 0]) !== false;
    }
}
