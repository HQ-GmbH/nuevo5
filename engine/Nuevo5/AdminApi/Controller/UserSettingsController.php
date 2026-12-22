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
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\UserSettings\SettingSchema;
use Nuevo5\AdminApi\UserSettings\UserSetting;
use Nuevo5\AdminApi\UserSettings\UserSettingRegistry;
use Nuevo5\AdminApi\UserSettings\UserSettingStore;
use Symfony\Component\HttpFoundation\Request;

/**
 * Personal settings of the signed-in user, e.g. columns, saved views and the colour scheme. There is no way to name
 * another user. Not available with an access token.
 */
final class UserSettingsController
{
    public function __construct(
        private readonly UserSettingRegistry $registry,
        private readonly UserSettingStore $store,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/user-settings/{name}', methods: ['GET'], name: 'user_settings.get', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['name' => '[a-z0-9.-]{1,80}'])]
    public function get(Request $request, AdminApiContext $context): array
    {
        $userId = self::userId($context);
        $setting = $this->setting((string) $request->attributes->get('name'));

        return self::present($setting, $this->store->read($userId, $setting));
    }

    /**
     * Replaces the whole value.
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/user-settings/{name}', methods: ['PUT'], name: 'user_settings.update', acl: AdminRoute::ACL_AUTHENTICATED, requirements: ['name' => '[a-z0-9.-]{1,80}'])]
    public function update(Request $request, AdminApiContext $context): array
    {
        $userId = self::userId($context);
        $setting = $this->setting((string) $request->attributes->get('name'));
        $body = JsonBody::decode($request);
        if (!\array_key_exists('value', $body)) {
            throw ProblemException::invalidFields([['field' => 'value', 'code' => 'required']]);
        }
        if (array_keys($body) !== ['value']) {
            throw ProblemException::badRequest('Only "value" is possible.');
        }
        $value = $body['value'];
        $errors = SettingSchema::check($value, $setting->schema);
        if ($errors !== []) {
            throw ProblemException::invalidFields(\array_slice($errors, 0, 20));
        }
        \assert(\is_array($value));
        if (\strlen(UserSettingStore::encode($value, $setting)) > $setting->maxBytes) {
            throw ProblemException::invalidFields([['field' => 'value', 'code' => 'length']]);
        }
        $this->store->write($userId, $setting, $value);

        return self::present($setting, $value);
    }

    private function setting(string $name): UserSetting
    {
        return $this->registry->get($name) ?? throw ProblemException::notFound('Unknown setting.');
    }

    /**
     * @param array<string, mixed>|null $value
     *
     * @return array{name: string, value: mixed, stored: bool}
     */
    private static function present(UserSetting $setting, ?array $value): array
    {
        return [
            'name' => $setting->name,
            'value' => SettingSchema::encodable(($value ?? []) + $setting->default, $setting->schema),
            'stored' => $value !== null,
        ];
    }

    private static function userId(AdminApiContext $context): int
    {
        $id = (int) ($context->getIdentity()->id ?? 0);
        if ($context->getIntegrationTokenId() !== null || $id < 1) {
            throw new ProblemException(403, 'Forbidden', 'An access token has no personal settings.', extensions: ['code' => 'session_required']);
        }

        return $id;
    }
}
