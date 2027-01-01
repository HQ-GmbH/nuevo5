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

namespace Nuevo5\Components\Acl;

/**
 * Rights for the generic backend actions that work with any entity, attribute table or translation. The maps contain
 * the data of the core; data of plugins is not restricted here.
 *
 * A list of rights (pairs of resource and privilege) means that one of them is enough, null means that every signed-in
 * backend user has access.
 *
 * @phpstan-type Rights list<array{0: string, 1: string}>
 */
class EntityAccess
{
    private const CUSTOMER_READ = [['customer', 'read'], ['customer', 'detail'], ['order', 'read']];

    private const ORDER_READ = [['order', 'read'], ['canceledorder', 'read']];

    /**
     * Core entities by the beginning of the class name (lower case, without "shopware\models\"). The longest match
     * applies. Catalog and base data that many modules offer in selection fields are open.
     */
    private const ENTITIES = [
        '' => [['config', 'read']],
        'article\\' => null,
        'article\\notification' => [['notification', 'read'], ['article', 'read']],
        'article\\vote' => [['vote', 'read'], ['article', 'read']],
        'article\\esdserial' => [['article', 'read']],
        'attribute\\' => null,
        'attribute\\customer' => self::CUSTOMER_READ,
        'attribute\\customergroup' => null,
        'attribute\\customerstream' => null,
        'attribute\\document' => self::ORDER_READ,
        'attribute\\mail' => [['mail', 'read']],
        'attribute\\order' => self::ORDER_READ,
        'attribute\\partner' => [['partner', 'read']],
        'attribute\\productfeed' => [['productfeed', 'read']],
        'attribute\\user' => [['usermanager', 'read']],
        'attribute\\voucher' => [['voucher', 'read']],
        'banner\\' => null,
        'blog\\' => null,
        'blog\\comment' => [['blog', 'read']],
        'category\\' => null,
        'country\\' => null,
        'customer\\' => self::CUSTOMER_READ,
        'customer\\discount' => null,
        'customer\\group' => null,
        'customer\\pricegroup' => null,
        'customerstream\\' => null,
        'dispatch\\' => null,
        'document\\' => null,
        'emotion\\' => null,
        'form\\' => null,
        'log\\' => [['log', 'read']],
        'mail\\' => [['mail', 'read'], ['maillog', 'read']],
        'mail\\contact' => [['maillog', 'read']],
        'mail\\log' => [['maillog', 'read']],
        'media\\' => null,
        'menu\\' => null,
        'newsletter\\' => [['newslettermanager', 'read']],
        'order\\' => self::ORDER_READ,
        'order\\detailstatus' => null,
        'order\\status' => null,
        'partner\\' => [['partner', 'read']],
        'payment\\' => null,
        'payment\\paymentinstance' => self::ORDER_READ,
        'plugin\\' => [['pluginmanager', 'read']],
        'premium\\' => null,
        'price\\' => null,
        'productfeed\\' => [['productfeed', 'read']],
        'productstream\\' => null,
        'property\\' => null,
        'shop\\' => null,
        'shop\\templateconfig' => [['theme', 'read']],
        'site\\' => null,
        'snippet\\' => null,
        'tax\\' => null,
        'theme\\' => [['theme', 'read']],
        'tracking\\' => null,
        'user\\' => [['usermanager', 'read']],
        'voucher\\' => [['voucher', 'read']],
    ];

    /**
     * Passwords, keys and sessions: no answer of the classic backend or the REST API contains them, and no list can be
     * filtered or sorted by them. The temporaryId of an order counts as one of them.
     */
    private const SECRET_FIELDS = ['password', 'rawpassword', 'hashpassword', 'encoder', 'encodername', 'apikey', 'sessionid', 'temporaryid', 'confirmationkey'];

    /**
     * Secret fields with a name that is harmless in other entities: the links that confirm an address or reset a
     * password, the data of the last mail sent with a template, and the content of logged mails. The module of the mail
     * log shows the content with masked links, see MailContent.
     */
    private const SECRET_FIELDS_OF_ENTITY = [
        'commentconfirm\\commentconfirm' => ['hash', 'data'],
        'mail\\log' => ['context', 'contenthtml', 'contenttext'],
        'mail\\mail' => ['context'],
    ];

