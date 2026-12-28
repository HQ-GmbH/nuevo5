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

namespace Nuevo5\AdminApi\Settings;

use Doctrine\DBAL\Connection;
use Shopware\Components\Captcha\CaptchaRepository;
use Shopware_Components_Snippet_Manager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Values of the named Ext JS stores that the settings of the core use (Shopware.apps.Base.store.*, loaded by
 * Shopware_Controllers_Backend_Base). Stores with records of the shop are entity types (ConfigFieldMapper).
 */
final class CoreOptionSource implements SettingsOptionSource
{
    /**
     * Encoders for old hashes that cannot be chosen for new passwords, as in Shopware_Controllers_Backend_Base
     */
    private const OLD_ENCODERS = ['prehashed', 'legacybackendmd5'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly CaptchaRepository $captchas,
        private readonly ContainerInterface $container,
    ) {
    }

    public function choices(string $store, string $language): ?array
    {
        return match ($store) {
            'captcha' => $this->captchas(),
            'cookiemode' => $this->cookieModes(),
            'cornerposition' => $this->cornerPositions(),
            'pagenotfounddestinationoptions' => $this->pageNotFoundDestinations(),
            'passwordencoder' => $this->passwordEncoders($language),
            'orderstatus' => $this->states('state', 'backend/static/order_status'),
            'paymentstatus' => $this->states('payment', 'backend/static/payment_status'),
            'productboxlayout' => $this->productBoxLayouts(),
            default => null,
        };
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function captchas(): array
    {
        $choices = [];
        foreach ($this->captchas->getList() as $captcha) {
            $name = $captcha->getName();
            $choices[] = [$name, $this->text('backend/captcha/display_names', $name, ucfirst(strtolower($name)))];
        }

        return $choices;
    }

    /**
     * @return list<array{0: int, 1: string}>
     */
    private function cookieModes(): array
    {
        $choices = [];
        foreach ([0, 1, 2] as $mode) {
            $choices[] = [$mode, $this->text('backend/application/main', 'privacy/cookie_mode_option_' . $mode, (string) $mode)];
        }

        return $choices;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function cornerPositions(): array
    {
        $choices = [];
        foreach (['top-right' => 'Top right', 'bottom-right' => 'Bottom right', 'top-left' => 'Top left', 'bottom-left' => 'Bottom left'] as $position => $default) {
            $choices[] = [$position, $this->text('backend/application/main', 'corner_position/' . str_replace('-', '_', $position), $default)];
        }

        return $choices;
    }

    /**
     * Home page, error page or a landing page.
     *
     * @return list<array{0: int, 1: string}>
     */
    private function pageNotFoundDestinations(): array
    {
        $namespace = 'backend/base/page_not_found_destination_options';
        $choices = [
            [-2, $this->text($namespace, 'show_homepage', 'Show homepage')],
            [-1, $this->text($namespace, 'show_error_page', 'Show default error page')],
        ];
        $prefix = $this->text($namespace, 'emotion_page_prefix', 'Shopping world');
        $rows = $this->connection->fetchAllAssociative('SELECT id, name FROM s_emotion WHERE is_landingpage = 1 AND parent_id IS NULL AND preview_id IS NULL ORDER BY name, id');
        foreach ($rows as $row) {
            $choices[] = [(int) $row['id'], $prefix . ': ' . $row['name']];
        }

        return $choices;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function passwordEncoders(string $language): array
    {
        $choices = [['Auto', str_starts_with($language, 'de') ? 'Automatisch (empfohlen)' : 'Automatic (recommended)']];
        // Loaded here, because the service exists only once the plugins of the shop are loaded
        foreach ($this->container->get('passwordencoder')->getCompatibleEncoders() as $encoder) {
            $name = $encoder->getName();
            if (!\in_array(strtolower($name), self::OLD_ENCODERS, true)) {
                $choices[] = [$name, $name];
            }
        }

        return $choices;
    }

    /**
     * Order or payment states of the shop, own ones included.
     *
     * @param 'state'|'payment' $group
     *
     * @return list<array{0: int, 1: string}>
     */
    private function states(string $group, string $namespace): array
    {
        $choices = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, description FROM s_core_states WHERE `group` = ? ORDER BY position, id', [$group]) as $row) {
            $choices[] = [(int) $row['id'], $this->text($namespace, (string) $row['name'], (string) ($row['description'] ?? $row['name']))];
        }

        return $choices;
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function productBoxLayouts(): array
    {
        $namespace = 'backend/base/product_box_layout';

        return [
            ['basic', $this->text($namespace, 'settings_box_layout_basic_title', 'Detailed information')],
            ['minimal', $this->text($namespace, 'settings_box_layout_minimal_title', 'Only important information')],
            ['image', $this->text($namespace, 'settings_box_layout_image_title', 'Big image')],
        ];
    }

    private function text(string $namespace, string $name, string $default): string
    {
        $text = $this->snippets->getNamespace($namespace)->get($name, $default);

        return \is_string($text) && $text !== '' ? $text : $default;
    }
}
