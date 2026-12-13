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
 * Corrects the delivered product export templates "Google Produktsuche" (tab-delimited text) and
 * "Google Produktsuche XML" (RSS 2.0) according to the Google Merchant Center product data specification:
 * English attribute names and values, EAN as GTIN, price and shipping cost with currency and decimal point,
 * unique ID per variant, shop URLs with the scheme of the shop, no logo path that no longer exists.
 *
 * Only templates whose header, body and footer still exactly match a delivered version are updated (compared by
 * SHA-256 hash of each field). Templates changed by the shop operator stay untouched.
 */
class Migrations_Migration3014 extends AbstractMigration
{
    /**
     * SHA-256 hashes of the delivered headers, bodies and footers of the text template. The bodies were delivered
     * with thumbnail size 1 (installation data) and with thumbnail size 4 (migration 212).
     */
    public const DELIVERED_TEXT = [
        'header' => ['7105894315def517d88eafe05605e59d2c2c0cd3a42ff9e0961747219b27c6fc'],
        'body' => [
            '5222d96e902ff2dc66b4df2a3e3252498d6aeb2a04c28de874302e2a5513dfac',
            'ca998c0098efa0bd7922ebcee3aa44f135a062cc407453e5d100a25955b0c999',
        ],
        'footer' => ['e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'],
    ];

    /**
     * SHA-256 hashes of the delivered headers, bodies and footers of the XML template (thumbnail size 1 and 4 as
     * above).
     */
    public const DELIVERED_XML = [
        'header' => ['a65e6da8ed62e00fb7b6fd0cb48e562d050e820ce9d0320e2ba1c89b4137cbfb'],
        'body' => [
            '3e1363f4b76342b96a7d9316d869c524126f8925f05577180ab8002274e4aff6',
            '7fbdf0c1d17bcba452614f4144fe003175cde04f9c3bd4778cf8ae51a643e11d',
        ],
        'footer' => ['88f5ae739bfeac6c521cb5ccb82e99dca72843143ba3aef3b3fc5759f67c823a'],
    ];

