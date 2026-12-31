<?php
/**
 * Shopware 5
 * Copyright (c) shopware AG
 *
 * According to our dual licensing model, this program can be used either
 * under the terms of the GNU Affero General Public License, version 3,
 * or under a proprietary license.
 *
 * The texts of the GNU Affero General Public License with an additional
 * permission and of our proprietary license can be found at and
 * in the LICENSE file you have received along with this program.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU Affero General Public License for more details.
 *
 * "Shopware" is a registered trademark of shopware AG.
 * The licensing of the program under the AGPLv3 does not imply a
 * trademark license. Therefore any rights, title and interest in
 * our trademarks remain entirely with us.
 *
 * Modified by the nuevo5 project (HQ GmbH and contributors)
 * since 2026-12-14; see CHANGELOG.md and the Git history for details.
 */

use Nuevo5\Components\Acl\ActionRules;
use Nuevo5\Components\ArticlePreview\ArticlePreviewScope;
use Nuevo5\Components\HttpCache\PageParameters;
use Nuevo5\Components\PropertySlider\PropertyRange;
use Shopware\Bundle\SearchBundle\Criteria;
use Shopware\Bundle\SearchBundle\Facet\CombinedConditionFacet;
use Shopware\Bundle\SearchBundle\Facet\ProductAttributeFacet;
use Shopware\Bundle\StoreFrontBundle\Service\ContextServiceInterface;
use Shopware\Components\QueryAliasMapper;

/**
 * Shopware SEO Plugin
 */
class Shopware_Plugins_Frontend_Seo_Bootstrap extends Shopware_Components_Plugin_Bootstrap
{
    /**
     * Install SEO-Plugin
     *
     * @return bool
     */
    public function install()
    {
        $this->subscribeEvent(
            'Enlight_Plugins_ViewRenderer_FilterRender',
            'onFilterRender'
        );
        $this->subscribeEvent(
            'Enlight_Controller_Action_PostDispatch',
            'onPostDispatch'
        );

        return true;
    }

    /**
     * Returns capabilities so the plugin is default not installable and hidden in the plugin manager
     */
    public function getCapabilities()
    {
        return [
            'install' => false,
            'enable' => false,
            'update' => true,
        ];
    }

