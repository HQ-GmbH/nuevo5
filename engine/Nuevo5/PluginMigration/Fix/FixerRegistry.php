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

namespace Nuevo5\PluginMigration\Fix;

use InvalidArgumentException;
use Nuevo5\PluginMigration\Fix\Fixer\AttributeTypeFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ClassRenameFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ContainerGetValueFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DbalExceptionNewFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DbalFetchMethodsFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DbalResultFetchFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DecimalColumnFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DeprecatedServiceFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DiscardedCallFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DoctrineCacheFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DriverConnectionFixer;
use Nuevo5\PluginMigration\Fix\Fixer\DynamicPropertiesFixer;
use Nuevo5\PluginMigration\Fix\Fixer\EncodingFunctionFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ExtendedTypeFixer;
use Nuevo5\PluginMigration\Fix\Fixer\Fixer;
use Nuevo5\PluginMigration\Fix\Fixer\GetClassFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ImplicitNullableFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ImplodeOrderFixer;
use Nuevo5\PluginMigration\Fix\Fixer\InnerBlockFixer;
use Nuevo5\PluginMigration\Fix\Fixer\LogContextFixer;
use Nuevo5\PluginMigration\Fix\Fixer\NullArgumentFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ParameterColonFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ProcessorCallFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ProcessStringFixer;
use Nuevo5\PluginMigration\Fix\Fixer\PublicServiceFixer;
use Nuevo5\PluginMigration\Fix\Fixer\QueryBuilderValueFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ReceiverRenameFixer;
use Nuevo5\PluginMigration\Fix\Fixer\RenameFixer;
use Nuevo5\PluginMigration\Fix\Fixer\RequiredParameterFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ReturnTypeFixer;
use Nuevo5\PluginMigration\Fix\Fixer\TextFixer;
use Nuevo5\PluginMigration\Fix\Fixer\ZendDbExprFixer;

/**
 * The fixers of nuevo5 by key; a rule names its fixer in "fix" => ["fixer" => key] (Resources/rules.php).
 */
final class FixerRegistry
{
    /**
     * Classes that Symfony moved or renamed without another change that matters to their users.
     */
    public const SYMFONY_CLASSES = [
        'Symfony\Component\HttpKernel\Event\PostResponseEvent' => 'Symfony\Component\HttpKernel\Event\TerminateEvent',
        'Symfony\Component\HttpKernel\Event\FilterResponseEvent' => 'Symfony\Component\HttpKernel\Event\ResponseEvent',
        'Symfony\Component\HttpKernel\Event\GetResponseEvent' => 'Symfony\Component\HttpKernel\Event\RequestEvent',
        'Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent' => 'Symfony\Component\HttpKernel\Event\ExceptionEvent',
        'Symfony\Component\HttpKernel\Event\FilterControllerEvent' => 'Symfony\Component\HttpKernel\Event\ControllerEvent',
        'Symfony\Component\EventDispatcher\Event' => 'Symfony\Contracts\EventDispatcher\Event',
    ];

    /**
     * Constants of Doctrine\DBAL\Types\Type that Doctrine\DBAL\Types\Types has as well: old name => new name.
     */
    public const DBAL_TYPE_CONSTANTS = [
        'BIGINT' => 'BIGINT', 'BINARY' => 'BINARY', 'BLOB' => 'BLOB', 'BOOLEAN' => 'BOOLEAN', 'DATE' => 'DATE_MUTABLE',
        'DATE_IMMUTABLE' => 'DATE_IMMUTABLE', 'DATEINTERVAL' => 'DATEINTERVAL', 'DATETIME' => 'DATETIME_MUTABLE',
        'DATETIME_IMMUTABLE' => 'DATETIME_IMMUTABLE', 'DATETIMETZ' => 'DATETIMETZ_MUTABLE',
        'DATETIMETZ_IMMUTABLE' => 'DATETIMETZ_IMMUTABLE', 'DECIMAL' => 'DECIMAL', 'FLOAT' => 'FLOAT', 'GUID' => 'GUID',
        'INTEGER' => 'INTEGER', 'JSON' => 'JSON', 'SIMPLE_ARRAY' => 'SIMPLE_ARRAY', 'SMALLINT' => 'SMALLINT',
        'STRING' => 'STRING', 'TEXT' => 'TEXT', 'TIME' => 'TIME_MUTABLE', 'TIME_IMMUTABLE' => 'TIME_IMMUTABLE',
    ];

