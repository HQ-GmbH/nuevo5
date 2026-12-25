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

namespace Nuevo5\Components\Emotion;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Shopware\Bundle\EmotionBundle\ComponentHandler\ArticleComponentHandler;
use Shopware\Bundle\EmotionBundle\Service\EmotionElementServiceInterface;
use Shopware\Bundle\EmotionBundle\Service\Gateway\EmotionGateway;
use Shopware\Bundle\EmotionBundle\Struct\Element;
use Shopware\Bundle\EmotionBundle\Struct\ElementConfig;
use Shopware\Bundle\EmotionBundle\Struct\ElementViewport;
use Shopware\Bundle\EmotionBundle\Struct\Emotion;
use Shopware\Bundle\EmotionBundle\Struct\Library\Component;
use Shopware\Bundle\StoreFrontBundle\Struct\Attribute;
use Shopware\Bundle\StoreFrontBundle\Struct\BaseProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ListProduct;
use Shopware\Bundle\StoreFrontBundle\Struct\ShopContextInterface;
use Throwable;

/**
 * Fills the free areas of a shopping world with articles while it is loaded. The tiles are article elements that are
 * never stored; fixed elements keep their place.
 *
 * Worlds without the setting return at once, without a query.
 *
 * @phpstan-import-type Area from AutofillLayout
 */
class EmotionAutofill
{
    /**
     * Attribute of the shopping world: "nextPage" (number or null), "streamIds", "categoryIds"
     */
    public const ATTRIBUTE = 'autofill';

    /**
     * Seconds for which the address of a preview is valid
     */
    public const PREVIEW_LIFETIME = 86400;

    /**
     * Parts searched by one request if the shop shows none of their articles
     */
    private const MAX_EMPTY_PARTS = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly EmotionGateway $gateway,
        private readonly EmotionElementServiceInterface $elementService,
        private readonly AutofillProducts $products,
        private readonly AutofillDate $date,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Adds the articles to a shopping world whose fixed elements are resolved.
     */
    public function fill(Emotion $emotion, ShopContextInterface $context): void
    {
        $config = $this->getConfig($emotion);
        if ($config === null) {
            return;
        }

        $categoryIds = array_values(array_filter($emotion->getCategoryIds()));
        $this->date->register($emotion->getId(), $emotion->getValidTo());
        $this->addAttribute($emotion, $config, $categoryIds, null);
        try {
            $this->addArticles($emotion, $config, $categoryIds, $context, 1);
        } catch (Throwable $e) {
            $this->logger->error(sprintf('Shopping world %d could not be filled with articles: %s', $emotion->getId(), $e->getMessage()));
        }
    }

    /**
     * Further articles of a shopping world, null if there are none or the world must not be shown. The world only
     * contains the articles of this part, in a grid of their own.
     *
     * An error of the search is not caught: the visitor may try again, "no further articles" would be wrong.
     *
     * @param int   $page   from 2 on
     * @param mixed $secret secret of the preview, only for previews
     */
    public function page(int $emotionId, int $page, ShopContextInterface $context, mixed $secret = null): ?Emotion
    {
        if ($emotionId < 1 || $page < 2 || $page > AutofillConfig::MAX_PAGE) {
            return null;
        }
        $emotion = $this->gateway->getList([$emotionId], $context)[$emotionId] ?? null;
        if ($emotion === null || !$this->isVisible($emotion, $secret)) {
            return null;
        }
        $config = $this->getConfig($emotion);
        if ($config === null || !$config->loadMore) {
            return null;
        }
        // The fixed elements decide on the size of the first part and on the articles that must not appear again
        $fixed = $this->elementService->getList([$emotionId], $context)[$emotionId] ?? [];
        $categoryIds = array_values(array_filter($emotion->getCategoryIds()));
        $this->date->register($emotionId, $emotion->getValidTo());
        // The shop may hide all articles of a part (no price for example); the list goes on with the next part then
        for ($next = $page; $next !== null && $next < $page + self::MAX_EMPTY_PARTS; $next = $emotion->getAttribute(self::ATTRIBUTE)?->get('nextPage')) {
            $emotion->setElements($fixed);
            $this->addAttribute($emotion, $config, $categoryIds, null);
            if ($this->addArticles($emotion, $config, $categoryIds, $context, $next)) {
                return $emotion;
            }
        }

        return null;
    }

    /**
     * Whether the preview may be shown: with its secret, and until it expires. The cron job deletes it only later.
     *
     * @param mixed $secret of the request; missing and empty ones never fit
     */
    public function isPreviewSecret(Emotion $emotion, mixed $secret): bool
    {
        $expected = (string) $emotion->getPreviewSecret();

        return $expected !== '' && \is_string($secret) && hash_equals($expected, $secret)
            && (int) $emotion->getModifiedDate()?->getTimestamp() >= time() - self::PREVIEW_LIFETIME;
    }

