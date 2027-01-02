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

namespace Shopware\Tests\Unit\PluginSdk;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Finds the places of the core that change orders, customers, articles and settings with SQL or delete them past the
 * models. Each has to tell plugins about the change ({@see \Nuevo5\PluginSdk\Internal\ChangeReports}) or is named
 * here with the reason why not. Tables whose name is put together at run time are not found.
 */
class ChangePlacesTest extends TestCase
{
    private const TABLES = 's_user|s_user_addresses|s_user_attributes|s_user_addresses_attributes|s_core_payment_data'
        . '|s_order|s_order_attributes|s_order_details|s_order_details_attributes|s_order_billingaddress|s_order_shippingaddress|s_order_documents|s_order_esd'
        . '|s_articles|s_articles_details|s_articles_attributes|s_articles_prices|s_articles_img|s_articles_categories|s_articles_categories_seo'
        . '|s_articles_information|s_articles_downloads|s_articles_esd|s_articles_similar|s_articles_relationships|s_articles_avoid_customergroups'
        . '|s_filter_articles|s_articles_supplier|s_articles_supplier_attributes|s_core_config_values|s_core_translations';

    /**
     * Models as they are named in the queries, with the aliases of the use statements
     */
    private const MODELS = 'Order|Customer|Address|PaymentData|Article|Product|ProductModel|Detail|ProductVariant|ProductAttribute|Supplier|Manufacturer|Price|Image|Esd|Link|Download';

    private const REPORTED = [
        'Nuevo5/AdminApi/Controller/CustomerDetailController.php:afterSave',
        'Nuevo5/AdminApi/Controller/CustomerDetailController.php:create',
        'Nuevo5/AdminApi/Controller/CustomerGroupController.php:delete',
        'Nuevo5/AdminApi/Controller/OrderDocumentController.php:delete',
        'Nuevo5/AdminApi/Controller/PriceGroupController.php:delete',
        'Nuevo5/AdminApi/Controller/PropertySetController.php:delete',
        'Nuevo5/AdminApi/SearchSettings/ListingElements.php:release',
        'Nuevo5/Components/Newsletter/NewsletterUnsubscriber.php:unsubscribe',
        'Nuevo5/Components/Withdrawal/WithdrawalService.php:noteAtOrder',
        'Nuevo5/PluginSdk/Internal/StockChanger.php:save',
        'Shopware/Bundle/AttributeBundle/Service/DataPersister.php:saveTranslation',
        'Shopware/Bundle/OrderBundle/Service/StockService.php:addProductDetail',
        'Shopware/Components/Api/Resource/Article.php:removeArticleDetails',
        'Shopware/Components/Api/Resource/Article.php:resetProductCategoryAssignment',
        'Shopware/Components/ConfigWriter.php:insert',
        'Shopware/Components/ConfigWriter.php:update',
        'Shopware/Components/Document.php:saveDocument',
        'Shopware/Components/Privacy/PrivacyService.php:cleanupGuestUsers',
        'Shopware/Components/Register/RegistrationCleanupService.php:cleanup',
        'Shopware/Components/Translation.php:deleteRows',
        'Shopware/Components/Translation.php:write',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleAction',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleCategories',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleCustomerGroups',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleData',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleProperties',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleRelated',
        'Shopware/Controllers/Backend/Article.php:duplicateArticleSimilar',
        'Shopware/Controllers/Backend/Article.php:removeAllConfiguratorVariants',
        'Shopware/Controllers/Backend/Order.php:deleteDocumentAction',
        'Shopware/Controllers/Backend/Property.php:removeSetRelationsFromProducts',
        'Shopware/Controllers/Backend/Widgets.php:sendMailToMerchantAction',
        'Shopware/Core/sAdmin.php:sGetPaymentMeanById',
        'Shopware/Core/sAdmin.php:sUpdatePayment',
        'Shopware/Core/sOrder.php:handleESDOrder',
        'Shopware/Core/sOrder.php:refreshOrderedVariant',
        'Shopware/Core/sOrder.php:sSaveBillingAddress',
        'Shopware/Core/sOrder.php:sSaveShippingAddress',
        'Shopware/Core/sOrder.php:saveOrder',
        'Shopware/Core/sOrder.php:setOrderStatus',
        'Shopware/Core/sOrder.php:setPaymentStatus',
        'Shopware/Plugins/Default/Core/PaymentMethods/Components/DebitPaymentMethod.php:savePaymentData',
        'Shopware/Plugins/Default/Core/PaymentMethods/Components/SepaPaymentMethod.php:savePaymentData',
    ];