    public const TEXT_HEADER = <<<'TPL'
        {strip}
        id{#S#}
        title{#S#}
        description{#S#}
        link{#S#}
        image_link{#S#}
        price{#S#}
        brand{#S#}
        gtin{#S#}
        mpn{#S#}
        condition{#S#}
        product_type{#S#}
        shipping_weight{#S#}
        shipping(country:service:price){#S#}
        availability_date{#S#}
        availability
        {/strip}{#L#}
        TPL;

    public const TEXT_BODY = <<<'TPL'
        {strip}
        {* Availability: in_stock, out_of_stock, preorder or backorder (values of the Google product data specification) *}
        {if $sArticle.esd}{$availability = "in_stock"}
        {elseif $sArticle.laststock && $sArticle.instock <= 0}{$availability = "out_of_stock"}
        {elseif $sArticle.releasedate && $sArticle.releasedate|strtotime > $smarty.now}{$availability = "preorder"}
        {elseif $sArticle.instock > 0}{$availability = "in_stock"}
        {else}{$availability = "backorder"}{/if}
        {* GTIN: EAN of the product, only with 8, 12, 13 or 14 digits *}
        {$gtin = $sArticle.ean|strval|regex_replace:"/[\s-]+/":""}
        {* Shipping costs: adjust the payment method (name) and the country (ISO code) to your shop *}
        {$shippingCost = $sArticle|@shippingcost:"prepayment":"de"}
        {$sArticle.ordernumber|escape}{#S#}
        {$sArticle.name|strip_tags|strip|trim|truncate:150:"...":true|escape}{#S#}
        {$sArticle.description_long|strip_tags|html_entity_decode|strip|trim|truncate:5000:"...":true|escape}{#S#}
        {$sArticle.articleID|link:$sArticle.name|escape}{#S#}
        {$sArticle.image|image|escape}{#S#}
        {$sArticle.price|string_format:"%.2F"} {$sCurrency.currency}{#S#}
        {$sArticle.supplier|escape}{#S#}
        {if ctype_digit($gtin) && in_array(strlen($gtin), [8, 12, 13, 14])}{$gtin}{/if}{#S#}
        {$sArticle.suppliernumber|escape}{#S#}
        new{#S#}
        {$sArticle.articleID|category:" > "|escape}{#S#}
        {if $sArticle.weight > 0}{$sArticle.weight|string_format:"%.3F"} kg{/if}{#S#}
        {if is_numeric($shippingCost)}DE:Standard:{$shippingCost|string_format:"%.2F"} {$sCurrency.currency}{/if}{#S#}
        {if $availability == "preorder"}{$sArticle.releasedate|date_format:"Y-m-d"}T00:00{$sArticle.releasedate|date_format:"O"}{/if}{#S#}
        {$availability}
        {/strip}{#L#}
        TPL;

    public const TEXT_FOOTER = '';

    public const XML_HEADER = <<<'TPL'
        <?xml version="1.0" encoding="{#EN#}" ?>
        <rss version="2.0" xmlns:g="http://base.google.com/ns/1.0" xmlns:atom="http://www.w3.org/2005/Atom">
        <channel>
        {if $shopData.secure}{$shopScheme = "https"}{else}{$shopScheme = "http"}{/if}
            <atom:link href="{$shopScheme}://{$shopData.host}{$shopData.base_path}/backend/export/index/{$sSettings.filename|escape:"url"}?feedID={$sSettings.id}&amp;hash={$sSettings.hash|escape:"url"}" rel="self" type="application/rss+xml" />
            <title>{$sConfig.sSHOPNAME|escape}</title>
            <description>{$sConfig.sSHOPNAME|escape}</description>
            <link>{$shopScheme}://{$shopData.host}{if $shopData.base_url}{$shopData.base_url}{else}{$shopData.base_path}{/if}/</link>
            <language>DE</language>
        TPL;

    public const XML_BODY = <<<'TPL'
        {* Availability: in_stock, out_of_stock, preorder or backorder (values of the Google product data specification) *}
        {if $sArticle.esd}{$availability = "in_stock"}
        {elseif $sArticle.laststock && $sArticle.instock <= 0}{$availability = "out_of_stock"}
        {elseif $sArticle.releasedate && $sArticle.releasedate|strtotime > $smarty.now}{$availability = "preorder"}
        {elseif $sArticle.instock > 0}{$availability = "in_stock"}
        {else}{$availability = "backorder"}{/if}
        {* GTIN: EAN of the product, only with 8, 12, 13 or 14 digits *}
        {$gtin = $sArticle.ean|strval|regex_replace:"/[\s-]+/":""}
        {* Shipping costs: adjust the payment method (name) and the country (ISO code) to your shop *}
        {$shippingCost = $sArticle|@shippingcost:"prepayment":"de"}
        {* Optional: category ID of the Google product taxonomy, e.g. <g:google_product_category>371</g:google_product_category> *}
        <item>
            <g:id>{$sArticle.ordernumber|escape}</g:id>
            <title>{$sArticle.name|strip_tags|strip|trim|truncate:150:"...":true|escape}</title>
            <description>{$sArticle.description_long|strip_tags|strip|trim|truncate:5000:"...":true|escape}</description>
            <g:product_type>{$sArticle.articleID|category:" > "|escape}</g:product_type>
            <link>{$sArticle.articleID|link:$sArticle.name|escape}</link>
            <g:image_link>{$sArticle.image|image|escape}</g:image_link>
            <g:condition>new</g:condition>
            <g:availability>{$availability}</g:availability>
        {if $availability == "preorder"}
            <g:availability_date>{$sArticle.releasedate|date_format:"Y-m-d"}T00:00{$sArticle.releasedate|date_format:"O"}</g:availability_date>
        {/if}
            <g:price>{$sArticle.price|string_format:"%.2F"} {$sCurrency.currency|escape}</g:price>
        {if $sArticle.supplier}
            <g:brand>{$sArticle.supplier|escape}</g:brand>
        {/if}
        {if ctype_digit($gtin) && in_array(strlen($gtin), [8, 12, 13, 14])}
            <g:gtin>{$gtin}</g:gtin>
        {/if}
        {if $sArticle.suppliernumber}
            <g:mpn>{$sArticle.suppliernumber|escape}</g:mpn>
        {/if}
        {if is_numeric($shippingCost)}
            <g:shipping>
                <g:country>DE</g:country>
                <g:service>Standard</g:service>
                <g:price>{$shippingCost|string_format:"%.2F"} {$sCurrency.currency|escape}</g:price>
            </g:shipping>
        {/if}
        </item>
        TPL;

    public const XML_FOOTER = "</channel>\n</rss>";

    public function up($modus)
    {
        $this->addSql($this->buildUpdate(self::DELIVERED_TEXT, self::TEXT_HEADER, self::TEXT_BODY, self::TEXT_FOOTER));
        $this->addSql($this->buildUpdate(self::DELIVERED_XML, self::XML_HEADER, self::XML_BODY, self::XML_FOOTER));
    }

    /**
     * @param array{header: list<string>, body: list<string>, footer: list<string>} $delivered
     */
    private function buildUpdate(array $delivered, string $header, string $body, string $footer): string
    {
        $conditions = [];
        foreach ($delivered as $field => $hashes) {
            $conditions[] = sprintf(
                'SHA2(`%s`, 256) IN (%s)',
                $field,
                implode(', ', array_map([$this->connection, 'quote'], $hashes))
            );
        }

        return sprintf(
            'UPDATE `s_export` SET `header` = %s, `body` = %s, `footer` = %s WHERE %s',
            $this->connection->quote($header),
            $this->connection->quote($body),
            $this->connection->quote($footer),
            implode(' AND ', $conditions)
        );
    }
}