    /**
     * Optimize Sourcecode / Apply SEO rules
     */
    public function onPostDispatch(Enlight_Controller_ActionEventArgs $args)
    {
        $request = $args->getSubject()->Request();
        $response = $args->getSubject()->Response();
        $view = $args->getSubject()->View();

        if (!$request->isDispatched() || $response->isException()
            || $request->getModuleName() !== 'frontend'
            || !$view->hasTemplate()
        ) {
            return;
        }

        $config = $this->get(Shopware_Components_Config::class);

        /** @var QueryAliasMapper $mapper */
        $mapper = $this->get(QueryAliasMapper::class);

        $controllerBlacklist = preg_replace('#\s#', '', $config['sSEOVIEWPORTBLACKLIST']);
        $controllerBlacklist = explode(',', $controllerBlacklist);

        $queryBlacklist = preg_replace('#\s#', '', $config['sSEOQUERYBLACKLIST']);
        $queryBlacklist = explode(',', $queryBlacklist);

        if (!empty($config['sSEOMETADESCRIPTION'])) {
            if (!empty($view->getAssign('sArticle')['metaDescription'])) {
                $metaDescription = $view->getAssign('sArticle')['metaDescription'];
            } elseif (!empty($view->getAssign('sArticle')['description'])) {
                $metaDescription = $view->getAssign('sArticle')['description'];
            } elseif (!empty($view->getAssign('sArticle')['description_long'])) {
                $metaDescription = $view->getAssign('sArticle')['description_long'];
            } elseif (!empty($view->getAssign('sCategoryContent')['metaDescription'])) {
                $metaDescription = $view->getAssign('sCategoryContent')['metaDescription'];
            } elseif (!empty($view->getAssign('sCategoryContent')['cmstext'])) {
                $metaDescription = $view->getAssign('sCategoryContent')['cmstext'];
            }
            if (!empty($metaDescription)) {
                $metaDescription = html_entity_decode($metaDescription, ENT_COMPAT, 'UTF-8');
                // nuevo5: without a space, the last word of a paragraph and the first of the next one become one word
                $metaDescription = (string) preg_replace('#</?(?:p|div|br|ul|ol|li|dl|dt|dd|h[1-6]|table|tr|th|td|blockquote|section|article)\b[^<>]*>#i', ' $0', $metaDescription);
                $metaDescription = trim((string) preg_replace('/\s\s+/', ' ', strip_tags($metaDescription)));
                $metaDescription = htmlspecialchars($metaDescription, ENT_COMPAT);
            }
        }

        // nuevo5: addresses work in several spellings ("Note", "no_te"), the rules apply to all of them
        $controller = ActionRules::normalizeName($request->getControllerName());

        if ($controller === 'listing' && ActionRules::normalizeName($request->getActionName()) === 'manufacturer') {
            $alias = $mapper->getQueryAliases();

            if (\array_key_exists('sSupplier', $alias) && ($index = array_search($alias['sSupplier'], $queryBlacklist, true))) {
                unset($queryBlacklist[$index]);
            }

            if ($index = array_search('sSupplier', $queryBlacklist, true)) {
                unset($queryBlacklist[$index]);
            }

            if ($request->getQuery('sCategory') !== Shopware()->Shop()->getCategory()->getId()) {
                $queryBlacklist[] = 'sCategory';
                if (\array_key_exists('sCategory', $alias)) {
                    $queryBlacklist[] = $alias['sCategory'];
                }
            }
        }

        // The page for addresses that do not exist: the error controller has set "error_handler", also if it shows the home page
        // or a landing page instead. The page about a missing article comes without it. The status alone does not tell, shops can change it.
        $isPageNotFound = \is_object($request->getParam('error_handler'))
            || $response->getStatusCode() === 404
            || ($controller === 'detail' && ActionRules::normalizeName($request->getActionName()) === 'error');

        $previewScope = $this->get(ArticlePreviewScope::class);
        if ($isPageNotFound) {
            $metaRobots = 'noindex,follow';
            $view->assign('SeoPageNotFound', true);
        } elseif ($previewScope instanceof ArticlePreviewScope && $previewScope->articleId() !== null) {
            // nuevo5 (C3c10): the one-time preview of an inactive article from the backend is not indexed. A value
            // another plugin assigned before is kept; plugins and themes after this one can still change it.
            if (empty($view->getAssign('SeoMetaRobots'))) {
                $metaRobots = 'noindex,nofollow';
            }
        } elseif (\in_array($controller, array_map(ActionRules::normalizeName(...), $controllerBlacklist), true)) {
            $metaRobots = 'noindex,follow';
        } elseif (!empty($queryBlacklist)) {
            foreach ($queryBlacklist as $queryKey) {
                if ($request->getQuery($queryKey) !== null) {
                    $metaRobots = 'noindex,follow';
                    break;
                }
            }
            // nuevo5: the sliders of properties and the filters the shop owner created have parameters no list of names can
            // know; they follow the entry for properties
            if (empty($metaRobots) && \in_array('sFilterProperties', $queryBlacklist, true)
                && $this->hasFilterWithOwnParameter($request->getQuery(), $view->getAssign('criteria'))
            ) {
                $metaRobots = 'noindex,follow';
            }
        }

        $view->extendsTemplate('frontend/plugins/seo/index.tpl');

        if (!empty($metaRobots)) {
            $view->assign('SeoMetaRobots', $metaRobots);
        }
        if (!empty($metaDescription)) {
            $view->assign('SeoMetaDescription', $metaDescription);
        }

        if (!$isPageNotFound && !$request->getParam('error_handler') && $this->get(Shopware_Components_Config::class)->get('hrefLangEnabled')) {
            $context = $this->get(ContextServiceInterface::class)->getShopContext();

            // nuevo5: the page cache stores one page for all addresses that only differ in these parameters
            $params = $this->get(PageParameters::class)->withoutIgnored($request->getParams());
            $sCategoryContent = $view->getAssign('sCategoryContent');

            // nuevo5: also the pages of a blog, so that page 2 names page 2 of the other languages
            if ($sCategoryContent && \in_array($controller, ['listing', 'blog'], true) && isset($sCategoryContent['canonicalParams']) && \is_array($sCategoryContent['canonicalParams'])) {
                $params = $sCategoryContent['canonicalParams'];
            }

            $view->assign('sHrefLinks', $this->get('shopware_storefront.cached_href_lang_service')->getUrls($params, $context));
        }

        $view->assign('SeoDescriptionMaxLength', (int) $this->get(Shopware_Components_Config::class)->get('metaDescriptionLength'));
    }