    /**
     * Reason => places
     */
    private const NOT_REPORTED = [
        'signing in, failed attempts and mails of the registration' => [
            'Nuevo5/Frontend/LoginAsCustomerController.php:signIn',
            'Shopware/Bundle/AccountBundle/Service/CustomerUnlockService.php:unlock',
            'Shopware/Bundle/AccountBundle/Service/OptInLoginService.php:updateUserSentDate',
            'Shopware/Components/CustomerStream/CookieSubscriber.php:afterLogin',
            'Shopware/Components/Register/OptinCleanupService.php:cleanup',
            'Shopware/Core/sAdmin.php:failedLoginUser',
            'Shopware/Core/sAdmin.php:loginUser',
            'Shopware/Core/sAdmin.php:sCheckUser',
        ],
        'cancelled orders are no orders' => [
            'Nuevo5/AdminApi/Order/CancelledOrderContact.php:reserve',
            'Nuevo5/AdminApi/Order/CancelledOrderContact.php:send',
            'Shopware/Components/Privacy/PrivacyService.php:cleanupCanceledOrders',
            'Shopware/Core/sOrder.php:sCreateTemporaryOrder',
            'Shopware/Core/sOrder.php:sDeleteTemporaryOrder',
        ],
        'part of an order that is being saved and reported then' => [
            'Nuevo5/Components/Order/ShippingTaxStore.php:rebuild',
            'Nuevo5/Components/Voucher/OrderVoucherTypes.php:save',
        ],
        'only the time of the last change' => [
            'Nuevo5/AdminApi/Maintenance/SeoTask.php:batch',
            'Shopware/Core/sRewriteTable.php:sCreateRewriteTableArticles',
        ],
        'marks of the shop itself, no settings of the operator' => [
            'Shopware/Bundle/PluginInstallerBundle/Service/UniqueIdGenerator/UniqueIdGenerator.php:storeUniqueIdInDb',
            'Shopware/Bundle/SearchBundleDBAL/SearchTerm/SearchIndexer.php:setNextUpdateTimestamp',
            'Shopware/Commands/FirstRunWizardDisableCommand.php:execute',
            'Shopware/Commands/FirstRunWizardEnableCommand.php:execute',
            'Shopware/Components/CacheManager.php:clearRewriteCache',
            'Shopware/Components/CacheManager.php:clearSearchCache',
            'Shopware/Components/Plugin/FormSynchronizer.php:removeNotExistingElements',
            'Shopware/Components/Theme/DBALTimestampPersistor.php:updateTimestamp',
            'Shopware/Plugins/Default/Core/RebuildIndex/Components/SeoIndex.php:setCachedTime',
        ],
        'the same value, only stored in another way' => [
            'Nuevo5/Components/Config/Secret/SecretStorage.php:write',
        ],
        'assignments that follow from a change of a category' => [
            'Nuevo5/AdminApi/Category/CategoryCopies.php:copy',
            'Nuevo5/AdminApi/Category/CategoryPaths.php:repair',
            'Nuevo5/AdminApi/Maintenance/CategoryRepairTask.php:work',
            'Shopware/Components/CategoryHandling/CategoryDuplicator.php:duplicateCategoryArticleAssociations',
        ],
        'translations of other records' => [
            'Nuevo5/AdminApi/Category/CategoryCopies.php:copyTranslations',
            'Nuevo5/AdminApi/ContentType/EntryTranslations.php:remove',
            'Nuevo5/AdminApi/ContentType/EntryTranslations.php:removeAll',
            'Nuevo5/AdminApi/ContentType/EntryTranslations.php:removeFields',
            'Nuevo5/AdminApi/Emotion/EmotionWriter.php:copyTranslation',
            'Nuevo5/AdminApi/Emotion/EmotionWriter.php:dropTranslations',
            'Nuevo5/AdminApi/Property/PropertyWriter.php:deleteTranslations',
            'Shopware/Components/Api/Resource/Category.php:delete',
            'Shopware/Controllers/Backend/Emotion.php:copyElementTranslations',
        ],
        'a change of the free text field itself, for all records' => [
            'Nuevo5/AdminApi/FreeText/FieldValueTranslations.php:change',
            'Shopware/Commands/MigrateArticleAttributeTranslationsCommand.php:migrateTranslations',
        ],
        'creates and locks the row, then saves it with the translation service' => [
            'Nuevo5/AdminApi/Translation/TranslationStore.php:lock',
        ],
        'file extension of a replaced image' => [
            'Shopware/Bundle/MediaBundle/MediaReplaceService.php:replace',
        ],
        'bank data of a payment method that is deleted' => [
            'Nuevo5/AdminApi/Payment/PaymentMethodWriter.php:delete',
        ],
        'the variants before are deleted through the models' => [
            'Shopware/Controllers/Backend/Article.php:deleteVariantsForAllDeactivatedOptions',
        ],
        'queries of the article repository, reported by those who run them' => [
            'Shopware/Models/Article/Repository.php:getDeleteImageChildrenQueryBuilder',
            'Shopware/Models/Article/Repository.php:getRemoveAttributesQueryBuilder',
            'Shopware/Models/Article/Repository.php:getRemoveDetailQueryBuilder',
            'Shopware/Models/Article/Repository.php:getRemoveESDQueryBuilder',
            'Shopware/Models/Article/Repository.php:getRemoveImageQueryBuilder',
            'Shopware/Models/Article/Repository.php:getRemovePricesQueryBuilder',
        ],
    ];

