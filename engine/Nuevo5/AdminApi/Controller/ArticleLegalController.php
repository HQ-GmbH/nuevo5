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
use Nuevo5\AdminApi\Article\ArticleTabWriter;
use Nuevo5\AdminApi\Attribute\AdminRoute;
use Nuevo5\AdminApi\Form\ArticleLegalInput;
use Nuevo5\AdminApi\Form\AttributeForm;
use Nuevo5\AdminApi\Form\ConfigFieldMapper;
use Nuevo5\AdminApi\Http\JsonBody;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\Components\Legal\GpsrCheck;
use Shopware\Bundle\MediaBundle\MediaServiceInterface;
use Shopware\Components\Api\Resource\Article as ArticleResource;
use Shopware\Models\Media\Media;
use Symfony\Component\HttpFoundation\Request;

/**
 * Legal information of an article (step C3c9, docs/BACKEND-ARCHITEKTUR.md): manufacturer details and safety
 * information (GPSR, roadmap R4) and the durability guarantee with its label (roadmap R2). New compared with the Ext JS
 * module, which shows the attributes of migration 3030 only among the free text fields.
 *
 * The article fields are stored as before in s_articles_attributes of the main variant, through the attribute
 * persister of the core; the shop reads them there. The manufacturer details belong to the manufacturer
 * (s_articles_supplier_attributes) and are only shown here: they are changed in the manufacturer module (classic
 * backend, until the manufacturers follow in the new backend). The hint on missing details uses the same check as
 * GET /legal/gpsr/articles (Nuevo5\Components\Legal\GpsrCheck); it is a hint only, saving is never refused.
 *
 * Privileges: "article" / "read" to read, "save" to change.
 */
final class ArticleLegalController
{
    public const ATTRIBUTE_TABLE = 's_articles_attributes';

    public const SUPPLIER_TABLE = 's_articles_supplier_attributes';

    private const ID = ['id' => '[1-9][0-9]{0,9}'];

    private const SUPPLIER_COLUMNS = [
        'tradeName' => 'nuevo5_gpsr_name',
        'address' => 'nuevo5_gpsr_address',
        'email' => 'nuevo5_gpsr_email',
        'outsideEu' => 'nuevo5_gpsr_outside_eu',
        'responsibleName' => 'nuevo5_gpsr_rp_name',
        'responsibleAddress' => 'nuevo5_gpsr_rp_address',
        'responsibleEmail' => 'nuevo5_gpsr_rp_email',
    ];

    private readonly bool $lowestPriceActive;

