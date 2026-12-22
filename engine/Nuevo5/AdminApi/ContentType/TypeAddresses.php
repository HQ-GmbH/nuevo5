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

namespace Nuevo5\AdminApi\ContentType;

use Doctrine\DBAL\Connection;
use Enlight_Template_Manager;
use Nuevo5\AdminApi\MailTemplate\MailPreviewEngine;
use Nuevo5\AdminApi\MailTemplate\MailPreviewSettings;
use Nuevo5\AdminApi\MailTemplate\MailStringCompiler;
use Shopware\Bundle\ContentTypeBundle\Structs\Type as TypeStruct;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Slug\SlugInterface;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Addresses of a content type in the shops, and check and example of the template for the addresses of its entries.
 *
 * The template is Smarty and runs in the shop with every new index of the addresses. Here it runs before anybody has
 * saved it, therefore in the restricted engine of the mail previews.
 *
 * @phpstan-import-type Type from TypeDefinition
 */
final class TypeAddresses
{
    /**
     * The container gives the template engine, which depends on the current shop.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly Connection $connection,
        private readonly ModelManager $models,
        private readonly SlugInterface $slug,
        private readonly TypeSchema $schema,
        private readonly FieldTypes $fieldTypes,
    ) {
    }

    /**
     * Address of the overview in the active shops.
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    public function overview(string $name, string $origin): array
    {
        $controller = TypeRegistration::controller($name);

        return $this->addresses('sViewport=' . $controller . '&sAction=index', lcfirst($controller), $origin);
    }

    /**
     * Address of an entry in the active shops.
     *
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    public function entry(string $name, int $id, string $origin): array
    {
        $controller = TypeRegistration::controller($name);

        return $this->addresses(self::entryTarget($name, $id), lcfirst($controller) . '/detail/id/' . $id, $origin);
    }

    /**
     * Page of an entry as the SEO addresses name it (s_core_rewrite_urls.org_path).
     */
    public static function entryTarget(string $name, int $id): string
    {
        return sprintf('sViewport=%s&sAction=detail&id=%d', TypeRegistration::controller($name), $id);
    }

    /**
     * Whether Smarty can process the template.
     */
    public function isValid(string $template): bool
    {
        return $this->compiler()->check(['urlTemplate' => $template]) === [];
    }

    /**
     * Address of an entry, made of the newest one or of invented values; null if the template fails or gives nothing.
     *
     * @param Type                   $type
     * @param callable(): TypeStruct $struct
     */
    public function example(array $type, callable $struct): ?string
    {
        $entry = $type['name'] !== '' ? $this->schema->example(TypeSchema::table($type['name'])) ?? [] : [];
        $item = ['id' => (int) ($entry['id'] ?? 1)];
        foreach ($type['fields'] as $field) {
            $value = $entry[$field['name']] ?? null;
            $item[$field['name']] = \is_scalar($value) && $value !== '' ? $value : $this->invented($field);
        }
        try {
            $plain = json_decode((string) json_encode($struct()), true);
            $path = $this->compiler()->compileSmartyString($type['urlTemplate'], ['type' => $plain, 'item' => $item, 'context' => null]);
        } catch (Throwable) {
            return null;
        }

        return $this->clean($path) ?: null;
    }

    /**
     * Whether the overview would take the address of another page, e.g. of a category.
     */
    public function isTaken(string $name, string $label): bool
    {
        $controller = 'sViewport=' . TypeRegistration::controller($name);

        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM s_core_rewrite_urls WHERE path = ? AND main = 1 AND org_path <> ? AND org_path NOT LIKE ?',
            [$this->clean($label . '/'), $controller, addcslashes($controller, '\\%_') . '&%']
        ) > 0;
    }

    /**
     * @return list<array{shopId: int, shop: string, url: string, seo: bool}>
     */
    private function addresses(string $target, string $fallback, string $origin): array
    {
        $paths = $this->connection->fetchAllKeyValue(
            'SELECT subshopID, path FROM s_core_rewrite_urls WHERE org_path = ? AND main = 1 ORDER BY id',
            [$target]
        );
        $repository = $this->models->getRepository(Shop::class);
        $addresses = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM s_core_shops WHERE active = 1 ORDER BY `default` DESC, position, id') as $shopId) {
            $shop = $repository->getActiveById((int) $shopId);
            if ($shop === null) {
                continue;
            }
            $host = (string) $shop->getHost();
            $base = ($host !== '' ? ($shop->getSecure() ? 'https://' : 'http://') . $host : $origin) . rtrim((string) $shop->getBaseUrl(), '/');
            $path = $paths[$shopId] ?? null;
            $addresses[] = [
                'shopId' => (int) $shopId,
                'shop' => (string) $shop->getName(),
                'url' => $base . '/' . ($path !== null ? ltrim((string) $path, '/') : $fallback),
                'seo' => $path !== null,
            ];
        }

        return $addresses;
    }

    /**
     * @param array{name: string, label: string, type: string, options: list<array{value: string, label: string}>, ...} $field
     */
    private function invented(array $field): string|int
    {
        return match ($this->fieldTypes->get($field['type'], [])->kind) {
            FieldType::KIND_INTEGER, FieldType::KIND_BOOLEAN, FieldType::KIND_MEDIA => 1,
            FieldType::KIND_DATE => date('Y-m-d'),
            FieldType::KIND_CHOICE => $field['options'][0]['value'] ?? '',
            default => $field['label'],
        };
    }

    /**
     * As sRewriteTable::sCleanupPath()
     */
    private function clean(string $path): string
    {
        return ltrim(strtr(implode('/', array_map($this->slug->slugify(...), explode('/', $path))), ['-.' => '.']), '/');
    }

    private function compiler(): MailStringCompiler
    {
        $engine = $this->container->get('template');
        \assert($engine instanceof Enlight_Template_Manager);
        $config = $this->container->get('config');
        \assert($config instanceof Shopware_Components_Config);

        return new MailStringCompiler(MailPreviewEngine::create($engine, new MailPreviewSettings(static fn (string $name): mixed => $config->get($name))));
    }
}