    /**
     * Whether the shop may show the shopping world: active and within its period, or a preview with its secret.
     *
     * @param mixed $secret of the request
     */
    public function isVisible(Emotion $emotion, mixed $secret): bool
    {
        if ($emotion->isPreview()) {
            return $this->isPreviewSecret($emotion, $secret);
        }
        $now = time();

        return $emotion->isActive()
            && ($emotion->getValidFrom()?->getTimestamp() ?? $now) <= $now
            && ($emotion->getValidTo()?->getTimestamp() ?? $now) >= $now;
    }

    private function getConfig(Emotion $emotion): ?AutofillConfig
    {
        $json = $emotion->getAutofill();
        if ($json === null || $json === '') {
            return null;
        }
        $config = AutofillConfig::fromJson($json);
        if ($config === null) {
            $this->logger->warning(sprintf('Shopping world %d: settings of the automatic articles cannot be read.', $emotion->getId()));
        }

        return $config !== null && $config->active() && $emotion->getMode() !== 'masonry' ? $config : null;
    }

    /**
     * @param list<int> $categoryIds
     *
     * @return bool whether articles were added
     */
    private function addArticles(Emotion $emotion, AutofillConfig $config, array $categoryIds, ShopContextInterface $context, int $page): bool
    {
        $fixed = array_values($emotion->getElements());
        $areas = array_map($this->getAreas(...), $fixed);
        $devices = array_values($emotion->getDevices());
        $first = AutofillLayout::fromConfig($config, $emotion->getCols(), $emotion->getMode(), $devices, $areas);
        $empty = AutofillLayout::fromConfig($config, $emotion->getCols(), $emotion->getMode(), $devices);

        $layout = $page === 1 ? $first : $empty;
        $offset = $page === 1 ? 0 : $first->slots() + ($page - 2) * $empty->slots();
        $count = min($layout->slots(), AutofillConfig::MAX_TOTAL - $offset);
        if ($count < 0 || ($count === 0 && ($page > 1 || !$config->loadMore))) {
            return false;
        }

        $result = $this->products->find($config, $categoryIds, $this->getProductIds($fixed, $areas), $offset, $count, $context);
        $hasNext = $config->loadMore && $result->hasMore && $page < AutofillConfig::MAX_PAGE
            && $offset + $count < AutofillConfig::MAX_TOTAL && $empty->slots() > 0;
        $tiles = $result->products === [] ? [] : $this->createElements($emotion, $config, $layout, $result->products, $page);
        if ($page > 1) {
            $emotion->setElements($tiles);
        } elseif ($tiles !== []) {
            $this->completeViewports($fixed);
            $elements = [...$fixed, ...$tiles];
            // Reading order (screen readers, keyboard) as in the widest view
            usort($elements, static fn (Element $a, Element $b): int => [$a->getStartRow(), $a->getStartCol()] <=> [$b->getStartRow(), $b->getStartCol()]);
            $emotion->setElements($elements);
        }
        $this->addAttribute($emotion, $config, $categoryIds, $hasNext ? $page + 1 : null);

        return $tiles !== [];
    }

    /**
     * @param list<int> $categoryIds
     */
    private function addAttribute(Emotion $emotion, AutofillConfig $config, array $categoryIds, ?int $nextPage): void
    {
        $streamIds = [];
        $sourceCategoryIds = [];
        foreach ($config->sources as $source) {
            if ($source['type'] === 'stream') {
                $streamIds[] = $source['streamId'];
            } else {
                array_push($sourceCategoryIds, ...($source['categoryId'] === null ? $categoryIds : [$source['categoryId']]));
            }
        }

        $emotion->addAttribute(self::ATTRIBUTE, new Attribute([
            'nextPage' => $nextPage,
            'streamIds' => array_values(array_unique($streamIds)),
            'categoryIds' => array_values(array_unique($sourceCategoryIds)),
        ]));
    }

    /**
     * Place in every view, also in those that are not stored
     *
     * @return array<string, ElementViewport>
     */
    private function getViewports(Element $element): array
    {
        $stored = [];
        foreach ($element->getViewports() as $viewport) {
            $stored[$viewport->getAlias()] = $viewport;
        }
        $base = new ElementViewport();
        $base->setId(0);
        $base->setEmotionId($element->getEmotionId());
        $base->setElementId($element->getId());
        $base->setStartRow($element->getStartRow());
        $base->setStartCol($element->getStartCol());
        $base->setEndRow($element->getEndRow());
        $base->setEndCol($element->getEndCol());
        $base->setVisible(true);

        $viewports = [];
        foreach (AutofillLayout::allViews($stored, $base) as $view => $viewport) {
            if (!isset($stored[$view])) {
                $viewport = clone $viewport;
                $viewport->setAlias($view);
            }
            $viewports[$view] = $viewport;
        }

        return $viewports;
    }