    /**
     * @param array{display?: bool} $priceHistoryConfig block nuevo5_price_history of config.php (R7)
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly ArticleTabWriter $writer,
        private readonly AttributeForm $attributeForm,
        private readonly MediaServiceInterface $mediaService,
        array $priceHistoryConfig = [],
    ) {
        $this->lowestPriceActive = (bool) ($priceHistoryConfig['display'] ?? true);
    }

    /**
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/legal', methods: ['GET'], name: 'articles.legal', acl: 'article:read', requirements: self::ID)]
    public function detail(Request $request, AdminApiContext $context): array
    {
        return $this->load((int) $request->attributes->get('id'), $context);
    }

    /**
     * Changes the fields sent ("identifier", "warnings", "guaranteeYears", "guaranteeLabel", "perishableNotice"); null
     * or "" empties a field. A new label must be an image of the media manager. "changed" as for PUT /articles/{id}. A guarantee of
     * two years or less is saved; the answer lists it in "warnings" (code "years_min").
     *
     * @return array<string, mixed>
     */
    #[AdminRoute(path: '/articles/{id}/legal', methods: ['PUT'], name: 'articles.legal.update', acl: 'article:save', requirements: self::ID)]
    public function update(Request $request, AdminApiContext $context): array
    {
        $id = (int) $request->attributes->get('id');
        $guarded = $this->writer->guard($id, JsonBody::decode($request));
        $variantId = $guarded['variantId'];
        $checked = ArticleLegalInput::check($guarded['body']);
        $errors = $checked['errors'];
        $values = $checked['values'];

        $label = $values['guaranteeLabel'] ?? null;
        if ($label !== null) {
            $path = $this->mediaService->normalize($label);
            $stored = $this->stored($variantId)['guaranteeLabel'];
            if ($label !== $stored) {
                // Only images of the media manager, so that the shop can show the label
                $type = $this->connection->fetchOne('SELECT type FROM s_media WHERE path = ? AND albumID <> ?', [$path, ArticleImageController::TRASH_ALBUM_ID]);
                if ($type === false) {
                    $errors[] = ['field' => 'guaranteeLabel', 'code' => 'not_found'];
                } elseif ($type !== Media::TYPE_IMAGE) {
                    $errors[] = ['field' => 'guaranteeLabel', 'code' => 'image'];
                } else {
                    $values['guaranteeLabel'] = $path;
                }
            }
        }
        if ($errors !== []) {
            throw ProblemException::invalidFields($errors);
        }

        $attributes = [];
        foreach ($values as $name => $value) {
            $attributes[ArticleLegalInput::COLUMNS[$name]] = $value;
        }
        $this->writer->transaction(function (ArticleResource $resource) use ($id, $variantId, $attributes): void {
            // Sets the time of the change, as every save of the article page
            ArticleTabWriter::update($resource, $id, []);
            if ($attributes !== []) {
                $this->attributeForm->persist(self::ATTRIBUTE_TABLE, $variantId, $attributes);
            }
        });

        return $this->load($id, $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function load(int $id, AdminApiContext $context): array
    {
        $article = $this->connection->fetchAssociative(
            'SELECT a.changetime, a.main_detail_id, a.supplierID, s.name AS supplier_name
             FROM s_articles a LEFT JOIN s_articles_supplier s ON s.id = a.supplierID WHERE a.id = ?',
            [$id]
        );
        if ($article === false) {
            throw ProblemException::notFound('Unknown article.');
        }
        $values = (int) $article['main_detail_id'] > 0 ? $this->stored((int) $article['main_detail_id']) : array_fill_keys(array_keys(ArticleLegalInput::COLUMNS), null);
        $check = new GpsrCheck($this->connection);

        $manufacturer = null;
        if ($article['supplier_name'] !== null) {
            $supplierId = (int) $article['supplierID'];
            $fields = [];
            foreach (self::SUPPLIER_COLUMNS as $name => $column) {
                $fields[] = ['name' => $column, 'type' => $name === 'outsideEu' ? ConfigFieldMapper::TYPE_BOOLEAN : ConfigFieldMapper::TYPE_TEXT];
            }
            $stored = $this->attributeForm->values(self::SUPPLIER_TABLE, $supplierId, $fields);
            $manufacturer = ['id' => $supplierId, 'name' => (string) $article['supplier_name']];
            foreach (self::SUPPLIER_COLUMNS as $name => $column) {
                $value = $stored[$column] ?? null;
                $manufacturer[$name] = $name === 'outsideEu' ? $value === true : (\is_string($value) && trim($value) !== '' ? $value : null);
            }
        }

        return [
            'changed' => ArticleTabWriter::dateTime($article['changetime']),
            'values' => $values,
            'guaranteeLabelUrl' => $values['guaranteeLabel'] !== null ? $this->mediaService->getUrl($values['guaranteeLabel']) : null,
            'hints' => ArticleLegalInput::hints($values),
            // A guarantee of two years or less is saved, with a warning (decided 19.12.2026)
            'warnings' => ArticleLegalInput::warnings($values),
            'manufacturer' => $manufacturer,
            // Same check as the overview GET /legal/gpsr/articles, here also for inactive articles
            'missing' => $check->missingForArticle($id) ?? [],
            'settings' => [
                'gpsrActive' => $check->isActive(),
                // Lowest price of the last 30 days shown in the shop (config.php, nuevo5_price_history.display, R7)
                'lowestPriceActive' => $this->lowestPriceActive,
                'guaranteeLabelActive' => $check->isSwitchedOn('nuevo5GuaranteeLabelActive'),
            ],
            'manufacturerModuleId' => $this->manufacturerModuleId($context),
            'canSave' => $context->isAllowed('article', 'save'),
            'canSearchMedia' => $context->isAllowed('mediamanager', 'read'),
            'canUploadMedia' => $context->isAllowed('mediamanager', 'upload'),
        ];
    }

    /**
     * Stored article fields of the main variant.
     *
     * @return array<string, string|null>
     */
    private function stored(int $variantId): array
    {
        $fields = array_map(static fn (string $column): array => ['name' => $column, 'type' => ConfigFieldMapper::TYPE_TEXT], array_values(ArticleLegalInput::COLUMNS));
        $stored = $this->attributeForm->values(self::ATTRIBUTE_TABLE, $variantId, $fields);
        $values = [];
        foreach (ArticleLegalInput::COLUMNS as $name => $column) {
            $value = $stored[$column] ?? null;
            $values[$name] = \is_string($value) && trim($value) !== '' ? $value : null;
        }

        return $values;
    }

    /**
     * Menu entry of the manufacturer module of the classic backend, for the link "edit manufacturer"; null without
     * the privilege to see it.
     */
    private function manufacturerModuleId(AdminApiContext $context): ?int
    {
        if (!$context->isVisible('supplier', 'read')) {
            return null;
        }
        $id = $this->connection->fetchOne(
            "SELECT m.id FROM s_core_menu m LEFT JOIN s_core_plugins p ON p.id = m.pluginID
             WHERE m.controller = 'Supplier' AND m.active = 1 AND (m.pluginID IS NULL OR p.active = 1)
             ORDER BY m.id LIMIT 1"
        );

        return $id === false ? null : (int) $id;
    }
}