    /**
     * Further fields that only the general searches leave out; the modules show them to users with the right. The last
     * two are the own SQL of shipping methods, which needs the privilege "sql_rule".
     */
    private const PROTECTED_FIELDS = ['accountnumber', 'iban', 'bic', 'bindsql', 'calculationsql'];

    /**
     * Attribute tables of the core: resource, privileges to read, privileges to save.
     */
    private const ATTRIBUTE_TABLES = [
        's_article_configurator_groups_attributes' => ['article', ['read'], ['save']],
        's_article_configurator_options_attributes' => ['article', ['read'], ['save']],
        's_article_configurator_template_prices_attributes' => ['article', ['read'], ['save']],
        's_article_configurator_templates_attributes' => ['article', ['read'], ['save']],
        's_articles_attributes' => ['article', ['read'], ['save']],
        's_articles_downloads_attributes' => ['article', ['read'], ['save']],
        's_articles_esd_attributes' => ['article', ['read'], ['save']],
        's_articles_img_attributes' => ['article', ['read'], ['save']],
        's_articles_information_attributes' => ['article', ['read'], ['save']],
        's_articles_notification_attributes' => ['notification', ['read'], ['read']],
        's_articles_prices_attributes' => ['article', ['read'], ['save']],
        's_articles_supplier_attributes' => ['supplier', ['read'], ['create', 'update']],
        's_articles_translations' => ['article', ['read'], ['save']],
        's_blog_attributes' => ['blog', ['read'], ['create', 'update']],
        's_categories_attributes' => ['category', ['read'], ['create', 'update']],
        's_cms_static_attributes' => ['site', ['read'], ['createSite', 'updateSite']],
        's_cms_support_attributes' => ['form', ['read'], ['createupdate']],
        's_core_auth_attributes' => ['usermanager', ['read'], ['create', 'update']],
        's_core_config_mails_attributes' => ['mail', ['read'], ['create', 'update']],
        's_core_countries_attributes' => ['config', ['read'], ['create', 'update']],
        's_core_countries_states_attributes' => ['config', ['read'], ['create', 'update']],
        's_core_customergroups_attributes' => ['config', ['read'], ['create', 'update']],
        's_core_paymentmeans_attributes' => ['payment', ['read'], ['create', 'update']],
        's_core_shops_attributes' => ['config', ['read'], ['create', 'update']],
        's_customer_streams_attributes' => ['customerstream', ['read'], ['save']],
        's_emarketing_banners_attributes' => ['banner', ['read'], ['create', 'update']],
        's_emarketing_partner_attributes' => ['partner', ['read'], ['create', 'update']],
        's_emarketing_vouchers_attributes' => ['voucher', ['read'], ['create', 'update']],
        's_emotion_attributes' => ['emotion', ['read'], ['create', 'update']],
        's_export_attributes' => ['productfeed', ['read'], ['create', 'update']],
        's_filter_attributes' => ['property', ['read'], ['create', 'update']],
        's_filter_options_attributes' => ['property', ['read'], ['create', 'update']],
        's_filter_values_attributes' => ['property', ['read'], ['create', 'update']],
        's_media_attributes' => ['mediamanager', ['read'], ['create', 'update']],
        's_order_attributes' => ['order', ['read'], ['update']],
        's_order_basket_attributes' => ['order', ['read'], ['update']],
        's_order_billingaddress_attributes' => ['order', ['read'], ['update']],
        's_order_details_attributes' => ['order', ['read'], ['update']],
        's_order_documents_attributes' => ['order', ['read'], ['update']],
        's_order_shippingaddress_attributes' => ['order', ['read'], ['update']],
        's_premium_dispatch_attributes' => ['shipping', ['read'], ['create', 'update']],
        's_product_streams_attributes' => ['productstream', ['read'], ['create', 'update']],
        's_user_addresses_attributes' => ['customer', ['read', 'detail'], ['create', 'update']],
        's_user_attributes' => ['customer', ['read', 'detail'], ['create', 'update']],
    ];

