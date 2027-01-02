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
use Nuevo5\AdminApi\Form\BodyFields;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\Components\Document\LogoText;
use Shopware\Components\CacheManager;
use Shopware\Components\ConfigWriter;
use Symfony\Component\HttpFoundation\Request;

/**
 * What a screen reader reads for the logo, for all document types of a shop (docs/backend/document-settings.md).
 */
final class DocumentLogoTextController
{
    private const SHOP = ['shopId' => '[1-9][0-9]{0,9}'];

    public function __construct(
        private readonly Connection $connection,
        private readonly LogoText $logoText,
        private readonly ConfigWriter $config,
        private readonly CacheManager $cacheManager,
    ) {
    }

    /**
     * @return array{shopId: int, text: string, shopName: string, changed: string}
     */
    #[AdminRoute(path: '/document-types/logo-text/{shopId}', methods: ['GET'], name: 'document_types.logo_text', acl: 'config:read', requirements: self::SHOP)]
    public function show(Request $request, AdminApiContext $context): array
    {
        return $this->state($this->shop($request));
    }

    /**
     * {"text": "Muster GmbH", "changed": …}; an empty text stands for the name of the shop.
     *
     * @return array{shopId: int, text: string, shopName: string, changed: string}
     */
    #[AdminRoute(path: '/document-types/logo-text/{shopId}', methods: ['PUT'], name: 'document_types.update_logo_text', acl: 'config:update', requirements: self::SHOP)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $shopId = $this->shop($request);
        $body = JsonBody::decode($request);
        $this->connection->transactional(function () use ($shopId, $body): void {
            $this->connection->fetchOne('SELECT id FROM s_core_config_elements WHERE name = ? FOR UPDATE', [LogoText::SETTING]);
            $body = ChangeGuard::check($this->state($shopId)['changed'], $body);
            $fields = new BodyFields($body, ['text']);
            if (!\array_key_exists('text', $body)) {
                $fields->error('text', 'required');
            }
            $text = $fields->optionalText('text', LogoText::MAX_LENGTH);
            if (preg_match('/[\x00-\x1F]/', $text) === 1) {
                $fields->error('text', 'invalid');
            }
            if (!TranslationStore::isStorable($text)) {
                $fields->error('text', 'characters');
            }
            $fields->assertValid();
            $this->config->save(LogoText::SETTING, $text, null, $shopId);
        });
        $this->cacheManager->clearConfigCache();

        return $this->state($shopId);
    }

    private function shop(Request $request): int
    {
        $shopId = (int) $request->attributes->get('shopId');
        if ($this->connection->fetchOne('SELECT 1 FROM s_core_shops WHERE id = ?', [$shopId]) === false) {
            throw ProblemException::notFound();
        }

        return $shopId;
    }

    /**
     * @return array{shopId: int, text: string, shopName: string, changed: string}
     */
    private function state(int $shopId): array
    {
        $text = $this->logoText->setting($shopId);

        return ['shopId' => $shopId, 'text' => $text, 'shopName' => $this->logoText->shopName($shopId), 'changed' => ChangeGuard::fingerprint(['text' => $text])];
    }
}
