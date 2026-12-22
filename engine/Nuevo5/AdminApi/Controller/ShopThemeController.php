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

use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Http\ResponseFactory;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Theme\ThemeAssignment;
use Nuevo5\AdminApi\Theme\ThemeCatalog;
use Nuevo5\AdminApi\Theme\ThemeFileManager;
use Nuevo5\AdminApi\Theme\ThemePreview;
use Nuevo5\AdminApi\Theme\ThemeSettings;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Themes of the shops (docs/admin-api/shop-themes.md): list, assignment, preview, settings of the compiler.
 */
final class ShopThemeController
{
    private const ID = ['id' => '[1-9][0-9]{0,9}'];
    private const SHOP_ID = ['shopId' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly ThemeCatalog $catalog,
        private readonly ThemeAssignment $assignment,
        private readonly ThemePreview $preview,
        private readonly ThemeSettings $settings,
        private readonly ThemeFileManager $files,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes', methods: ['GET'], name: 'shop_themes.list', acl: 'theme:read')]
    public function list(Request $request, AdminApiContext $context): array
    {
        return $this->overview();
    }

    /**
     * Reads the theme directories in, as opening the classic theme manager does.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/refresh', methods: ['POST'], name: 'shop_themes.refresh', acl: 'theme:read')]
    public function refresh(Request $request, AdminApiContext $context): array
    {
        $this->files->refresh();

        return $this->overview();
    }

    #[AdminRoute(path: '/shop-themes/{id}/image', methods: ['GET'], name: 'shop_themes.image', acl: 'theme:read', requirements: self::ID)]
    public function image(Request $request, AdminApiContext $context): Response
    {
        $directory = $this->catalog->directory($this->catalog->template((int) $request->attributes->get('id')));
        $file = $directory . '/' . ThemeCatalog::IMAGE;
        $size = $directory !== null && is_file($file) ? getimagesize($file) : false;
        $content = $size !== false && $size[2] === \IMAGETYPE_PNG ? file_get_contents($file) : false;
        if ($content === false) {
            throw ProblemException::notFound('The theme has no picture.');
        }

        return new Response($content, 200, ['Content-Type' => 'image/png']);
    }

    /**
     * {"themeId": 5, "changed": "…"}
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/assignments/{shopId}', methods: ['PUT'], name: 'shop_themes.assign', acl: 'theme:changeTheme', requirements: self::SHOP_ID)]
    public function assign(Request $request, AdminApiContext $context): array
    {
        $shopId = (int) $request->attributes->get('shopId');
        $result = $this->assignment->assign($shopId, JsonBody::decode($request));
        $shop = array_values(array_filter($this->catalog->shops(), static fn (array $shop): bool => $shop['id'] === $shopId))[0];
        try {
            // A preview would hide the new theme from this user
            $this->preview->stop($shopId, $context);
        } catch (Throwable $exception) {
            $this->logger->warning('The preview of a theme could not be ended.', ['shopId' => $shopId, 'exception' => $exception]);
        }

        return $shop + $result;
    }

    /**
     * {"themeId": 5, "shopId": 1}: link into the shop that shows the theme to this user only.
     *
     * @return array{url: string, expiresIn: int}
     */
    #[AdminRoute(path: '/shop-themes/previews', methods: ['POST'], name: 'shop_themes.preview', acl: 'theme:preview')]
    public function startPreview(Request $request, AdminApiContext $context): array
    {
        ThemePreview::requireSession($context);
        $fields = new BodyFields(JsonBody::decode($request), ['themeId', 'shopId']);
        $themeId = $fields->id('themeId', true);
        $shopId = $fields->id('shopId', true);
        $fields->assertValid();

        return $this->preview->start($this->catalog->usable((int) $themeId), (int) $shopId, $request, $context);
    }

    #[AdminRoute(path: '/shop-themes/previews/{shopId}', methods: ['DELETE'], name: 'shop_themes.preview.stop', acl: 'theme:preview', requirements: self::SHOP_ID)]
    public function stopPreview(Request $request, AdminApiContext $context): Response
    {
        ThemePreview::requireSession($context);
        $this->preview->stop((int) $request->attributes->get('shopId'), $context);

        return ResponseFactory::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/settings', methods: ['GET'], name: 'shop_themes.settings', acl: 'theme:configureSystem')]
    public function settings(Request $request, AdminApiContext $context): array
    {
        return $this->settings->read();
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/shop-themes/settings', methods: ['PUT'], name: 'shop_themes.settings.update', acl: 'theme:configureSystem')]
    public function saveSettings(Request $request, AdminApiContext $context): array
    {
        return $this->settings->save(JsonBody::decode($request));
    }

    /**
     * @return array<string, mixed>
     */
    private function overview(): array
    {
        return [
            'data' => $this->catalog->themes(),
            'shops' => $this->catalog->shops(),
            'unregistered' => $this->catalog->unregistered(),
            'filesBlocked' => $this->files->blocked(),
        ];
    }
}