    /**
     * @param array<string, Fixer|TextFixer> $fixers
     */
    public function __construct(private readonly array $fixers)
    {
    }

    public static function createDefault(): self
    {
        return new self([
            'parameter-colon' => new ParameterColonFixer(),
            'dbal-fetch-methods' => new DbalFetchMethodsFixer(),
            'dbal-result-fetch' => new DbalResultFetchFixer(),
            'implicit-nullable' => new ImplicitNullableFixer(),
            'zend-db-expr' => new ZendDbExprFixer(),
            'get-class' => new GetClassFixer(),
            'return-type' => new ReturnTypeFixer(),
            'container-get-value' => new ContainerGetValueFixer(),
            'process-string' => new ProcessStringFixer(),
            'implode-order' => new ImplodeOrderFixer(),
            'dbal-exception' => new ClassRenameFixer(['Doctrine\DBAL\DBALException' => 'Doctrine\DBAL\Exception']),
            'dbal-exception-new' => new DbalExceptionNewFixer(),
            'extended-type' => new ExtendedTypeFixer(),
            'discarded-call' => new DiscardedCallFixer(),
            'encoding-function' => new EncodingFunctionFixer(),
            'null-argument' => new NullArgumentFixer(),
            'required-parameter' => new RequiredParameterFixer(),
            'log-context' => new LogContextFixer(),
            'processor-call' => new ProcessorCallFixer(),
            'dynamic-properties' => new DynamicPropertiesFixer(),
            'symfony-class' => new ClassRenameFixer(self::SYMFONY_CLASSES),
            'exception-event' => new ReceiverRenameFixer(['getexception' => 'getThrowable', 'setexception' => 'setThrowable']),
            'dbal-type-constant' => new RenameFixer([], ['Doctrine\DBAL\Types\Type' => array_map(
                static fn (string $constant): array => ['Doctrine\DBAL\Types\Types', $constant],
                self::DBAL_TYPE_CONSTANTS
            )]),
            'public-service' => new PublicServiceFixer(),
            'querybuilder-value' => new QueryBuilderValueFixer(),
            'decimal-column' => new DecimalColumnFixer(),
            'deprecated-service' => new DeprecatedServiceFixer(),
            'inner-block' => new InnerBlockFixer(),
            'doctrine-cache' => new DoctrineCacheFixer(),
            'event-args-entity' => new ReceiverRenameFixer(['getentity' => 'getObject', 'getentitymanager' => 'getObjectManager']),
            'attribute-type' => new AttributeTypeFixer(),
            'driver-connection' => new DriverConnectionFixer(),
            'main-request' => new RenameFixer(
                ['isMasterRequest' => 'isMainRequest', 'getMasterRequest' => 'getMainRequest'],
                ['Symfony\Component\HttpKernel\HttpKernelInterface' => ['MASTER_REQUEST' => ['Symfony\Component\HttpKernel\HttpKernelInterface', 'MAIN_REQUEST']]]
            ),
            'request-content-type' => new RenameFixer(['getContentType' => 'getContentTypeFormat']),
            'flysystem-visibility' => new RenameFixer([], ['League\Flysystem\AdapterInterface' => [
                'VISIBILITY_PUBLIC' => ['League\Flysystem\Visibility', 'PUBLIC'],
                'VISIBILITY_PRIVATE' => ['League\Flysystem\Visibility', 'PRIVATE'],
            ]]),
            'array-parameter-type' => new RenameFixer([], ['Doctrine\DBAL\Connection' => [
                'PARAM_INT_ARRAY' => ['Doctrine\DBAL\ArrayParameterType', 'INTEGER'],
                'PARAM_STR_ARRAY' => ['Doctrine\DBAL\ArrayParameterType', 'STRING'],
                'PARAM_ASCII_STR_ARRAY' => ['Doctrine\DBAL\ArrayParameterType', 'ASCII'],
            ]]),
            'directory-separator' => new RenameFixer([], [], ['DS' => 'DIRECTORY_SEPARATOR']),
        ]);
    }

    public function has(string $key): bool
    {
        return isset($this->fixers[$key]);
    }

    public function get(string $key): Fixer|TextFixer
    {
        if (!isset($this->fixers[$key])) {
            throw new InvalidArgumentException(sprintf('Unknown fixer "%s".', $key));
        }

        return $this->fixers[$key];
    }
}
