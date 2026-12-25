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

namespace Nuevo5\AdminApi\DocumentType;

use Enlight_Template_Manager;
use Nuevo5\AdminApi\Form\DocumentTypeInput;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\MailTemplate\MailPreviewEngine;
use Nuevo5\AdminApi\MailTemplate\MailPreviewSettings;
use Nuevo5\AdminApi\MailTemplate\MailStringCompiler;
use Nuevo5\AdminApi\MailTemplate\MailTemplateError;
use Nuevo5\Components\Mail\MailTemplateEngine;
use Shopware\Components\Model\ModelManager;
use Shopware\Components\Pdf\HtmlToPdfRenderer;
use Shopware\Components\ShopRegistrationServiceInterface;
use Shopware\Models\Shop\Shop;
use Shopware_Components_Config;
use Shopware_Components_Document;
use Shopware_Components_Translation;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Throwable;

/**
 * Document of a type with invented order data, made by the document component of the core, so that theme and plugins
 * take part as in a real document. Nothing is saved and no number is taken: the component does neither for a preview.
 *
 * The texts of the elements are run with the rules of the mail template previews (MailPreviewEngine), because here
 * texts are run that nobody has saved yet.
 *
 * @phpstan-import-type Elements from DocumentTypeInput
 *
 * @phpstan-type Draft array{values: array<string, string|int>, elements: Elements, translation: array<string, string|null>}
 */
class DocumentPreview
{
    /**
     * Settings of the shop that belong on a document, for the list of placeholders
     */
    private const PLACEHOLDERS = ['shopName', 'company', 'address', 'bankAccount', 'taxNumber', 'mail'];

    private const COLUMNS = ['pageBreak' => 'pagebreak'];

    /**
     * The container gives the services that depend on the current shop, after the shop is registered.
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private readonly ModelManager $models,
        private readonly Shopware_Components_Translation $translation,
        private readonly DocumentTypeReader $reader,
        private readonly DocumentImages $images,
    ) {
    }

    /**
     * @param Draft    $draft         settings that are not saved, instead of the stored ones
     * @param int|null $shopId        null: the default shop; also shops that are not active yet
     * @param bool     $multiplePages repeats the sample articles until there is a second page
     */
    public function render(int $id, array $draft, ?int $shopId, bool $multiplePages, bool $withPdf): RenderedDocument
    {
        $stored = $this->reader->stored($id);
        $repository = $this->models->getRepository(Shop::class);
        $shop = $shopId === null ? $repository->getActiveDefault() : $repository->getById($shopId);
        if (!$shop instanceof Shop) {
            throw ProblemException::invalidFields([['field' => 'shopId', 'code' => 'not_found']]);
        }

        $level = ob_get_level();
        try {
            $this->container->get(ShopRegistrationServiceInterface::class)->registerShop($shop);
            $settings = $this->settings();
            $compiler = new MailStringCompiler(MailPreviewEngine::create($this->engine(), $settings));
            $html = null;
            $pdf = null;
            $error = null;
            try {
                $document = Shopware_Components_Document::initDocument(0, $id, [
                    'netto' => false,
                    'bid' => '',
                    'voucher' => null,
                    'date' => '',
                    'delivery_date' => '',
                    'shippingCostsAsPosition' => true,
                    'docComment' => '',
                    'forceTaxCheck' => false,
                    '_renderer' => 'pdf',
                    '_preview' => true,
                    '_previewSample' => true,
                    '_previewForcePagebreak' => $multiplePages,
                    '_previewShopId' => (int) $shop->getId(),
                    '_previewDraft' => [
                        'document' => self::columns($draft['values']),
                        'elements' => $draft['elements'],
                        'translation' => $draft['translation'],
                    ],
                    '_previewElementRenderer' => static function (string $name, string $text) use ($compiler): string {
                        try {
                            return $text === '' ? '' : $compiler->compileSmartyString($text, []);
                        } catch (Throwable $exception) {
                            throw MailTemplateError::fromThrowable('elements.' . $name . '.value', $exception);
                        }
                    },
                ]);
                $html = $document->renderHtml();
                $pdf = $withPdf ? $document->renderPdf($html) : null;
                $html = HtmlToPdfRenderer::screenHtml($html);
            } catch (Throwable $exception) {
                // Besides mistakes in an element e.g. a page template that is missing in the theme of the shop
                $error = MailTemplateError::fromThrowable('template', $exception);
            }
            $values = $draft['values'] + $stored;

            return new RenderedDocument(
                (int) $shop->getId(),
                $html,
                $pdf,
                $error,
                ['left' => (int) $values['left'], 'right' => (int) $values['right'], 'top' => (int) $values['top'], 'bottom' => (int) $values['bottom']],
                $settings->hidden(),
                $html !== null ? $this->images->unavailable($html) : [],
                $this->translatedFields((int) $shop->getId(), $id, $draft['translation'])
            );
        } finally {
            // Smarty leaves its buffer open if a template fails while it is running
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            // Texts of the backend do not depend on a shop
            $this->container->get('snippets')->resetShop();
        }
    }

    /**
     * Checks the Smarty syntax of element texts with the policy of the shop, so that only what fails in the shop is
     * reported.
     *
     * @param Elements $elements
     *
     * @return list<MailTemplateError>
     */
    public function check(array $elements): array
    {
        $texts = [];
        foreach ($elements as $name => $element) {
            if (isset($element['value'])) {
                $texts['elements.' . $name . '.value'] = $element['value'];
            }
        }

        return (new MailStringCompiler(MailTemplateEngine::create($this->engine()), []))->check($texts);
    }

    /**
     * Placeholders for texts of the elements, with their value in the default shop.
     *
     * @return list<array{code: string, name: string, example: string}>
     */
    public function placeholders(): array
    {
        $settings = $this->settings();
        $placeholders = [];
        foreach (self::PLACEHOLDERS as $name) {
            $value = $settings->value($name);
            $placeholders[] = ['code' => '{config name=' . $name . '}', 'name' => $name, 'example' => \is_scalar($value) ? mb_substr((string) $value, 0, 200) : ''];
        }

        return $placeholders;
    }

    /**
     * @param array<string, string|int> $values
     *
     * @return array<string, string|int>
     */
    private static function columns(array $values): array
    {
        $columns = [];
        foreach ($values as $field => $value) {
            $columns[self::COLUMNS[$field] ?? $field] = $value;
        }

        return $columns;
    }

    /**
     * Texts of the document that come from the translation of the shop.
     *
     * @param array<string, string|null> $draft
     *
     * @return list<string>
     */
    private function translatedFields(int $shopId, int $id, array $draft): array
    {
        $stored = $this->translation->read($shopId, 'documents')[$id] ?? [];
        $fields = $draft + (\is_array($stored) ? $stored : []);

        return array_values(array_map(strval(...), array_keys(array_filter(
            $fields,
            static fn (mixed $value, int|string $key): bool => !empty($value) && preg_match('/_(Value|Style)$/D', (string) $key) === 1,
            ARRAY_FILTER_USE_BOTH
        ))));
    }

    private function settings(): MailPreviewSettings
    {
        $config = $this->container->get('config');
        \assert($config instanceof Shopware_Components_Config);

        return new MailPreviewSettings(static fn (string $name): mixed => $config->get($name));
    }

    private function engine(): Enlight_Template_Manager
    {
        $engine = $this->container->get('template');
        \assert($engine instanceof Enlight_Template_Manager);

        return $engine;
    }
}
