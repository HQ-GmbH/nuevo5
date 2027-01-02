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
 * since 2026-12-13; see CHANGELOG.md and the Git history for details.
 */

namespace Shopware\Components;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Query\QueryBuilder;
use Nuevo5\Components\Config\Secret\SettingSecrets;
use Nuevo5\Components\Dbal\SerializedText;
use Nuevo5\PluginSdk\Event\ChangedEntity;
use Nuevo5\PluginSdk\Internal\ChangeReports;

class ConfigWriter
{
    /**
     * @var Connection
     */
    private $connection;

    /**
     * @var ChangeReports|null
     */
    private $changes;

    private ?SettingSecrets $secrets;

    public function __construct(Connection $connection, ?ChangeReports $changes = null, ?SettingSecrets $secrets = null)
    {
        $this->secrets = $secrets;
        $this->changes = $changes;
        $this->connection = $connection;
    }

    /**
     * @param string      $name
     * @param string|null $namespace
     * @param int         $shopId
     */
    public function get($name, $namespace = null, $shopId = 1)
    {
        $query = $this->getConfigValueByNameQuery($name, $namespace, $shopId);

        $result = $query->executeQuery()->fetchAssociative();

        if ($result['configured']) {
            $configured = $this->secrets?->openSerialized((int) $result['elementId'], $result['configured']) ?? $result['configured'];

            return unserialize($configured, ['allowed_classes' => false]);
        }

        return unserialize($result['value'], ['allowed_classes' => false]);
    }

    /**
     * @param string      $name
     * @param string|null $namespace
     * @param int         $shopId
     */
    public function save($name, $value, $namespace = null, $shopId = 1)
    {
        $serialized = serialize($value);

        $query = $this->getConfigValueByNameQuery($name, $namespace, $shopId);

        $result = $query->executeQuery()->fetchAssociative();
        $sealed = $result !== false ? $this->secrets?->sealSerialized((int) $result['elementId'], $serialized) : null;
        // An encrypted value contains every character
        $value = $sealed !== null && $sealed !== $serialized ? $sealed : SerializedText::encode($value);

        if ($result !== false && $result['valueId']) {
            $this->update($value, $result['valueId']);
            $this->changes?->updated(ChangedEntity::Setting, [$result['elementId']], $name);

            return;
        }

        $elementId = $result['elementId'];
        $this->insert($value, $shopId, $elementId);
        $this->changes?->updated(ChangedEntity::Setting, [$elementId], $name);
    }

    /**
     * @param string      $name
     * @param string|null $namespace
     * @param int         $shopId
     *
     * @return QueryBuilder
     */
    private function getConfigValueByNameQuery($name, $namespace = null, $shopId = 1)
    {
        $query = $this->connection->createQueryBuilder();
        $query->select(
            'element.id as elementId',
            'element.value',
            'elementValues.id as valueId',
            'elementValues.value as configured',
        );

        $query->from('s_core_config_elements', 'element')
            ->leftJoin('element', 's_core_config_values', 'elementValues', 'elementValues.element_id = element.id AND elementValues.shop_id = :shopId')
            ->where('element.name = :name')
            ->setParameter('shopId', $shopId)
            ->setParameter('name', $name);

        if ($namespace) {
            $query->innerJoin('element', 's_core_config_forms', 'elementForm', 'elementForm.id = element.form_id AND elementForm.name = :namespace')
                ->setParameter('namespace', $namespace);
        }

        return $query;
    }

    /**
     * @param string $value
     * @param int    $valueId
     *
     * @throws DBALException
     */
    private function update($value, $valueId)
    {
        $this->connection->executeStatement(
            'UPDATE s_core_config_values SET value = :value WHERE id = :id',
            ['value' => $value, 'id' => $valueId]
        );
    }

    /**
     * @param string $value
     * @param int    $shopId
     * @param int    $elementId
     *
     * @throws DBALException
     */
    private function insert($value, $shopId, $elementId)
    {
        $this->connection->executeStatement(
            'INSERT INTO s_core_config_values (element_id, shop_id, value) VALUES (:elementId, :shopId, :value)',
            ['elementId' => $elementId, 'value' => $value, 'shopId' => $shopId]
        );
    }
}
