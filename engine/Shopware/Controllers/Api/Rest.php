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
 * since 2026-12-25; see CHANGELOG.md and the Git history for details.
 */

use Nuevo5\Components\Api\ApiFileSource;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Resource\Resource as AbstractResource;

class Shopware_Controllers_Api_Rest extends Enlight_Controller_Action
{
    /**
     * @var string
     */
    protected $apiBaseUrl;

    /**
     * @var AbstractResource
     */
    protected $resource;

    /**
     * nuevo5: a client names files by their address, see ApiFileSource. Controllers with a resource of their own, e.g.
     * of plugins, are not limited.
     *
     * @param string $action
     *
     * @return void
     */
    public function dispatch($action)
    {
        $source = $this->container->get(ApiFileSource::class);
        $before = $source->restrict($this->usesResourceOfTheCore());
        try {
            parent::dispatch($action);
        } finally {
            $source->restrict($before);
        }
    }

    public function preDispatch()
    {
        if (($this->resource instanceof AbstractResource) && $this->container->initialized('auth')) {
            $this->resource->setAcl($this->container->get('acl'));
            $this->resource->setRole($this->container->get('auth')->getIdentity()->role);
        }

        $this->Front()->Plugins()->ViewRenderer()->setNoRender();
        if ($this->resource instanceof AbstractResource && $this->Request()->isGet()) {
            foreach (['filter', 'sort'] as $name) {
                $this->prepareConditions($name);
            }
        }

        $this->apiBaseUrl = $this->Request()->getScheme()
           . '://'
           . $this->Request()->getHttpHost()
           . $this->Request()->getBaseUrl()
           . '/api/';
    }

    public function postDispatch()
    {
        // Subscribers of plugins after the action work on their own behalf
        $this->container->get(ApiFileSource::class)->restrict(false);

        $data = $this->View()->getAssign();
        $pretty = $this->Request()->getParam('pretty', false);

        array_walk_recursive($data, static function (&$value) {
            // Convert DateTime instances to ISO-8601 Strings
            if ($value instanceof DateTime) {
                $value = $value->format(DateTime::ISO8601);
            }
        });

        $data = Zend_Json::encode($data);
        if ($pretty) {
            $data = Zend_Json::prettyPrint($data);
        }

        $this->Response()->headers->set('content-type', 'application/json', true);
        $this->Response()->setContent($data);
    }

    /**
     * Controller Action for the batchAction
     *
     * @throws RuntimeException
     *
     * @return void
     */
    public function batchAction()
    {
        $params = $this->Request()->getPost();

        $this->resource->setResultMode(AbstractResource::HYDRATE_ARRAY);
        $result = $this->resource->batch($params);

        $this->View()->assign(['success' => true, 'data' => self::withoutTraces($result)]);
    }

    /**
     * Controller Action for the batchDelete
     *
     * @throws RuntimeException
     *
     * @return void
     */
    public function batchDeleteAction()
    {
        // getParams() returns some additional, irrelevant parameters
        $params = array_merge($this->Request()->getQuery(), $this->Request()->getPost());

        // Remove stack-related parameters
        unset($params['module'], $params['controller'], $params['action']);

        $this->resource->setResultMode(AbstractResource::HYDRATE_ARRAY);
        $result = $this->resource->batchDelete($params);

        $this->View()->assign(['success' => true, 'data' => self::withoutTraces($result)]);
    }

    private function usesResourceOfTheCore(): bool
    {
        if (!$this->resource instanceof AbstractResource) {
            return false;
        }
        foreach ([$this->resource::class, ...array_values(class_parents($this->resource))] as $class) {
            if ($class !== AbstractResource::class && str_starts_with($class, 'Shopware\\Components\\Api\\Resource\\')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Filters and sortings of a list are arrays, also as JSON in the address.
     *
     * @throws CustomValidationException
     */
    private function prepareConditions(string $name): void
    {
        $conditions = $this->Request()->getParam($name);
        if ($conditions === null) {
            return;
        }
        if (\is_string($conditions)) {
            $conditions = trim($conditions) === '' ? [] : json_decode($conditions, true);
            if (\is_array($conditions)) {
                $this->Request()->setParam($name, $conditions);
            }
        }
        if (!\is_array($conditions)) {
            throw new CustomValidationException(sprintf('The parameter "%s" must be a list.', $name));
        }
        foreach ($conditions as $condition) {
            $isValid = !\is_array($condition) || !\array_key_exists('property', $condition)
                || \is_string($condition['property']);
            foreach (['expression', 'operator', 'direction'] as $key) {
                $isValid = $isValid && (!\is_array($condition) || !isset($condition[$key]) || \is_scalar($condition[$key]));
            }
            if (!$isValid) {
                throw new CustomValidationException(sprintf('An entry of the parameter "%s" is not valid.', $name));
            }
        }
    }

    /**
     * @param array<array-key, array<string, mixed>> $results
     *
     * @return array<array-key, array<string, mixed>>
     */
    private static function withoutTraces(array $results): array
    {
        return array_map(static fn (array $result): array => array_diff_key($result, ['trace' => true]), $results);
    }
}
