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

namespace Nuevo5\Components\Auth;

use Doctrine\DBAL\Connection;
use stdClass;

/**
 * The signed-in backend user as the session stores it: the fields of s_core_auth without the login data.
 *
 * Reading one of the missing fields still works, e.g. in plugins; it comes from the database at that moment and is not
 * kept. The object lives as long as the session, so it must never hold a connection or a value read this way.
 */
final class BackendIdentity extends stdClass
{
    /**
     * Never stored, no matter who writes them
     */
    private const LOGIN_FIELDS = ['password', 'encoder', 'apiKey'];

    /**
     * Names of columns that plugins add to s_core_auth, e.g. for a second factor. Other fields with such a name, e.g. of
     * a single sign-on, stay in the session: nobody could read them again.
     */
    private const LOGIN_FIELD_NAMES = '/passw|secret|api_?key|private_?key|token|otp|2fa|mfa|two_?factor|recovery|salt|hash/i';

    /**
     * Only called for fields the object does not have.
     */
    public function __get(string $name): mixed
    {
        if (self::isLoginField($name)) {
            $row = self::load($this->id ?? null);
            if (\array_key_exists($name, $row)) {
                return $row[$name];
            }
        }

        // The usual warning of PHP for an undefined property
        return $this->{$name};
    }

    public function __isset(string $name): bool
    {
        return self::isLoginField($name) && isset(self::load($this->id ?? null)[$name]);
    }

    public function __set(string $name, mixed $value): void
    {
        if (!\in_array($name, self::LOGIN_FIELDS, true)) {
            $this->{$name} = $value;
        }
    }

    /**
     * @param array<array-key, mixed> $row a row of s_core_auth
     */
    public static function fromRow(array $row): self
    {
        $identity = new self();
        foreach ($row as $name => $value) {
            if (!self::isLoginField((string) $name)) {
                $identity->{$name} = $value;
            }
        }

        return $identity;
    }

    /**
     * For identities from other places, e.g. a session from before this class.
     */
    public static function fromObject(stdClass $object): self
    {
        $object = clone $object;
        self::strip($object);
        $identity = new self();
        foreach (get_object_vars($object) as $name => $value) {
            $identity->{$name} = $value;
        }

        return $identity;
    }

    /**
     * Removes the login data from an object that has to stay the same one.
     */
    public static function strip(stdClass $identity): void
    {
        $names = array_map(strval(...), array_keys(get_object_vars($identity)));
        $remove = array_intersect(self::LOGIN_FIELDS, $names);
        $candidates = array_filter(array_diff($names, $remove), self::isLoginField(...));
        if ($candidates !== []) {
            $remove = [...$remove, ...array_intersect($candidates, array_keys(self::load($identity->id ?? null)))];
        }
        foreach ($remove as $name) {
            unset($identity->{$name});
        }
    }

    private static function isLoginField(string $name): bool
    {
        return \in_array($name, self::LOGIN_FIELDS, true) || preg_match(self::LOGIN_FIELD_NAMES, $name) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private static function load(mixed $id): array
    {
        if (!is_numeric($id)) {
            return [];
        }

        return Shopware()->Container()->get(Connection::class)->fetchAssociative('SELECT * FROM s_core_auth WHERE id = ?', [(int) $id]) ?: [];
    }
}