    /**
     * Translation types of the core: resource, privileges to read, privileges to save. Translations of attributes have
     * the name of the attribute table as type, see ATTRIBUTE_TABLES.
     */
    private const TRANSLATIONS = [
        'article' => ['article', ['read'], ['save']],
        'articleimage' => ['article', ['read'], ['save']],
        'blog' => ['blog', ['read'], ['create', 'update']],
        'category' => ['category', ['read'], ['create', 'update']],
        'config_areas' => ['config', ['read'], ['create', 'update']],
        'config_countries' => ['config', ['read'], ['create', 'update']],
        'config_country_states' => ['config', ['read'], ['create', 'update']],
        'config_dispatch' => ['shipping', ['read'], ['create', 'update']],
        'config_mails' => ['mail', ['read'], ['create', 'update']],
        'config_payment' => ['payment', ['read'], ['create', 'update']],
        'config_units' => ['config', ['read'], ['create', 'update']],
        'configuratorgroup' => ['article', ['read'], ['save']],
        'configuratoroption' => ['article', ['read'], ['save']],
        'configuratortemplate' => ['article', ['read'], ['save']],
        'custom_facet' => ['config', ['read'], ['create', 'update']],
        'custom_sorting' => ['config', ['read'], ['create', 'update']],
        'documents' => ['config', ['read'], ['create', 'update']],
        'download' => ['article', ['read'], ['save']],
        'emotion' => ['emotion', ['read'], ['create', 'update']],
        'emotionelement' => ['emotion', ['read'], ['create', 'update']],
        'forms' => ['form', ['read'], ['createupdate']],
        'forms_elements' => ['form', ['read'], ['createupdate']],
        'link' => ['article', ['read'], ['save']],
        'page' => ['site', ['read'], ['createSite', 'updateSite']],
        'productstream' => ['productstream', ['read'], ['create', 'update']],
        'propertygroup' => ['property', ['read'], ['create', 'update']],
        'propertyoption' => ['property', ['read'], ['create', 'update']],
        'propertyvalue' => ['property', ['read'], ['create', 'update']],
        'supplier' => ['supplier', ['read'], ['create', 'update']],
        'variant' => ['article', ['read'], ['save']],
        'variantmain' => ['article', ['read'], ['save']],
    ];

    public static function isValidEntityName(string $entity): bool
    {
        return preg_match('/^\w+(\\\\\w+)*$/D', $entity) === 1;
    }

    /**
     * Rights to search the entity.
     *
     * @return Rights|null
     */
    public static function entityRights(string $entity): ?array
    {
        $name = self::coreEntityName($entity);
        if ($name === null) {
            return null;
        }
        $length = -1;
        $rights = null;
        foreach (self::ENTITIES as $prefix => $candidate) {
            if (\strlen($prefix) > $length && str_starts_with($name, $prefix)) {
                $length = \strlen($prefix);
                $rights = $candidate;
            }
        }

        return $rights;
    }

    /**
     * Whether a property (with or without alias) of a core entity contains a password, a key or a session. Fields of
     * associated records have the same names, so the entity of the list is enough.
     */
    public static function isSecretField(string $entity, string $property): bool
    {
        $field = self::fieldName($property);
        $name = self::coreEntityName($entity);

        return $name !== null && (\in_array($field, self::SECRET_FIELDS, true)
            || \in_array($field, self::SECRET_FIELDS_OF_ENTITY[$name] ?? [], true));
    }

    /**
     * Whether a property (with or without alias) of a core entity is a protected field, i.e. left out by the general
     * searches. This includes the secret fields.
     */
    public static function isProtectedField(string $entity, string $property): bool
    {
        $field = self::fieldName($property);
        $name = self::coreEntityName($entity);

        return self::isSecretField($entity, $property) || ($name !== null && (\in_array($field, self::PROTECTED_FIELDS, true)
            // Values of the settings: they contain passwords, and hidden settings
            || ($field === 'value' && str_starts_with($name, 'config\\'))));
    }

    /**
     * Removes the filters and sortings on secret fields from the request of a list, see removeProtectedConditions().
     *
     * @return array<array-key, mixed>
     */
    public static function removeSecretConditions(string $entity, mixed $conditions): array
    {
        return self::removeConditions($conditions, static fn (string $property): bool => self::isSecretField($entity, $property));
    }

    /**
     * Removes the secret fields from the rows of a core entity and its associated records. Bank data stay.
     *
     * @param array<array-key, mixed> $rows
     *
     * @return array<array-key, mixed>
     */
    public static function removeSecretFields(string $entity, array $rows): array
    {
        return self::coreEntityName($entity) === null ? $rows : self::removeFields($rows, static fn (string $field): bool => self::isSecretField($entity, $field));
    }

