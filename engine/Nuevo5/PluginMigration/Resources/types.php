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

/*
 * Static type knowledge of the rule engine: which class a service ID, a method call or a function call of the core
 * returns, and which known classes extend which. Used to decide whether a receiver is e.g. a DBAL connection or the
 * Zend_Db adapter, without loading any class. Source: the service definitions of the core
 * (engine/Shopware/Components/DependencyInjection/*.xml) and the class declarations in engine/ and vendor/.
 */

return [
    // Service IDs (Container::get('<id>')) and the class or interface of the service.
    'services' => [
        'dbal_connection' => 'Doctrine\DBAL\Connection',
        'db' => 'Enlight_Components_Db_Adapter_Pdo_Mysql',
        'models' => 'Shopware\Components\Model\ModelManager',
        'shopware.filesystem.public' => 'League\Flysystem\FilesystemOperator',
        'shopware.filesystem.private' => 'League\Flysystem\FilesystemOperator',
        'corelogger' => 'Shopware\Components\Logger',
        'pluginlogger' => 'Shopware\Components\Logger',
        'template' => 'Enlight_Template_Manager',
        'service_container' => 'Shopware\Components\DependencyInjection\Container',
        'shopware_attribute.crud_service' => 'Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface',
        'shopware_media.media_service' => 'Shopware\Bundle\MediaBundle\MediaServiceInterface',
        'shopware_plugininstaller.store_client' => 'Shopware\Bundle\PluginInstallerBundle\StoreClient',
    ],

    // Service IDs by pattern: <plugin>.filesystem.public|private and <plugin>.logger of plugins.
    'servicePatterns' => [
        '/\.filesystem\.(public|private)$/' => 'League\Flysystem\FilesystemOperator',
        '/\.logger$/' => 'Shopware\Components\Logger',
    ],

    // Return types of methods; '*' applies to every receiver (names that are unambiguous in Shopware plugins).
    'returns' => [
        'Shopware' => [
            'Db' => 'Enlight_Components_Db_Adapter_Pdo_Mysql',
            'Models' => 'Shopware\Components\Model\ModelManager',
            'Container' => 'Shopware\Components\DependencyInjection\Container',
            'Template' => 'Enlight_Template_Manager',
        ],
        'Doctrine\ORM\EntityManagerInterface' => [
            'getConnection' => 'Doctrine\DBAL\Connection',
            'createQueryBuilder' => 'Doctrine\ORM\QueryBuilder',
        ],
        'Shopware\Components\Model\ModelManager' => [
            'getDBALQueryBuilder' => 'Doctrine\DBAL\Query\QueryBuilder',
            'createQueryBuilder' => 'Shopware\Components\Model\QueryBuilder',
            'getConnection' => 'Doctrine\DBAL\Connection',
        ],
        'Doctrine\DBAL\Connection' => [
            'createQueryBuilder' => 'Doctrine\DBAL\Query\QueryBuilder',
            'executeQuery' => 'Doctrine\DBAL\Result',
            'executeCacheQuery' => 'Doctrine\DBAL\Result',
            'query' => 'Doctrine\DBAL\Result',
            'prepare' => 'Doctrine\DBAL\Statement',
        ],
        'Doctrine\DBAL\Query\QueryBuilder' => [
            'executeQuery' => 'Doctrine\DBAL\Result',
            'execute' => 'Doctrine\DBAL\Result',
            'getConnection' => 'Doctrine\DBAL\Connection',
        ],
        'Doctrine\DBAL\Statement' => [
            'executeQuery' => 'Doctrine\DBAL\Result',
            'execute' => 'Doctrine\DBAL\Result',
        ],
        'Zend_Db_Adapter_Abstract' => [
            'query' => 'Zend_Db_Statement_Interface',
            'select' => 'Zend_Db_Select',
        ],
        'Shopware\Bundle\MediaBundle\MediaServiceInterface' => [
            'getFilesystem' => 'League\Flysystem\FilesystemOperator',
        ],
        'Shopware\Components\DependencyInjection\Container' => [
            'getValue' => 'mixed',
        ],
        '*' => [
            'Request' => 'Enlight_Controller_Request_RequestHttp',
            'Response' => 'Enlight_Controller_Response_ResponseHttp',
            'View' => 'Enlight_View_Default',
        ],
    ],

    // Native return types and parents of nuevo5 and its libraries (generated).
    'signatures' => require __DIR__ . '/signatures.php',

    // Return types of functions.
    'functions' => [
        'Shopware' => 'Shopware',
    ],

    // Parent classes and interfaces of known classes (only what the rules need; transitive).
    'parents' => [
        'Nuevo5\Components\Dbal\Connection' => ['Doctrine\DBAL\Connection'],
        'Nuevo5\Doctrine\Dbal\Result' => ['Doctrine\DBAL\Result'],
        'Nuevo5\Doctrine\Dbal\Statement' => ['Doctrine\DBAL\Statement'],
        'Nuevo5\Components\Dbal\QueryBuilder' => ['Doctrine\DBAL\Query\QueryBuilder'],
        'Shopware\Bundle\SearchBundleDBAL\QueryBuilder' => ['Doctrine\DBAL\Query\QueryBuilder'],
        'Shopware\Components\Model\ModelManager' => ['Doctrine\ORM\EntityManager'],
        'Doctrine\ORM\EntityManager' => ['Doctrine\ORM\EntityManagerInterface'],
        'Shopware\Components\Model\QueryBuilder' => ['Doctrine\ORM\QueryBuilder'],
        'Shopware\Bundle\AttributeBundle\Service\CrudService' => ['Shopware\Bundle\AttributeBundle\Service\CrudServiceInterface'],
        'Enlight_Components_Db_Adapter_Pdo_Mysql' => ['Zend_Db_Adapter_Pdo_Mysql'],
        'Zend_Db_Adapter_Pdo_Mysql' => ['Zend_Db_Adapter_Pdo_Abstract'],
        'Zend_Db_Adapter_Pdo_Abstract' => ['Zend_Db_Adapter_Abstract'],
        'Enlight_Components_Table' => ['Zend_Db_Table'],
        'Zend_Db_Table' => ['Zend_Db_Table_Abstract'],
        'League\Flysystem\Filesystem' => ['League\Flysystem\FilesystemOperator'],
        'League\Flysystem\FilesystemInterface' => ['League\Flysystem\FilesystemOperator'],
        'Nuevo5\Components\Filesystem\CompatibleFilesystem' => ['League\Flysystem\Filesystem'],
        'Shopware\Components\Logger' => ['Monolog\Logger'],
        'Enlight_Controller_Request_RequestHttp' => ['Symfony\Component\HttpFoundation\Request'],
        'Enlight_Controller_Request_RequestTestCase' => ['Enlight_Controller_Request_RequestHttp'],
        'Shopware\Components\DependencyInjection\Container' => ['Symfony\Component\DependencyInjection\Container'],
        'Symfony\Component\DependencyInjection\Container' => ['Symfony\Component\DependencyInjection\ContainerInterface'],
        'Shopware\Commands\ShopwareCommand' => ['Symfony\Component\Console\Command\Command'],
        'Monolog\Handler\AbstractProcessingHandler' => ['Monolog\Handler\AbstractHandler'],
        'Monolog\Handler\AbstractHandler' => ['Monolog\Handler\Handler'],
        'Monolog\Handler\Handler' => ['Monolog\Handler\HandlerInterface'],
        'Monolog\Handler\StreamHandler' => ['Monolog\Handler\AbstractProcessingHandler'],
        'Monolog\Handler\RotatingFileHandler' => ['Monolog\Handler\StreamHandler'],
        'Monolog\Formatter\NormalizerFormatter' => ['Monolog\Formatter\FormatterInterface'],
        'Monolog\Formatter\LineFormatter' => ['Monolog\Formatter\NormalizerFormatter'],
        'Monolog\Processor\ClosureContextProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\GitProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\HostnameProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\IntrospectionProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\LoadAverageProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\MemoryProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\MercurialProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\ProcessIdProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\PsrLogMessageProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\TagProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\WebProcessor' => ['Monolog\Processor\ProcessorInterface'],
        'Monolog\Processor\MemoryUsageProcessor' => ['Monolog\Processor\MemoryProcessor'],
        'Monolog\Processor\MemoryPeakUsageProcessor' => ['Monolog\Processor\MemoryProcessor'],
        'Symfony\Component\Form\AbstractTypeExtension' => ['Symfony\Component\Form\FormTypeExtensionInterface'],
        'Smarty' => ['Smarty_Internal_TemplateBase'],
        'Enlight_Template_Manager' => ['Smarty'],
        'Smarty_Internal_Template' => ['Smarty_Internal_TemplateBase'],
        'Enlight_Template_Default' => ['Smarty_Internal_Template'],
        'Doctrine\DBAL\Types\StringType' => ['Doctrine\DBAL\Types\Type'],
        'Doctrine\DBAL\Types\TextType' => ['Doctrine\DBAL\Types\Type'],
        'Doctrine\DBAL\Types\IntegerType' => ['Doctrine\DBAL\Types\Type'],
        'Doctrine\DBAL\Types\JsonType' => ['Doctrine\DBAL\Types\Type'],
        'Doctrine\DBAL\Types\DecimalType' => ['Doctrine\DBAL\Types\Type'],
    ],
];
