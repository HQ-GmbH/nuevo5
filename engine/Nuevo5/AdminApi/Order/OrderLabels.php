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

namespace Nuevo5\AdminApi\Order;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Shopware\Models\Shop\Locale;
use Shopware_Components_Snippet_Manager;
use Shopware_Components_Translation;

/**
 * Names shown with orders, in the language of the backend user, as the Ext JS order module shows them: order and
 * payment states from the snippets of StateTranslatorService (read without saving missing snippets), payment and
 * dispatch methods and document types from the translations of the shop (Shopware_Components_Translation).
 */
final class OrderLabels
{
    private ?int $localeId = null;

    /**
     * @var array<string, array<int|string, mixed>>
     */
    private array $cache = [];

    public function __construct(
        private readonly Connection $connection,
        private readonly Shopware_Components_Snippet_Manager $snippets,
        private readonly Shopware_Components_Translation $translation,
    ) {
    }

    /**
     * Uses the locale of the signed-in user for all following names.
     */
    public function forUser(AdminApiContext $context): self
    {
        $locale = $context->getIdentity()->locale ?? null;
        if ($locale instanceof Locale) {
            $this->snippets->setLocale($locale);
            $this->localeId = $locale->getId();
        }

        return $this;
    }

    /**
     * Translated names of the order and payment states, by group ("state", "payment") and id.
     *
     * @return array{state: array<int, string>, payment: array<int, string>}
     */
    public function states(): array
    {
        $namespaces = [
            'state' => $this->snippets->getNamespace('backend/static/order_status'),
            'payment' => $this->snippets->getNamespace('backend/static/payment_status'),
        ];
        $names = ['state' => [], 'payment' => []];
        foreach ($this->connection->fetchAllAssociative('SELECT id, name, `group` FROM s_core_states ORDER BY position, id') as $row) {
            $group = (string) $row['group'];
            if ($group !== 'state' && $group !== 'payment') {
                continue;
            }
            $name = (string) $row['name'];
            $names[$group][(int) $row['id']] = self::translated($namespaces[$group]->get($name), $name);
        }

        return $names;
    }

    /**
     * Name of the default mail template (sORDERDOCUMENTS) in the mail window, as the Ext JS backend names it.
     */
    public function defaultMailTemplate(): string
    {
        return self::translated($this->snippets->getNamespace('backend/order/main')->get('default_mail_template'), 'sORDERDOCUMENTS');
    }

    /**
     * @param array<int, string> $names
     *
     * @return array{id: int, name: string}
     */
    public static function state(array $names, int $id): array
    {
        return ['id' => $id, 'name' => $names[$id] ?? (string) $id];
    }

    /**
     * Translated name of a payment method, dispatch method or document type, or the stored name.
     *
     * @param 'config_payment'|'config_dispatch'|'documents' $type
     */
    public function name(string $type, int $id, string $name): string
    {
        $field = match ($type) {
            'config_payment' => 'description',
            'config_dispatch' => 'dispatch_name',
            'documents' => 'name',
        };

        return self::translated($this->translations($type)[$id][$field] ?? null, $name);
    }

    /**
     * @return array<int|string, mixed>
     */
    private function translations(string $type): array
    {
        if ($this->localeId === null) {
            return [];
        }
        // By language: the background worker goes through exports of several users
        $key = $this->localeId . ':' . $type;
        if (!isset($this->cache[$key])) {
            $translations = $this->translation->readBatchWithFallback($this->localeId, $this->translation->getFallbackLocaleId($this->localeId), $type);
            $this->cache[$key] = \is_array($translations) ? $translations : [];
        }

        return $this->cache[$key];
    }

    private static function translated(mixed $translation, string $name): string
    {
        return \is_string($translation) && trim($translation) !== '' ? $translation : $name;
    }
}
