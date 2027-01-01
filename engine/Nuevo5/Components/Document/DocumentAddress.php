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

namespace Nuevo5\Components\Document;

/**
 * Address of an accounting document as it was when the document was created, with the names of country and state as they
 * were printed. Stored as JSON in s_nuevo5_document_contents.
 */
final class DocumentAddress
{
    private const TEXTS = [
        'company', 'department', 'salutation', 'title', 'firstname', 'lastname', 'street', 'zipcode', 'city',
        'additional_address_line1', 'additional_address_line2',
    ];

    private const COUNTRY = ['countryiso', 'countryname', 'countryen'];

    private const STATE = ['shortcode', 'name'];

    private const FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param array<string, string> $texts   columns of the order address, see TEXTS
     * @param array<string, string> $country see COUNTRY
     * @param array<string, string> $state   see STATE
     */
    private function __construct(
        private readonly array $texts,
        public readonly int $countryId,
        private readonly array $country,
        public readonly int $stateId,
        private readonly array $state,
    ) {
    }

    /**
     * @param array<mixed> $address address of Shopware_Models_Document_Order with "country" and "state"
     */
    public static function fromModel(array $address): ?self
    {
        return $address === [] ? null : new self(
            self::texts($address, self::TEXTS),
            (int) ($address['countryID'] ?? 0),
            self::texts($address['country'] ?? [], self::COUNTRY),
            (int) ($address['stateID'] ?? 0),
            self::texts($address['state'] ?? [], self::STATE),
        );
    }

    /**
     * @return self|null null without a stored address, and if it cannot be read: then the checksum of the document does
     *                   not match either
     */
    public static function fromJson(mixed $json): ?self
    {
        $address = \is_string($json) ? json_decode($json, true) : null;

        return \is_array($address) ? self::fromModel($address) : null;
    }

    /**
     * Always the same text for the same address, the checksum of the document contains it.
     */
    public function toJson(): string
    {
        return json_encode($this->toModel(), self::FLAGS);
    }

    public function text(string $field): string
    {
        return $this->texts[$field] ?? '';
    }

    /**
     * Fields as in {@see fromModel()}, for the template and the e-invoice.
     *
     * @return array{countryID: int, country: array<string, string>, stateID: int, state: array<string, string>}&array<string, mixed>
     */
    public function toModel(): array
    {
        return $this->texts + ['countryID' => $this->countryId, 'country' => $this->country, 'stateID' => $this->stateId, 'state' => $this->state];
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, string>
     */
    private static function texts(mixed $values, array $fields): array
    {
        $values = (array) $values;
        $texts = [];
        foreach ($fields as $field) {
            $value = $values[$field] ?? '';
            $texts[$field] = \is_scalar($value) ? (string) $value : '';
        }

        return $texts;
    }
}
