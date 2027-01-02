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
 * since 2026-12-11; see CHANGELOG.md and the Git history for details.
 */

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Query\Expr\Join;
use Nuevo5\AdminApi\Controller\CountryAreaController;
use Nuevo5\AdminApi\Controller\CountryController;
use Nuevo5\AdminApi\Controller\CurrencyController;
use Nuevo5\AdminApi\Controller\LocaleController;
use Nuevo5\AdminApi\Controller\PageGroupController;
use Nuevo5\AdminApi\Controller\PriceGroupController;
use Nuevo5\AdminApi\Controller\UnitController;
use Nuevo5\AdminApi\CustomerGroup\CustomerGroupKeyUsage;
use Nuevo5\AdminApi\Http\ProblemException;
use Nuevo5\AdminApi\NumberRange\NumberRangeRule;
use Nuevo5\AdminApi\NumberRange\NumberRanges;
use Nuevo5\AdminApi\NumberRange\NumberRangeWriter;
use Nuevo5\AdminApi\Security\AdminApiContext;
use Nuevo5\AdminApi\Shipping\BasketColumns;
use Nuevo5\AdminApi\Shop\ShopDeletion;
use Nuevo5\AdminApi\Translation\TranslationStore;
use Nuevo5\AdminApi\Usage\UsageCheck;
use Nuevo5\Components\Config\CredentialRights;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\Components\Config\SecretSetting;
use Nuevo5\Components\Dbal\RequestedSorting;
use Nuevo5\Components\Document\DocumentTypes;
use Nuevo5\Components\Model\FieldNames;
use Nuevo5\Components\ResultLimit;
use Shopware\Components\CacheManager;
use Shopware\Components\Model\Exception\ModelNotFoundException;
use Shopware\Components\Model\ModelEntity;
use Shopware\Components\Model\ModelRepository;
use Shopware\Models\Article\Unit;
use Shopware\Models\Category\Category;
use Shopware\Models\Config\Element as ConfigElement;
use Shopware\Models\Config\Form;
use Shopware\Models\Config\Value;
use Shopware\Models\Country\Area;
use Shopware\Models\Country\Country;
use Shopware\Models\Customer\Discount;
use Shopware\Models\Customer\Group as CustomerGroup;
use Shopware\Models\Document\Document;
use Shopware\Models\Document\Element as DocumentElement;
use Shopware\Models\Order\Number;
use Shopware\Models\Plugin\Plugin;
use Shopware\Models\Price\Group as PriceGroup;
use Shopware\Models\Shop\Currency;
use Shopware\Models\Shop\Locale;
use Shopware\Models\Shop\Repository as ShopRepository;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;
use Shopware\Models\Site\Group as SiteGroup;
use Shopware\Models\Tax\Rule;
use Shopware\Models\Tax\Tax;
use Shopware\Models\User\User;
use Shopware\Models\Widget\View;
use Shopware\Models\Widget\Widget;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

class Shopware_Controllers_Backend_Config extends Shopware_Controllers_Backend_ExtJs
{
    /**
     * Records of other modules with the required right by operation; a missing operation is not possible here. All other
     * repositories need the rights of the resource "config".
     */
    private const REPOSITORY_RIGHTS = [
        'auth' => [],
        'plugin' => [
            'read' => ['pluginmanager', 'read'],
        ],
        'form' => [
            'read' => ['config', 'read'],
        ],
        'widget' => [
            'read' => ['widgets', 'read'],
        ],
        'widgetView' => [
            'read' => ['widgets', 'read'],
            'create' => ['widgets', 'read'],
            'update' => ['widgets', 'read'],
            'delete' => ['widgets', 'read'],
        ],
        'category' => [
            'read' => ['category', 'read'],
            'create' => ['category', 'create'],
            'update' => ['category', 'update'],
            'delete' => ['category', 'delete'],
        ],
        'template' => [
            'read' => ['theme', 'read'],
        ],
        'documentTemplate' => [
            'read' => ['theme', 'read'],
        ],
    ];

    /**
     * Why values of a form are not saved, codes of the message
     */
    private const INVALID = 'invalid_values';
    private const FORBIDDEN = 'credentials';

    /**
     * Records the new backend deletes as well, with the controller that knows their usages and leftovers
     */
    private const DELETING_CONTROLLERS = [
        'country' => CountryController::class,
        'countryArea' => CountryAreaController::class,
        'currency' => CurrencyController::class,
        'locale' => LocaleController::class,
        'pageGroup' => PageGroupController::class,
        'priceGroup' => PriceGroupController::class,
        'unit' => UnitController::class,
    ];

    /**
     * Fields to filter and sort the widgets with their column
     */
    private const WIDGET_FIELDS = [
        'widget' => [
            'id' => 'widget.id',
            'name' => 'widget.name',
            'label' => 'widget.label',
        ],
        'widgetView' => [
            'id' => 'widgetView.id',
            'name' => 'widget.name',
            'label' => 'widget.label',
            'column' => 'widgetView.column',
            'position' => 'widgetView.position',
        ],
    ];

    /**
     * Fields to filter and sort the form with its elements. Stored values are not among them: a condition on a value
     * would tell the content of a secret bit by bit.
     */
    private const FORM_FIELDS = [
        'id' => 'form.id',
        'name' => 'form.name',
        'label' => 'form.label',
        'description' => 'form.description',
        'parentId' => 'form.parentId',
        'pluginId' => 'form.pluginId',
        'position' => 'form.position',
        'form.id' => 'form.id',
        'form.name' => 'form.name',
        'form.label' => 'form.label',
        'form.description' => 'form.description',
        'form.parentId' => 'form.parentId',
        'form.pluginId' => 'form.pluginId',
        'form.position' => 'form.position',
        'element.id' => 'element.id',
        'element.name' => 'element.name',
        'element.label' => 'element.label',
        'element.description' => 'element.description',
        'element.type' => 'element.type',
        'element.position' => 'element.position',
        'element.scope' => 'element.scope',
        'element.required' => 'element.required',
        'plugin.id' => 'plugin.id',
        'plugin.name' => 'plugin.name',
    ];

    /**
     * Columns that can be changed with saveTableValues
     */
    private const TABLE_COLUMNS = [
        'searchField' => ['name', 'relevance', 'field', 'tableID', 'do_not_split'],
        'cronJob' => [
            'name',
            'action',
            'data',
            'next',
            'start',
            'interval',
            'active',
            'disable_on_error',
            'end',
            'inform_template',
            'inform_mail',
            'pluginID',
        ],
    ];

    /**
     * @var array<string, ModelRepository>
     */
    public static $repositories = [];

    /**
     * @var array<string, string>
     */
    public $tables = [
        'searchField' => 's_search_fields',
        'searchTable' => 's_search_tables',
        'cronJob' => 's_crontab',
    ];

