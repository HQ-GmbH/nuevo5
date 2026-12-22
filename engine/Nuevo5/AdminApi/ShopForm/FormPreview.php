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

namespace Nuevo5\AdminApi\ShopForm;

use Closure;
use Nuevo5\AdminApi\Http\ProblemException;
use Shopware\Bundle\FormBundle\StringRendererServiceInterface;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\DependencyInjection\Container;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\PathResolver;
use Shopware\Components\Theme\TimestampPersistor;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Components_Snippet_Manager;
use Shopware_Components_Translation;
use Symfony\Component\HttpFoundation\Request;

/**
 * Shows a form as a shop would show it, with its translations and its theme, and the mail with the names of the fields as
 * input. Sends nothing and does not register the shop. The markup follows themes/Frontend/Bare/frontend/forms; captcha and
 * privacy notice depend on the settings of the shop and are left out.
 */
final class FormPreview
{
    /**
     * Fields that may be sent unsaved => column
     */
    private const TEXTS = [
        'name' => 'name',
        'email' => 'email',
        'emailSubject' => 'email_subject',
        'emailTemplate' => 'email_template',
        'text' => 'text',
        'text2' => 'text2',
    ];

    /**
     * Column => key in the translation, where they differ
     */
    private const TRANSLATED = ['email_subject' => 'emailSubject', 'email_template' => 'emailTemplate'];

    /**
     * For shops whose theme has no compiled style sheet
     */
    private const STYLE = 'body{font-family:sans-serif;font-size:14px;line-height:1.5}label{display:block;margin-top:12px}'
        . 'input:not([type=checkbox]):not([type=radio]),textarea,select{box-sizing:border-box;width:100%;padding:8px;border:1px solid #888}'
        . '.forms--description{font-size:12px;margin:4px 0 0}.forms--checkbox label,.forms--checkbox input{display:inline}.btn{margin-top:16px;padding:8px 24px}';

    /**
     * @param Closure(): MediaServiceInterface $mediaService
     */
    public function __construct(
        private readonly Container $container,
        private readonly ModelManager $models,
        private readonly FormReader $forms,
        private readonly Shopware_Components_Translation $translation,
        private readonly StringRendererServiceInterface $notes,
        private readonly Closure $mediaService,
        private readonly TimestampPersistor $themeTimes,
        private readonly PathResolver $themePaths,
    ) {
    }

