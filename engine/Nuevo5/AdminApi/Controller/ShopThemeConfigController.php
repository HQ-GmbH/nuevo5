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

namespace Nuevo5\AdminApi\Controller;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\QueryValue;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Theme\ThemeCatalog;
use Nuevo5\AdminApi\Theme\ThemeConfigForm;
use Nuevo5\AdminApi\Theme\ThemeConfigWriter;
use Nuevo5\AdminApi\Theme\ThemeProblem;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Service;
use Shopware\Models\Shop\Locale;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Symfony\Component\HttpFoundation\Request;

/**
 * Settings of a theme per main shop (docs/admin-api/shop-themes.md).
 */
final class ShopThemeConfigController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly Service $service,
        private readonly ThemeCatalog $catalog,
        private readonly ThemeConfigForm $form,
        private readonly ThemeConfigWriter $writer,
    ) {
    }

    /**
     * Fields and values; ?shopId=… (default: the default shop).
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/{id}/config', methods: ['GET'], name: 'shop_themes.config', acl: 'theme:configureTheme', requirements: self::ID, query: ['shopId'])]
    public function read(Request $request, AdminApiContext $context): array
    {
        return $this->present((int) $request->attributes->get('id'), $this->shopId($request), $context);
    }

    /**
     * {"values": {"brand-primary": "#005A9C", "link-color": null}, "changed": "…"}; null: back to the default.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/{id}/config', methods: ['PUT'], name: 'shop_themes.config.update', acl: 'theme:configureTheme', requirements: self::ID, query: ['shopId'])]
    public function save(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $shopId = $this->shopId($request);
        $result = $this->writer->save($this->catalog->usable($id), $this->shop($shopId), JsonBody::decode($request));

        return $this->present($id, $shopId, $context) + $result;
    }

    /**
     * Colours and contrast with values that are not saved yet: {"values": {"brand-primary": "#005A9C"}}.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/{id}/config/check', methods: ['POST'], name: 'shop_themes.config.check', acl: 'theme:configureTheme', requirements: self::ID, query: ['shopId'])]
    public function check(Request $request, AdminApiContext $context): array
    {
        $template = $this->catalog->usable((int) $request->attributes->get('id'));
        $body = JsonBody::decode($request);
        if (array_diff(array_keys($body), ['values']) !== []) {
            throw ProblemException::badRequest('Send only "values".');
        }

        return $this->form->colors($template, $this->shop($this->shopId($request)), $this->writer->normalize($template, $body['values'] ?? null));
    }

    /**
     * @return array{data: list<array<string, mixed>>}
     */
    #[AdminRoute(path: '/shop-themes/{id}/config-sets', methods: ['GET'], name: 'shop_themes.config_sets', acl: 'theme:configureTheme', requirements: self::ID)]
    public function configSets(Request $request, AdminApiContext $context): array
    {
        return ['data' => $this->form->configSets($this->catalog->usable((int) $request->attributes->get('id')))];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(int $id, int $shopId, AdminApiContext $context): array
    {
        $template = $this->catalog->usable($id);
        $shop = $this->shop($shopId);
        $locale = $context->getIdentity()->locale ?? null;
        $themeName = static fn (Template $theme, Service $service): string => (string) $service->translateTheme($theme, [
            'name' => $theme->getName(), 'description' => '', 'author' => '', 'license' => '',
        ])['name'];

        return [
            'id' => $id,
            'key' => (string) $template->getTemplate(),
            'name' => $themeName($template, $this->service),
            'shopId' => $shopId,
            'usage' => match (true) {
                $shop->getTemplate()?->getId() === $id => 'active',
                \in_array($shopId, $this->catalog->shopsShowing($id), true) => 'inherited',
                default => 'none',
            },
        ] + $this->form->read($template, $shop, $locale instanceof Locale ? (string) $locale->getLocale() : '')
            + $this->form->colors($template, $shop);
    }

    private function shopId(Request $request): int
    {
        $default = (int) $this->connection->fetchOne('SELECT id FROM s_core_shops WHERE `default` = 1');

        return QueryValue::int($request, 'shopId', $default, 1, 4294967295);
    }

    private function shop(int $shopId): Shop
    {
        $shop = $this->models->find(Shop::class, $shopId);
        if (!$shop instanceof Shop) {
            throw ProblemException::notFound('Unknown shop.');
        }
        if ($shop->getMain() !== null) {
            throw ThemeProblem::conflict('language_shop', 'A language shop has the settings of its main shop.', ['mainShopId' => (int) $shop->getMain()->getId()]);
        }

        return $shop;
    }
}
