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

namespace Nuevo5\AdminApi\Setup;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Cronjob\CronStatus;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\ShopPage\PageInput;
use Nuevo5\AdminApi\SystemCheck\Check\ShopSettings;
use Nuevo5\Components\Update\SoftwareUpdates;
use Nuevo5\Components\Update\UpdateSettings;

/**
 * The items of the setup checklist in their order (docs/backend/setup-checklist.md, "Punkte"). What the system check
 * already looks for is only named here, not checked a second time.
 */
class SetupItems
{
    /**
     * Texts nuevo5 is delivered with: the filler text of the shop pages and the note above the template of the
     * accessibility statement.
     */
    private const EXAMPLE_TEXTS = ['%Isericordaliter Occatio%', '%[Vorlage: %'];

    /**
     * Shop pages by their name, in German and English
     */
    private const PAGES = [
        'no_imprint' => '/impressum|imprint|legal notice/iu',
        'no_privacy' => '/datenschutz|privacy/iu',
        'no_terms' => '/\bAGB\b|geschäftsbedingungen|terms (?:and|&|of)|general terms|conditions of/iu',
        'no_withdrawal' => '/widerruf|withdrawal|revocation|cancellation/iu',
    ];

    /**
     * Shipping method and price of the installation
     */
    private const EXAMPLE_SHIPPING = ['Standard Versand', 'Standard shipping'];
    private const EXAMPLE_COSTS = 3.9;

    private const DEFAULT_LOGO = 'frontend/_public/src/img/logos/logo--tablet.png';

    /**
     * Whether the cron jobs stand still right now is a matter of the system check. The installation contains starts of
     * years ago.
     */
    private const CRON_DAYS = 30;

    public function __construct(
        private readonly Connection $connection,
        private readonly ShopSettings $settings,
        private readonly CronStatus $cronStatus,
        private readonly SoftwareUpdates $updates,
        private readonly UpdateSettings $updateSettings,
    ) {
    }

    /**
     * @return array<string, SetupItem> by key
     */
    public function all(): array
    {
        $items = [];
        foreach ([
            new SetupItem('shop-data', ['config', 'read'], $this->shopData(...), facts: fn (): array => $this->values('shopName')),
            new SetupItem('legal-pages', ['site', 'read'], $this->legalPages(...)),
            new SetupItem('mail', ['config', 'read'], $this->mail(...), facts: fn (): array => $this->values('mail')),
            new SetupItem('theme', ['theme', 'read'], $this->theme(...)),
            new SetupItem('document-logo', ['config', 'read'], $this->documentLogo(...)),
            new SetupItem('taxes', ['config', 'read'], $this->taxes(...), facts: $this->taxRates(...)),
            new SetupItem('shipping', ['shipping', 'read'], $this->shipping(...), ['shipping-incomplete', 'country-without-shipping'], $this->shippingMethods(...)),
            new SetupItem('payment', ['payment', 'read'], $this->payment(...), ['payment-unusable'], $this->paymentMethods(...)),
            new SetupItem('articles', ['article', 'read'], $this->articles(...)),
            new SetupItem('https', ['config', 'read'], static fn (): array => [], ['https-shop']),
            new SetupItem('cronjobs', ['config', 'read'], $this->cronjobs(...)),
            new SetupItem('software-updates', ['swagupdate', 'read'], $this->softwareUpdates(...)),
        ] as $item) {
            $items[$item->key] = $item;
        }

        return $items;
    }

    public function get(string $key): SetupItem
    {
        return $this->all()[$key] ?? throw ProblemException::notFound('Unknown item of the setup checklist.');
    }

    /**
     * @return array<int, string> names of the active shops
     */
    public function shopNames(): array
    {
        $names = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT id, name FROM s_core_shops WHERE active = 1 ORDER BY id') as $id => $name) {
            $names[(int) $id] = (string) $name;
        }