    /**
     * Return the config form navigation
     *
     * @return void
     */
    public function getNavigationAction()
    {
        $node = (int) $this->Request()->getParam('node');
        $filter = $this->Request()->getParam('filter');
        $repository = $this->getRepository('form');

        $user = Shopware()->Container()->get('auth')->getIdentity();
        /** @var Locale $locale */
        $locale = $user->locale;

        $fallback = $this->getFallbackLocaleId($locale->getId());

        $builder = $repository->createQueryBuilder('form')
            ->leftJoin('form.elements', 'element')
            ->leftJoin('element.translations', 'elementTranslation', Join::WITH, 'elementTranslation.localeId IN(:localeId, :fallbackId)')
            ->leftJoin('form.translations', 'translation', Join::WITH, 'translation.localeId = :localeId')
            ->leftJoin('form.translations', 'translationFallback', Join::WITH, 'translationFallback.localeId = :fallbackId')
            ->leftJoin('form.children', 'children')
            ->leftJoin('form.plugin', 'plugin')
            ->select([
                'form.id',
                'COALESCE(translation.label, translationFallback.label, form.label, form.name) as label',
                'COUNT(children.id) as childrenCount',
                'plugin.translations',
            ])
            ->groupBy('form.id')
            ->setParameter('localeId', $locale->getId())
            ->setParameter('fallbackId', $fallback)
        ;

        // Search forms
        if (isset($filter[0]['property']) && $filter[0]['property'] === 'search') {
            $builder->where('form.name LIKE :search')
                ->orWhere('form.label LIKE :search')
                ->orWhere('translation.label LIKE :search')
                ->orWhere('translationFallback.label LIKE :search')
                ->orWhere('element.name LIKE :search')
                ->orWhere('element.label LIKE :search')
                ->orWhere('elementTranslation.label LIKE :search')
                ->setParameter('search', $filter[0]['value']);
            $builder->having('childrenCount = 0')
                ->andWhere('form.parentId IS NOT NULL');
        } elseif (!$node) { // Main forms
            $builder->where('form.parentId IS NULL');
            $builder->having('childrenCount > 0');
        } else { // Child forms
            $builder->where('form.parentId = :id')
                ->setParameter('id', $node);
        }

        $data = $builder->getQuery()->getArrayResult();

        foreach ($data as &$treeItem) {
            if (!$treeItem['translations']) {
                unset($treeItem['translations']);
                continue;
            }

            $shortLanguage = substr($locale->toString(), 0, 2);
            $translations = json_decode($treeItem['translations'], true);

            if (isset($translations[$shortLanguage]['label'])) {
                $treeItem['label'] = $translations[$shortLanguage]['label'];
            }

            unset($treeItem['translations']);
        }

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Returns a form with values and elements
     *
     * @return void
     */
    public function getFormAction()
    {
        $repository = $this->getRepository('form');

        /** @var Locale $locale */
        $locale = Shopware()->Container()->get('auth')->getIdentity()->locale;
        $language = $locale->toString();

        $fallback = $this->getFallbackLocaleId($locale->getId());

        $builder = $repository->createQueryBuilder('form')
            ->leftJoin('form.elements', 'element')
            ->leftJoin('form.translations', 'formTranslation', Join::WITH, 'formTranslation.localeId IN (:localeId, :fallbackId)', 'formTranslation.localeId')
            ->leftJoin('element.translations', 'elementTranslation', Join::WITH, 'elementTranslation.localeId IN (:localeId, :fallbackId)', 'elementTranslation.localeId')
            ->leftJoin('element.values', 'value')
            ->leftJoin('form.plugin', 'plugin')
            ->select(['form', 'element', 'value', 'elementTranslation', 'formTranslation', 'plugin'])
            ->setParameter('fallbackId', $fallback)
            ->setParameter('localeId', $locale->getId());

        $filter = $this->getConditionsOn(self::FORM_FIELDS, 'filter');
        $builder->addFilter($filter);
        foreach ($this->getConditionsOn(self::FORM_FIELDS, 'sort') as $sort) {
            $builder->addOrderBy($sort['property'], RequestedSorting::direction($sort['direction'] ?? null));
        }

        $data = $filter !== [] ? $builder->getQuery()->getOneOrNullResult(AbstractQuery::HYDRATE_ARRAY) : null;
        if (!\is_array($data)) {
            $this->View()->assign(['success' => false, 'data' => [], 'total' => 0]);

            return;
        }

        if (isset($data['plugin']['translations'])) {
            $shortLanguage = substr($language, 0, 2);
            $translations = json_decode($data['plugin']['translations'], true);

            if (isset($translations[$shortLanguage]['label'])) {
                $data['label'] = $translations[$shortLanguage]['label'];
            } elseif (isset($translations[$shortLanguage]['en'])) {
                $data['label'] = $translations['en']['label'];
            }

            if (isset($translations[$shortLanguage]['description'])) {
                $data['description'] = $translations[$shortLanguage]['description'];
            } elseif (isset($translations['en']['description'])) {
                $data['description'] = $translations['en']['description'];
            }
        }

        $plugin = $data['plugin']['name'] ?? null;
        unset($data['plugin']);

        $data = $this->translateValues($fallback, $data);
        $data = $this->translateValues($locale->getId(), $data);

        // 'en' is supported as last fallback.
        $storeFallbackLocales = [substr($language, 0, 2), 'en_GB', 'en'];

        foreach ($data['elements'] as &$values) {
            $values = $this->translateValues($fallback, $values);
            $values = $this->translateValues($locale->getId(), $values);
            $values = $this->withoutSecrets($values);
            $options = \is_array($values['options'] ?? null) ? $values['options'] : [];
            if (!$this->mayChangeCredentials($plugin, (string) $values['name'], (string) $values['type'], $options)) {
                // Unlike a disabled field, it is still sent with the form
                $values['options'] = ['readOnly' => true] + $options;
            }

            if (!\in_array($values['type'], ['select', 'combo'])) {
                continue;
            }

            $store = $values['options']['store'];

            // Replace the store, which may contain multiple translations, with a store with translated messages:
            if ($values['options']['translateUsingSnippets']) {
                $values['options']['store'] = $this->translateStoreUsingSnippets($store, $values['options']['namespace']);
            } else {
                $values['options']['store'] = $this->translateStore($language, $store, $storeFallbackLocales);
            }

            if (!isset($values['options']['queryMode'])) {
                $values['options']['queryMode'] = 'remote';
            }
        }

        unset($values);

        $this->View()->assign([
            'success' => true,
            'data' => $data,
            'total' => \count($data),
        ]);
    }

    /**
     * Save values from a config form. All of them are checked first: if one is refused, nothing of the form is saved.
     *
     * @return void
     */
    public function saveFormAction()
    {
        $shopRepository = $this->getRepository('shop');
        if (!$shopRepository instanceof ShopRepository) {
            throw new RuntimeException(sprintf('%s needed', ShopRepository::class));
        }
        $elements = (array) $this->Request()->getParam('elements', []);

        $defaultShop = $shopRepository->getDefault();

        foreach ($elements as $elementData) {
            if (!$this->get('models')->find(ConfigElement::class, (int) ($elementData['id'] ?? 0)) instanceof ConfigElement) {
                // The form is from before an update or the removal of a plugin; nothing is saved by halves
                $this->assignProblem('not_found');

                return;
            }
        }

        $prepared = [];
        $refused = [];
        foreach ($elements as $elementData) {
            $change = $this->prepareElement($elementData, $defaultShop);
            if (\is_string($change)) {
                $element = $this->get('models')->find(ConfigElement::class, (int) $elementData['id']);
                $refused[$change][] = $element?->getLabel() ?: $element?->getName();
            } elseif ($change !== null) {
                $prepared[] = $change;
            }
        }
        if ($refused !== []) {
            $this->assignProblem(isset($refused[self::FORBIDDEN]) ? self::FORBIDDEN : self::INVALID);
            $names = $refused[self::FORBIDDEN] ?? $refused[self::INVALID] ?? [];
            $this->View()->assign('message', sprintf((string) $this->View()->getAssign('message'), implode(', ', $names)));

            return;
        }

        // A plugin may still refuse a value in the event before saving: then nothing of the form stays either
        $this->get('dbal_connection')->transactional(function () use ($prepared): void {
            foreach ($prepared as [$element, $elementData, $values]) {
                $this->saveElement($element, $elementData, $values);
            }
        });
        $this->get(CacheManager::class)->clearConfigCache();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Return a list of values for extended forms
     *
     * @return void
     */
    public function getListAction()
    {
        $name = $this->getRequestedRepository('read');
        $builder = $this->getRepository($name)->createQueryBuilder($name);

        switch ($name) {
            case 'shop':
                $builder->leftJoin('shop.main', 'main');
                $builder->select([
                    'shop.id as id',
                    'shop.name as name',
                    'shop.host as host',
                    'shop.basePath as basePath',
                    'shop.baseUrl as baseUrl',
                    'shop.default as default',
                    'IFNULL(shop.mainId, shop.id) as orderValue0',
                    'IFNULL(main.default, shop.default) as orderValue1',
                ]);
                $builder->addOrderBy('orderValue1', 'DESC');
                $builder->addOrderBy('orderValue0', 'ASC');
                $builder->addOrderBy('shop.host', 'DESC');
                $builder->addOrderBy('name');
                break;

            case 'pageGroup':
                $builder->leftJoin('pageGroup.mapping', 'mapping');
                $builder->addSelect([
                    'PARTIAL mapping.{id,name}',
                ]);
                $builder->orderBy('pageGroup.mapping');
                break;

            case 'country':
                $builder->leftJoin('country.area', 'area')
                    ->addSelect('area');
                break;

            case 'widgetView':
                $builder->leftJoin('widgetView.widget', 'widget')
                    ->select([
                        'widgetView',
                        'PARTIAL widget.{id,name,label}',
                    ])
                    ->where('widgetView.authId = :currentUserId')
                    ->setParameter('currentUserId', $this->getCurrentUserId())
                    ->orderBy('widgetView.column')
                    ->addOrderBy('widgetView.position');
                break;

            default:
                break;
        }

        $builder->addFilter($this->getRequestedConditions('filter', $name))
            ->addOrderBy($this->getRequestedConditions('sort', $name));
        $builder->setFirstResult((int) $this->Request()->getParam('start'))
            ->setMaxResults(ResultLimit::toNullableInt($this->Request()->getParam('limit')));

        $query = $builder->getQuery();
        $total = $this->get('models')->getQueryCount($query);
        $data = $query->getArrayResult();

        if (!empty($data) && $name === 'locale') {
            $data = $this->getSnippetsForLocales($data);
        }

        if ($name === 'document') {
            // Translate document type
            // The standard $translationComponent->translateDocuments can not be used here since the
            // name may not be overridden. The field is edible and if the translation is
            // shown in the edit field, there is a high chance of a user saving the translation as name
            $translator = $this->get('translation')->getObjectTranslator('documents');

            $data = array_map(static function ($document) use ($translator) {
                return $translator->translateObjectProperty($document, 'name', 'description', $document['name']);
            }, $data);
        }

        $this->View()->assign(['success' => true, 'data' => $data, 'total' => $total]);
    }

    /**
     * Return a list of values for extended forms
     *
     * @return void
     */
    public function getTableListAction()
    {
        $name = $this->Request()->get('_repositoryClass');
        $limit = (int) $this->Request()->get('limit');
        $start = (int) $this->Request()->get('start');
        $filter = $this->Request()->get('filter');

        $table = $this->getTable($name);
        if ($table === null) {
            throw new RuntimeException('Invalid parameter "_repositoryClass" given');
        }

        $data = [];
        if (isset($filter[0]['property']) && $filter[0]['property'] === 'name') {
            $search = $filter[0]['value'];
        }
        switch ($name) {
            case 'cronJob':
                $select = Shopware()->Db()->select();
                $select->from(['c' => $table]);
                if (isset($search)) {
                    $select->where(
                        'c.name LIKE :search OR c.action LIKE :search'
                    );
                    $select->bind(
                        [
                            'search' => $search,
                        ]
                    );
                }
                $select->limit($limit, $start);
                $data = Shopware()->Db()->fetchAll($select);
                foreach ($data as $key => &$row) {
                    $row = [
                        'id' => (int) $row['id'],
                        'name' => $row['name'],
                        'action' => $row['action'],
                        'active' => !empty($row['active']) && !empty($row['end']),
                        'disableOnError' => ($row['disable_on_error'] == 1),
                        'elementId' => $row['elementID'],
                        'data' => !empty($row['data']) ? unserialize($row['data'], ['allowed_classes' => false]) : $row['data'],
                        'next' => isset($row['next']) ? new DateTime($row['next']) : $row['next'],
                        'start' => isset($row['start']) ? new DateTime($row['start']) : $row['start'],
                        'interval' => (int) $row['interval'],
                        'end' => isset($row['end']) ? new DateTime($row['end']) : $row['end'],
                        'informTemplate' => $row['inform_template'],
                        'informMail' => $row['inform_mail'],
                        'pluginId' => isset($row['pluginID']) ? (int) $row['pluginID'] : null,
                    ];
                    $row['data'] = !\is_string($row['data']) ? var_export($row['data'], true) : $row['data'];
                }
                // get the total count
                $select->reset(Zend_Db_Select::FROM);
                $select->reset(Zend_Db_Select::LIMIT_COUNT);
                $select->reset(Zend_Db_Select::LIMIT_OFFSET);
                $select->from(['c' => $table], ['count(*) as total']);
                $totalCount = Shopware()->Db()->fetchOne($select);

                break;

            case 'searchTable':
                $select = Shopware()->Db()->select();
                $select->from(['t' => $table], [
                    '*', 'name' => 'table',
                ]);
                if (isset($search)) {
                    $select->where(
                        't.table LIKE :search'
                    );
                    $select->bind([
                        'search' => $search,
                    ]);
                }
                $data = Shopware()->Db()->fetchAll($select);
                break;

            case 'searchField':
                $sqlParams = [];
                $sql = 'SELECT SQL_CALC_FOUND_ROWS f.id, f.name, f.relevance, f.field, f.tableId as tableId, t.table, f.do_not_split
                        FROM ' . Shopware()->Db()->quoteTableAs($table, 'f') . '
                        LEFT JOIN s_search_tables t on f.tableID = t.id';

                if (isset($search)) {
                    $sql .= ' WHERE f.name LIKE :search OR f.field LIKE :search OR t.table LIKE :search';
                    $sqlParams = ['search' => $search];
                }

                if (!empty($limit)) {
                    $sql .= ' Limit ' . Shopware()->Db()->quote($start) . ',' . Shopware()->Db()->quote($limit);
                }

                $data = Shopware()->Db()->fetchAll($sql, $sqlParams);

                // Get the total count
                $sql = 'SELECT FOUND_ROWS()';
                $totalCount = Shopware()->Db()->fetchOne($sql);

                break;

            default:
                break;
        }

        $totalCount = empty($totalCount) ? \count($data) : $totalCount;
        $this->View()->assign(['success' => true, 'data' => $data, 'total' => $totalCount]);
    }

    /**
     * Return values for extended forms
     *
     * @return void
     */
    public function getValuesAction()
    {
        $name = $this->getRequestedRepository('read');
        $builder = $this->getRepository($name)->createQueryBuilder($name);

        switch ($name) {
            case 'widgetView':
                $builder->leftJoin('widgetView.widget', 'widget')
                    ->where('widgetView.authId = :currentUserId')
                    ->setParameter('currentUserId', $this->getCurrentUserId());
                break;

            case 'shop':
                $builder->leftJoin('shop.locale', 'locale')
                    ->leftJoin('shop.main', 'main')
                    ->leftJoin('shop.category', 'category')
                    ->leftJoin('shop.currency', 'currency')
                    ->leftJoin('shop.template', 'template')
                    ->leftJoin('shop.documentTemplate', 'documentTemplate')
                    ->leftJoin('shop.customerGroup', 'customerGroup')
                    ->leftJoin('shop.fallback', 'fallback')
                    ->leftJoin('shop.currencies', 'currencies')
                    ->leftJoin('shop.pages', 'pages')
                    ->select([
                        'shop',
                        'PARTIAL main.{id,name}',
                        'PARTIAL locale.{id,locale}',
                        'PARTIAL category.{id}',
                        'PARTIAL currency.{id,currency}',
                        'PARTIAL template.{id,template}',
                        'PARTIAL documentTemplate.{id,template}',
                        'PARTIAL customerGroup.{id}',
                        'PARTIAL fallback.{id}',
                        'PARTIAL currencies.{id,currency,name}',
                        'PARTIAL pages.{id,name,key}',
                    ])
                    ->orderBy('shop.default', 'DESC')
                    ->addOrderBy('shop.name');
                break;

            case 'customerGroup':
                $builder->leftJoin('customerGroup.discounts', 'discounts')
                    ->addSelect('discounts');
                break;

            case 'tax':
                $builder->leftJoin('tax.rules', 'rules')
                    ->addSelect('rules');
                break;

            case 'country':
                $builder->leftJoin('country.area', 'area')
                    ->leftJoin('country.states', 'states')
                    ->addSelect('area', 'states');
                break;

            case 'priceGroup':
                $builder->leftJoin('priceGroup.discounts', 'discounts')
                    ->addSelect('discounts')
                    ->leftJoin('discounts.customerGroup', 'customerGroup')
                    ->addSelect('PARTIAL customerGroup.{id,name}');
                break;

            case 'document':
                $builder->leftJoin('document.elements', 'elements')->addSelect('elements');
                break;
            default:
                break;
        }

        $builder->addFilter($this->getRequestedConditions('filter', $name));

        $data = $builder->getQuery()->getArrayResult();
        $total = \count($data);

        $this->View()->assign(['success' => true, 'data' => $data, 'total' => $total]);
    }

    /**
     * Save the custom table values
     *
     * @return void
     */
    public function saveValuesAction()
    {
        $manager = $this->get('models');
        $data = $this->Request()->getPost();
        $data = isset($data[0]) ? array_pop($data) : $data;

        $name = $this->getRequestedRepository(empty($data['id']) ? 'create' : 'update');
        $repository = $this->getRepository($name);

        if (!empty($data['id'])) {
            $model = $repository->find($data['id']);
            if ($model === null) {
                // Deleted in the meantime, e.g. in another window
                $this->assignProblem('not_found');

                return;
            }
        } else {
            unset($data['id']);
            $model = $repository->getClassName();
            $model = new $model();
        }
        if (!$model instanceof ModelEntity) {
            throw new RuntimeException('Model object could not be created correctly');
        }
        $data = FieldNames::canonical($model, $data);

        if ($model instanceof Number) {
            $this->saveNumberRange($data, $model);

            return;
        }
        $problem = $this->findProblem($model, $data);
        if ($problem !== null) {
            $this->assignProblem($problem);

            return;
        }
        if ($model instanceof Locale) {
            $data = $this->withoutTranslatedNames($model, $data);
        }

        switch ($name) {
            case 'tax':
                if (!$model instanceof Tax) {
                    throw new RuntimeException(sprintf('Model object is not an instance of expected class "%s"', Tax::class));
                }
                $this->saveTaxRules($data, $model);

                return;

            case 'customerGroup':
                if (isset($data['discounts'])) {
                    if (!$model instanceof CustomerGroup) {
                        throw new RuntimeException(sprintf('Model object is not an instance of expected class "%s"', CustomerGroup::class));
                    }
                    $this->replaceDiscounts($model, (array) $data['discounts']);
                    unset($data['discounts']);
                }
                if (empty($data['mode'])) {
                    $data['discount'] = 0;
                }
                break;

            case 'shop':
                if (isset($data['currencies'])) {
                    $mappingRepository = $this->getRepository('currency');
                    $currencies = [];
                    foreach ($data['currencies'] as $currency) {
                        $currencies[] = $mappingRepository->find($currency['id']);
                    }
                    $data['currencies'] = $currencies;
                }
                if (isset($data['pages'])) {
                    $mappingRepository = $this->getRepository('pageGroup');
                    $currencies = [];
                    foreach ($data['pages'] as $currency) {
                        $currencies[] = $mappingRepository->find($currency['id']);
                    }
                    $data['pages'] = $currencies;
                }
                foreach ($data as $key => $value) {
                    if ($value === '' && !\in_array($key, ['name', 'hosts'])) {
                        $data[$key] = null;
                    }
                }

                if (!empty($data['id']) && !empty($data['mainId'])) {
                    // The shop becomes a language shop: its own language shops move to its new main shop
                    $sql = 'UPDATE s_core_shops SET main_id = ? WHERE main_id = ?';
                    Shopware()->Db()->query($sql, [(int) $data['mainId'], $data['id']]);
                }

                $fields = [
                    'mainId' => 'main',
                    'templateId' => 'template',
                    'documentTemplateId' => 'documentTemplate',
                    'fallbackId' => 'fallback',
                    'localeId' => 'locale',
                    'currencyId' => 'currency',
                    'categoryId' => 'category',
                    'customerGroupId' => 'customerGroup',
                ];
                foreach ($fields as $field => $mapping) {
                    if (isset($data[$field])) {
                        $mappingRepository = $this->getRepository($mapping);
                        $data[$mapping] = $mappingRepository->find($data[$field]);
                    } else {
                        $data[$mapping] = null;
                    }
                    unset($data[$field]);
                }
                break;

            case 'country':
                unset($data['area']);
                if (isset($data['areaId'])) {
                    $mappingRepository = $this->getRepository('countryArea');
                    $data['area'] = $mappingRepository->find($data['areaId']);
                    unset($data['areaId']);
                }
                break;

            case 'widgetView':
                $this->denyUnlessOwnView($model);
                if (isset($data['widgetId'])) {
                    $mappingRepository = $this->getRepository('widget');
                    $data['widget'] = $mappingRepository->find($data['widgetId']);
                    unset($data['widgetId']);
                }
                if (Shopware()->Container()->get('auth')->hasIdentity()) {
                    $mappingRepository = $this->getRepository('auth');
                    $authId = Shopware()->Container()->get('auth')->getIdentity()->id;
                    $data['auth'] = $mappingRepository->find($authId);
                }
                $data = array_intersect_key($data, array_flip(['widget', 'auth', 'column', 'position', 'data']));
                break;

            case 'pageGroup':
                if (isset($data['mappingId'])) {
                    $mappingRepository = $this->getRepository('pageGroup');
                    $data['mapping'] = $mappingRepository->find($data['mappingId']);
                    unset($data['mappingId']);
                } else {
                    $data['mapping'] = null;
                }
                if (\array_key_exists('key', $data) && !$this->isValidGroupKey($data['key'])) {
                    $this->View()->assign(['success' => false, 'message' => 'Invalid key for the page group.']);

                    return;
                }

                $currentKey = $model instanceof SiteGroup ? (string) $model->getKey() : '';
                // Pages only follow a changed key of an existing group.
                if ($currentKey === '' || !isset($data['key']) || $currentKey === $data['key']) {
                    break;
                }

                $connection = $this->container->get(Connection::class);

                $qb = $connection->createQueryBuilder();

                $sites = $qb
                    ->addSelect('sites.id')
                    ->addSelect('sites.grouping')
                    ->from('s_cms_static', 'sites')
                    ->andWhere(
                        $qb->expr()->or(
                            $qb->expr()->eq('sites.grouping', ':g1'),   //  = bottom
                            $qb->expr()->like('sites.grouping', ':g2'), // like 'bottom|%
                            $qb->expr()->like('sites.grouping', ':g3'), // like '|bottom
                            $qb->expr()->like('sites.grouping', ':g4')  // like '|bottom|
                        )
                    )->setParameter('g1', $currentKey)
                    ->setParameter('g2', $currentKey . '|%')
                    ->setParameter('g3', '%|' . $currentKey)
                    ->setParameter('g4', '%|' . $currentKey . '|%')
                    ->executeQuery()
                    ->fetchAllAssociative();

                foreach ($sites as $site) {
                    $groups = array_filter(explode('|', $site['grouping']));

                    $key = array_search($currentKey, $groups, true);
                    if ($key === false) {
                        continue;
                    }
                    $groups[$key] = $data['key'];

                    $site['grouping'] = implode('|', $groups);

                    $sql = 'UPDATE s_cms_static SET `grouping` = :grouping WHERE id = :id';
                    $connection->executeStatement(
                        $sql,
                        [
                            'grouping' => $site['grouping'],
                            'id' => $site['id'],
                        ]
                    );
                }
                break;

            case 'document':
                if (!$model instanceof Document) {
                    throw new RuntimeException(sprintf('Model object is not an instance of expected class "%s"', Document::class));
                }

                if (!empty($data['id'])) {
                    // Mail templates and the shop itself find the type by its key
                    if ((string) $model->getKey() !== '') {
                        unset($data['key']);
                    }
                    if (!isset($data['elements']) || !\is_array($data['elements'])) {
                        // The elements stay as they are.
                        unset($data['elements']);
                        break;
                    }

                    $elements = new ArrayCollection();
                    foreach ($data['elements'] as $element) {
                        $elementModel = $this->getRepository('documentElement')->find($element['id']);

                        if (!$elementModel instanceof DocumentElement || $elementModel->getDocument() !== $model) {
                            $elementModel = new DocumentElement();
                            $elementModel->setDocument($model);
                        }

                        // nuevo5: the element stays with its document
                        $element = FieldNames::canonical($elementModel, $element);
                        unset($element['document'], $element['documentId']);
                        $elementModel->fromArray($element);
                        $elements->add($elementModel);
                    }
                    $data['elements'] = $elements;
                } else {
                    $data['elements'] = $this->createDocumentElements($model);
                }
                break;

            default:
                break;
        }

        $model->fromArray($data);

        try {
            $manager->persist($model);
            $manager->flush();
        } catch (Exception $ex) {
            if ($name !== 'document' && $ex instanceof UniqueConstraintViolationException) {
                $this->assignProblem('taken');

                return;
            }
            if ($ex instanceof DriverException && $ex->getCode() === 1406) {
                $this->assignProblem('too_long');

                return;
            }
            switch ($name) {
                case 'country':
                    if ($ex instanceof DBALException && stripos($ex->getMessage(), 'violation: 1451') !== false) {
                        $this->View()->assign(['success' => false, 'message' => 'A state marked to be deleted is still in use.']);

                        return;
                    }
                    break;
                case 'document':
                    $exceptionMessage = $ex->getMessage();
                    if (strpos($exceptionMessage, '1062 Duplicate entry') !== false
                        && (
                            strpos($exceptionMessage, 'for key \'key\'') !== false
                            || strpos($exceptionMessage, 'for key \'s_core_documents.key\'') !== false // Since MySQL 8.0.19
                        )
                    ) {
                        $this->View()->assign([
                            'success' => false,
                            'message' => $this->get('snippets')->getNamespace('backend/config/view/document')->get('document/detail/key_exists'),
                        ]);

                        return;
                    }

                    // Not the exception we want to handle here, rethrow. (Instead of fall through)
                    throw $ex;
                default:
                    throw $ex;
            }
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * Save the custom table values
     *
     * @return void
     */
    public function saveTableValuesAction()
    {
        $name = $this->Request()->get('_repositoryClass');
        $data = $this->Request()->getPost();
        $data = isset($data[0]) ? array_pop($data) : $data;
        $id = !empty($data['id']) ? (int) $data['id'] : null;
        unset($data['id']);
        $this->denyUnlessMaySave($id);

        $table = $this->getTable($name);
        if ($table === null) {
            $this->View()->assign([
                'success' => false, 'message' => 'Table "' . $name . '" not found failure.',
            ]);

            return;
        }

        switch ($name) {
            case 'searchTable':
                // The tables of the search index are part of the installation, only plugins add some.
                $this->View()->assign(['success' => false, 'message' => 'Search tables can not be changed.']);

                return;
            case 'searchField':
                if (isset($data['tableId'])) {
                    $data['tableID'] = (int) $data['tableId'];
                }
                if (isset($data['field']) && preg_match('/^\w+$/D', (string) $data['field']) !== 1) {
                    $this->View()->assign(['success' => false, 'message' => 'Invalid field name.']);

                    return;
                }
                break;
            case 'cronJob':
                $data['pluginID'] = isset($data['pluginId']) ? $data['pluginId'] : null;
                $data['inform_mail'] = isset($data['informMail']) ? $data['informMail'] : '';
                $data['inform_template'] = isset($data['informTemplate']) ? $data['informTemplate'] : '';
                $data['disable_on_error'] = isset($data['disableOnError']) ? $data['disableOnError'] : false;
                if (($data['data'] ?? null) !== '') {
                    unset($data['data']);
                }
                if (empty($data['next'])) {
                    $data['next'] = new Zend_Date();
                }
                if (!empty($data['active']) && empty($data['end'])) {
                    $data['end'] = $data['next'];
                } else {
                    unset($data['end']);
                }
                break;
            default:
                break;
        }

        if (isset(self::TABLE_COLUMNS[$name])) {
            $data = array_intersect_key($data, array_flip(self::TABLE_COLUMNS[$name]));
        }

        if ($id !== null) {
            if (Shopware()->Db()->fetchOne('SELECT 1 FROM ' . $table . ' WHERE id = ?', [$id]) === false) {
                $this->assignProblem('not_found');

                return;
            }
            $result = Shopware()->Db()->update($table, $data, ['id=?' => $id]);
        } else {
            $result = Shopware()->Db()->insert($table, $data);
        }

        $this->View()->assign([
            'success' => true,
            'result' => $result,
        ]);
    }

    /**
     * Save form values values with shop reverence
     *
     * @return void
     */
    public function deleteValuesAction()
    {
        $manager = $this->get('models');
        $name = $this->getRequestedRepository('delete');
        $repository = $this->getRepository($name);

        $data = $this->Request()->getPost();
        $model = null;
        if (!empty($data['id'])) {
            $model = $repository->find($data['id']);
        }
        if ($model === null) {
            $this->View()->assign(['success' => false, 'message' => 'Entity not found.']);

            return;
        }
        if ($name === 'widgetView') {
            $this->denyUnlessOwnView($model);
        }
        if ($model instanceof Document
            && (DocumentTypes::isDelivered((int) $model->getId(), $model->getKey()) || DocumentTypes::documentCount($this->get(Connection::class), (int) $model->getId()) > 0)
        ) {
            // The shop needs the delivered types, and documents of orders would lose their type
            $this->View()->assign([
                'success' => false,
                'message' => $this->get('snippets')->getNamespace('backend/config/view/document')->get('document/detail/not_deletable'),
            ]);

            return;
        }

        if ($model instanceof Shop) {
            $this->deleteShop($model);

            return;
        }
        if ($model instanceof Tax) {
            $this->deleteUnlessUsed($model, 'tax', (int) $model->getId(), 'tax_in_use');

            return;
        }
        if ($model instanceof CustomerGroup) {
            if (CustomerGroupKeyUsage::isDefault((int) $model->getId(), (string) $model->getKey())) {
                $this->View()->assign([
                    'success' => false,
                    'message' => $this->get('snippets')->getNamespace('backend/config/controller/main')->get('form/message/customer_group_default'),
                ]);

                return;
            }
            $this->deleteUnlessUsed($model, 'customer-group', (int) $model->getId(), 'customer_group_in_use');

            return;
        }

        if ($model instanceof Number) {
            $this->answerProblems(fn () => $this->get(NumberRangeWriter::class)->delete((int) $model->getId(), $this->createApiContext(), $this->Request()));

            return;
        }
        if (isset(self::DELETING_CONTROLLERS[$name])) {
            // As for shops, what is deleted with the record is not listed here, only usages that block it count
            $request = new SymfonyRequest(['force' => '1'], [], ['id' => (string) (int) $data['id']]);
            $this->answerProblems(fn () => $this->get(self::DELETING_CONTROLLERS[$name])->delete($request, $this->createApiContext()));

            return;
        }

        $manager->remove($model);
        $manager->flush();

        $this->View()->assign(['success' => true]);
    }

    /**
     * Save the custom table values
     *
     * @return void
     */
    public function deleteTableValuesAction()
    {
        $name = $this->Request()->get('_repositoryClass');

        $data = $this->Request()->getPost();
        $data = isset($data[0]) ? array_pop($data) : $data;

        $table = $this->getTable($name);

        if ($table !== null && $name !== 'searchTable' && !empty($data['id'])) {
            Shopware()->Db()->delete($table, ['id=?' => $data['id']]);
            $this->View()->assign(['success' => true]);
        } else {
            $this->View()->assign(['success' => false]);
        }
    }

    protected function initAcl()
    {
        $this->addAclPermission('getNavigation', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getForm', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getList', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getTableList', 'read', 'Insufficient Permissions');
        $this->addAclPermission('getValues', 'read', 'Insufficient Permissions');

        $this->addAclPermission('saveForm', 'update', 'Insufficient Permissions');
        // Creating and changing are told apart in the actions.
        $this->addAclPermissionAnyOf([['config', 'create'], ['config', 'update']], ['saveValues', 'saveTableValues']);

        $this->addAclPermission('deleteValues', 'delete', 'Insufficient Permissions');
        $this->addAclPermission('deleteTableValues', 'delete', 'Insufficient Permissions');
    }

    /**
     * @param string $name
     *
     * @return ModelRepository
     */
    protected function getRepository($name)
    {
        if (!isset(self::$repositories[$name])) {
            switch ($name) {
                case 'form':
                    $repository = Form::class;
                    break;
                case 'documentTemplate':
                case 'template':
                    $repository = Template::class;
                    break;
                case 'main':
                case 'shop':
                case 'fallback':
                    $repository = Shop::class;
                    break;
                case 'locale':
                    $repository = Locale::class;
                    break;
                case 'currency':
                    $repository = Currency::class;
                    break;
                case 'customerGroup':
                    $repository = CustomerGroup::class;
                    break;
                case 'priceGroup':
                    $repository = PriceGroup::class;
                    break;
                case 'tax':
                    $repository = Tax::class;
                    break;
                case 'country':
                    $repository = Country::class;
                    break;
                case 'countryArea':
                    $repository = Area::class;
                    break;
                case 'number':
                    $repository = Number::class;
                    break;
                case 'unit':
                    $repository = Unit::class;
                    break;
                case 'category':
                    $repository = Category::class;
                    break;
                case 'widget':
                    $repository = Widget::class;
                    break;
                case 'widgetView':
                    $repository = View::class;
                    break;
                case 'auth':
                    $repository = User::class;
                    break;
                case 'plugin':
                    $repository = Plugin::class;
                    break;
                case 'pageGroup':
                    $repository = SiteGroup::class;
                    break;
                case 'document':
                    $repository = Document::class;
                    break;
                case 'documentElement':
                    $repository = DocumentElement::class;
                    break;
                default:
                    throw new RuntimeException(sprintf('Repository with name "%s" not found', $name));
            }
            self::$repositories[$name] = $this->get('models')->getRepository($repository);
        }

        return self::$repositories[$name];
    }

    /**
     * @param string $name
     *
     * @return string|null
     */
    protected function getTable($name)
    {
        return $this->tables[$name] ?? null;
    }

    /**
     * What keeps a shop from being deleted is the same as in the new backend, e.g. orders, customers or language shops.
     * This form neither lists the settings and texts deleted with the shop nor asks for the password.
     */
    private function deleteShop(Shop $shop): void
    {
        try {
            $this->get(ShopDeletion::class)->delete((int) $shop->getId());
        } catch (ProblemException $exception) {
            $message = ($exception->toArray()['code'] ?? null) === 'default_shop' ? 'shop_default' : 'shop_in_use';
            $this->View()->assign([
                'success' => false,
                'message' => $this->get('snippets')->getNamespace('backend/config/controller/main')->get('form/message/' . $message),
            ]);

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * The number is written only if the user has changed it, and only while the shop has not given another one since the
     * form was loaded ("numberLoaded"). Callers without that field can raise the number, but not lower it.
     *
     * @param array<array-key, mixed> $data
     */
    private function saveNumberRange(array $data, Number $model): void
    {
        $isNew = !$model->getId();
        $number = (string) ($data['number'] ?? ($isNew ? '' : $model->getNumber()));
        $loaded = $data['numberLoaded'] ?? null;
        $loaded = is_numeric($loaded) ? (int) $loaded : null;
        $confirmed = !empty($data['confirmed']) && $data['confirmed'] !== 'false';
        unset($data['id'], $data['number'], $data['numberLoaded'], $data['confirmed']);
        // An unchanged number is always accepted, even one that plugins or old shops have set below zero
        if ((!ctype_digit($number) && ($loaded === null || (string) $loaded !== $number)) || (int) $number > NumberRanges::MAX) {
            $this->assignProblem('number_invalid');

            return;
        }
        $number = (int) $number;
        $name = $data['name'] ?? ($isNew ? '' : $model->getName());
        if (($isNew || $name !== $model->getName()) && !$this->isFreeRangeName($name, (int) $model->getId())) {
            $this->assignProblem('range_name_invalid');

            return;
        }

        $this->answerProblems(function () use ($data, $model, $isNew, $number, $loaded, $confirmed): void {
            $this->get('dbal_connection')->transactional(function () use ($data, $model, $isNew, $number, $loaded, $confirmed): void {
                $manager = $this->get('models');
                $writer = $this->get(NumberRangeWriter::class);
                if ($isNew) {
                    $model->fromArray($data);
                    $model->setNumber($number);
                    $check = $this->get(NumberRanges::class)->check((string) $model->getName(), \PHP_INT_MAX, $number);
                    if ($check['issuedAbove'] > 0 && $check['decision'] !== NumberRangeRule::ALLOWED) {
                        throw new ProblemException(409, 'Conflict', extensions: ['code' => 'numbers_issued']);
                    }
                    $manager->persist($model);
                    $manager->flush();

                    return;
                }

                $id = (int) $model->getId();
                $stored = $writer->row($id, true);
                $current = (int) $stored['number'];
                if ($loaded === null && $number < $current) {
                    throw new ProblemException(409, 'Conflict', extensions: ['code' => 'number_changed']);
                }
                if ($number !== ($loaded ?? $current)) {
                    $writer->setNumber($id, $number, $loaded ?? $current, $confirmed, $this->createApiContext(), $this->Request());
                }
                if (isset($data['name']) && $data['name'] !== $stored['name'] && !$writer->isDeletable((string) $stored['name'])) {
                    // Shop, document types and plugins find the range by its name
                    throw new ProblemException(409, 'Conflict', extensions: ['code' => 'range_name']);
                }
                $writer->range($id)->fromArray($data);
                $manager->flush();
            });
        });
    }

    private function isFreeRangeName(mixed $name, int $id): bool
    {
        return \is_string($name) && trim($name) !== ''
            && $this->get('dbal_connection')->fetchOne('SELECT 1 FROM s_order_number WHERE name = ? AND id <> ?', [$name, $id]) === false;
    }

    /**
     * Answers with success, or with the message for what the new backend refuses. "code" tells the form what happened.
     *
     * @param callable(): mixed $change
     */
    private function answerProblems(callable $change): void
    {
        try {
            $change();
        } catch (ProblemException $exception) {
            $this->assignProblem((string) ($exception->toArray()['code'] ?? 'not_found'));

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    private function assignProblem(string $code): void
    {
        $this->View()->assign([
            'success' => false,
            'code' => $code,
            'message' => $this->get('snippets')->getNamespace('backend/config/controller/main')->get('form/message/' . $code),
        ]);
    }

    private function createApiContext(): AdminApiContext
    {
        $identity = $this->get('auth')->getIdentity();

        return new AdminApiContext($identity instanceof stdClass ? $identity : null, null, $this->get('acl'));
    }

    /**
     * What keeps the record from being deleted is the same as in the new backend, e.g. articles, customers or orders.
     *
     * @param CustomerGroup|Tax $model
     * @param string            $type  type of the usage check
     */
    private function deleteUnlessUsed(ModelEntity $model, string $type, int $id, string $message): void
    {
        try {
            $this->get('dbal_connection')->transactional(function () use ($model, $type, $id): void {
                $this->get(UsageCheck::class)->assertDeletable($type, $id, true);
                $models = $this->get('models');
                $models->remove($model);
                $models->flush();
            });
        } catch (ProblemException) {
            $this->View()->assign([
                'success' => false,
                'message' => $this->get('snippets')->getNamespace('backend/config/controller/main')->get('form/message/' . $message),
            ]);

            return;
        }

        $this->View()->assign(['success' => true]);
    }

    /**
     * Name of the repository of the request. Some records belong to another module: they need the rights of that module
     * or can not be changed here at all.
     *
     * @throws Enlight_Controller_Exception
     */
    private function getRequestedRepository(string $privilege): string
    {
        $name = $this->Request()->get('_repositoryClass');
        if (!\is_string($name)) {
            throw new RuntimeException('Invalid parameter "_repositoryClass" given');
        }

        $rules = self::REPOSITORY_RIGHTS[$name] ?? null;
        if ($rules !== null) {
            if (!isset($rules[$privilege])) {
                throw new Enlight_Controller_Exception('Permission denied', 401);
            }
            [$resource, $requiredPrivilege] = $rules[$privilege];
            $this->denyUnlessAllowed($requiredPrivilege, $resource);

            return $name;
        }

        $this->denyUnlessAllowed($privilege);

        return $name;
    }

    private function getCurrentUserId(): int
    {
        $identity = Shopware()->Container()->get('auth')->getIdentity();

        return $identity === null ? 0 : (int) $identity->id;
    }

    /**
     * @throws Enlight_Controller_Exception
     */
    private function denyUnlessOwnView(ModelEntity $model): void
    {
        if (!$model instanceof View || ($model->getId() && (int) $model->getAuth()?->getId() !== $this->getCurrentUserId())) {
            throw new Enlight_Controller_Exception('Permission denied', 401);
        }
    }

    /**
     * Conditions of the parameter "filter" or "sort". Records of the signed-in user can only be filtered and sorted by
     * some fields, and only in addition to the restriction to this user.
     *
     * @return array<array-key, mixed>
     */
    private function getRequestedConditions(string $parameter, string $repositoryName): array
    {
        $fields = self::WIDGET_FIELDS[$repositoryName] ?? null;

        return $fields === null ? (array) $this->Request()->getParam($parameter, []) : $this->getConditionsOn($fields, $parameter);
    }

    /**
     * Conditions of the parameter "filter" or "sort" on the given fields only, always combined with "and".
     *
     * @param array<string, string> $fields name in the request => field of the query
     *
     * @return list<array{property: string, value?: mixed, direction?: string, expression?: string}>
     */
    private function getConditionsOn(array $fields, string $parameter): array
    {
        $result = [];
        foreach ((array) $this->Request()->getParam($parameter, []) as $key => $condition) {
            // Filters may also be sent as name => value
            if (!\is_array($condition) || !isset($condition['property'])) {
                $condition = ['property' => $key, 'value' => $condition];
            }
            $property = $condition['property'];
            if (!\is_string($property) || !isset($fields[$property])) {
                continue;
            }
            $result[] = ['property' => $fields[$property]] + array_intersect_key($condition, ['value' => true, 'direction' => true, 'expression' => true]);
        }

        return $result;
    }

    /**
     * Stored secrets and the values of hidden settings do not leave the server. An empty value is visible as such.
     *
     * @param array<string, mixed> $element
     *
     * @return array<string, mixed>
     */
    private function withoutSecrets(array $element): array
    {
        $options = \is_array($element['options'] ?? null) ? $element['options'] : [];
        if (SecretSetting::isHidden($options)) {
            // The field exists in the form, but is never filled in: it must not keep the user from saving
            $element['value'] = null;
            $element['values'] = [];
            $element['required'] = false;
            $element['options'] = ['allowBlank' => true] + $options;

            return $element;
        }
        if (!SecretSetting::isSecret((string) ($element['type'] ?? ''), $options)) {
            // nuevo5: encrypted while the setting was still secret
            foreach ($element['values'] ?? [] as $key => $value) {
                $element['values'][$key]['value'] = $this->get(SettingSecrets::class)->openSetting((int) $element['id'], $value['value'] ?? null);
            }

            return $element;
        }
        $element['value'] = SecretSetting::mask($element['value'] ?? null);
        foreach ($element['values'] ?? [] as $key => $value) {
            $element['values'][$key]['value'] = SecretSetting::mask($value['value'] ?? null);
        }
        if (\in_array(strtolower((string) $element['type']), ['text', 'textfield'], true)) {
            $options['inputType'] = 'password';
            $element['options'] = $options;
        }

        return $element;
    }

    /**
     * Groups of a page are stored as a list of keys separated with "|".
     */
    private function isValidGroupKey(mixed $key): bool
    {
        return \is_string($key) && trim($key) !== '' && !str_contains($key, '|') && !str_contains($key, ',');
    }

    /**
     * @param string|int           $localeId
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function translateValues($localeId, array $values): array
    {
        if (!\array_key_exists('translations', $values)) {
            return $values;
        }
        if (!\array_key_exists($localeId, $values['translations'])) {
            return $values;
        }
        $translation = $values['translations'][$localeId];

        if ($translation['label'] !== null) {
            $values['label'] = $translation['label'];
        }
        if ($translation['description'] !== null) {
            $values['description'] = $translation['description'];
        }

        return $values;
    }

    /**
     * Helper function to translate the store of select- and combo-fields
     * Store value will be replaced by the value in the correct language.
     * If no match for $language is found in the $store array, the first found translation
     * for the languages defined by $fallbackLocales will be used.
     * If there is no matching language in array defined, the first array element will be used.
     * If the store or a value is not an array, it will not be changed.
     *
     * Store should be an array like this:
     *
     * $store = array(
     *              array(1, array('de_DE' => 'Auto', 'en_GB' => 'car')),
     *              array(2, array('de_DE' => 'Hund', 'en_GB' => 'dog')),
     *              array(3, array('de_DE' => 'Katze', 'en_GB' => 'cat')),
     *              array(4, 'A string without translation')
     *          );
     *
     * @param string                                    $language        the preferred locale (e.g., the user's locale)
     * @param array<array<string|array<string>>>|string $store
     * @param array<string>                             $fallbackLocales a list of locales (e.g., ['en_GB', 'en'])
     *
     * @return array<array<string|array<string>>>|string
     */
    private function translateStore(string $language, $store, array $fallbackLocales)
    {
        if (\is_string($store)) {
            return $store;
        }

        // All locales ordered according to which translations shall be preferred:
        $tryLocales = array_merge([$language], $fallbackLocales);

        foreach ($store as &$row) {
            $value = array_pop($row);

            // If not an array, there are no translations and we directly choose the given value:
            if (!\is_array($value)) {
                $row[] = $value;
                continue;
            }

            // Find the most preferable translation:
            $translation = $this->getTranslation($value, $tryLocales);

            if ($translation) {
                $row[] = $translation;
            } else {
                // If none of the available locales could be identified as preferable, fallback to the first defined translation:
                $row[] = array_shift($value);
            }
        }

        return $store;
    }

    /**
     * @return array
     */
    private function translateStoreUsingSnippets(array $store, string $namespace)
    {
        $namespace = $this->container->get('snippets')->getNamespace($namespace);
        foreach ($store as &$row) {
            $text = $row[1];
            if (\is_array($text)) {
                $text = current($text);
            }

            $row[1] = $namespace->get($text, $text);
        }

        unset($row);

        return $store;
    }

    /**
     * @param array<string, string> $value
     * @param array<string>         $tryLocales
     */
    private function getTranslation(array $value, array $tryLocales): ?string
    {
        foreach ($tryLocales as $tryLocale) {
            if (isset($value[$tryLocale])) {
                return $value[$tryLocale];
            }
        }

        return null;
    }

    /**
     * @return ArrayCollection<int, DocumentElement>
     */
    private function createDocumentElements(Document $model): ArrayCollection
    {
        $elementCollection = new ArrayCollection();
        foreach (DocumentTypes::ELEMENTS as $name => $element) {
            $elementModel = new DocumentElement();
            $elementModel->setName($name);
            $elementModel->setValue($element['value']);
            $elementModel->setStyle($element['style']);
            $elementModel->setDocument($model);
            $elementCollection->add($elementModel);
        }

        return $elementCollection;
    }

    /**
     * Simple validation for backend config elements
     *
     * @param mixed|null           $value
     * @param array<string, mixed> $elementData
     */
    private function validateData(array $elementData, $value): bool
    {
        switch ($elementData['type']) {
            case 'number':
                $option = $elementData['options'];

                if (isset($option['minValue']) && (float) $option['minValue'] > $value) {
                    return false;
                }

                if (isset($option['maxValue']) && (float) $option['maxValue'] < $value) {
                    return false;
                }
        }

        switch ($elementData['name']) {
            /*
             * Add rules for a bad case and return false to abort saving
             */
            case 'backendLocales':
                if (!\is_array($value) || \count($value) === 0) {
                    return false;
                }

                // check existence of each locale
                foreach ($value as $localeId) {
                    $locale = $this->get('models')->find(Locale::class, $localeId);
                    if ($locale === null) {
                        return false;
                    }
                }

                break;
        }

        return true;
    }

    private function saveTaxRules(array $data, Tax $model): void
    {
        if (isset($data['rules']) && \is_array($data['rules'])) {
            $existing = [];
            foreach ($model->getRules() as $rule) {
                $existing[(int) $rule->getId()] = $rule;
            }

            $kept = [];
            foreach ($data['rules'] as $ruleData) {
                if (!\is_array($ruleData)) {
                    continue;
                }

                $id = (int) ($ruleData['id'] ?? 0);
                $rule = $existing[$id] ?? new Rule();
                $ruleData = FieldNames::canonical($rule, $ruleData);
                unset($ruleData['id'], $ruleData['groupId'], $ruleData['group']);
                $rule->fromArray($ruleData);
                $rule->setGroup($model);
                if (isset($existing[$id])) {
                    $kept[$id] = true;
                } else {
                    $model->getRules()->add($rule);
                }
            }

            foreach ($existing as $id => $rule) {
                if (!isset($kept[$id])) {
                    $model->getRules()->removeElement($rule);
                }
            }
        }
        unset($data['rules']);

        $model->fromArray($data);
        if (mb_strlen((string) $model->getName()) > 30) {
            // The database would cut the name off
            $this->assignProblem('too_long');

            return;
        }

        $this->getModelManager()->persist($model);
        $this->getModelManager()->flush();

        $this->View()->assign(['success' => true]);
    }

    private function beforeSaveElement(array $elementData): void
    {
        if ($elementData['name'] === 'shopsalutations') {
            $this->createSalutationSnippets($elementData);
        }
    }

    /**
     * @return int[] indexed by shop id
     */
    private function getShopLocaleMapping(): array
    {
        $connection = Shopware()->Container()->get(Connection::class);
        $query = $connection->createQueryBuilder();
        $query->select('locale_id, IFNULL(main_id, id)');
        $query->from('s_core_shops');
        $query->where('s_core_shops.default = 1');
        $query->setMaxResults(1);

        return $query->executeQuery()->fetchAllKeyValue();
    }

    /**
     * @param array<string, mixed> $elementData
     *
     * @throws DBALException
     */
    private function createSalutationSnippets(array $elementData): void
    {
        $connection = Shopware()->Container()->get(Connection::class);

        $shops = $this->getShopLocaleMapping();

        $insertSql = 'INSERT IGNORE INTO s_core_snippets (namespace, shopID, localeID, name, created) VALUES (:namespace, :shopId, :localeId, :name, :created)';

        $salutations = [];
        foreach ($elementData['values'] as $value) {
            $salutations = array_merge($salutations, explode(',', $value['value']));
        }
        $salutations = array_unique($salutations);

        $date = new DateTime();
        foreach ($shops as $localeId => $shopId) {
            foreach ($salutations as $salutation) {
                if (trim($salutation) === '') {
                    continue;
                }

                $connection->executeStatement($insertSql, [
                    'created' => $date->format('Y-m-d H:i:s'),
                    'namespace' => 'frontend/salutation',
                    'name' => trim($salutation),
                    'shopId' => $shopId,
                    'localeId' => $localeId,
                ]);
            }
        }
    }

    /**
     * @param array<string, mixed> $elementData
     */
    private function prepareValue(array $elementData, mixed $value): mixed
    {
        switch ($elementData['name']) {
            case 'shopsalutations':
                if (!\is_string($value)) {
                    throw new InvalidArgumentException('Value for config option "shopsalutations" needs to be a string');
                }
                $values = explode(',', $value);
                $value = implode(',', array_map('trim', $values));
                break;
        }

        return $value;
    }

    /**
     * Plugin whose form contains the setting. Some old settings have no form any more, which a model does not tell.
     */
    private function pluginOf(ConfigElement $element): ?string
    {
        $name = $this->get('dbal_connection')->fetchOne(
            'SELECT p.name FROM s_core_config_elements e JOIN s_core_config_forms f ON f.id = e.form_id JOIN s_core_plugins p ON p.id = f.plugin_id WHERE e.id = ?',
            [(int) $element->getId()]
        );

        return \is_string($name) ? $name : null;
    }

    /**
     * Whether the user may change this setting if it belongs to the credentials of a plugin.
     *
     * @param array<mixed> $options
     */
    private function mayChangeCredentials(?string $plugin, string $element, string $type, array $options): bool
    {
        return !Shopware()->Plugins()->Backend()->Auth()->shouldAuth()
            || $this->get(CredentialRights::class)->mayChange($this->createApiContext(), $plugin, $element, $type, $options);
    }

    /**
     * Checks the values of an element without saving anything.
     *
     * @param array<string, mixed> $elementData
     *
     * @return array{0: ConfigElement, 1: array<string, mixed>, 2: array<int, Value>}|self::INVALID|self::FORBIDDEN|null data and new values by shop, null if the element is left out
     */
    private function prepareElement(array $elementData, Shop $defaultShop): array|string|null
    {
        $shopRepository = $this->getRepository('shop');

        $element = $this->get('models')->find(ConfigElement::class, $elementData['id']);
        if (!$element instanceof ConfigElement) {
            throw new ModelNotFoundException(ConfigElement::class, $elementData['id']);
        }

        // SQL for the shipping costs needs the same right as in the shipping module; the form sends all of its fields.
        if ($element->getName() === BasketColumns::SETTING
            && Shopware()->Plugins()->Backend()->Auth()->shouldAuth()
            && !$this->_isAllowed('sql_rule', 'shipping')
        ) {
            return null;
        }

        // The stored element decides how a value is checked, not the request.
        $elementData = array_merge($elementData, [
            'name' => $element->getName(),
            'type' => $element->getType(),
            'scope' => $element->getScope(),
            'options' => \is_array($element->getOptions()) ? $element->getOptions() : [],
        ]);

        $currentValues = [];
        foreach ($element->getValues() as $currentValue) {
            if ($currentValue->getShop() !== null) {
                $currentValues[$currentValue->getShop()->getId()] = $currentValue;
            }
        }

        $isHidden = SecretSetting::isHidden($elementData['options']);
        $isSecret = SecretSetting::isSecret($element->getType(), $elementData['options']);
        if ($isSecret) {
            $elementData['value'] = $element->getValue();
        }

        if (!$this->mayChangeCredentials($this->pluginOf($element), (string) $element->getName(), (string) $element->getType(), $elementData['options'])) {
            return $this->isCredentialChange($element, $elementData, $isSecret, $currentValues, $defaultShop) ? self::FORBIDDEN : null;
        }

        $values = [];
        foreach ((array) ($elementData['values'] ?? []) as $valueData) {
            $shop = $shopRepository->find((int) ($valueData['shopId'] ?? 0));
            if (!$shop instanceof Shop) {
                continue;
            }
            $valueData['value'] ??= null;

            //  Scope not match
            if (empty($elementData['scope']) && $shop->getId() != $defaultShop->getId()) {
                continue;
            }

            // nuevo5: the form does not know these values. The mask and an empty hidden field change nothing; a value the
            // shop only inherits is not copied to it.
            $isUnchanged = ($isSecret && $valueData['value'] === SecretSetting::MASK)
                || ($isHidden && \in_array($valueData['value'], [null, '', false], true));
            if ($isUnchanged) {
                if (\array_key_exists($shop->getId(), $currentValues)) {
                    $values[$shop->getId()] = $this->createValue($element, $shop, null)->takeOver($currentValues[$shop->getId()]);
                }
                continue;
            }

            // Do not save empty checkbox / boolean select values the fallback should be used
            if (($elementData['type'] === 'checkbox' || $elementData['type'] === 'boolean') && $valueData['value'] === '') {
                continue;
            }

            // Do not save missing translations
            if ((!isset($valueData['value']) || $valueData['value'] === '') && !empty($elementData['required'])) {
                continue;
            }

            // Do not save default value
            if ($valueData['value'] === ($elementData['value'] ?? null) && (empty($elementData['scope']) || $shop->getId() == $defaultShop->getId())) {
                continue;
            }

            // Simple data validation; the serialized value with an emoji could not be read any more
            if (!$this->validateData($elementData, $valueData['value']) || !TranslationStore::isStorable($valueData['value'])) {
                $current = $currentValues[$shop->getId()] ?? null;
                if ($current !== null && !$isSecret && self::isSameValue($valueData['value'], $current->getValue())) {
                    // From before the limits of the field: the form sends all of its values, the others stay editable
                    $values[$shop->getId()] = $this->createValue($element, $shop, null)->takeOver($current);
                    continue;
                }
                // An empty field of a shop without own value only means that it goes on using the inherited one
                if ($current !== null || ($valueData['value'] !== null && $valueData['value'] !== '')) {
                    return self::INVALID;
                }
                continue;
            }

            $valueData['value'] = $this->prepareValue($elementData, $valueData['value']);
            $current = $currentValues[$shop->getId()] ?? null;
            if ($element->getName() === BasketColumns::SETTING && \is_string($valueData['value']) && $valueData['value'] !== ''
                && ($current === null || !self::isSameValue($valueData['value'], $current->getValue()))
                && $this->get('nuevo5.admin_api.basket_columns')->problem($valueData['value']) !== null
            ) {
                // The checkout runs it for every order, so it is tried first, as in the new backend
                return self::INVALID;
            }

            $values[$shop->getId()] = $this->createValue($element, $shop, $valueData['value']);
        }
        if ($isHidden) {
            // The form cannot tell that a shop has a value
            foreach ($element->getValues() as $currentValue) {
                $shop = $currentValue->getShop();
                if ($shop !== null && !isset($values[$shop->getId()])) {
                    $values[$shop->getId()] = $this->createValue($element, $shop, null)->takeOver($currentValue);
                }
            }
        }

        return [$element, $elementData, $values];
    }

    /**
     * Whether the form changes credentials the user may not change. The answer never says whether a secret is the stored
     * one: every new one counts.
     *
     * @param array<string, mixed> $elementData
     * @param array<int, Value>    $currentValues by shop
     */
    private function isCredentialChange(ConfigElement $element, array $elementData, bool $isSecret, array $currentValues, Shop $defaultShop): bool
    {
        $isEmpty = static fn (mixed $value): bool => \in_array($value, [null, '', false, []], true);
        $isHidden = SecretSetting::isHidden($elementData['options']);
        // Where a shop has no value of its own, the two forms show that of the main shop or the default
        $inherited = [$element->getValue(), isset($currentValues[$defaultShop->getId()]) ? $currentValues[$defaultShop->getId()]->getValue() : null];
        foreach ((array) ($elementData['values'] ?? []) as $valueData) {
            $value = $valueData['value'] ?? null;
            $current = $currentValues[(int) ($valueData['shopId'] ?? 0)] ?? null;
            // The form does not know the value of a hidden setting and sends it back empty; that changes nothing
            if ($isHidden && \in_array($value, [null, '', false], true)) {
                continue;
            }
            // A stored secret nobody can decrypt is shown as an empty field
            if ($isEmpty($value) && ($current === null || $isEmpty($current->getValue()))) {
                continue;
            }
            if ($isSecret) {
                $isShown = $value === SecretSetting::MASK;
            } else {
                $isShown = false;
                foreach ($current === null ? $inherited : [$current->getValue()] as $shown) {
                    $isShown = $isShown || self::isSameValue($value, $shown);
                }
            }
            if (!$isShown) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the form sent back what it got: it does not keep the type of a number or of an empty value.
     */
    private static function isSameValue(mixed $sent, mixed $stored): bool
    {
        if (\is_array($sent) && \is_array($stored)) {
            return array_keys($sent) === array_keys($stored) && !\in_array(false, array_map(self::isSameValue(...), $sent, $stored), true);
        }

        return $sent === $stored || ((\is_scalar($sent) || $sent === null) && (\is_scalar($stored) || $stored === null) && (string) $sent === (string) $stored);
    }

    /**
     * @param array<string, mixed> $elementData
     * @param array<int, Value>    $values      by shop
     */
    private function saveElement(ConfigElement $element, array $elementData, array $values): void
    {
        $modelManager = $this->get('models');

        $this->beforeSaveElement($elementData);

        $values = Shopware()->Events()->filter(
            'Shopware_Controllers_Backend_Config_Before_Save_Config_Element',
            $values,
            [
                'subject' => $this,
                'element' => $element,
            ]
        );

        // The new values use the same unique key, therefore the old ones are removed first.
        foreach ($element->getValues() as $value) {
            $modelManager->remove($value);
        }
        $modelManager->flush();

        $element->setValues(new ArrayCollection($values));

        $modelManager->flush();

        Shopware()->Events()->notify('Shopware_Controllers_Backend_Config_After_Save_Config_Element', [
            'subject' => $this,
            'element' => $element,
        ]);
    }

    /**
     * What the shop could not work with, only for values that change: records from before stay editable.
     *
     * @param array<array-key, mixed> $data
     *
     * @return string|null code of the message
     */
    private function findProblem(ModelEntity $model, array $data): ?string
    {
        if ($model instanceof Country) {
            foreach (['iso' => [2, $model->getIso()], 'iso3' => [3, $model->getIso3()]] as $field => [$length, $stored]) {
                $code = (string) ($data[$field] ?? '');
                if ($code === '' || $code === (string) $stored) {
                    continue;
                }
                if (preg_match('/^[A-Z]{' . $length . '}$/D', $code) !== 1) {
                    return 'country_code';
                }
                if ($this->isCodeTaken(Country::class, $field, $code, (int) $model->getId())) {
                    return 'taken';
                }
            }
            $force = !empty($data['forceStateInRegistration'] ?? $model->getForceStateInRegistration());
            $display = !empty($data['displayStateInRegistration'] ?? $model->getDisplayStateInRegistration());
            if ($force && !$display && (!$model->getForceStateInRegistration() || $model->getDisplayStateInRegistration())) {
                // Customers would have to choose a state without being shown any
                return 'state_hidden';
            }
        }
        if ($model instanceof Currency && isset($data['currency']) && $data['currency'] !== $model->getCurrency()) {
            if (preg_match('/^[A-Z]{3}$/D', (string) $data['currency']) !== 1) {
                return 'currency_code';
            }
            if ($this->isCodeTaken(Currency::class, 'currency', (string) $data['currency'], (int) $model->getId())) {
                return 'taken';
            }
        }
        if ($model instanceof CustomerGroup && \is_array($data['discounts'] ?? null)) {
            $starts = array_map(static fn (mixed $row): string => (string) (float) ($row['value'] ?? 0), $data['discounts']);
            if (\count($starts) !== \count(array_unique($starts))) {
                return 'discount_taken';
            }
        }

        return null;
    }

    /**
     * @param class-string<ModelEntity> $class
     */
    private function isCodeTaken(string $class, string $field, string $code, int $id): bool
    {
        foreach ($this->get('models')->getRepository($class)->findBy([$field => $code]) as $existing) {
            if ((int) $existing->getId() !== $id) {
                return true;
            }
        }

        return false;
    }

    /**
     * The discounts are changed in place: without an own step for deleting nothing is lost if saving fails.
     *
     * @param array<array-key, mixed> $rows
     */
    private function replaceDiscounts(CustomerGroup $group, array $rows): void
    {
        $existing = [];
        foreach ($group->getDiscounts() as $discount) {
            $existing[(string) (float) $discount->getValue()] = $discount;
        }
        foreach ($rows as $row) {
            $start = (string) (float) $row['value'];
            $discount = $existing[$start] ?? null;
            unset($existing[$start]);
            if ($discount === null) {
                $discount = new Discount();
                $discount->setGroup($group);
                $discount->setValue((float) $row['value']);
                $group->getDiscounts()->add($discount);
            }
            $discount->setDiscount((float) $row['discount']);
        }
        foreach ($existing as $discount) {
            $group->getDiscounts()->removeElement($discount);
        }
    }

    /**
     * The list shows language and territory translated. An unchanged translation must not replace the stored name, which
     * the other languages of the backend translate as well.
     *
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private function withoutTranslatedNames(Locale $locale, array $data): array
    {
        if (!$locale->getId()) {
            return $data;
        }
        $shown = $this->getSnippetsForLocales([[
            'locale' => (string) $locale->getLocale(),
            'language' => (string) $locale->getLanguage(),
            'territory' => (string) $locale->getTerritory(),
        ]])[0];
        foreach (['language', 'territory'] as $field) {
            if (isset($data[$field]) && $data[$field] === $shown[$field]) {
                unset($data[$field]);
            }
        }

        return $data;
    }

    private function createValue(ConfigElement $element, Shop $shop, mixed $value): Value
    {
        $model = new Value();
        $model->setElement($element);
        $model->setShop($shop);
        $model->setValue($value);

        return $model;
    }

    private function getFallbackLocaleId(int $currentLocaleId): int
    {
        if ($currentLocaleId === 1) {
            return 1;
        }

        return (int) $this->container->get(Connection::class)->fetchOne(
            "SELECT id FROM s_core_locales WHERE locale = 'en_GB'"
        );
    }

    /**
     * Replaces the locales with the snippets data
     *
     * @param array<array<string, string>> $data
     *
     * @return array<array<string, string>> $data
     */
    private function getSnippetsForLocales(array $data): array
    {
        $snippets = $this->container->get('snippets');
        foreach ($data as &$locale) {
            if (!empty($locale['language'])) {
                $locale['language'] = $snippets->getNamespace('backend/locale/language')->get(
                    $locale['locale'],
                    $locale['language'],
                    true
                );
            }
            if (!empty($locale['territory'])) {
                $locale['territory'] = $snippets->getNamespace('backend/locale/territory')->get(
                    $locale['locale'],
                    $locale['territory'],
                    true
                );
            }
        }

        return $data;
    }
}
