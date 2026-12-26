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

use Shopware\Components\Migrations\AbstractMigration;

/**
 * The HTML part of the delivered mail templates encodes names, addresses and other values of customers and the names of
 * products. Only templates and translations whose HTML part is exactly as delivered (German or English) are changed. For
 * all others the system check "mail-template-values" names the places.
 */
class Migrations_Migration3251 extends AbstractMigration
{
    /**
     * SHA-1 of the delivered HTML parts by name of the template: German, English
     */
    public const DELIVERED = [
        'document_cancellation' => ['29369b3e1d2cdf318a2c8866ab779afa0a2dc339', '6d5f438f132ee44ce730cdc67ef334aec2dc46f1'],
        'document_credit' => ['cefb9e1b7e423a7f744f9444d37da99ae3bf514b', '46012d5060e864f164b30f472e213c272ad99efc'],
        'document_delivery_note' => ['c19c769d4602bde3c4f97badcaa66625ba8a25f2', '3abf70e231488764914f070eade5ffb3de6891df'],
        'document_invoice' => ['3e0aebfbc788c0ed915ff3aa1ab281b58e351b6d', '9accb25a60ddce1895a0d318a571270afd040224'],
        'sACCEPTNOTIFICATION' => ['9a2ad2667bd49bd20dceb5e004a3ae3e008896d2', 'aaae34de4089dad6f0aa01cb4976b34c608ec187'],
        'sARTICLEAVAILABLE' => ['180a48b82845df339a0ff93a26a24c783838337b', 'b3b74d70042c65fcdd90154cc1b7eebf4be6a8cb'],
        'sARTICLECOMMENT' => ['229bd24b08b05377f03e4d5b83e18d82d8c00046', 'a1498ad777f21d1a894644d0804df4b09cb1aa01'],
        'sARTICLESTOCK' => ['37ebef2d80804134671f14a06772d327da583cf8', '05ab35baad2f9d69c1b2c759104a6f8890e2ef8f'],
        'sBIRTHDAY' => ['80983a54a379463da8d49c02476ef3a30b54a768', '444c74e03deacff02ad7fc11eb6d4f48338364b7'],
        'sCONFIRMPASSWORDCHANGE' => ['ee5dff99b4a362e26c574579a7a98445a90e19a8', 'a7289c98a40d1a9cd3bf18e93db2eb3fab778c9a'],
        'sNOSERIALS' => ['e6c4a0037f51cd218b08a4d6c3326aadbebe1cea', 'c2451b0e1560e1844077750c2c7f6e84f3cab9df'],
        'sOPTINBLOGCOMMENT' => ['a6dbaf4173cf7b8709ddbc77a00f107c4f4a81fa', 'e88e7a87a21c1a72f23534ad5b74cd6b323e0fd8'],
        'sOPTINREGISTER' => ['87980e86ea1a40393451d41e17d382b5d220d051'],
        'sOPTINREGISTERACCOUNTLESS' => ['616d15aa2e214ead151315890f42253d8035da2d'],
        'sOPTINVOTE' => ['f5e1f6c7c10150b9fd09ae11590a2da26f9e868d', 'fb573be44b45490021d5c92e294d457db4e97662'],
        'sORDER' => ['49d3cb71a1e206681b70bdcbed92359b2a61c9fd', '135c1ced0f53b6bc549ec21621a2e2fcd1beca16'],
        'sORDERDOCUMENTS' => ['ac494d196e9bf3d5d002377f7d795edfe950bb7d', '9accb25a60ddce1895a0d318a571270afd040224'],
        'sORDERSEPAAUTHORIZATION' => ['b99ff60d40d412172af965a9bd3925c959ff4f54'],
        'sORDERSTATEMAIL1' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL10' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL11' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL12' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL13' => ['faa4c5b8145da5e47b0d5c09cc7a6b7e9405ca49', '15352f23dba5e8b78a1569978067378d0b5f8245'],
        'sORDERSTATEMAIL14' => ['d2a09fe199c24af47d6ffab192187c9ba442cbf2', '005fc776b460016fdaee2e9572e239d976bbed52'],
        'sORDERSTATEMAIL15' => ['a88866d7022bb90dc5b09192066319a995b8144d', 'be4d3a2343552c55c6614de3b41270caf9ee91a1'],
        'sORDERSTATEMAIL16' => ['63a264ba3ea2f91cbddda59eedd90c4f05a9488d', '985c77902962592d7010c1e282a39d7488268a18'],
        'sORDERSTATEMAIL17' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL18' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL19' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL2' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL20' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sORDERSTATEMAIL3' => ['aab314bab03176f3d6624ed0cec98157b4ab461a', '1552aee672dc6ac6fc7c037b8f929af84130aa56'],
        'sORDERSTATEMAIL4' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL5' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL6' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL7' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL8' => ['8b7ce966dd9b5ac9cb797714a1962e5b8b31e602', '5a684c1f6d349eaec2aa3b73502b045a01af2bf8'],
        'sORDERSTATEMAIL9' => ['725e73e53a0ef1d822af1674c6c850cbdf80cd0f', '608d99d7ec3ec833db3343901ce322609b36a0bf'],
        'sREGISTERCONFIRMATION' => ['051ff1b6de222cae0e7dbb55fb38a150d11109e6', '3f218c9fa6d0bf840dfc5c9d210dec9813458705'],
        'sTELLAFRIEND' => ['b710f07756f680c790c72309fc4aff35b67b7669', '88ec41ae7ec0c64640955c1eddd717b0b930b5cb'],
        'sVOUCHER' => ['4d14be48c20bc66cb0dee8f141403a56e2452155', '24ad35c14f8574918ae17c55f25f1bbf6f644e9f'],
    ];