    /**
     * Remove html-comments / whitespaces
     *
     * @return mixed|string
     */
    public function onFilterRender(Enlight_Event_EventArgs $args)
    {
        $source = $args->getReturn();
        $config = $this->get(Shopware_Components_Config::class);

        /** @var Enlight_Controller_Action $controller */
        $controller = $args->get('subject')->Action();

        if (!empty($config['minifyHtml']) && $this->canBeMinified($controller)) {
            $source = $this->get('shopware.components.template.html_minifier')->minify($source);
        }

        if (strpos($source, '<html') === false) {
            return $source;
        }

        // Remove comments
        if (!empty($config['sSEOREMOVECOMMENTS'])) {
            $source = str_replace(["\r\n", "\r"], "\n", $source);
            $expressions = [
                // Remove comments
                '#(<(?:script|pre|textarea)[^>]*?>.*?</(?:script|pre|textarea)>)|(<style[^>]*?>.*?</style>)|(<!--\[.*?\]-->)|(<!--\s*\#\s*include virtual.*?-->)|<!--.*?-->#msiS' => '$1$2$3$4',
                // remove spaces between attributes (but not in attribute values!)
                '#(([a-z0-9]\s*=\s*(["\'])[^\3]*?\3)|<[a-z0-9_]+)\s+([a-z/>])#is' => '\1 \4',
                // note: for some very weird reason trim() seems to remove spaces inside attributes.
                // maybe a \0 byte or something is interfering?
                '#^\s+#ms' => '',
                '#\s+$#ms' => '',
            ];
            $source = preg_replace(array_keys($expressions), array_values($expressions), $source);
        }

        return $source;
    }

    private function canBeMinified(Enlight_Controller_Action $controller): bool
    {
        /** @var Enlight_Event_EventManager $events */
        $events = $this->get('events');

        if ($event = $events->notifyUntil(__CLASS__ . '_canBeMinified', [
            'controller' => $controller,
            'subject' => $this,
        ])) {
            return $event->getReturn();
        }

        $contentType = $controller->Response()->headers->get('content-type', 'text/html');

        if (strpos($contentType, 'text/html') !== 0) {
            return false;
        }

        if (!$controller->View()->hasTemplate() || \in_array(strtolower($controller->Request()->getModuleName()), ['backend', 'api'])) {
            return false;
        }

        $templateFile = $controller->View()->Template()->template_resource;

        if (substr($templateFile, -3) === '.js') {
            return false;
        }

        // The cart page can become very slow very fast due to many html tags for amount selections
        return ActionRules::normalizeName($controller->Front()->Request()->getControllerName()) !== 'checkout';
    }

    /**
     * @param array<array-key, mixed> $query
     * @param mixed                   $criteria the one of the list on the page, null on other pages
     */
    private function hasFilterWithOwnParameter(array $query, $criteria): bool
    {
        foreach (array_keys($query) as $name) {
            if (PropertyRange::isParameter((string) $name)) {
                return true;
            }
        }

        foreach ($criteria instanceof Criteria ? $criteria->getFacets() : [] as $facet) {
            $parameters = [];
            if ($facet instanceof ProductAttributeFacet) {
                $parameter = $facet->getFormFieldName();
                $parameters = $facet->getMode() === ProductAttributeFacet::MODE_RANGE_RESULT ? ['min' . $parameter, 'max' . $parameter] : [$parameter];
            } elseif ($facet instanceof CombinedConditionFacet) {
                $parameters = [$facet->getRequestParameter()];
            }
            if (array_intersect_key($query, array_flip($parameters)) !== []) {
                return true;
            }
        }

        return false;
    }
}