    /**
     * Forms send back what they have received: an empty secret field does not change the stored value.
     *
     * @param array<array-key, mixed> $data fields of one record
     *
     * @return array<array-key, mixed>
     */
    public static function withoutEmptySecrets(string $entity, array $data): array
    {
        return array_filter(
            $data,
            static fn (mixed $value, int|string $field): bool => ($value !== '' && $value !== null) || !self::isSecretField($entity, (string) $field),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Removes the filters and sortings on protected fields, both as a list with "property" and as property => value.
     *
     * @return array<array-key, mixed>
     */
    public static function removeProtectedConditions(string $entity, mixed $conditions): array
    {
        return self::removeConditions($conditions, static fn (string $property): bool => self::isProtectedField($entity, $property));
    }

    /**
     * Removes the protected fields from the rows of a core entity.
     *
     * @param array<array-key, mixed> $rows
     *
     * @return array<array-key, mixed>
     */
    public static function removeProtectedFields(string $entity, array $rows): array
    {
        return self::coreEntityName($entity) === null ? $rows : self::removeFields($rows, static fn (string $field): bool => self::isProtectedField($entity, $field));
    }

    /**
     * Rights to load or save the attributes of a table.
     *
     * @return Rights|null
     */
    public static function attributeRights(string $table, bool $write): ?array
    {
        return self::rights(self::ATTRIBUTE_TABLES[strtolower(trim($table))] ?? null, $write);
    }

    /**
     * @return list<string> types of translations that need a right
     */
    public static function translationTypes(): array
    {
        return [...array_keys(self::TRANSLATIONS), ...array_keys(self::ATTRIBUTE_TABLES)];
    }

    /**
     * Rights to read or save translations of a type.
     *
     * @return Rights|null
     */
    public static function translationRights(string $type, bool $write): ?array
    {
        // The database compares types without case and accents.
        if (preg_match('/[^\x20-\x7e]/', $type) === 1) {
            return [['config', 'update']];
        }

        $type = strtolower(trim($type));

        return self::rights(self::TRANSLATIONS[$type] ?? self::ATTRIBUTE_TABLES[$type] ?? null, $write);
    }

    /**
     * @param array{0: string, 1: list<string>, 2: list<string>}|null $definition
     *
     * @return Rights|null
     */
    private static function rights(?array $definition, bool $write): ?array
    {
        if ($definition === null) {
            return null;
        }
        $resource = $definition[0];

        return array_map(static fn (string $privilege): array => [$resource, $privilege], $definition[$write ? 2 : 1]);
    }

    /**
     * @param callable(string): bool $isRemoved
     *
     * @return array<array-key, mixed>
     */
    private static function removeConditions(mixed $conditions, callable $isRemoved): array
    {
        if (!\is_array($conditions)) {
            return [];
        }
        $allowed = array_filter($conditions, static function (mixed $condition, int|string $key) use ($isRemoved): bool {
            $property = \is_array($condition) && isset($condition['property']) ? $condition['property'] : $key;

            return !$isRemoved(\is_scalar($property) ? (string) $property : '');
        }, ARRAY_FILTER_USE_BOTH);

        return array_is_list($conditions) ? array_values($allowed) : $allowed;
    }

    /**
     * @param array<array-key, mixed> $rows
     * @param callable(string): bool  $isRemoved
     *
     * @return array<array-key, mixed>
     */
    private static function removeFields(array $rows, callable $isRemoved): array
    {
        foreach ($rows as $key => $value) {
            if (\is_string($key) && $isRemoved($key)) {
                unset($rows[$key]);
            } elseif (\is_array($value)) {
                $rows[$key] = self::removeFields($value, $isRemoved);
            }
        }

        return $rows;
    }

    /**
     * Name of the field in lower case without alias and underscores.
     */
    private static function fieldName(string $property): string
    {
        return strtolower(str_replace('_', '', trim(substr((string) strrchr('.' . $property, '.'), 1))));
    }

    /**
     * Name of a core entity in lower case without the common namespace, null for other entities.
     */
    private static function coreEntityName(string $entity): ?string
    {
        $name = strtolower(ltrim($entity, '\\'));

        return str_starts_with($name, 'shopware\\models\\') ? substr($name, \strlen('shopware\\models\\')) : null;
    }
}