    private const VALUES = [
        'billingaddress.salutation|salutation', 'billingaddress.ustid', 'billingaddress.company',
        'billingaddress.firstname', 'billingaddress.lastname', 'billingaddress.street', 'billingaddress.streetnumber',
        'billingaddress.zipcode', 'billingaddress.city', 'shippingaddress.company', 'shippingaddress.firstname',
        'shippingaddress.lastname', 'shippingaddress.street', 'shippingaddress.streetnumber',
        'shippingaddress.zipcode', 'shippingaddress.city', 'sUser.billing_salutation|salutation',
        'sUser.billing_firstname', 'sUser.billing_lastname', 'sUser.salutation|salutation', 'sUser.lastname',
        'salutation|salutation', 'firstname', 'lastname', 'sMAIL', 'sMail', 'user.salutation|salutation',
        'user.firstname', 'user.lastname', 'paymentInstance.firstName', 'paymentInstance.lastName', 'customer',
        'user', 'sName', 'sComment', 'sPaymentTable.account', 'sPaymentTable.bankcode', 'sPaymentTable.bankname',
        'sPaymentTable.bankholder', 'details.articlename', 'details.articlename|wordwrap:80|indent:4',
        'details.name|wordwrap:80|indent:4', 'sArticle', 'sArticle.name', 'sArticle.articlename',
        'sArticle.articleName', 'sArticle.title', 'sArticleName', 'sOrdernumber',
    ];

    public function up($modus)
    {
        $hashes = array_merge(...array_values(self::DELIVERED));
        $templates = $this->connection->query('SELECT id, contentHTML FROM s_core_config_mails');
        foreach ($templates === false ? [] : $templates->fetchAll(PDO::FETCH_KEY_PAIR) as $id => $html) {
            if (\in_array(sha1((string) $html), $hashes, true)) {
                $this->addSql(sprintf('UPDATE s_core_config_mails SET contentHTML = %s WHERE id = %d', $this->quote(self::encoded((string) $html)), $id));
            }
        }

        $translations = $this->connection->query("SELECT id, objectdata FROM s_core_translations WHERE objecttype = 'config_mails'");
        foreach ($translations === false ? [] : $translations->fetchAll(PDO::FETCH_KEY_PAIR) as $id => $text) {
            $data = @unserialize((string) $text, ['allowed_classes' => false]);
            if (!\is_array($data) || !\is_string($data['contentHtml'] ?? null) || !\in_array(sha1($data['contentHtml']), $hashes, true)) {
                continue;
            }
            $data['contentHtml'] = self::encoded($data['contentHtml']);
            $this->addSql(sprintf('UPDATE s_core_translations SET objectdata = %s WHERE id = %d', $this->quote(serialize($data)), $id));
        }
    }

    public static function encoded(string $html): string
    {
        $replace = [];
        foreach (self::VALUES as $value) {
            $replace['{$' . $value . '}'] = '{$' . $value . '|escape}';
        }

        return strtr($html, $replace);
    }

    private function quote(string $text): string
    {
        return (string) $this->connection->quote($text);
    }
}