    /**
     * @param array<string, mixed> $body "shopId" (null: the default shop) and unsaved values
     *
     * @return array{shopId: int, title: string, html: string, confirmationHtml: string, themeStyles: bool, translated: list<string>, mail: array<string, mixed>}
     */
    public function render(int $id, array $body, Request $request): array
    {
        $row = $this->forms->row($id) ?? throw ProblemException::notFound('Unknown form.');
        $shopId = $body['shopId'] ?? null;
        unset($body['shopId']);
        $errors = $shopId === null || \is_int($shopId) ? [] : [['field' => 'shopId', 'code' => 'type']];
        foreach ($body as $name => $value) {
            if (!isset(self::TEXTS[$name])) {
                $errors[] = ['field' => (string) $name, 'code' => 'unknown'];
            } elseif (!\is_string($value)) {
                $errors[] = ['field' => $name, 'code' => 'type'];
            } else {
                // Also what could not be saved yet, e.g. an empty name while typing
                $row[self::TEXTS[$name]] = $value;
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }
        $repository = $this->models->getRepository(Shop::class);
        $shop = $shopId === null ? $repository->getActiveDefault() : $repository->getById($shopId);
        if (!$shop instanceof Shop) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
        }

        $translated = $this->translateForm($shop, $row);
        $fields = $this->translateFields($shop, $this->forms->fieldRows($id), $translated);
        $snippets = $this->container->get('snippets');
        \assert($snippets instanceof Shopware_Components_Snippet_Manager);
        $snippets->setShop($shop);
        try {
            $css = $this->themeStyles($shop, $request);
            $content = $this->form($row, $fields, $snippets);
            $confirmation = '<div class="alert is--success is--rounded"><div class="alert--content">' . (string) $row['text2'] . '</div></div>';

            return [
                'shopId' => (int) $shop->getId(),
                'title' => (string) $row['name'],
                'html' => $this->document($content, $css, $request),
                'confirmationHtml' => trim((string) $row['text2']) === '' ? '' : $this->document($confirmation, $css, $request),
                'themeStyles' => $css !== null,
                'translated' => array_values(array_unique($translated)),
                'mail' => $this->mail($shop, $row, $fields),
            ];
        } finally {
            // Texts of the backend do not depend on a shop
            $snippets->resetShop();
        }
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $fields
     */
    private function form(array $row, array $fields, Shopware_Components_Snippet_Manager $snippets): string
    {
        $texts = $snippets->getNamespace('frontend/forms/elements');
        $star = (string) $snippets->getNamespace('frontend/register/index')->get('RequiredField', '*');
        $elements = new FormElements($this->container);
        $name = self::escape((string) $row['name']);
        $html = '<div class="forms--content content"><div class="forms--headline panel panel--body is--wide has--border is--rounded"><h1 class="forms--title">'
            . $name . '</h1><div class="forms--text">' . (string) $row['text'] . '</div></div>'
            . '<div class="forms--container panel has--border is--rounded"><div class="panel--title is--underline">' . $name . '</div>'
            . '<div class="panel--body"><form id="support"><div class="forms--inner-form panel--body">';
        foreach ($fields as $field) {
            $type = (string) $field['typ'];
            $input = $elements->input($field);
            $note = $this->notes->render((string) $field['note'], [], $field);
            if ($input === '' && $note === '') {
                continue;
            }
            $label = $elements->label($field);
            if ($input !== '' && $type !== 'checkbox' && $type !== 'hidden') {
                $html .= str_replace(['<label ', ':</label>'], ['<label class="field--label" ', '</label>'], $label);
            }
            $class = match ($type) {
                'textarea' => ' class="textarea"',
                'checkbox' => ' class="forms--checkbox"',
                'select' => ' class="field--select select-field"',
                default => '',
            };
            $html .= '<div' . $class . '>' . str_replace('%*%', $star, $input) . ($type === 'checkbox' ? str_replace(':', '', $label) : '') . '</div>'
                . ($note !== '' ? '<p class="forms--description">' . $note . '</p>' : '');
        }

        return $html . '<div class="forms--required">' . (string) $texts->get('SupportLabelInfoFields') . '</div>'
            . '<div class="buttons"><button class="btn is--primary" type="button">' . (string) $texts->get('SupportActionSubmit') . '</button></div>'
            . '</div></form></div></div></div>';
    }

    private function document(string $content, ?string $css, Request $request): string
    {
        $service = ($this->mediaService)();
        $local = $service->getAdapterType() === 'local';
        // Pictures of the media manager, by an address of this host if possible: the backend blocks other hosts
        $content = (string) preg_replace_callback('/\{media\s+path=(["\']?)([^"\'}]+)\1\s*\}/', static function (array $match) use ($service, $local, $request): string {
            $path = trim($match[2]);

            return self::escape($local ? $request->getBasePath() . '/' . ltrim($service->encode($path), '/') : (string) $service->getUrl($path));
        }, $content);

        return '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . ($css !== null ? '<link rel="stylesheet" href="' . self::escape($css) . '">' : '<style>' . self::STYLE . '</style>')
            . '</head><body><div style="padding:16px">' . $content . '</div></body></html>';
    }

    /**
     * Address of the style sheet the theme of the shop was compiled to
     */
    private function themeStyles(Shop $shop, Request $request): ?string
    {
        if ($shop->getTemplate() === null && ($shop->getMain() === null || $shop->getMain()->getTemplate() === null)) {
            return null;
        }
        $main = $shop->getMain() ?? $shop;
        $file = $this->themePaths->getCssFilePath($shop, $this->themeTimes->getCurrentTimestamp((int) $main->getId()));

        return is_file($file) ? $request->getBasePath() . '/web/cache/' . basename($file) : null;
    }

    /**
     * @param array<string, mixed>       $row
     * @param list<array<string, mixed>> $fields
     *
     * @return array<string, mixed>
     */
    private function mail(Shop $shop, array $row, array $fields): array
    {
        $stored = $this->container->get('config');
        \assert($stored instanceof Shopware_Components_Config);
        $config = (clone $stored)->setShop($shop);
        $general = ['sIP' => '192.0.2.1', 'sDateTime' => date('d.m.Y h:i:s'), 'sShopname' => (string) $config->get('shopName')];
        $values = [];
        $replyTo = null;
        foreach ($fields as $field) {
            $samples = self::samples($field);
            $values += $samples;
            if ($field['typ'] === 'email') {
                $replyTo = implode(' ', $samples);
            }
        }
        $names = FormReader::inputNames($fields);

        return [
            'from' => (string) $config->get('mail'),
            'to' => FormInput::recipients((string) $row['email']),
            'replyTo' => $replyTo,
            'subject' => Placeholders::fill((string) $row['email_subject'], $values, $general),
            'text' => Placeholders::fill((string) $row['email_template'], $values, $general),
            'problems' => [
                ...Placeholders::problems('emailSubject', (string) $row['email_subject'], $names),
                ...Placeholders::problems('emailTemplate', (string) $row['email_template'], $names),
            ],
        ];
    }

    /**
     * What a customer could have entered: the label in parentheses, or the first answer.
     *
     * @param array<string, mixed> $field
     *
     * @return array<string, string> by name of the input
     */
    private static function samples(array $field): array
    {
        $type = (string) $field['typ'];
        $value = (string) $field['value'];
        $label = trim(html_entity_decode(strip_tags((string) $field['label']), \ENT_QUOTES | \ENT_HTML5));
        $labels = $type === 'text2' ? explode(';', $label) : [$label];
        $samples = [];
        foreach (Placeholders::names($type, (string) $field['name']) as $index => $name) {
            $samples[$name] = match (true) {
                $type === 'hidden', $type === 'checkbox' => $value,
                \in_array($type, FieldInput::CHOICES, true) => FieldInput::choices($value)[0] ?? '',
                $type === 'date' => date('Y-m-d'),
                default => '(' . trim($labels[$index] ?? $label) . ')',
            };
        }

        return $samples;
    }

    /**
     * @param array<string, mixed> $row changed to the texts of the shop
     *
     * @return list<string> translated fields
     */
    private function translateForm(Shop $shop, array &$row): array
    {
        $fallback = $shop->getFallback();
        $translation = $this->translation->readWithFallback((string) $shop->getId(), $fallback !== null ? (string) $fallback->getId() : null, 'forms', (int) $row['id']);
        $translated = [];
        foreach (self::TEXTS as $name => $column) {
            $value = $translation[self::TRANSLATED[$column] ?? $column] ?? null;
            if (\is_string($value)) {
                $row[$column] = $value;
                $translated[] = $name;
            }
        }

        return $translated;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string>               $translated gets "fields" if a field is translated
     *
     * @return list<array<string, mixed>>
     */
    private function translateFields(Shop $shop, array $rows, array &$translated): array
    {
        $fields = array_column($rows, null, 'id');
        if ($fields === []) {
            return [];
        }
        $fallback = $shop->getFallback();
        foreach ($this->translation->readBatchWithFallback((string) $shop->getId(), $fallback !== null ? (string) $fallback->getId() : null, 'forms_elements', array_keys($fields), false) as $translation) {
            $key = (int) $translation['objectkey'];
            $values = $translation['objectdata'];
            if (!isset($fields[$key]) || !\is_array($values) || $values === []) {
                continue;
            }
            // As the shop: another type without a value of its own does not get the value of the original
            if (isset($values['typ']) && !isset($values['value']) && $values['typ'] !== $fields[$key]['typ']) {
                $values['value'] = '';
            }
            $fields[$key] = $values + $fields[$key];
            $translated[] = 'fields';
        }

        return array_values($fields);
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES);
    }
}
