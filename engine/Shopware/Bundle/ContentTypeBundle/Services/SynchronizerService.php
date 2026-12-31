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

namespace Shopware\Bundle\ContentTypeBundle\Services;

use Doctrine\DBAL\Types\Types;
use Shopware\Bundle\ContentTypeBundle\Structs\Field;
use Shopware\Bundle\ContentTypeBundle\Structs\Type;
use Shopware\Components\Model\ModelManager;

class SynchronizerService implements SynchronizerServiceInterface
{
    /**
     * @var ModelManager
     */
    private $modelManager;

    /**
     * @var TypeProvider
     */
    private $provider;

    /**
     * @var MenuSynchronizerInterface
     */
    private $menuSynchronizer;

    /**
     * @var AclSynchronizerInterface
     */
    private $aclSynchronizer;

    public function __construct(
        ModelManager $modelManager,
        TypeProvider $provider,
        MenuSynchronizerInterface $menuSynchronizer,
        AclSynchronizerInterface $aclSynchronizer
    ) {
        $this->modelManager = $modelManager;
        $this->provider = $provider;
        $this->menuSynchronizer = $menuSynchronizer;
        $this->aclSynchronizer = $aclSynchronizer;
    }

    public function sync(bool $destructive = false): array
    {
        $types = $this->provider->getTypes();

        $this->menuSynchronizer->synchronize(self::getMenuEntries($types));
        $this->createTables($types, $destructive);
        $this->aclSynchronizer->update(array_map(static function (Type $type) {
            return strtolower($type->getControllerName());
        }, $types));

        return $types;
    }

    public function setTypeProvider(TypeProvider $typeProvider): void
    {
        $this->provider = $typeProvider;
    }

    private static function getMenuEntries(array $types): array
    {
        $menu = [];

        /** @var Type $type */
        foreach ($types as $type) {
            $menu[] = [
                'name' => $type->getName(),
                'parent' => [
                    'controller' => $type->getMenuParent(),
                ],
                'label' => [
                    'en' => $type->getName(),
                ],
                'controller' => $type->getControllerName(),
                'action' => 'index',
                'active' => true,
                'class' => $type->getMenuIcon(),
                'position' => $type->getMenuPosition(),
                'isRootMenu' => false,
                'contentType' => $type->getInternalName(),
            ];
        }

        return $menu;
    }

    private function createTables(array $types, bool $destructive): void
    {
        $con = $this->modelManager->getConnection();
        $schemaManager = $con->createSchemaManager();
        $currentSchema = $schemaManager->introspectSchema();
        $schema = clone $currentSchema;

        $definedTables = array_map(static function ($type): string {
            return $type->getTableName();
        }, $types);

        // Mark the content type tables to be deleted, the defined ones are recreated in the next step. Without
        // $destructive only the defined tables are recreated and no table is dropped (formerly SchemaDiff::toSaveSql()).
        foreach ($schema->getTables() as $table) {
            if (strpos($table->getName(), 's_custom_') === 0 && ($destructive || \in_array($table->getName(), $definedTables, true))) {
                $schema->dropTable($table->getName());
            }
        }

        // Create all tables
        foreach ($types as $type) {
            // Types stored by older versions can have a name that is no plain table name
            $myTable = $schema->createTable($con->quoteSingleIdentifier($type->getTableName()));
            $myTable->addColumn('id', 'integer', ['unsigned' => true, 'autoincrement' => true]);
            $myTable->setPrimaryKey(['id']);

            /** @var Field $field */
            foreach ($type->getFields() as $field) {
                $dbalType = $field->getType()::getDbalType();
                // DBAL 4 has no default length for strings any more
                $myTable->addColumn($field->getName(), $dbalType, ['notnull' => $field->isRequired()] + ($dbalType === Types::STRING ? ['length' => 255] : []));
            }

            $myTable->addColumn('created_at', 'datetime', []);
            $myTable->addColumn('updated_at', 'datetime', []);
        }

        $sqls = $con->getDatabasePlatform()->getAlterSchemaSQL(
            $schemaManager->createComparator()->compareSchemas($currentSchema, $schema)
        );

        foreach ($sqls as $sql) {
            $con->executeQuery($sql);
        }
    }
}