        return $names;
    }

    /**
     * An address of a domain that is reserved for examples: nobody reads it.
     */
    public static function isExampleAddress(string $address): bool
    {
        return preg_match('/@(?:[^@]+\.)?(?:example\.(?:com|net|org)|(?:example|invalid|test|localhost))$/iD', trim($address)) === 1;
    }

    /**
     * Whether a page is in a menu of the shop. One that is only in switched-off groups, e.g. "in progress", is a draft; a
     * group without a record may belong to a theme.
     *
     * @param array<array-key, mixed> $groups key => active
     */
    public static function isInMenu(string $grouping, array $groups): bool
    {
        $keys = PageInput::keys($grouping);

        return $keys === [] || array_filter($keys, static fn (string $key): bool => (int) ($groups[$key] ?? 1) === 1) !== [];
    }

    /**
     * Pages nobody finds by their name.
     *
     * @param list<string> $names names of active shop pages with content
     *
     * @return list<string> codes
     */
    public static function missingPages(array $names): array
    {
        $missing = [];
        foreach (self::PAGES as $code => $pattern) {
            if (preg_grep($pattern, $names) === []) {
                $missing[] = $code;
            }
        }

        return $missing;
    }

    /**
     * Logo of a theme for a shop: the theme itself comes first, then the themes it extends.
     *
     * @param array<int, int|null>                                  $parents theme => theme it extends
     * @param array<int, array{default: mixed, value?: mixed, ...}> $logos   by theme, "value" only if it was changed
     *
     * @return string|null null if no theme has the setting
     */
    public static function logo(int $theme, array $parents, array $logos): ?string
    {
        for ($current = $theme, $seen = []; $current !== null && !isset($seen[$current]); $current = $parents[$current] ?? null) {
            $seen[$current] = true;
            if (isset($logos[$current])) {
                $logo = $logos[$current]['value'] ?? $logos[$current]['default'];

                return \is_string($logo) ? $logo : '';
            }
        }

        return null;
    }

    /**
     * Whether the area "Logo" of a document shows anything: a picture, a text or a background of its style.
     */
    public static function showsLogo(string $value, string $style): bool
    {
        return preg_match('/<(?:img|svg|object)\b/i', $value) === 1
            || preg_match('/[^\s\x{A0}]/u', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === 1
            || stripos($style, 'url(') !== false;
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function shopData(): iterable
    {
        foreach (['shopName' => 'default_name', 'company' => 'no_company', 'address' => 'no_address'] as $name => $code) {
            $default = $this->settings->defaultOf($name);
            yield from self::inShops($code, array_filter(
                $this->settings->ofActiveShops($name),
                static fn (mixed $value): bool => self::isEmpty($value) || $value === $default
            ));
        }
    }

    /**
     * Finds out only whether there are pages and whether the text of the installation is still there, never whether a
     * text is right.
     *
     * @return iterable<SetupFinding>
     */
    private function legalPages(): iterable
    {
        $groups = $this->connection->fetchAllKeyValue('SELECT `key`, active FROM s_cms_static_groups');
        // Long texts: comparing bytes takes a fraction of the time
        $pages = array_filter($this->connection->fetchAllAssociative(
            "SELECT description, `grouping`, shop_ids, COALESCE(link, '') = '' AND (html LIKE CAST(? AS BINARY) OR html LIKE CAST(? AS BINARY)) AS is_example
               FROM s_cms_static
              WHERE active = 1 AND (COALESCE(link, '') <> '' OR TRIM(LEFT(COALESCE(html, ''), 1000)) <> '')",
            self::EXAMPLE_TEXTS
        ), static fn (array $page): bool => self::isInMenu((string) $page['grouping'], $groups));
        yield from self::counted('example_text', array_filter($pages, static fn (array $page): bool => (int) $page['is_example'] === 1));

        $missing = [];
        foreach ($this->shopsWithKnownNames() as $shop) {
            $names = [];
            foreach ($pages as $page) {
                $only = PageInput::shopIds($page['shop_ids'] !== null ? (string) $page['shop_ids'] : null);
                if ($only === [] || \in_array($shop, $only, true)) {
                    $names[] = (string) $page['description'];
                }
            }
            foreach (self::missingPages($names) as $code) {
                $missing[$code][$shop] = true;
            }
        }
        foreach (array_keys(self::PAGES) as $code) {
            yield from self::inShops($code, $missing[$code] ?? []);
        }
    }

    /**
     * Active shops in the languages of the names above. A page for a shop in another language cannot be recognised, so
     * such shops only count if there is no other.
     *
     * @return list<int>
     */
    private function shopsWithKnownNames(): array
    {
        $locales = $this->connection->fetchAllKeyValue('SELECT s.id, l.locale FROM s_core_shops s LEFT JOIN s_core_locales l ON l.id = s.locale_id WHERE s.active = 1 ORDER BY s.id');
        $known = array_filter($locales, static fn (?string $locale): bool => preg_match('/^(?:de|en)_/', (string) $locale) === 1);

        return array_map('intval', array_keys($known !== [] ? $known : $locales));
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function mail(): iterable
    {
        yield from self::inShops('example_address', array_filter(
            $this->settings->ofActiveShops('mail'),
            static fn (mixed $value): bool => self::isEmpty($value) || !\is_string($value) || !str_contains($value, '@') || self::isExampleAddress($value)
        ));
        yield from self::inShops('only_file', array_filter($this->settings->ofActiveShops('mailer_mailer'), static fn (mixed $value): bool => $value === 'file'));
        $addresses = $this->connection->fetchFirstColumn('SELECT email FROM s_cms_support WHERE active = 1');
        yield from self::counted('example_form', array_filter($addresses, static fn (mixed $address): bool => self::isExampleAddress((string) $address)));
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function theme(): iterable
    {
        $parents = [];
        foreach ($this->connection->fetchAllKeyValue('SELECT id, parent_id FROM s_core_templates') as $id => $parent) {
            $parents[(int) $id] = $parent !== null ? (int) $parent : null;
        }
        $shops = $this->connection->fetchAllKeyValue('SELECT id, template_id FROM s_core_shops WHERE active = 1 AND main_id IS NULL AND template_id IS NOT NULL');
        $default = [];
        foreach ($shops as $shopId => $theme) {
            $logos = [];
            foreach ($this->connection->fetchAllAssociative(
                "SELECT e.template_id, e.default_value, v.value
                   FROM s_core_templates_config_elements e
                   LEFT JOIN s_core_templates_config_values v ON v.element_id = e.id AND v.shop_id = ?
                  WHERE e.name = 'desktopLogo'",
                [$shopId]
            ) as $row) {
                $logos[(int) $row['template_id']] = ['default' => self::stored($row['default_value'])] + ($row['value'] !== null ? ['value' => self::stored($row['value'])] : []);
            }
            if (\in_array(self::logo((int) $theme, $parents, $logos), ['', self::DEFAULT_LOGO], true)) {
                $default[(int) $shopId] = true;
            }
        }
        yield from self::inShops('default_logo', $default);
    }

    /**
     * The logo of the invoice. Without a text of its own a shop uses that of the default shop (Shopware_Components_Document).
     *
     * @return iterable<SetupFinding>
     */
    private function documentLogo(): iterable
    {
        $invoice = $this->connection->fetchAssociative(
            "SELECT d.id, COALESCE(b.value, '') AS value, COALESCE(b.style, '') AS style
               FROM s_core_documents d LEFT JOIN s_core_documents_box b ON b.documentID = d.id AND b.name = 'Logo'
              WHERE d.`key` = 'invoice' ORDER BY d.id LIMIT 1"
        );
        if ($invoice === false) {
            return;
        }
        $translations = $this->connection->fetchAllKeyValue("SELECT objectlanguage, objectdata FROM s_core_translations WHERE objecttype = 'documents' AND objectkey = 1");
        $missing = [];
        foreach (array_keys($this->shopNames()) as $shop) {
            $texts = self::stored($translations[$shop] ?? null);
            $own = \is_array($texts) ? $texts[(int) $invoice['id']] ?? [] : [];
            if (!self::showsLogo((string) (($own['Logo_Value'] ?? '') ?: $invoice['value']), (string) (($own['Logo_Style'] ?? '') ?: $invoice['style']))) {
                $missing[$shop] = true;
            }
        }
        yield from self::inShops('no_logo', $missing);
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function taxes(): iterable
    {
        if ($this->taxRates() === []) {
            yield new SetupFinding('no_rate');
        }
    }

    /**
     * @return list<string>
     */
    private function taxRates(): array
    {
        return $this->names('SELECT description FROM s_core_tax ORDER BY tax DESC, id');
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function shipping(): iterable
    {
        // Surcharges and discounts (types 2 to 4) are no way to ship
        $methods = $this->connection->fetchAllKeyValue('SELECT id, name FROM s_premium_dispatch WHERE active = 1 AND `type` IN (0, 1)');
        if ($methods === []) {
            yield new SetupFinding('no_method');
        } elseif (\count($methods) === 1 && \in_array(reset($methods), self::EXAMPLE_SHIPPING, true)) {
            $costs = $this->connection->fetchFirstColumn('SELECT value FROM s_premium_shippingcosts WHERE dispatchID = ?', [key($methods)]);
            if (\count($costs) === 1 && abs((float) $costs[0] - self::EXAMPLE_COSTS) < 0.001) {
                yield new SetupFinding('example_method');
            }
        }
    }

    /**
     * @return list<string>
     */
    private function shippingMethods(): array
    {
        return $this->names('SELECT name FROM s_premium_dispatch WHERE active = 1 AND `type` IN (0, 1) ORDER BY position, id');
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function payment(): iterable
    {
        $methods = $this->connection->fetchFirstColumn('SELECT name FROM s_core_paymentmeans WHERE active = 1');
        if ($methods === []) {
            yield new SetupFinding('no_method');
        }
        if (\in_array('prepayment', $methods, true)) {
            yield from self::inShops('no_bank_account', array_filter($this->settings->ofActiveShops('bankAccount'), self::isEmpty(...)));
            if ($this->hasBankPlaceholder()) {
                yield new SetupFinding('bank_placeholder');
            }
        }
    }

    /**
     * Order confirmations of older installations name "###" as bank account, in every language of the shop.
     */
    private function hasBankPlaceholder(): bool
    {
        return $this->connection->fetchOne(
            "SELECT m.id FROM s_core_config_mails m
               LEFT JOIN s_core_translations t ON t.objecttype = 'config_mails' AND t.objectkey = m.id AND t.objectdata LIKE :placeholder
              WHERE m.name = 'sORDER' AND (m.content LIKE :placeholder OR m.contentHTML LIKE :placeholder OR t.id IS NOT NULL) LIMIT 1",
            ['placeholder' => '%: ###%']
        ) !== false;
    }

    /**
     * @return list<string>
     */
    private function paymentMethods(): array
    {
        return $this->names('SELECT description FROM s_core_paymentmeans WHERE active = 1 ORDER BY position, id');
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function articles(): iterable
    {
        if ($this->connection->fetchOne('SELECT id FROM s_articles WHERE active = 1 LIMIT 1') === false) {
            yield new SetupFinding($this->connection->fetchOne('SELECT id FROM s_articles LIMIT 1') === false ? 'no_article' : 'none_active');
        }
    }

    /**
     * @return iterable<SetupFinding>
     */
    private function cronjobs(): iterable
    {
        $last = $this->cronStatus->read()['lastStartAt'];
        if ($last === null) {
            yield new SetupFinding('not_set_up');
        } elseif (strtotime($last) < strtotime('-' . self::CRON_DAYS . ' days')) {
            yield new SetupFinding('never_started');
        }
    }

    /**
     * Only where updates from the backend are possible at all.
     *
     * @return iterable<SetupFinding>
     */
    private function softwareUpdates(): iterable
    {
        if (!$this->updateSettings->read()['enabled'] && $this->updates->blockers() === []) {
            yield new SetupFinding('off');
        }
    }

    /**
     * @return list<string> the different values of the active shops
     */
    private function values(string $name): array
    {
        return array_values(array_unique(array_map(
            static fn (mixed $value): string => trim((string) $value),
            array_filter($this->settings->ofActiveShops($name), static fn (mixed $value): bool => \is_scalar($value) && !self::isEmpty($value))
        )));
    }

    /**
     * @return list<string>
     */
    private function names(string $sql): array
    {
        return array_map('strval', $this->connection->fetchFirstColumn($sql));
    }

    /**
     * @param array<mixed> $found
     *
     * @return iterable<SetupFinding>
     */
    private static function counted(string $code, array $found): iterable
    {
        if ($found !== []) {
            yield new SetupFinding($code, \count($found));
        }
    }

    /**
     * @param array<int, mixed> $found by shop
     *
     * @return iterable<SetupFinding>
     */
    private static function inShops(string $code, array $found): iterable
    {
        if ($found !== []) {
            yield new SetupFinding($code, \count($found), shops: array_keys($found));
        }
    }

    private static function isEmpty(mixed $value): bool
    {
        return !\is_scalar($value) || trim((string) $value) === '';
    }

    private static function stored(mixed $value): mixed
    {
        return \is_string($value) ? @unserialize($value, ['allowed_classes' => false]) : null;
    }
}