    /**
     * The tiles have a place in every view. The script of the shop then expects one of each element in that view and
     * would leave the others at the top, or out in the mode "rows".
     *
     * @param list<Element> $elements
     */
    private function completeViewports(array $elements): void
    {
        foreach ($elements as $element) {
            $viewports = $element->getViewports();
            $stored = array_map(static fn (ElementViewport $viewport): string => $viewport->getAlias(), $viewports);
            $missing = array_diff_key($this->getViewports($element), array_flip($stored));
            if ($missing !== []) {
                $element->setViewports([...array_values($viewports), ...array_values($missing)]);
            }
        }
    }

    /**
     * Area per view in which the element is visible
     *
     * @return array<string, Area>
     */
    private function getAreas(Element $element): array
    {
        $areas = [];
        foreach ($this->getViewports($element) as $view => $viewport) {
            if ($viewport->getVisible()) {
                $areas[$view] = [
                    'startRow' => $viewport->getStartRow(),
                    'startCol' => $viewport->getStartCol(),
                    'endRow' => $viewport->getEndRow(),
                    'endCol' => $viewport->getEndCol(),
                ];
            }
        }

        return $areas;
    }

    /**
     * Articles of the fixed elements that are visible in at least one view
     *
     * @param list<Element>             $elements
     * @param list<array<string, Area>> $areas
     *
     * @return list<int>
     */
    private function getProductIds(array $elements, array $areas): array
    {
        $ids = [];
        foreach ($elements as $index => $element) {
            if ($areas[$index] === []) {
                continue;
            }
            $products = $element->getData()->get('products');
            foreach ([$element->getData()->get('product'), ...(\is_array($products) ? $products : [])] as $product) {
                if ($product instanceof BaseProduct) {
                    $ids[(int) $product->getId()] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /**
     * @param list<ListProduct> $products
     *
     * @return list<Element>
     */
    private function createElements(Emotion $emotion, AutofillConfig $config, AutofillLayout $layout, array $products, int $page): array
    {
        $component = $this->getArticleComponent();
        if ($component === null) {
            $this->logger->error(sprintf('Shopping world %d could not be filled: the article element does not exist.', $emotion->getId()));

            return [];
        }

        $positions = [];
        foreach (AutofillConfig::VIEWS as $view) {
            $positions[$view] = $layout->positions($view, \count($products));
        }

        $elements = [];
        foreach ($products as $index => $product) {
            // Negative, so that the ID never matches that of a stored element
            $id = -(($page - 1) * 1000 + $index + 1);
            $viewports = [];
            foreach (AutofillConfig::VIEWS as $view) {
                $area = $positions[$view][$index];
                $viewport = new ElementViewport();
                $viewport->setId($id);
                $viewport->setEmotionId($emotion->getId());
                $viewport->setElementId($id);
                $viewport->setAlias($view);
                $viewport->setStartRow($area['startRow']);
                $viewport->setStartCol($area['startCol']);
                $viewport->setEndRow($area['endRow']);
                $viewport->setEndCol($area['endCol']);
                $viewport->setVisible(true);
                $viewports[] = $viewport;
            }

            $elementConfig = new ElementConfig();
            $elementConfig->set('article_type', ArticleComponentHandler::TYPE_STATIC_PRODUCT);
            $elementConfig->set('article', $product->getNumber());
            $elementConfig->set('productImageOnly', $config->imageOnly);
            $elementConfig->set('no_border', $config->noBorder);

            $base = $positions[AutofillConfig::VIEWS[0]][$index];
            $element = new Element();
            $element->setId($id);
            $element->setEmotionId($emotion->getId());
            $element->setComponentId($component->getId());
            $element->setComponent($component);
            $element->setConfig($elementConfig);
            $element->setStartRow($base['startRow']);
            $element->setStartCol($base['startCol']);
            $element->setEndRow($base['endRow']);
            $element->setEndCol($base['endCol']);
            $element->setCssClass('');
            $element->setViewports($viewports);
            $element->getData()->set('product', $product);
            $elements[] = $element;
        }

        return $elements;
    }

    private function getArticleComponent(): ?Component
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, name, x_type, convert_function, description, template, cls
             FROM s_library_component WHERE x_type = ? ORDER BY id LIMIT 1',
            [ArticleComponentHandler::COMPONENT_NAME]
        );
        if ($row === false) {
            return null;
        }

        $component = new Component();
        $component->setId((int) $row['id']);
        $component->setName($row['name']);
        $component->setType($row['x_type']);
        $component->setConvertFunction((string) $row['convert_function']);
        $component->setDescription($row['description']);
        $component->setTemplate($row['template']);
        $component->setCssClass($row['cls']);

        return $component;
    }
}