    public function testEveryPlaceIsKnown(): void
    {
        $known = array_merge(self::REPORTED, ...array_values(self::NOT_REPORTED));
        static::assertSame($known, array_unique($known));
        $found = array_keys($this->places());

        static::assertSame([], array_values(array_diff($found, $known)), 'These places change records without telling plugins: report the change or name the reason here.');
        static::assertSame([], array_values(array_diff($known, $found)), 'These places no longer exist.');
    }

    public function testTheFilesReportTheirChanges(): void
    {
        $places = $this->places();
        foreach (self::REPORTED as $place) {
            static::assertMatchesRegularExpression('/ChangeReports|ChangeCollector/', $places[$place], $place);
        }
    }

    /**
     * @return array<string, string> source of the file by "file:function"
     */
    private function places(): array
    {
        $root = __DIR__ . '/../../../engine/';
        $patterns = [
            '/\b(?:UPDATE|DELETE(?:\s+\w+)?\s+FROM|(?:INSERT|REPLACE)(?:\s+IGNORE)?\s+INTO)\s+`?(?:' . self::TABLES . ')\b/i',
            '/->(?:insert|update|delete)\(\s*[\'"]`?(?:' . self::TABLES . ')\b/',
            '/\bMatchingRows::delete\([^,;]+,\s*[\'"](?:' . self::TABLES . ')\b/',
            '/->(?:update|delete)\(\s*(?:' . self::MODELS . ')::class\s*,/',
        ];
        $places = [];
        foreach (['Shopware', 'Nuevo5', 'Library'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . $directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                    continue;
                }
                $source = (string) file_get_contents($file->getPathname());
                foreach ($patterns as $pattern) {
                    if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) < 1) {
                        continue;
                    }
                    foreach ($matches[0] as [, $offset]) {
                        $before = substr($source, 0, $offset);
                        $line = ltrim(substr($before, (int) strrpos($before, "\n")));
                        if (str_starts_with($line, '*') || str_starts_with($line, '//')) {
                            continue;
                        }
                        preg_match_all('/function\s+&?(\w+)\s*\(/', $before, $functions);
                        $places[substr($file->getPathname(), \strlen($root)) . ':' . (end($functions[1]) ?: '-')] = $source;
                    }
                }
            }
        }
        ksort($places);

        return $places;
    }
}
