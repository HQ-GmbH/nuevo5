<?php
/**
 * nuevo5 – modified version of Shopware 5
 * Copyright (c) HQ GmbH and contributors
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

namespace HQGmbHEnterpriseSearch\Components;

/**
 * Description of PhoneticHelper
 *
 * @author christopher
 */
class PhoneticHelper {

    const PHONETIC_SOUNDEX = 'soundex';
    const PHONETIC_METAPHONE = 'metaphone';
    const PHONETIC_KOELNER = 'koelnerphonetik';
    const PHONETIC_FIELD_SOUNDEX = 'soundex';
    const PHONETIC_FIELD_METAPHONE = 'metaphone';
    const PHONETIC_FIELD_KOELNER = 'cologne_phonetic';

    public static function getField($field) {
        switch ($field) {
            case self::PHONETIC_KOELNER: return self::PHONETIC_FIELD_KOELNER;
            case self::PHONETIC_SOUNDEX: return self::PHONETIC_FIELD_SOUNDEX;
            case self::PHONETIC_METAPHONE: return self::PHONETIC_FIELD_METAPHONE;
        }
        throw new \InvalidArgumentException("$field is no valid phonetic type");
    }

}
