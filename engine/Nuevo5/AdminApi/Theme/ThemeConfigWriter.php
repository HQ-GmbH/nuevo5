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

namespace Nuevo5\AdminApi\Theme;

use Doctrine\DBAL\Connection;
use Nuevo5\AdminApi\Form\ChangeGuard;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Components\Theme\Service;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Models\Shop\TemplateConfig\Element;

/**
 * Saves settings of a theme for a shop. If the shop shows the theme, its design is compiled with the new values first;
 * if that fails, nothing is saved.
 */
class ThemeConfigWriter
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Service $service,
        private readonly ThemeCatalog $catalog,
        private readonly ThemeConfigForm $form,
        private readonly ThemeChange $change,
    ) {
    }

    /**
     * @param array<string, mixed> $body {"values": {"brand-primary": "#005A9C", "link-color": null}, "changed": "…"}
     *
     * @return array{compiledShopIds: list<int>, cachesCleared: bool}
     */
    public function save(Template $template, Shop $shop, array $body): array
    {
        $themeId = (int) $template->getId();
        $shopId = (int) $shop->getId();

        return $this->change->run(function () use ($template, $themeId, $shopId, $body): array {
            $this->connection->fetchOne('SELECT id FROM s_core_templates WHERE id = ? FOR UPDATE', [$themeId]);
            $before = $this->form->changed($themeId, $shopId);
            $body = ChangeGuard::check($before, $body, 'The settings of the theme were changed in the meantime.');
            foreach (array_diff(array_keys($body), ['values']) as $name) {
                throw ProblemException::invalidFields([['field' => (string) $name, 'code' => 'unknown']]);
            }
            $values = [];
            foreach ($this->normalize($template, $body['values'] ?? null) as $name => $value) {
                $values[] = ['elementName' => $name, 'shopId' => $shopId, 'value' => $value];
            }
            $this->service->saveConfig($template, $values);

            return $this->form->changed($themeId, $shopId) !== $before && \in_array($shopId, $this->catalog->shopsShowing($themeId), true) ? [$shopId] : [];
        });
    }

    /**
     * Values as they are stored; null becomes the default.
     *
     * @return array<string, mixed>
     */
    public function normalize(Template $template, mixed $input): array
    {
        if (!\is_array($input) || (array_is_list($input) && $input !== [])) {
            throw ProblemException::badRequest('"values" must be an object: name of the setting => value.');
        }
        $elements = [];
        /** @var Element $element */
        foreach ($template->getElements() as $element) {
            $elements[(string) $element->getName()] = $element;
        }
        $values = [];
        $errors = [];
        foreach ($input as $name => $value) {
            $name = (string) $name;
            $element = $elements[$name] ?? null;
            if ($element === null) {
                $errors[] = ['field' => $name, 'code' => 'unknown'];
                continue;
            }
            if ($value === null) {
                $values[$name] = $element->getDefaultValue();
                continue;
            }
            [$values[$name], $error] = ThemeConfigValue::normalize([
                'type' => (string) $element->getType(),
                'default' => $element->getDefaultValue(),
                'options' => array_column(array_filter((array) $element->getSelection(), 'is_array'), 'value'),
                'attributes' => (array) $element->getAttributes(),
                'allowBlank' => (bool) $element->getAllowBlank(),
                'lessCompatible' => (bool) $element->isLessCompatible(),
            ], $value);
            if ($error !== null) {
                $errors[] = ['field' => $name, 'code' => $error];
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        return $values;
    }
}
