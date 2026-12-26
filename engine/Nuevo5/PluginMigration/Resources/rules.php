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

use Nuevo5\PluginMigration\Fix\Fixer\LogContextFixer;
use Nuevo5\PluginMigration\Fix\FixerRegistry;
use Nuevo5\PluginMigration\Support\DiscardedCall;

/*
 * Rules of the shared rule engine (plugin migration tool, migration check, plugin importer, store upload check).
 *
 * Source of every rule: the sections "… Änderungen für Plugins" in docs/handbuch/STICHPUNKTE.md (anchor per rule).
 * A rule only states what is documented there. Keys:
 *  - title, hint: German texts for operators and plugin vendors,
 *  - step: D1 … D5, PHP, nuevo5 (Nuevo5\PluginMigration\Rule\Step),
 *  - severity: info (runs, e.g. through a bridge of the core), warning (runs differently), error (breaks),
 *  - outcome: works (runs unchanged) or blocked (needs a change); a rule with a fix becomes "adaptable",
 *  - match: list of matchers, see Nuevo5\PluginMigration\Rule\RuleSet::MATCHER_TYPES,
 *  - details: replacement per detected name (method, class, constant, function), shown with the finding.
 *
 * Receivers ("receiver") are resolved statically (Resources/types.php, parameter and property types, assignments);
 * "unknownReceiver" lists the names that are reported even if the type of the receiver is unknown (names that are
 * unambiguous in Shopware plugins). Names that also exist in Zend_Db, PDO or elsewhere are only reported for a
 * known receiver.
 */

$connection = ['Doctrine\DBAL\Connection'];
$dbalQueryBuilder = ['Doctrine\DBAL\Query\QueryBuilder'];
$dbalStatement = ['Doctrine\DBAL\Statement'];
// Fetch methods of results with their mode argument (matcher "fetchMode"/"fetchModeNot", Support/PdoFetchMode.php).
// The receiver is a result of a known type; the types of execute(), executeQuery() and query() of the connection, the
// query builder and prepared statements are known (Resources/types.php), so "$qb->execute()->fetchAll(...)" matches too.
// "$x->execute()->fetchAll(PDO::FETCH_...)" with an unknown $x can only be a DBAL result: execute() of PDO and Zend_Db
// returns true or false. Without a mode constant the call says too little.
$resultFetch = static fn (array $methods, array $mode, bool $negate = false): array => [
    ['type' => 'method_call', 'methods' => $methods, 'receiver' => ['Doctrine\DBAL\Result'], 'unknownReceiver' => false, $negate ? 'fetchModeNot' : 'fetchMode' => $mode],
    ['type' => 'method_call', 'methods' => $methods, 'producedBy' => ['execute', 'executeQuery', 'executeCacheQuery'], $negate ? 'fetchModeNot' : 'fetchMode' => $negate ? $mode : array_values(array_diff($mode, ['']))],
];
$resultFetchModes = ['', 'FETCH_ASSOC', 'FETCH_NUM', 'FETCH_COLUMN'];
// FETCH_UNIQUE contains the bit of FETCH_GROUP; without a mode for the rows DBAL 2 used FETCH_ASSOC
$resultFetchGroupedModes = ['FETCH_GROUP', 'FETCH_ASSOC|FETCH_GROUP', 'FETCH_COLUMN|FETCH_GROUP'];
$resultFetchRemovedModes = ['FETCH_KEY_PAIR', 'FETCH_UNIQUE', 'FETCH_ASSOC|FETCH_UNIQUE', 'FETCH_GROUP|FETCH_UNIQUE', 'FETCH_ASSOC|FETCH_GROUP|FETCH_UNIQUE'];
$lifecycleEventArgs = [
    'Doctrine\ORM\Event\LifecycleEventArgs', 'Doctrine\Persistence\Event\LifecycleEventArgs', 'Doctrine\Common\Persistence\Event\LifecycleEventArgs',
    'Doctrine\ORM\Event\PrePersistEventArgs', 'Doctrine\ORM\Event\PostPersistEventArgs', 'Doctrine\ORM\Event\PreUpdateEventArgs', 'Doctrine\ORM\Event\PostUpdateEventArgs',
    'Doctrine\ORM\Event\PreRemoveEventArgs', 'Doctrine\ORM\Event\PostRemoveEventArgs', 'Doctrine\ORM\Event\PostLoadEventArgs',
];
$entityManager = ['Doctrine\ORM\EntityManagerInterface'];
$filesystem = ['League\Flysystem\FilesystemOperator', 'Shopware\Components\Filesystem\PrefixFilesystem'];
$container = ['Shopware\Components\DependencyInjection\Container', 'Symfony\Component\DependencyInjection\ContainerInterface'];
$smarty = ['Smarty', 'Smarty_Internal_Template', 'Smarty_Internal_TemplateBase', 'Enlight_Template_Manager', 'Enlight_Template_Default'];
$testsPath = '#(^|/)tests?/#i';
// Names that tell money amounts from other rounded values (matcher "money")
$moneyNames = [
    'names' => '/price|preis|pric(ing)?|tax|steuer|(?<![a-z])(net|gross|vat|sum)(?![a-z])|netto|brutto|amount|betrag|summe|total|discount|rabatt|shipping|versand|surcharge|zuschlag|currency|turnover|umsatz|payment|(?<![a-z])costs?(?![a-z])/i',
    'otherNames' => '/size|bytes?|memory|time|duration|second|width|height|weight|percent|ratio|factor|rating|average|score|distance|latitude|longitude|load/i',
];

// A link to the document of an order; Ext.Ajax sends the token itself
$documentLink = '~(?:window\.open|href|src|location)[^\n]{0,200}(?:Order/createDocument|controller=["\']?Order["\']?\s+action=["\']?createDocument)(?![^\n]*(?:csrf|preview))~i';

$rules = [
    // D1 Doctrine (docs/handbuch/STICHPUNKTE.md, "Doctrine DBAL 3 / ORM 2.20" and "Doctrine ORM 3 / DBAL 4")
    'dbal-fetch-methods' => [
        'title' => 'Entfernte Abrufmethoden der DBAL-Verbindung',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Doctrine DBAL 3 hat diese Methoden der Verbindung entfernt; der Aufruf führt zu einem Fehler. Das Tool benennt den Aufruf um (fetchAll → fetchAllAssociative, fetchAssoc → fetchAssociative, fetchArray → fetchNumeric, fetchColumn → fetchOne); gemeldet wird hier nur, was ohne Änderung der Argumente umgestellt werden kann.',
        'fix' => ['fixer' => 'dbal-fetch-methods'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['fetchAll', 'fetchAssoc', 'fetchArray'], 'receiver' => $connection, 'unknownReceiver' => ['fetchArray'], 'maxArgs' => 3],
            ['type' => 'method_call', 'methods' => ['fetchColumn'], 'receiver' => $connection, 'maxArgs' => 2],
        ],
        'details' => [
            'fetchAll' => 'fetchAllAssociative()',
            'fetchAssoc' => 'fetchAssociative()',
            'fetchArray' => 'fetchNumeric()',
            'fetchColumn' => 'fetchOne()',
        ],
    ],
    'dbal-fetch-methods-arguments' => [
        'title' => 'Entfernte Abrufmethoden der DBAL-Verbindung mit Spaltenindex oder zusätzlichen Argumenten',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Der Aufruf nutzt den Spaltenindex von fetchColumn() oder mehr Argumente, als die neue Methode kennt. fetchOne() liest immer die erste Spalte; bei einem anderen Index die Abfrage anpassen (gewünschte Spalte zuerst auswählen) oder fetchNumeric() verwenden und den Index im Ergebnis lesen. Das Tool baut diese Stellen nicht selbst um.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['fetchAll', 'fetchAssoc', 'fetchArray'], 'receiver' => $connection, 'unknownReceiver' => ['fetchArray'], 'minArgs' => 4],
            ['type' => 'method_call', 'methods' => ['fetchColumn'], 'receiver' => $connection, 'minArgs' => 3],
        ],
        'details' => [
            'fetchAll' => 'fetchAllAssociative()',
            'fetchAssoc' => 'fetchAssociative()',
            'fetchArray' => 'fetchNumeric()',
            'fetchColumn' => 'fetchOne()',
        ],
    ],
    'dbal-result-fetch' => [
        'title' => 'Abrufmethoden fetch() und fetchAll() am DBAL-Ergebnis',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Das Ergebnis von DBAL 4 kennt `fetch()` und `fetchAll()` nicht mehr; das Ergebnis der Verbindung von nuevo5 bietet beide für die Modi ASSOC, NUM und COLUMN als Brücke an und meldet eine Deprecation (Kennung `dbal-result-fetch`, `dbal-result-fetchall`). Das Tool stellt auf die Methoden von DBAL 4 um und entfernt das Modus-Argument; ein Aufruf am Ergebnis von `QueryBuilder::execute()` wird dabei zu `executeQuery()`.',
        'fix' => ['fixer' => 'dbal-result-fetch'],
        'match' => $resultFetch(['fetchAll', 'fetch'], $resultFetchModes),
        'details' => [
            'fetchAll' => 'fetchAllAssociative(), fetchAllNumeric() oder fetchFirstColumn()',
            'fetch' => 'fetchAssociative(), fetchNumeric() oder fetchOne()',
        ],
    ],
    'dbal-result-fetch-removed' => [
        'title' => 'Entfernte Abrufmethoden am DBAL-Ergebnis',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Diese Aufrufe führen am Ergebnis zu einem Fehler: `fetchAll(PDO::FETCH_KEY_PAIR)` → `fetchAllKeyValue()`, `fetchAll(PDO::FETCH_UNIQUE)`, auch mit `FETCH_ASSOC` oder `FETCH_GROUP`, → `fetchAllAssociativeIndexed()`, `fetchAll(PDO::FETCH_GROUP)` → `\Nuevo5\Components\Dbal\GroupedResult::fetchAllAssociativeGrouped($result)`, mit `FETCH_COLUMN` → `::fetchAllColumnGrouped($result)`, `fetchColumn()` → `fetchOne()`. Das Tool stellt sie um und entfernt das Modus-Argument. Kommt der Name der ersten Spalte in der Abfrage ein zweites Mal vor (z. B. `SELECT id, a.*`), fehlt diese Spalte in den Zeilen von `fetchAllAssociativeIndexed()`; dann die erste Spalte umbenennen (`SELECT id AS schluessel, a.*`).',
        'fix' => ['fixer' => 'dbal-result-fetch'],
        'match' => array_merge(
            $resultFetch(['fetchAll'], array_merge($resultFetchRemovedModes, $resultFetchGroupedModes)),
            $resultFetch(['fetchColumn'], ['', '0'])
        ),
        'details' => [
            'fetchAll' => 'fetchAllKeyValue(), fetchAllAssociativeIndexed() oder GroupedResult',
            'fetchColumn' => 'fetchOne()',
        ],
    ],
    'dbal-result-fetch-manual' => [
        'title' => 'Entfernte Abrufmethoden am DBAL-Ergebnis mit anderem Abrufmodus',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Der Aufruf nutzt einen Abrufmodus oder ein Argument, das sich nicht mechanisch ersetzen lässt (z. B. `PDO::FETCH_OBJ`, `PDO::FETCH_CLASS`, `PDO::FETCH_BOTH`, ein Spaltenindex bei `fetchColumn()`), oder ruft die Abrufmethode an einer vorbereiteten Anweisung (`Doctrine\\DBAL\\Statement`) statt am Ergebnis von `execute()` auf. Ersatz von Hand: die Methoden `fetchAssociative()`, `fetchNumeric()`, `fetchOne()`, `fetchAllAssociative()`, `fetchAllNumeric()`, `fetchFirstColumn()`, `fetchAllKeyValue()`, `fetchAllAssociativeIndexed()` des Ergebnisses; bei vorbereiteten Anweisungen das Ergebnis von `execute()` oder `executeQuery()` verwenden. Für `FETCH_OBJ` die Zeilen umwandeln: `array_map(static fn (array $row): object => (object) $row, $result->fetchAllAssociative())`. Das Tool baut diese Stellen nicht selbst um.',
        'match' => array_merge(
            $resultFetch(['fetchAll'], array_merge($resultFetchModes, $resultFetchRemovedModes, $resultFetchGroupedModes), true),
            $resultFetch(['fetch'], $resultFetchModes, true),
            $resultFetch(['fetchColumn'], ['', '0'], true),
            [['type' => 'method_call', 'methods' => ['fetchAll', 'fetch', 'fetchColumn'], 'receiver' => $dbalStatement, 'unknownReceiver' => false]]
        ),
        'details' => [
            'fetchAll' => 'fetchAllAssociative(), fetchAllNumeric(), fetchFirstColumn()',
            'fetch' => 'fetchAssociative(), fetchNumeric(), fetchOne()',
            'fetchColumn' => 'fetchOne()',
        ],
    ],
    'dbal-parameter-colon' => [
        'title' => 'Parametername mit Doppelpunkt',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'DBAL 3 und 4 erwarten Parameternamen ohne führenden Doppelpunkt (`[\'id\' => 1]`, `->setParameter(\'id\', 1)`). Die Verbindung von nuevo5 entfernt den Doppelpunkt noch und meldet eine Deprecation (Kennung `dbal-parameter-colon`); im SQL bleibt der Doppelpunkt.',
        'fix' => ['fixer' => 'parameter-colon'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['setParameter'], 'receiver' => $dbalQueryBuilder, 'unknownReceiver' => true, 'argString' => ['index' => 0, 'pattern' => '/^:/']],
            ['type' => 'method_call', 'methods' => ['executeQuery', 'executeStatement', 'executeCacheQuery', 'executeUpdate', 'fetchAllAssociative', 'fetchAssociative', 'fetchOne', 'fetchNumeric', 'fetchAllNumeric', 'fetchFirstColumn', 'fetchAllKeyValue', 'fetchAllAssociativeIndexed', 'fetchAll', 'fetchAssoc', 'fetchColumn', 'fetchArray'], 'receiver' => $connection, 'unknownReceiver' => true, 'argArrayKey' => ['index' => 1, 'pattern' => '/^:/']],
            ['type' => 'method_call', 'methods' => ['setParameters'], 'receiver' => $dbalQueryBuilder, 'unknownReceiver' => true, 'argArrayKey' => ['index' => 0, 'pattern' => '/^:/']],
        ],
    ],
    'dbal-type-constants' => [
        'title' => 'Typ-Konstanten an Doctrine\DBAL\Types\Type',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Die Typ-Konstanten an `Doctrine\DBAL\Types\Type` gibt es nicht mehr; Ersatz sind die Konstanten von `Doctrine\DBAL\Types\Types` (z. B. `Types::DATETIME_MUTABLE`). Das Tool stellt sie um; der Wert bleibt gleich.',
        'fix' => ['fixer' => 'dbal-type-constant'],
        'match' => [
            ['type' => 'class_constant', 'classes' => ['Doctrine\DBAL\Types\Type'], 'constants' => array_keys(FixerRegistry::DBAL_TYPE_CONSTANTS)],
        ],
        'details' => array_map(static fn (string $constant): string => 'Types::' . $constant, FixerRegistry::DBAL_TYPE_CONSTANTS),
    ],
    'dbal-type-constants-removed' => [
        'title' => 'Typ-Konstanten ohne Nachfolger in DBAL 4',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'DBAL 4 hat die Typen `array`, `object` und `json_array` entfernt, die Konstanten gibt es nicht mehr. nuevo5 kennt die Typen unter ihrem Namen weiter: den Namen als Zeichenkette schreiben. Für neue Spalten `Types::JSON` verwenden.',
        'match' => [
            ['type' => 'class_constant', 'classes' => ['Doctrine\DBAL\Types\Type'], 'constants' => ['TARRAY', 'OBJECT', 'JSON_ARRAY']],
        ],
        'details' => ['TARRAY' => "'array'", 'OBJECT' => "'object'", 'JSON_ARRAY' => "'json_array'"],
    ],
    'dbal-array-parameter-constants' => [
        'title' => 'Konstanten Connection::PARAM_*_ARRAY',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 hat die Konstanten entfernt; Konstanten einer Doctrine-Klasse lassen sich nicht nachrüsten. Ersatz ist das Enum `Doctrine\DBAL\ArrayParameterType`.',
        'fix' => ['fixer' => 'array-parameter-type'],
        'match' => [
            ['type' => 'class_constant', 'classes' => ['Doctrine\DBAL\Connection'], 'constants' => ['PARAM_INT_ARRAY', 'PARAM_STR_ARRAY', 'PARAM_ASCII_STR_ARRAY']],
        ],
        'details' => [
            'PARAM_INT_ARRAY' => 'ArrayParameterType::INTEGER',
            'PARAM_STR_ARRAY' => 'ArrayParameterType::STRING',
            'PARAM_ASCII_STR_ARRAY' => 'ArrayParameterType::ASCII',
        ],
    ],
    'dbal-removed-classes' => [
        'title' => 'Entfernte Klassen von Doctrine DBAL',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Diese Klassen gibt es in DBAL 4 nicht mehr.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Driver\ResultStatement'], 'prefixes' => ['Doctrine\DBAL\ForwardCompatibility\\', 'Doctrine\DBAL\Event\\']],
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\DBALException'], 'contexts' => ['code']],
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Exception'], 'contexts' => ['extends', 'static']],
        ],
        'details' => [
            'Doctrine\DBAL\DBALException' => 'eine Klasse aus Doctrine\DBAL\Exception\ oder eine eigene Ausnahme (Doctrine\DBAL\Exception ist ein Interface)',
            'Doctrine\DBAL\Exception' => 'ein Interface seit DBAL 4: eigene Klasse von \RuntimeException ableiten und das Interface mit implements nennen, statische Aufrufe wie notSupported() durch eine eigene Ausnahme ersetzen',
            'Doctrine\DBAL\Driver\ResultStatement' => 'Doctrine\DBAL\Result',
        ],
    ],
    'dbal-exception-new' => [
        'title' => 'new DBALException()',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => '`Doctrine\DBAL\DBALException` gibt es nicht mehr, und `Doctrine\DBAL\Exception` ist seit DBAL 4 ein Interface. Das Tool setzt `\Doctrine\DBAL\Exception\InvalidArgumentException` ein: Sie nimmt dieselben Argumente, und jedes `catch (\Doctrine\DBAL\Exception $e)` fängt sie. Besser ist eine eigene Ausnahme des Plugins.',
        'fix' => ['fixer' => 'dbal-exception-new'],
        'match' => [
            ['type' => 'new', 'classes' => ['Doctrine\DBAL\DBALException', 'Doctrine\DBAL\Exception']],
        ],
    ],
    'dbal-exception-name' => [
        'title' => 'Doctrine\DBAL\DBALException in use, catch, instanceof oder Typangabe',
        'step' => 'D1',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => '`DBALException` heißt seit DBAL 3 `Doctrine\DBAL\Exception`. Mit dem alten Namen fängt `catch` keine Ausnahme mehr. Das Tool stellt den Namen um; ein Import behält `DBALException` als Alias.',
        'fix' => ['fixer' => 'dbal-exception'],
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\DBALException'], 'contexts' => ['import', 'catch', 'instanceof', 'type']],
        ],
        'details' => ['Doctrine\DBAL\DBALException' => 'Doctrine\DBAL\Exception'],
    ],
    'dbal-statement-legacy-methods' => [
        'title' => 'bindParam() und rowCount() an vorbereiteten Anweisungen',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 hat beide Methoden entfernt; die Anweisung von nuevo5 bietet sie als Brücke weiter an und meldet eine Deprecation.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['bindParam', 'rowCount'], 'receiver' => $dbalStatement, 'unknownReceiver' => false],
        ],
        'details' => [
            'bindParam' => 'bindValue()',
            'rowCount' => 'Rückgabewert von executeStatement() oder rowCount() des Ergebnisses',
        ],
    ],
    'dbal-sql-logger' => [
        'title' => 'SQLLogger von Doctrine DBAL',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 hat `Configuration::setSQLLogger()`, `getSQLLogger()` und die Klassen `SQLLogger`, `DebugStack` und `LoggerChain` entfernt. Ersatz ist eine Middleware (`Doctrine\DBAL\Logging\Middleware` mit einem PSR-3-Logger), die vor dem Aufbau der Verbindung gesetzt sein muss.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['setSQLLogger', 'getSQLLogger'], 'unknownReceiver' => true],
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Logging\SQLLogger', 'Doctrine\DBAL\Logging\DebugStack', 'Doctrine\DBAL\Logging\LoggerChain'], 'contexts' => ['code', 'new', 'type']],
        ],
    ],
    'orm-schema-tool-save-mode' => [
        'title' => 'SchemaTool::updateSchema() mit zweitem Argument',
        'step' => 'D1',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 kennt das zweite Argument (`$saveMode`) nicht mehr und würde alle Tabellen löschen, die nicht zu den übergebenen Klassen gehören. Die Verbindung von nuevo5 verhindert das (`Nuevo5\Components\Dbal\SchemaToolTableFilter`). An einer selbst aufgebauten Verbindung fehlt dieser Schutz: dort nicht verwenden.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['updateSchema', 'getUpdateSchemaSql'], 'receiver' => ['Doctrine\ORM\Tools\SchemaTool'], 'unknownReceiver' => ['updateSchema'], 'minArgs' => 2],
        ],
        'details' => [
            'updateSchema' => 'updateSchema($classes)',
            'getUpdateSchemaSql' => 'getUpdateSchemaSql($classes)',
        ],
    ],
    'dbal-driver-connection-type' => [
        'title' => 'Typangabe Doctrine\DBAL\Driver\Connection',
        'step' => 'D1',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => '`Doctrine\DBAL\Connection` erfüllt `Doctrine\DBAL\Driver\Connection` nicht mehr. Typangaben auf `Driver\Connection` für den Dienst `dbal_connection` schlagen fehl; `Doctrine\DBAL\Connection` verwenden. Das Tool stellt Import und Typangaben um, außer in Dateien, deren Klasse die Schnittstelle selbst implementiert.',
        'fix' => ['fixer' => 'driver-connection'],
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Driver\Connection'], 'contexts' => ['import', 'type', 'instanceof', 'catch']],
        ],
    ],
    'dbal-driver-connection-class' => [
        'title' => 'Doctrine\DBAL\Driver\Connection im Code',
        'step' => 'D1',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Der Code implementiert oder benutzt die Schnittstelle `Doctrine\DBAL\Driver\Connection`. Ist die Verbindung des Shops gemeint (z. B. `Connection::class` als Dienst-ID), `Doctrine\DBAL\Connection` verwenden. Eine eigene Treiberklasse braucht die Methoden und Rückgabetypen von DBAL 4. Das Tool baut diese Stellen nicht selbst um; ein umgestellter Import kann sie schon beheben.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Driver\Connection'], 'contexts' => ['code', 'new']],
        ],
    ],
    'dbal-driver-statement-type' => [
        'title' => 'Typangabe Doctrine\DBAL\Driver\Statement',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'In DBAL 2 war das Ergebnis von `QueryBuilder::execute()` und `Connection::executeQuery()` ein `Doctrine\DBAL\Driver\Statement`. In DBAL 4 ist es ein `Doctrine\DBAL\Result`, eine vorbereitete Anweisung aus `prepare()` ein `Doctrine\DBAL\Statement`; keines von beiden erfüllt `Driver\Statement`. Welcher Typ passt, hängt vom Wert ab; das Tool baut die Stelle deshalb nicht selbst um.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Driver\Statement'], 'importUsed' => true],
        ],
        'details' => ['Doctrine\DBAL\Driver\Statement' => 'Doctrine\DBAL\Result (Ergebnis) oder Doctrine\DBAL\Statement (vorbereitete Anweisung)'],
    ],
    'dbal-driver-statement-import' => [
        'title' => 'Import von Doctrine\DBAL\Driver\Statement ohne Verwendung im Code',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-dbal-3-orm-2-20',
        'hint' => 'Der Name kommt höchstens in Kommentaren vor und stört nicht. Passend wäre `Doctrine\DBAL\Result` für ein Ergebnis oder `Doctrine\DBAL\Statement` für eine vorbereitete Anweisung.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\DBAL\Driver\Statement'], 'contexts' => ['import'], 'importUsed' => false],
        ],
    ],
    'dbal-querybuilder-value' => [
        'title' => 'QueryBuilder::set() oder setValue() mit einem Wert, der keine Zeichenkette ist',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 verlangt für den Wert eine Zeichenkette (SQL-Ausdruck). In Dateien mit `declare(strict_types=1)` endet `->set(\'active\', 0)` mit einem TypeError; ohne die Angabe wandelt PHP Zahlen selbst um. Das Tool übergibt den Wert als Zeichenkette, das SQL bleibt gleich. `values()` nimmt weiter Zahlen an und wird nicht gemeldet.',
        'fix' => ['fixer' => 'querybuilder-value'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['set', 'setValue'], 'receiver' => $dbalQueryBuilder, 'strictTypes' => true, 'argKind' => ['index' => 1, 'kind' => 'non_string_scalar']],
        ],
        'details' => [
            'set' => 'Wert als Zeichenkette, besser als Parameter',
            'setValue' => 'Wert als Zeichenkette, besser als Parameter',
        ],
    ],
    'orm-decimal-precision' => [
        'title' => 'Spalte vom Typ decimal ohne precision oder scale',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 bricht beim Anlegen der Tabelle ohne diese Angaben ab. Shopware 5.7.20 (DBAL 2.13.9) ergänzte sie selbst: precision 10, scale 0, die Spalte wurde `NUMERIC(10, 0)`. Eine solche Spalte hat keine Nachkommastellen; Beträge rundet die Datenbank auf ganze Einheiten (19,99 wird 20). Das Tool schreibt genau diese alten Werte hinein, neue Installationen verhalten sich also wie bisher. Steht in der Spalte ein Betrag, der Cent braucht, ist `scale=2` (oder mehr) richtig; das entscheidet der Hersteller. Vorhandene Tabellen behalten ihre Spalte, bis das Plugin sie ändert.',
        'fix' => ['fixer' => 'decimal-column'],
        'match' => [
            ['type' => 'decimal_column'],
        ],
    ],
    'orm-metadata-cache-impl' => [
        'title' => 'getMetadataCacheImpl(), getQueryCacheImpl(), getResultCacheImpl() der Doctrine-Konfiguration',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 hat die Methoden entfernt. In nuevo5 liefert `getDoctrineCache()` der Konfiguration denselben Cache mit `deleteAll()`, oder null, wenn keiner eingerichtet ist. Das Tool stellt den Aufruf um und ruft Methoden des Ergebnisses mit `?->` auf.',
        'fix' => ['fixer' => 'doctrine-cache'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['getMetadataCacheImpl', 'getQueryCacheImpl', 'getResultCacheImpl'], 'receiver' => ['Doctrine\ORM\Configuration'], 'unknownReceiver' => true],
        ],
        'details' => [
            'getMetadataCacheImpl' => 'getDoctrineCache()',
            'getQueryCacheImpl' => 'getDoctrineCache()',
            'getResultCacheImpl' => 'getDoctrineCache()',
        ],
    ],
    'orm-event-args-entity' => [
        'title' => 'getEntity() oder getEntityManager() an Doctrine-Ereignissen',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 hat beide Methoden der Ereignis-Argumente (`LifecycleEventArgs`, `PrePersistEventArgs`, `OnFlushEventArgs` …) entfernt. Ersatz sind `getObject()` und `getObjectManager()`; beide gibt es auch in Shopware 5.7.20.',
        'fix' => ['fixer' => 'event-args-entity'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['getEntity', 'getEntityManager'], 'receiver' => $lifecycleEventArgs, 'receiverArgument' => true],
            ['type' => 'method_call', 'methods' => ['getEntityManager'], 'receiver' => ['Doctrine\ORM\Event\PreFlushEventArgs', 'Doctrine\ORM\Event\OnFlushEventArgs', 'Doctrine\ORM\Event\PostFlushEventArgs', 'Doctrine\ORM\Event\OnClearEventArgs'], 'receiverArgument' => true],
        ],
        'details' => [
            'getEntity' => 'getObject()',
            'getEntityManager' => 'getObjectManager()',
        ],
    ],
    'dbal-connection-legacy-methods' => [
        'title' => 'Veraltete Methoden der DBAL-Verbindung',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 hat diese Methoden entfernt; die Verbindung von nuevo5 bietet sie als Brücke weiter an und meldet eine Deprecation.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['executeUpdate', 'exec', 'query', 'getSchemaManager', 'getExpressionBuilder', 'getWrappedConnection'], 'receiver' => $connection, 'unknownReceiver' => ['executeUpdate', 'getSchemaManager', 'getWrappedConnection']],
        ],
        'details' => [
            'executeUpdate' => 'executeStatement()',
            'exec' => 'executeStatement()',
            'query' => 'executeQuery()',
            'getSchemaManager' => 'createSchemaManager()',
            'getExpressionBuilder' => 'createExpressionBuilder()',
            'getWrappedConnection' => 'getNativeConnection()',
        ],
    ],
    'dbal-querybuilder-execute' => [
        'title' => 'QueryBuilder::execute() von DBAL',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 kennt `execute()` am QueryBuilder nicht mehr; der QueryBuilder von nuevo5 leitet weiter und meldet eine Deprecation. Ersatz: `executeQuery()` für SELECT, `executeStatement()` für INSERT, UPDATE und DELETE.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['execute'], 'receiver' => $dbalQueryBuilder, 'unknownReceiver' => false],
        ],
    ],
    'dbal-querybuilder-removed' => [
        'title' => 'Entfernte Konstanten des DBAL-QueryBuilders',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'DBAL 4 hat `QueryBuilder::getType()`, `getState()`, `add()` und die Konstanten `QueryBuilder::SELECT`, `DELETE`, `UPDATE` entfernt.',
        'match' => [
            ['type' => 'class_constant', 'classes' => ['Doctrine\DBAL\Query\QueryBuilder'], 'constants' => ['*']],
            ['type' => 'method_call', 'methods' => ['getType', 'getState'], 'receiver' => $dbalQueryBuilder, 'unknownReceiver' => false],
        ],
    ],
    'dbal-type-signatures' => [
        'title' => 'Eigener Spaltentyp ohne die Rückgabetypen von DBAL 4',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'Typ-Unterklassen brauchen die nativen Signaturen von DBAL 4, z. B. `convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed` und `getSQLDeclaration(array $column, AbstractPlatform $platform): string`; sonst bricht das Laden der Klasse ab.',
        'match' => [
            ['type' => 'class_method', 'parents' => ['Doctrine\DBAL\Types\Type'], 'methods' => ['convertToPHPValue', 'convertToDatabaseValue', 'getSQLDeclaration'], 'missingReturnType' => true],
        ],
        'details' => [
            'convertToPHPValue' => 'convertToPHPValue(mixed $value, AbstractPlatform $platform): mixed',
            'convertToDatabaseValue' => 'convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed',
            'getSQLDeclaration' => 'getSQLDeclaration(array $column, AbstractPlatform $platform): string',
        ],
    ],
    'orm-annotations' => [
        'title' => 'Doctrine-Annotationen an Modellen',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 liest nur noch PHP-Attribute und XML. nuevo5 liest Docblock-Annotationen über eine Brücke weiter und meldet eine Deprecation; bitte auf `#[ORM\…]`-Attribute umstellen.',
        'match' => [
            ['type' => 'docblock', 'on' => ['class'], 'pattern' => '/^[ \\t]*(?:\\/\\*\\*|\\*)?[ \\t]*@ORM\\\\(Entity|MappedSuperclass|Embeddable)\b/m'],
        ],
    ],
    'orm-entity-extends-entity' => [
        'title' => 'Entität erweitert eine andere Entität',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'ORM 3 lehnt das ab, sobald es die Klasse liest („no inheritance mapping type was declared“); das betrifft dann jeden Zugriff auf Modelle. Dient die eigene Klasse nur dazu, ein eigenes Repository zu bekommen: Klasse löschen und statt `$models->getRepository(EigeneKlasse::class)` das Repository selbst anlegen, `new EigenesRepository($models, $models->getClassMetadata(\Shopware\Models\Media\Media::class))` (mit der Entität des Kerns, die hier als Elternklasse steht). Eigene Spalten gehören in ein Freitextfeld oder in eine eigene Entität mit eigener Tabelle und `#[ORM\OneToOne]`.',
        'match' => [
            ['type' => 'entity_parent', 'classes' => '@core-entities:classes'],
        ],
    ],
    'orm-schema-filter' => [
        'title' => 'Filter für Tabellennamen mit einem regulären Ausdruck',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'DBAL 4 kennt nur noch `setSchemaAssetsFilter()` mit einer Funktion. Vorher `$config->setFilterSchemaAssetsExpression(\'~^s_~\')`, nachher `$config->setSchemaAssetsFilter(static fn (string|\Doctrine\DBAL\Schema\AbstractAsset $name): bool => preg_match(\'~^s_~\', \is_string($name) ? $name : $name->getName()) === 1)`. Den vorher gelesenen Filter (`getSchemaAssetsFilter()`) danach wieder einsetzen: Der Filter des Shops verhindert, dass `updateSchema()` fremde Tabellen löscht.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['setFilterSchemaAssetsExpression', 'getFilterSchemaAssetsExpression'], 'unknownReceiver' => true],
        ],
        'details' => ['setFilterSchemaAssetsExpression' => 'setSchemaAssetsFilter()', 'getFilterSchemaAssetsExpression' => 'getSchemaAssetsFilter()'],
    ],
    'orm-removed-methods' => [
        'title' => 'Entfernte Methoden des EntityManagers',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 hat `merge()` und `getPartialReference()` entfernt. Ersatz für `merge()`: das Objekt neu laden (`find()`/`getReference()`); für `getPartialReference()`: `getReference()`.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['merge', 'getPartialReference'], 'receiver' => $entityManager, 'unknownReceiver' => ['getPartialReference']],
        ],
        'details' => [
            'merge' => 'find() oder getReference()',
            'getPartialReference' => 'getReference()',
        ],
    ],
    'orm-flush-argument' => [
        'title' => 'flush() mit Argument',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 kennt nur `flush()` ohne Argument und speichert alle Änderungen. Der ModelManager von nuevo5 nimmt das Argument weiter an, speichert aber ebenfalls alles; in Lifecycle-Ereignissen kein `flush()` aufrufen.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['flush'], 'receiver' => $entityManager, 'unknownReceiver' => false, 'minArgs' => 1],
        ],
    ],
    'orm-legacy-classes' => [
        'title' => 'Klassennamen, die ORM 3 nicht mehr liefert',
        'step' => 'D1',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'nuevo5 stellt diese Namen als Alias bereit; bitte auf die neuen Namen umstellen.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\ORM\Event\LifecycleEventArgs', 'Doctrine\ORM\Mapping\ClassMetadataInfo', 'Doctrine\ORM\Proxy\Proxy', 'Doctrine\ORM\ORMException', 'Doctrine\Common\Util\ClassUtils']],
        ],
        'details' => [
            'Doctrine\ORM\Event\LifecycleEventArgs' => 'Doctrine\Persistence\Event\LifecycleEventArgs',
            'Doctrine\ORM\Mapping\ClassMetadataInfo' => 'Doctrine\ORM\Mapping\ClassMetadata',
            'Doctrine\ORM\Proxy\Proxy' => 'Doctrine\Persistence\Proxy (ab PHP 8.4 besser $em->isUninitializedObject())',
            'Doctrine\ORM\ORMException' => 'Doctrine\ORM\Exception\ORMException',
            'Doctrine\Common\Util\ClassUtils' => 'Nuevo5\Components\Model\ClassUtils',
        ],
    ],
    'orm-annotation-driver' => [
        'title' => 'Annotation-Treiber von Doctrine',
        'step' => 'D1',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'doctrine-orm-3-dbal-4-aenderungen-fuer-plugins',
        'hint' => 'ORM 3 und `doctrine/annotations` 2 haben `AnnotationDriver`, `Configuration::newDefaultAnnotationDriver()` und `AnnotationRegistry::registerLoader()` entfernt. Ersatz: der `ModelMappingDriver` des Kerns (Dienst `modelannotations`) oder PHP-Attribute.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Doctrine\ORM\Mapping\Driver\AnnotationDriver']],
            ['type' => 'static_call', 'classes' => ['Doctrine\Common\Annotations\AnnotationRegistry'], 'methods' => ['registerLoader']],
            ['type' => 'method_call', 'methods' => ['newDefaultAnnotationDriver'], 'unknownReceiver' => true],
        ],
    ],

    // D2 Symfony (docs/handbuch/STICHPUNKTE.md, "Symfony 6.4/7.4" and "Symfony 5.4: Änderungen für Plugins")
    'symfony-container-get-value' => [
        'title' => 'Container::get() für Werte, die keine Objekte sind',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => '`Container::get()` liefert seit Symfony 6 nur noch Objekte und wirft für andere Werte `UnexpectedValueException`. Werte wie `sessionid` und die Konfiguration des Plugins als Dienst (`getByPluginName`) mit `getValue()` lesen. Das Tool stellt den Aufruf um.',
        'fix' => ['fixer' => 'container-get-value'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['get'], 'container' => 'known', 'argStringIn' => ['index' => 0, 'values' => ['sessionid', 'shopware_searchdbal.facet_handlers'], 'pluginServices' => true]],
        ],
        'details' => ['get' => 'getValue()'],
    ],
    'symfony-container-get-value-manual' => [
        'title' => 'get() für Werte, die keine Objekte sind, an einem unbekannten Objekt',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'Ist das Objekt der Container, wirft `get()` für diesen Wert `UnexpectedValueException`; dann `getValue()` verwenden. Das Tool erkennt das Objekt nicht und baut die Stelle nicht um.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['get'], 'container' => 'unknown', 'argStringIn' => ['index' => 0, 'values' => ['sessionid', 'shopware_searchdbal.facet_handlers'], 'pluginServices' => true]],
        ],
        'details' => ['get' => 'getValue()'],
    ],
    'symfony-private-service' => [
        'title' => 'Eigener Dienst ist nicht öffentlich, wird aber aus dem Container gelesen',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'Dienste ohne `public="true"` sind privat; `Container::get()` findet sie nicht. Das Tool ergänzt `public="true"`. Besser: den Dienst als Argument übergeben.',
        'fix' => ['fixer' => 'public-service'],
        'match' => [
            ['type' => 'private_service'],
        ],
    ],
    'symfony-removed-event-classes' => [
        'title' => 'Umbenannte Ereignisklassen von Symfony',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => 'Symfony 5 und 6 haben die alten Namen entfernt. Das Tool stellt sie um; ein Import behält den alten Kurznamen als Alias.',
        'fix' => ['fixer' => 'symfony-class'],
        'match' => [
            ['type' => 'class_reference', 'classes' => array_keys(FixerRegistry::SYMFONY_CLASSES)],
        ],
        'details' => FixerRegistry::SYMFONY_CLASSES,
    ],
    'symfony-exception-event-methods' => [
        'title' => 'getException() am Ereignis für Ausnahmen',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => 'Die Methoden heißen seit Symfony 5 `getThrowable()` und `setThrowable()`. Das Tool benennt sie um. Der Wert kann auch ein `\Error` sein: Eigene Methoden, die ihn bekommen, sollten `\Throwable` annehmen statt `\Exception`.',
        'fix' => ['fixer' => 'exception-event'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['getException', 'setException'], 'receiver' => ['Symfony\Component\HttpKernel\Event\GetResponseForExceptionEvent', 'Symfony\Component\HttpKernel\Event\ExceptionEvent'], 'unknownReceiver' => false, 'receiverArgument' => true],
        ],
        'details' => ['getException' => 'getThrowable()', 'setException' => 'setThrowable()'],
    ],
    'symfony-master-request' => [
        'title' => 'MASTER_REQUEST und isMasterRequest()',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => 'Die alten Namen sind seit Symfony 6.0 entfernt.',
        'fix' => ['fixer' => 'main-request'],
        'match' => [
            ['type' => 'class_constant', 'classes' => ['Symfony\Component\HttpKernel\HttpKernelInterface'], 'constants' => ['MASTER_REQUEST']],
            ['type' => 'method_call', 'methods' => ['isMasterRequest', 'getMasterRequest'], 'unknownReceiver' => true],
        ],
        'details' => [
            'MASTER_REQUEST' => 'HttpKernelInterface::MAIN_REQUEST',
            'isMasterRequest' => 'isMainRequest()',
            'getMasterRequest' => 'getMainRequest()',
        ],
    ],
    'symfony-removed-interfaces' => [
        'title' => 'In Symfony 7.0 entfernte Schnittstellen',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'Symfony 7.0 hat diese Schnittstellen und Traits entfernt.',
        'match' => [
            ['type' => 'class_reference', 'classes' => [
                'Symfony\Component\HttpKernel\Controller\ArgumentValueResolverInterface',
                'Symfony\Component\DependencyInjection\ContainerAwareInterface',
                'Symfony\Component\DependencyInjection\ContainerAwareTrait',
            ]],
        ],
        'details' => [
            'Symfony\Component\HttpKernel\Controller\ArgumentValueResolverInterface' => 'Symfony\Component\HttpKernel\Controller\ValueResolverInterface (resolve() gibt [] zurück, wenn nicht zuständig)',
            'Symfony\Component\DependencyInjection\ContainerAwareInterface' => 'Shopware\Components\DependencyInjection\ContainerAwareInterface oder Konstruktor-Injektion',
            'Symfony\Component\DependencyInjection\ContainerAwareTrait' => 'Konstruktor-Injektion',
        ],
    ],
    'symfony-command-execute-return-type' => [
        'title' => 'Konsolenbefehl ohne Rückgabetyp int an execute()',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'In Symfony 7.4 braucht `execute()` den nativen Rückgabetyp `int` (Fatal Error ohne). Das Tool ergänzt ihn; fehlende Rückgabewerte, `null` und Wahrheitswerte werden zu 0, wie Symfony sie bisher behandelt hat.',
        'fix' => ['fixer' => 'return-type'],
        'match' => [
            ['type' => 'return_type', 'safe' => true, 'parents' => ['Symfony\Component\Console\Command\Command'], 'methods' => ['execute']],
        ],
    ],
    'symfony-command-execute-return-manual' => [
        'title' => 'Konsolenbefehl ohne Rückgabetyp int an execute(), Rückgabewert unklar',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'In Symfony 7.4 braucht `execute()` den nativen Rückgabetyp `int` (Fatal Error ohne). Hier ist nicht sicher, dass jeder Rückgabewert eine Zahl ist; Typ ergänzen und die Rückgabewerte prüfen (`return 0;` bei Erfolg).',
        'match' => [
            ['type' => 'return_type', 'safe' => false, 'parents' => ['Symfony\Component\Console\Command\Command'], 'methods' => ['execute']],
        ],
    ],
    'library-return-type' => [
        'title' => 'Überschriebene Methode ohne den Rückgabetyp der Bibliothek oder des Kerns',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die Methode der Elternklasse oder des Interfaces hat einen nativen Rückgabetyp; ohne ihn bricht PHP beim Laden der Klasse mit einem Fatal Error ab. Alle Rückgabewerte passen, das Tool ergänzt den Typ.',
        'fix' => ['fixer' => 'return-type'],
        'match' => [
            ['type' => 'return_type', 'safe' => true],
        ],
    ],
    'library-return-type-manual' => [
        'title' => 'Überschriebene Methode ohne den Rückgabetyp der Bibliothek oder des Kerns, Umbau unklar',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die Methode der Elternklasse oder des Interfaces hat einen nativen Rückgabetyp; ohne ihn bricht PHP beim Laden der Klasse mit einem Fatal Error ab. Hier ist nicht sicher, dass jeder Rückgabewert passt, oder es fehlen Parameter; Signatur von Hand anpassen.',
        'match' => [
            ['type' => 'return_type', 'safe' => false],
        ],
    ],
    'library-class-missing' => [
        'title' => 'Klasse, die nuevo5 nicht enthält',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Das Plugin verwendet eine Klasse einer Bibliothek oder des Kerns, die weder das Plugin noch nuevo5 mitbringt: Sie wurde in einer neueren Version entfernt, oder die ZIP-Datei enthält das Verzeichnis `vendor` des Plugins nicht. Ersatz suchen oder die Bibliothek mitliefern.',
        'match' => [
            ['type' => 'library_class', 'prefixes' => ['Symfony\Component\\', 'Symfony\Bridge\\', 'Symfony\Contracts\\', 'Doctrine\\', 'Monolog\\', 'Psr\\', 'League\\', 'Laminas\\', 'Zend\\', 'GuzzleHttp\\', 'Elasticsearch\\', 'ONGR\\', 'Mpdf\\', 'Ramsey\\', 'Cocur\\', 'Zend_', 'Enlight_', 'Shopware\Bundle\\', 'Shopware\Components\\', 'Shopware_Components_']],
        ],
    ],
    'library-service-class-missing' => [
        'title' => 'Dienst mit einer Klasse, die nuevo5 nicht enthält',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Die `services.xml` nennt eine Klasse einer Bibliothek, die weder das Plugin noch nuevo5 mitbringt. Sobald der Shop den Dienst braucht, bricht er ab. Ist das schon beim Start der Fall, lehnt der Shop das Aktivieren ab. Bibliothek im Ordner `vendor` des Plugins mitliefern oder den Dienst entfernen.',
        'match' => [
            [
                'type' => 'xml',
                'root' => 'container',
                'xpath' => '//*[local-name()="service"][@class][not(@abstract="true")][not(*[local-name()="factory"])]',
                'missingClass' => 'class',
                'prefixes' => ['Symfony\Component\\', 'Symfony\Bridge\\', 'Symfony\Contracts\\', 'Doctrine\\', 'Monolog\\', 'League\\', 'Laminas\\', 'Zend\\', 'GuzzleHttp\\', 'Elasticsearch\\', 'ONGR\\', 'Mpdf\\', 'Ramsey\\', 'Cocur\\', 'Shopware\Bundle\\'],
            ],
        ],
    ],
    'symfony-command-default-name' => [
        'title' => 'Statische Eigenschaft $defaultName im Konsolenbefehl',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => '`protected static $defaultName`/`$defaultDescription` gibt es in Symfony 7.4 nicht mehr; Name über `#[AsCommand(name: \'…\')]`, `setName()` in `configure()` oder das Attribut `command` am Tag `console.command`.',
        'match' => [
            ['type' => 'class_property', 'parents' => ['Symfony\Component\Console\Command\Command'], 'properties' => ['defaultName', 'defaultDescription'], 'static' => true],
        ],
    ],
    'symfony-container-chaining' => [
        'title' => 'Verkettung nach Container::set()/reset() oder setMethod()',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => '`Container::set()`, `Container::reset()` und `RequestTestCase::setMethod()` geben in Symfony 7 nichts mehr zurück (`void`). Aufrufe in getrennte Anweisungen aufteilen.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['*'], 'chainedAfter' => ['setMethod'], 'chainedReceiver' => ['Symfony\Component\HttpFoundation\Request'], 'unknownReceiver' => true],
            ['type' => 'method_call', 'methods' => ['*'], 'chainedAfter' => ['set', 'reset'], 'chainedReceiver' => $container, 'unknownReceiver' => false],
        ],
    ],
    'symfony-request-content-type' => [
        'title' => 'Request::getContentType()',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'Symfony 7.0 hat `Request::getContentType()` entfernt; Ersatz `getContentTypeFormat()`.',
        'fix' => ['fixer' => 'request-content-type'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['getContentType'], 'receiver' => ['Symfony\Component\HttpFoundation\Request'], 'unknownReceiver' => false],
        ],
        'details' => ['getContentType' => 'getContentTypeFormat()'],
    ],
    'symfony-process-string' => [
        'title' => 'new Process() mit Zeichenkette',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => '`new Process(\'befehl --option\')` gibt es nicht mehr; `new Process([\'befehl\', \'--option\'])` oder `Process::fromShellCommandline(\'…\')`. Das Tool verwendet die zweite Form, sie verhält sich wie bisher. Werte aus Eingaben immer als Array übergeben (keine Shell).',
        'fix' => ['fixer' => 'process-string'],
        'match' => [
            ['type' => 'new', 'classes' => ['Symfony\Component\Process\Process'], 'maxArgs' => 5, 'argKind' => ['index' => 0, 'kind' => 'string']],
        ],
    ],
    'symfony-process-argument' => [
        'title' => 'new Process() mit unbekanntem Argument',
        'step' => 'D2',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => 'Das Tool erkennt nicht, ob hier eine Zeichenkette oder ein Array übergeben wird. Eine Zeichenkette führt zu einem Fehler; dann `new Process([…])` oder `Process::fromShellCommandline($befehl)` verwenden.',
        'match' => [
            ['type' => 'new', 'classes' => ['Symfony\Component\Process\Process'], 'argKind' => ['index' => 0, 'kind' => 'unknown']],
        ],
    ],
    'symfony-form-extended-type' => [
        'title' => 'Form-Erweiterung mit getExtendedType()',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => '`getExtendedType()` gibt es nicht mehr. Das Tool macht daraus `public static function getExtendedTypes(): iterable` und gibt den Namen in einer Liste zurück.',
        'fix' => ['fixer' => 'extended-type'],
        'match' => [
            ['type' => 'class_method', 'parents' => ['Symfony\Component\Form\AbstractTypeExtension', 'Symfony\Component\Form\FormTypeExtensionInterface'], 'methods' => ['getExtendedType'], 'unlessMethod' => 'getExtendedTypes', 'returnsName' => true],
        ],
    ],
    'symfony-form-extended-type-manual' => [
        'title' => 'Form-Erweiterung mit getExtendedType(), Rückgabewert unklar',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => '`getExtendedType()` gibt es nicht mehr; Ersatz `public static function getExtendedTypes(): iterable { return [FormType::class]; }`. Die Methode ist statisch: Sie kann nicht auf `$this` zugreifen.',
        'match' => [
            ['type' => 'class_method', 'parents' => ['Symfony\Component\Form\AbstractTypeExtension', 'Symfony\Component\Form\FormTypeExtensionInterface'], 'methods' => ['getExtendedType'], 'unlessMethod' => 'getExtendedTypes', 'returnsName' => false],
        ],
    ],
    'symfony-validator-annotations' => [
        'title' => 'Validator-Constraints als Annotation',
        'step' => 'D2',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => 'Der Validator liest Constraints nur noch aus PHP-Attributen; `@Assert\…`-Annotationen werden ohne Meldung ignoriert, die Prüfung entfällt. Auf `#[Assert\…]` umstellen.',
        'match' => [
            ['type' => 'docblock', 'on' => ['property', 'method', 'class'], 'pattern' => '/^[ \\t]*(?:\\/\\*\\*|\\*)?[ \\t]*@Assert\\\\[A-Z]/m'],
        ],
    ],
    'symfony-xml-deprecated-without-package' => [
        'title' => '<deprecated> ohne package und version in services.xml',
        'step' => 'D2',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'symfony-54-aenderungen-fuer-plugins',
        'hint' => 'Seit Symfony 6.0 bricht `<deprecated>` ohne die Attribute `package` und `version` das Laden des Containers ab. Das Tool ergänzt den Namen des Plugins und die Version aus dem Text („since 6.0.3“), sonst die Version des Plugins.',
        'fix' => ['fixer' => 'deprecated-service'],
        'match' => [
            ['type' => 'xml', 'root' => 'container', 'xpath' => '//*[local-name()="deprecated"][not(@package) or not(@version)]'],
        ],
    ],
    'symfony-xml-tagged' => [
        'title' => 'argument type="tagged" in services.xml',
        'step' => 'D2',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'symfony-6474-aenderungen-fuer-plugins',
        'hint' => '`<argument type="tagged" …>` ist seit Symfony 7.2 veraltet; Ersatz `type="tagged_iterator"`.',
        'match' => [
            ['type' => 'xml', 'root' => 'container', 'xpath' => '//*[local-name()="argument"][@type="tagged"]'],
        ],
    ],

    // D3 Smarty 4 (docs/handbuch/STICHPUNKTE.md, "Smarty 4: Änderungen für Themes und Plugins")
    'smarty-php-tag' => [
        'title' => '{php} oder {include_php} in Vorlagen',
        'step' => 'D3',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => '`{php}` und `{include_php}` gibt es in Smarty 4 nicht mehr; eingebettetes PHP wird als Text ausgegeben. Ersatz: Smarty-Ausdrücke (z. B. `{$smarty.now|date_format:\'Y\'}`) oder ein eigenes Plugin (`registerPlugin()`).',
        'match' => [
            ['type' => 'template', 'pattern' => '/\{\s*\/?php\s*\}|\{\s*include_php\b/i'],
        ],
    ],
    'smarty-class-access' => [
        'title' => 'Zugriff auf PHP-Klassen in Vorlagen',
        'step' => 'D3',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => 'Zugriff auf Klassen in Vorlagen (Konstanten, statische Methoden) ist ohne Registrierung veraltet (Smarty 4.5.1). Im Plugin `$template->registerClass(\'Name\', Klasse::class)` aufrufen und in der Vorlage den registrierten Namen verwenden.',
        'match' => [
            ['type' => 'template', 'pattern' => '/\{[^}]*?(?<![\w$\\\\:>\'"-])(?!DateTime::)\\\\?[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*::/'],
        ],
    ],
    'smarty-removed-api' => [
        'title' => 'Entfernte Schnittstellen von Smarty',
        'step' => 'D3',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => 'Smarty 4 hat diese Schnittstellen und internen Strukturen von Smarty 3.1 entfernt.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['getVariable', 'getSubTemplate'], 'receiver' => $smarty, 'unknownReceiver' => false],
            ['type' => 'method_call', 'methods' => ['muteExpectedErrors'], 'unknownReceiver' => true],
            ['type' => 'static_call', 'classes' => ['Smarty'], 'methods' => ['muteExpectedErrors']],
            ['type' => 'method_call', 'methods' => ['registerResource'], 'unknownReceiver' => true, 'argKind' => ['index' => 1, 'kind' => 'array']],
            ['type' => 'constant', 'names' => ['SMARTY_RESOURCE_CHAR_SET', 'SMARTY_RESOURCE_DATE_FORMAT']],
            ['type' => 'property_fetch', 'properties' => ['_tag_stack', 'block_data', '_file_perms', '_dir_perms']],
        ],
        'details' => [
            'getVariable' => 'getTemplateVars()',
            'registerResource' => 'Klasse auf Basis von Smarty_Resource_Custom',
        ],
    ],
    'smarty-ds-constant' => [
        'title' => 'Konstante DS',
        'step' => 'D3',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => 'Die Konstante `DS` definiert nur noch nuevo5 (veraltet); Ersatz `DIRECTORY_SEPARATOR`.',
        'fix' => ['fixer' => 'directory-separator'],
        'match' => [
            ['type' => 'constant', 'names' => ['DS']],
        ],
        'details' => ['DS' => 'DIRECTORY_SEPARATOR'],
    ],
    'smarty-inner-block-parent' => [
        'title' => 'Neuer {block} mit {$smarty.block.parent} in einem überschriebenen Block',
        'step' => 'D3',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => 'Der innere Block kommt weder in den Vorlagen des Shops noch in einer anderen Vorlage des Plugins vor und hat deshalb keinen Eltern-Block. Smarty 4 bricht die Seite ab („illegal {$smarty.block.parent}“), Shopware 5.7.20 setzte dort den Inhalt des äußeren, überschriebenen Blocks ein. Das Tool entfernt die Tags des inneren Blocks und behält seinen Inhalt; die Ausgabe bleibt gleich. Ein fremdes Theme oder Plugin kann den inneren Block danach nicht mehr überschreiben. Blöcke mit weiteren Angaben (`append`, `prepend`, `hide`, `nocache`) baut das Tool nicht um.',
        'fix' => ['fixer' => 'inner-block'],
        'match' => [
            ['type' => 'inner_block'],
        ],
    ],
    'smarty5-block-parent-child' => [
        'title' => '{block_parent} oder {block_child} (entfällt mit Smarty 5)',
        'step' => 'D3',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => 'Läuft mit Smarty 4. Mit Smarty 5 (nach dem ersten Release, D6) entfallen die Tags; schon jetzt möglich: `{$smarty.block.parent}` bzw. `{$smarty.block.child}`.',
        'match' => [
            ['type' => 'template', 'pattern' => '/\{\s*block_(parent|child)\s*\}/'],
        ],
    ],

    'smarty-bundled-copy' => [
        'title' => 'Eigene Kopie von Smarty im Plugin',
        'step' => 'D3',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'smarty-4-aenderungen-fuer-themes-und-plugins',
        'hint' => 'Das Plugin enthält Klassen von Smarty, meist für eine ältere Version. Sie haben dieselben Namen wie die Klassen von Smarty 4 in nuevo5 und passen nicht dazu. Kopie entfernen und das Smarty des Shops verwenden. Die Dateien der Kopie prüft das Tool nicht einzeln.',
        'match' => [
            ['type' => 'bundled_smarty'],
        ],
    ],

    // D4 Zend Framework 1 from zf1-future (docs/handbuch/STICHPUNKTE.md, "… Änderungen für Plugins")
    'zend-db-select-order-expression' => [
        'title' => 'Funktionsaufruf als Zeichenkette in order()/group()',
        'step' => 'D4',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'zend-db-select-order-expression',
        'hint' => 'zf1-future nimmt Funktionsaufrufe als Zeichenkette nicht mehr als SQL-Ausdruck an. nuevo5 lässt sie über eine Brücke weiter zu, wenn alle Funktionen in `Zend_Db_Select::BRIDGE_FUNCTIONS` stehen, und meldet eine Deprecation; Ersatz `new Zend_Db_Expr(\'…\')`. Sortier- oder Gruppierwerte aus der Anfrage nie ungeprüft übergeben.',
        'fix' => ['fixer' => 'zend-db-expr'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['order', 'group'], 'unknownReceiver' => true, 'argString' => ['index' => 0, 'pattern' => '/^\s*[A-Za-z_][A-Za-z0-9_]*\s*\(.*\)\s*(ASC|DESC)?\s*$/is']],
            ['type' => 'method_call', 'methods' => ['fetchAll', 'fetchRow'], 'receiver' => ['Zend_Db_Table_Abstract'], 'unknownReceiver' => false, 'argString' => ['index' => 1, 'pattern' => '/^\s*[A-Za-z_][A-Za-z0-9_]*\s*\(.*\)\s*(ASC|DESC)?\s*$/is']],
        ],
    ],
    'zend-rowset-return-types' => [
        'title' => 'Rowset- oder Row-Unterklasse ohne native Rückgabetypen',
        'step' => 'D4',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'zend-framework-1-aus-zf1-future-aenderungen-fuer-plugins',
        'hint' => 'Die Methoden von `Zend_Db_Table_Rowset_Abstract` und `Zend_Db_Table_Row_Abstract` haben native Rückgabetypen; Unterklassen ohne passenden Typ enden mit einem Fatal Error.',
        'match' => [
            ['type' => 'class_method', 'parents' => ['Zend_Db_Table_Rowset_Abstract'], 'methods' => ['rewind', 'next', 'key', 'valid', 'count', 'seek', 'offsetExists', 'offsetSet', 'offsetUnset'], 'missingReturnType' => true],
            ['type' => 'class_method', 'parents' => ['Zend_Db_Table_Row_Abstract'], 'methods' => ['offsetExists', 'offsetSet', 'getIterator'], 'missingReturnType' => true],
        ],
        'details' => [
            'rewind' => 'rewind(): void',
            'next' => 'next(): void',
            'key' => 'key(): int',
            'valid' => 'valid(): bool',
            'count' => 'count(): int',
            'seek' => 'seek($position): void',
            'offsetExists' => 'offsetExists($offset): bool',
            'offsetSet' => 'offsetSet($offset, $value): void',
            'offsetUnset' => 'offsetUnset($offset): void',
            'getIterator' => 'getIterator(): \Traversable',
        ],
    ],
    'zend-rowset-chaining' => [
        'title' => 'Verkettung nach rewind() oder seek()',
        'step' => 'D4',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'zend-framework-1-aus-zf1-future-aenderungen-fuer-plugins',
        'hint' => '`rewind()` und `seek()` geben nicht mehr `$this` zurück; vorher `$rowset->rewind()->current()`, nachher `$rowset->rewind(); $rowset->current();`.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['*'], 'chainedAfter' => ['rewind', 'seek'], 'unknownReceiver' => true],
        ],
    ],
    'zend-mail-hostname' => [
        'title' => 'new Zend_Mail() mit Hostname',
        'step' => 'D4',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'zend-framework-1-aus-zf1-future-aenderungen-fuer-plugins',
        'hint' => 'Ein zweites Argument an `new Zend_Mail()` wird ignoriert; für die Message-Id mit Hostname `Enlight_Components_Mail` oder den Dienst `mail` verwenden.',
        'match' => [
            ['type' => 'new', 'classes' => ['Zend_Mail'], 'minArgs' => 2],
        ],
    ],
    'zend-removed-classes' => [
        'title' => 'Entfernte Klassen von Zend Framework 1',
        'step' => 'D4',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'zend-framework-1-aus-zf1-future-aenderungen-fuer-plugins',
        'hint' => 'zf1-future enthält diese Klassen nicht mehr; als Cache-Backend `apcu`, `redis` oder `file` verwenden.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Zend_Cache_Backend_Xcache', 'Zend_Cache_Backend_ZendPlatform', 'Zend_Http_UserAgent_Features_Adapter_TeraWurfl']],
        ],
    ],
    'zend-bundled-copy' => [
        'title' => 'Mitgelieferte Kopie einer Zend-Klasse',
        'step' => 'D4',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'zend-framework-1-aus-zf1-future-aenderungen-fuer-plugins',
        'hint' => 'Plugins, die eigene Kopien von Zend-Klassen mitbringen, laden je nach Ladereihenfolge die Fassung des Kerns oder ihre eigene; eigene Kopien entfernen.',
        'match' => [
            ['type' => 'class_declaration', 'prefixes' => ['Zend_']],
        ],
    ],

    // D5 Monolog, Flysystem, react/promise, less.php, php-jwt, PHPUnit
    'flysystem-adapter-classes' => [
        'title' => 'Adapter, Plugins und Hilfsklassen von Flysystem 1',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'flysystem-3-aenderungen-fuer-plugins',
        'hint' => 'Diese Klassen gibt es in Flysystem 3 nicht mehr. Eigene Adapter implementieren `League\Flysystem\FilesystemAdapter` (Handarbeit).',
        'match' => [
            ['type' => 'class_reference', 'classes' => [
                'League\Flysystem\AdapterInterface',
                'League\Flysystem\Util',
                'League\Flysystem\File',
                'League\Flysystem\Directory',
                'League\Flysystem\Handler',
                'League\Flysystem\AwsS3v3\AwsS3Adapter',
                'Superbalist\Flysystem\GoogleStorage\GoogleStorageAdapter',
            ], 'prefixes' => ['League\Flysystem\Adapter\\', 'League\Flysystem\Plugin\\']],
        ],
        'details' => [
            'League\Flysystem\Adapter\Local' => 'League\Flysystem\Local\LocalFilesystemAdapter',
            'League\Flysystem\Adapter\Ftp' => 'League\Flysystem\Ftp\FtpAdapter',
            'League\Flysystem\AwsS3v3\AwsS3Adapter' => 'League\Flysystem\AwsS3V3\AwsS3V3Adapter',
            'Superbalist\Flysystem\GoogleStorage\GoogleStorageAdapter' => 'League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter',
            'League\Flysystem\Util' => '(new League\Flysystem\WhitespacePathNormalizer())->normalizePath()',
            'League\Flysystem\AdapterInterface' => 'League\Flysystem\FilesystemAdapter',
        ],
    ],
    'flysystem-visibility-constants' => [
        'title' => 'AdapterInterface::VISIBILITY_*',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'flysystem-3-aenderungen-fuer-plugins',
        'hint' => '`League\Flysystem\AdapterInterface` gibt es nicht mehr; Ersatz `League\Flysystem\Visibility::PUBLIC`/`PRIVATE` (gleiche Werte).',
        'fix' => ['fixer' => 'flysystem-visibility'],
        'match' => [
            ['type' => 'class_constant', 'classes' => ['League\Flysystem\AdapterInterface'], 'constants' => ['VISIBILITY_PUBLIC', 'VISIBILITY_PRIVATE']],
        ],
        'details' => [
            'VISIBILITY_PUBLIC' => 'Visibility::PUBLIC',
            'VISIBILITY_PRIVATE' => 'Visibility::PRIVATE',
        ],
    ],
    'flysystem-legacy-class-aliases' => [
        'title' => 'Alte Klassennamen von Flysystem 1',
        'step' => 'D5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'flysystem-3-aenderungen-fuer-plugins',
        'hint' => 'nuevo5 stellt die alten Namen als Alias bereit (`catch` fängt damit eher mehr als vorher); `new FileNotFoundException(…)` ist nicht mehr möglich.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['League\Flysystem\FilesystemInterface', 'League\Flysystem\Exception', 'League\Flysystem\FileNotFoundException', 'League\Flysystem\FileExistsException', 'League\Flysystem\RootViolationException']],
        ],
        'details' => [
            'League\Flysystem\FilesystemInterface' => 'League\Flysystem\FilesystemOperator',
            'League\Flysystem\Exception' => 'League\Flysystem\FilesystemException',
            'League\Flysystem\FileNotFoundException' => 'League\Flysystem\FilesystemException oder UnableToReadFile',
            'League\Flysystem\FileExistsException' => 'League\Flysystem\FilesystemException',
            'League\Flysystem\RootViolationException' => 'League\Flysystem\FilesystemException',
        ],
    ],
    'monolog-array-processor' => [
        'title' => 'Prozessor mit Array-Parameter',
        'step' => 'D5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'monolog-array-processor',
        'hint' => 'In Monolog 3 ist ein Log-Eintrag ein `Monolog\LogRecord`. Prozessoren mit `array $record` an den Loggern des Kerns laufen über eine Brücke weiter und melden eine Deprecation. Nachher: `function (LogRecord $record): LogRecord { $record->extra[\'x\'] = …; return $record; }`.',
        'match' => [
            ['type' => 'closure_argument', 'methods' => ['pushProcessor'], 'firstParamType' => 'array'],
        ],
    ],
    'monolog-record-signatures' => [
        'title' => 'Handler, Formatter oder Prozessor mit array $record',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'monolog-3-aenderungen-fuer-plugins',
        'hint' => 'Monolog 3 übergibt `Monolog\LogRecord` statt eines Arrays. Klassen mit alter Signatur enden beim Laden mit einem Fatal Error.',
        'match' => [
            ['type' => 'class_method', 'parents' => ['Monolog\Handler\HandlerInterface'], 'methods' => ['write', 'isHandling', 'handle'], 'firstParamType' => 'array'],
            ['type' => 'class_method', 'parents' => ['Monolog\Formatter\FormatterInterface'], 'methods' => ['format'], 'firstParamType' => 'array'],
            ['type' => 'class_method', 'parents' => ['Monolog\Processor\ProcessorInterface'], 'methods' => ['__invoke'], 'firstParamType' => 'array'],
        ],
        'details' => [
            'write' => 'protected function write(Monolog\LogRecord $record): void',
            'isHandling' => 'isHandling(Monolog\LogRecord $record): bool',
            'handle' => 'handle(Monolog\LogRecord $record): bool',
            'format' => 'format(Monolog\LogRecord $record)',
            '__invoke' => '__invoke(Monolog\LogRecord $record): Monolog\LogRecord',
        ],
    ],
    'monolog-processor-array-call' => [
        'title' => 'Prozessor von Monolog mit einem Array aufgerufen',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'monolog-3-aenderungen-fuer-plugins',
        'hint' => 'Die Prozessoren von Monolog 3 (`WebProcessor`, `IntrospectionProcessor`, `UidProcessor` …) nehmen nur ein `Monolog\LogRecord` an und geben eines zurück; ein Array endet mit einem TypeError. Das Tool wandelt das Array mit `\Nuevo5\Components\Log\LogRecordFactory::fromArray()` um und das Ergebnis mit `->toArray()` zurück; Einträge, die ein `LogRecord` nicht kennt, fehlen darin. Einfacher ist es, den Prozessor mit `pushProcessor()` am Logger anzumelden.',
        'fix' => ['fixer' => 'processor-call'],
        'match' => [
            ['type' => 'method_call', 'methods' => ['__invoke'], 'receiver' => ['Monolog\Processor\ProcessorInterface'], 'argKind' => ['index' => 0, 'kind' => 'array_value'], 'receiverArgument' => true],
        ],
        'details' => ['__invoke' => '__invoke(Monolog\LogRecord $record): Monolog\LogRecord'],
    ],
    'psr3-exception-context' => [
        'title' => 'Ausnahme als Kontext einer Log-Meldung',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Der Kontext ist ein Array. Mit einer Ausnahme an seiner Stelle endet die Meldung mit einem `TypeError`, und die eigentliche Ursache steht nicht im Log. Das Tool schreibt `[\'exception\' => $e]`, wie es PSR-3 vorsieht.',
        'fix' => ['fixer' => 'log-context'],
        'match' => [
            ['type' => 'method_call', 'methods' => LogContextFixer::METHODS, 'receiver' => ['Psr\Log\LoggerInterface', 'Monolog\Logger', 'Shopware\Components\Logger'], 'unknownReceiver' => false, 'argKind' => ['index' => 1, 'kind' => 'throwable'], 'receiverArgument' => true],
        ],
    ],
    'monolog-level-api' => [
        'title' => 'Logger::getLevels() (entfernt in Monolog 3)',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'monolog-3-aenderungen-fuer-plugins',
        'hint' => '`Logger::getLevels()` gibt es in Monolog 3 nicht mehr; Ersatz `\\Monolog\\Level::cases()`.',
        'match' => [
            ['type' => 'static_call', 'classes' => ['Monolog\Logger'], 'methods' => ['getLevels']],
        ],
        'details' => ['getLevels' => 'Level::cases()'],
    ],
    'monolog-level-return' => [
        'title' => 'Stufen-API von Monolog 3 (Level statt Zahl)',
        'step' => 'D5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'monolog-3-aenderungen-fuer-plugins',
        'hint' => '`Logger::toMonologLevel()` gibt in Monolog 3 ein `Level` zurück (`->value` für die Zahl); `Logger::getLevelName()` ist veraltet (`Level::from($zahl)->getName()`). Prüfen, ob der Code eine Zahl erwartet.',
        'match' => [
            ['type' => 'static_call', 'classes' => ['Monolog\Logger'], 'methods' => ['getLevelName', 'toMonologLevel']],
        ],
        'details' => ['getLevelName' => 'Level::from($zahl)->getName()'],
    ],
    'monolog-datetime-class' => [
        'title' => 'Monolog\DateTimeImmutable',
        'step' => 'D5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'monolog-3-aenderungen-fuer-plugins',
        'hint' => '`Monolog\DateTimeImmutable` heißt jetzt `Monolog\JsonSerializableDateTimeImmutable` (alter Name als veralteter Alias in Monolog).',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Monolog\DateTimeImmutable']],
        ],
        'details' => ['Monolog\DateTimeImmutable' => 'Monolog\JsonSerializableDateTimeImmutable'],
    ],
    'react-promise-removed' => [
        'title' => 'Entfernte Klassen von react/promise 2',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'react-promise-3',
        'hint' => 'react/promise 3 hat diese Schnittstellen entfernt bzw. intern gemacht. `new FulfilledPromise($wert)` → `React\Promise\resolve($wert)`, `new RejectedPromise($fehler)` → `React\Promise\reject($fehler)`.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['React\Promise\ExtendedPromiseInterface', 'React\Promise\CancellablePromiseInterface', 'React\Promise\PromisorInterface', 'React\Promise\LazyPromise', 'React\Promise\FulfilledPromise', 'React\Promise\RejectedPromise']],
        ],
    ],
    'lessphp-removed-api' => [
        'title' => 'Entfernte Methoden von Less_Parser',
        'step' => 'D5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'less-php-5-aenderungen-fuer-themes-und-plugins',
        'hint' => 'less.php 5 hat diese Methoden entfernt bzw. `SetImportDirs()` verlangt `Verzeichnis => URL` (eine Liste endet mit einem `TypeError`).',
        'match' => [
            // Less_Parser spells its methods in PascalCase; case-sensitive to skip e.g. setInput() of other lexers.
            ['type' => 'method_call', 'methods' => ['SetInput', 'CacheFile', 'UnsetInput'], 'caseSensitive' => true, 'receiver' => ['Less_Parser'], 'unknownReceiver' => true],
            ['type' => 'static_call', 'classes' => ['Less_Parser'], 'methods' => ['AllParsedFiles']],
            ['type' => 'method_call', 'methods' => ['SetImportDirs'], 'caseSensitive' => true, 'receiver' => ['Less_Parser'], 'unknownReceiver' => true, 'argKind' => ['index' => 0, 'kind' => 'list']],
        ],
        'details' => ['SetImportDirs' => "SetImportDirs(['/pfad/' => ''])"],
    ],
    'php-jwt-literal-key' => [
        'title' => 'JWT-Schlüssel als Zeichenkettenliteral',
        'step' => 'D5',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'google-auth-php-jwt-7',
        'hint' => 'firebase/php-jwt 7 lehnt zu kurze Schlüssel ab (`DomainException`), z. B. HMAC kürzer als die Hash-Länge (HS256: 32 Byte). Einen zufälligen, ausreichend langen Schlüssel einmalig erzeugen und speichern.',
        'match' => [
            ['type' => 'static_call', 'classes' => ['Firebase\JWT\JWT'], 'methods' => ['encode'], 'argKind' => ['index' => 1, 'kind' => 'literal_string']],
            ['type' => 'new', 'classes' => ['Firebase\JWT\Key'], 'argKind' => ['index' => 0, 'kind' => 'literal_string']],
        ],
    ],
    'phpunit-annotations' => [
        'title' => 'PHPUnit-Annotationen in Plugin-Tests',
        'step' => 'D5',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'phpunit-12',
        'hint' => 'PHPUnit 12 wertet Annotationen nicht mehr aus; Ersatz sind Attribute, z. B. `#[DataProvider(\'provideDaten\')]`. Betrifft nur die Testsuite des Plugins.',
        'match' => [
            ['type' => 'docblock', 'on' => ['method', 'class'], 'pattern' => '/^[ \\t]*(?:\\/\\*\\*|\\*)?[ \\t]*@(dataProvider|depends|covers|group|runInSeparateProcess)\b/m', 'path' => $testsPath],
        ],
    ],
    'phpunit-removed-mock-api' => [
        'title' => 'Entfernte Mock-Methoden von PHPUnit',
        'step' => 'D5',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'phpunit-12',
        'hint' => 'PHPUnit 12 hat diese Methoden entfernt. Betrifft nur die Testsuite des Plugins.',
        'match' => [
            ['type' => 'method_call', 'methods' => ['getMockForAbstractClass', 'getMockForTrait', 'setMethods', 'addMethods', 'withConsecutive', 'at', 'returnValue', 'returnCallback'], 'unknownReceiver' => true, 'path' => $testsPath],
        ],
        'details' => [
            'setMethods' => 'onlyMethods()',
            'getMockForAbstractClass' => 'anonyme Klasse oder createMock() einer Schnittstelle',
        ],
    ],

    // nuevo5 (store disabled, rounding, mPDF, core namespace)
    'nuevo5-store-client' => [
        'title' => 'Zugriff auf die Store-Anbindung (StoreClient)',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'store-anbindung-abgeschaltet',
        'hint' => 'Die Store-Anbindung ist in nuevo5 standardmäßig aus (`store.enabled = false`). Zugriffe auf die Store-API werfen dann `StoreDisabledException`; Plugins müssen das abfangen.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Shopware\Bundle\PluginInstallerBundle\StoreClient']],
            ['type' => 'method_call', 'methods' => ['get'], 'argStringIn' => ['index' => 0, 'values' => ['shopware_plugininstaller.store_client']]],
        ],
    ],
    'nuevo5-store-client-constructor' => [
        'title' => 'new StoreClient()',
        'step' => 'nuevo5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-bruch-storeclient',
        'hint' => 'Der Konstruktor von `StoreClient` nimmt keinen `UniqueIdGeneratorInterface` mehr entgegen und hat den neuen Parameter `bool $enabled`.',
        'match' => [
            ['type' => 'new', 'classes' => ['Shopware\Bundle\PluginInstallerBundle\StoreClient']],
        ],
    ],
    'nuevo5-store-commands' => [
        'title' => 'Aufruf der Store-Konsolenbefehle',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'store-anbindung-abgeschaltet',
        'hint' => 'Die Befehle `sw:store:*` sind veraltet; bei abgeschaltetem Store enden sie mit Exit-Code 1.',
        'match' => [
            ['type' => 'string_literal', 'pattern' => '/^sw:store:/'],
        ],
    ],
    'nuevo5-attribute-type-int' => [
        'title' => 'Freitextfeld mit dem unbekannten Typ int',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Den Typ `int` kennt der Shop nicht. Wie Shopware 5.7.20 legt er dafür eine Textspalte (`TEXT`) an; ab PHP 8 kommen Warnungen dazu. Das Tool schreibt `string`, damit bleiben Spalte und Werte gleich. Nicht ungeprüft `integer` eintragen: Der Shop ändert dann vorhandene Spalten in `INT(11)`, und Werte mit Buchstaben, z. B. Kennungen von Zahlungen, gehen verloren.',
        'fix' => ['fixer' => 'attribute-type'],
        'match' => [
            ['type' => 'attribute_type', 'names' => ['int']],
        ],
        'details' => ['int' => 'string'],
    ],
    'nuevo5-backend-controller-rights' => [
        'title' => 'Controller des klassischen Backends ohne eigenes Recht',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'plugin-backend-rechte',
        'hint' => 'Jeder angemeldete Backend-Benutzer darf diesen Controller aufrufen. Der Shop prüft Rechte nur, wenn es eine Ressource mit dem Namen des Controllers gibt (klein geschrieben, ohne Unterstriche); ohne sie wirken auch die Regeln aus `initAcl()` nicht. Ressource und Rechte in `Resources/acl.xml` nennen oder in `install()` und `update()` mit `createResource()` anlegen. Dann in `initAcl()` je Aktion mit `addAclPermission()` das Recht festlegen; Aktionen ohne Regel brauchen `read`. Für eine Ressource mit anderem Namen, auch für mehrere Controller gemeinsam, dort `setAclResourceName()` aufrufen (nur nuevo5); auch diese Ressource muss es geben. `getWhitelistedCSRFActions()` schaltet nur die Prüfung des CSRF-Tokens ab und ersetzt kein Recht: dort keine Aktion eintragen, die etwas ändert.',
        'match' => [
            ['type' => 'backend_controller'],
        ],
    ],
    'nuevo5-api-controller-rights' => [
        'title' => 'Controller der REST-API ohne eigenes Recht',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'plugin-backend-rechte',
        'hint' => 'Jeder Backend-Benutzer mit API-Schlüssel darf diesen Controller aufrufen, egal welche Rolle er hat. In jeder Aktion zuerst das Recht prüfen: über eine Ressource der API (`$this->resource = Manager::getResource(…)`, sie prüft selbst) oder mit `$resource->checkPrivilege(\'read\')`, in ändernden Aktionen `create`, `update` oder `delete`.',
        'match' => [
            ['type' => 'api_controller'],
        ],
    ],
    'nuevo5-csrf-whitelist' => [
        'title' => 'Ändernde Aktion ohne Prüfung des CSRF-Tokens',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'plugin-backend-rechte',
        'hint' => 'Die Aktion steht in `getWhitelistedCSRFActions()` und ändert dem Namen nach etwas: Eine fremde Seite kann sie im Browser eines angemeldeten Benutzers auslösen. Aus der Liste nehmen; Aufrufe mit `Ext.Ajax` und Ext-JS-Stores senden das Token von selbst, ein Link hängt `__csrf_token` an (`Ext.CSRFService.getToken()`). Nur Aufrufe von außen, die sich anders ausweisen (z. B. mit einer Signatur), dürfen darin stehen.',
        'match' => [
            ['type' => 'csrf_whitelist', 'pattern' => '/^(?i:save|create|update|delete|remove|add|set|insert|edit|import|clear|reset|send|activate|deactivate|enable|disable|install|uninstall|cancel|refund|capture|copy|move|change|store|write|book)(?![a-z])/'],
        ],
    ],
    'nuevo5-document-link' => [
        'title' => 'Beleg über einen Link ohne CSRF-Token',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => '`Order/createDocument` verlangt in nuevo5 das CSRF-Token, nur die Vorschau (`preview=1`) nicht; ein einfacher Link bekommt sonst eine Fehlerseite. In Ext JS `+ \'&__csrf_token=\' + encodeURIComponent(Ext.CSRFService.getToken())` anhängen oder die Aktion mit `Ext.Ajax.request()` aufrufen.',
        'match' => [
            ['type' => 'script', 'pattern' => $documentLink],
            ['type' => 'template', 'pattern' => $documentLink],
        ],
    ],
    'nuevo5-config-plain-secret' => [
        'title' => 'Einstellung mit Zugangsdaten im Klartext',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Dem Namen nach sind das Zugangsdaten; beide Backends und die Admin-API zeigen sie im Klartext. In der `config.xml` `type="password"` verwenden oder bei `text` und `textarea` `<options><secret>true</secret></options>` ergänzen. Der Code des Plugins liest den Wert wie bisher.',
        'match' => [
            ['type' => 'config_plain_secret'],
        ],
    ],
    'nuevo5-config-unencrypted' => [
        'title' => 'Geheime Einstellung wird unverschlüsselt gespeichert',
        'step' => 'nuevo5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'nuevo5 verschlüsselt geheime Einstellungen eines Plugins nur auf Wunsch. In `Resources/admin/extension.json` `"encryptSettings": true` eintragen, wenn das Plugin sie nur über die Dienste des Shops liest und schreibt (`config_reader`, `cached_config_reader`, `config_writer`, `Shopware()->Config()`) und nicht mit eigenem SQL auf `s_core_config_values`. Anleitung: `docs/plugins/sicherheit.md`.',
        'match' => [
            ['type' => 'config_unencrypted'],
        ],
    ],
    'nuevo5-config-sql' => [
        'title' => 'Einstellungen direkt aus der Datenbank',
        'step' => 'nuevo5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'In `s_core_config_values` stehen geheime Einstellungen des Shops (z. B. das SMTP-Passwort) verschlüsselt; der gelesene Text beginnt dann mit `nuevo5-secret:`. Dasselbe gilt für Einstellungen eines Plugins mit `"encryptSettings": true`. Besser `Shopware()->Config()->get(…)` oder den Dienst `config_reader`, zum Schreiben `config_writer`.',
        'match' => [
            ['type' => 'string_literal', 'pattern' => '/\bs_core_config_values\b/'],
        ],
    ],
    'nuevo5-rounding' => [
        'title' => 'round() oder number_format() (Rundung von Geldbeträgen)',
        'step' => 'nuevo5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'php-versionen-der-entwicklungsfassung',
        'hint' => 'PHP 8.4 rundet ohne Vorrundung; bei Preisen, Steuern oder Summen gibt es in seltenen Fällen einen Cent weniger als auf PHP 8.3. Gemeldet werden Stellen, die nach Namen oder zwei Nachkommastellen Geldbeträge sein können. Für Geldbeträge `\Nuevo5\Math\Rounding::round()` bzw. `::numberFormat()` verwenden (gleiche Signatur).',
        'match' => [
            ['type' => 'function_call', 'functions' => ['round', 'number_format'], 'money' => $moneyNames],
        ],
        'details' => [
            'round' => '\Nuevo5\Math\Rounding::round()',
            'number_format' => '\Nuevo5\Math\Rounding::numberFormat()',
        ],
    ],
    'nuevo5-mpdf' => [
        'title' => 'Direkte Nutzung von mPDF',
        'step' => 'nuevo5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-bruch-mpdf',
        'hint' => 'nuevo5 liefert mPDF nicht mehr mit (Belege entstehen mit Dompdf). Das Plugin muss mPDF selbst mitbringen oder auf Dompdf umgestellt werden.',
        'match' => [
            ['type' => 'class_reference', 'classes' => ['Mpdf\Mpdf', 'mPDF']],
        ],
    ],
    'nuevo5-core-namespace' => [
        'title' => 'Klasse im Namensraum des Kerns',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Das Plugin legt eine Klasse im Namensraum des Kerns an. Das kann Kernklassen ersetzen und nach dem Umstieg brechen; Klasse in den Namensraum des Plugins verschieben.',
        'match' => [
            ['type' => 'class_declaration', 'prefixes' => ['Shopware\Bundle\\', 'Shopware\Components\\', 'Shopware\Models\\', 'Shopware\Core\\', 'Shopware\Controllers\\', 'Shopware\Kernel', 'Nuevo5\\']],
        ],
    ],
    'nuevo5-core-service-override' => [
        'title' => 'Dienst des Kerns ohne decorates ersetzt',
        'step' => 'nuevo5',
        'severity' => 'warning',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die `services.xml` definiert einen Dienst des Kerns neu, ohne ihn mit `decorates` zu dekorieren. Das läuft, solange die Ersatzklasse zur Schnittstelle des Dienstes passt; Änderungen von nuevo5 an diesem Dienst gehen verloren. Prüfen, ob `decorates` genügt.',
        'match' => [
            ['type' => 'xml', 'root' => 'container', 'xpath' => '//*[local-name()="service"][not(@decorates)][@id]', 'ids' => '@core-services:ids'],
        ],
    ],

    // Plugin metadata and files
    'plugin-max-version' => [
        'title' => 'Plugin nur bis zu einer älteren Shopware-Version freigegeben',
        'step' => 'nuevo5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Der Plugin-Manager prüft `compatibility` in `plugin.xml` gegen die Version 5.7.20, auf der nuevo5 aufbaut, und installiert das Plugin sonst nicht. Neuere Fassung beim Hersteller besorgen.',
        'match' => [
            ['type' => 'plugin_compatibility'],
        ],
    ],
    'plugin-composer-php' => [
        'title' => 'composer.json schließt PHP 8.3 bis 8.5 aus',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die PHP-Bedingung in `composer.json` des Plugins erlaubt keine der von nuevo5 unterstützten PHP-Versionen. Der Plugin-Manager wertet sie nicht aus; sie stört nur eine Installation mit Composer.',
        'match' => [
            ['type' => 'composer_php'],
        ],
    ],
    'encoded-file' => [
        'title' => 'Verschlüsselte Datei',
        'step' => 'nuevo5',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Verschlüsselten Code (z. B. ionCube) kann niemand außer dem Hersteller anpassen. Das Tool ändert ihn nicht; eine Fassung für nuevo5 beim Hersteller anfragen.',
        'match' => [
            ['type' => 'encoded_file'],
        ],
    ],
    'php-parse-error' => [
        'title' => 'PHP-Datei lässt sich nicht lesen',
        'step' => 'PHP',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die Datei enthält Syntax, die PHP 8.3 nicht mehr versteht (oder einen Syntaxfehler). Die Datei wurde nicht weiter geprüft.',
        'match' => [
            ['type' => 'parse_error'],
        ],
    ],

    // PHP 8.3 to 8.5
    'php-removed-functions' => [
        'title' => 'PHP-Funktion gibt es nicht mehr',
        'step' => 'PHP',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die Funktion ist in PHP 8.3 bis 8.5 nicht vorhanden; der Aufruf endet mit einem Fehler.',
        'match' => [
            ['type' => 'function_call', 'functions' => '@php-functions:removed', 'prefixes' => '@php-functions:removedPrefixes'],
        ],
    ],
    'php-deprecated-functions' => [
        'title' => 'Veraltete PHP-Funktion',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'PHP meldet die Funktion als veraltet (Deprecation im Log); sie entfällt in einer späteren PHP-Version.',
        'match' => [
            ['type' => 'function_call', 'functions' => '@php-functions:deprecated', 'except' => ['utf8_encode', 'utf8_decode'], 'unlessDiscarded' => DiscardedCall::WITHOUT_EFFECT],
        ],
        'details' => '@php-functions:deprecatedSince',
    ],
    'php-functions-without-effect' => [
        'title' => 'Aufruf ohne Wirkung',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Seit PHP 8.0 tut die Funktion nichts mehr, PHP meldet sie als veraltet (`curl_close()`, `imagedestroy()` und andere seit PHP 8.5). Das Tool entfernt die Zeile; PHP gibt den Speicher selbst frei.',
        'fix' => ['fixer' => 'discarded-call'],
        'match' => [
            ['type' => 'function_call', 'functions' => DiscardedCall::WITHOUT_EFFECT, 'discarded' => true],
        ],
    ],
    'php-utf8-functions' => [
        'title' => 'utf8_encode() oder utf8_decode()',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Seit PHP 8.2 veraltet. Das Tool schreibt `mb_convert_encoding($text, \'UTF-8\', \'ISO-8859-1\')` bzw. umgekehrt, mit demselben Ergebnis.',
        'fix' => ['fixer' => 'encoding-function'],
        'match' => [
            ['type' => 'function_call', 'functions' => ['utf8_encode', 'utf8_decode'], 'minArgs' => 1, 'maxArgs' => 1],
        ],
    ],
    'php81-null-argument' => [
        'title' => 'null für einen Parameter, der es nicht annimmt',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Seit PHP 8.1 veraltet, z. B. `http_build_query($daten, null, \'&\')`. PHP macht aus `null` den leeren Wert des Typs; das Tool schreibt ihn aus (`\'\'`, `0`, `false`).',
        'fix' => ['fixer' => 'null-argument'],
        'match' => [
            ['type' => 'null_argument'],
        ],
    ],
    'php80-optional-before-required' => [
        'title' => 'Vorgabewert vor einem Pflichtparameter',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'PHP behandelt den Parameter seit 8.0 als Pflichtparameter und meldet das beim Laden der Datei. Das Tool entfernt den Vorgabewert, der nie gilt; `null` bleibt erlaubt (`?Foo $a, $b`).',
        'fix' => ['fixer' => 'required-parameter'],
        'match' => [
            ['type' => 'optional_before_required'],
        ],
    ],
    'php82-dynamic-property' => [
        'title' => 'Nicht deklarierte Eigenschaft',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln-2',
        'hint' => 'Seit PHP 8.2 meldet PHP das Anlegen einer nicht deklarierten Eigenschaft als veraltet; eine spätere Version bricht ab. Das Tool ergänzt `#[\AllowDynamicProperties]`, die Klasse verhält sich wie bisher. Besser ist es, die Eigenschaft zu deklarieren. Geprüft werden Klassen ohne Elternklasse und ohne Traits.',
        'fix' => ['fixer' => 'dynamic-properties'],
        'match' => [
            ['type' => 'dynamic_property'],
        ],
    ],
    'php-implode-order' => [
        'title' => 'implode() mit dem Trennzeichen als zweitem Argument',
        'step' => 'PHP',
        'severity' => 'error',
        'outcome' => 'blocked',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'PHP 8 nimmt nur noch `implode($trennzeichen, $array)` an; die alte Reihenfolge endet mit einem `TypeError`. Das Tool tauscht die Argumente.',
        'fix' => ['fixer' => 'implode-order'],
        'match' => [
            ['type' => 'function_call', 'functions' => ['implode', 'join'], 'minArgs' => 2, 'maxArgs' => 2, 'argKind' => ['index' => 1, 'kind' => 'literal_string']],
        ],
    ],
    'php84-implicit-nullable' => [
        'title' => 'Parameter implizit nullable (= null ohne ?)',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Seit PHP 8.4 meldet PHP beim Laden der Datei: „Implicitly marking parameter … as nullable is deprecated“. Den Typ ausdrücklich nullable machen, z. B. `?Foo $x = null`.',
        'fix' => ['fixer' => 'implicit-nullable'],
        'match' => [
            ['type' => 'implicit_nullable'],
        ],
    ],
    'php84-e-strict' => [
        'title' => 'Konstante E_STRICT',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Die Konstante `E_STRICT` ist seit PHP 8.4 veraltet (die Fehlerstufe gibt es nicht mehr).',
        'match' => [
            ['type' => 'constant', 'names' => ['E_STRICT']],
        ],
    ],
    'php83-get-class-without-argument' => [
        'title' => 'get_class() ohne Argument',
        'step' => 'PHP',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => 'plugin-migrationstool-regeln',
        'hint' => 'Seit PHP 8.3 veraltet; Ersatz `static::class` bzw. `self::class`.',
        'fix' => ['fixer' => 'get-class'],
        'match' => [
            ['type' => 'function_call', 'functions' => ['get_class'], 'maxArgs' => 0],
        ],
    ],
];

/*
 * Flysystem 1 methods bridged by the core: one rule per method, identifier equal to the deprecation identifier of the
 * bridge (docs/handbuch/STICHPUNKTE.md, table in "Flysystem 3: Änderungen für Plugins").
 */
$flysystemMethods = [
    'put' => 'write()',
    'putStream' => 'writeStream()',
    'update' => 'write()',
    'updateStream' => 'writeStream()',
    'rename' => 'move()',
    'getSize' => 'fileSize()',
    'getTimestamp' => 'lastModified()',
    'getMimetype' => 'mimeType()',
    'getVisibility' => 'visibility()',
    'getMetadata' => 'fileSize(), lastModified(), mimeType()',
    'createDir' => 'createDirectory()',
    'deleteDir' => 'deleteDirectory()',
    'readAndDelete' => 'read() und delete()',
];
foreach ($flysystemMethods as $method => $replacement) {
    $id = 'flysystem-' . strtolower($method);
    $rules[$id] = [
        'title' => sprintf('Flysystem-1-Methode %s()', $method),
        'step' => 'D5',
        'severity' => 'info',
        'outcome' => 'works',
        'anchor' => $id,
        'hint' => sprintf('Flysystem 3 kennt `%s()` nicht mehr. Die Dateisysteme des Kerns bieten die Methode über eine Brücke weiter an und melden eine Deprecation (Kennung `%s`); Ersatz `%s`.', $method, $id, $replacement),
        'match' => [
            ['type' => 'method_call', 'methods' => [$method], 'receiver' => $filesystem, 'unknownReceiver' => \in_array($method, ['putStream', 'updateStream', 'createDir', 'deleteDir', 'readAndDelete', 'getMimetype'], true)],
        ],
        'details' => [$method => $replacement],
    ];
}

// psr/http-message 2.0 (docs/handbuch/STICHPUNKTE.md, "psr/http-message 2: Änderungen für Plugins"). The
// return types come from the interfaces of the installed package (Resources/signatures.php).
$psr7MessageMethods = [
    'getProtocolVersion', 'withProtocolVersion', 'getHeaders', 'hasHeader', 'getHeader', 'getHeaderLine', 'withHeader',
    'withAddedHeader', 'withoutHeader', 'getBody', 'withBody', 'getRequestTarget', 'withRequestTarget', 'getMethod',
    'withMethod', 'getUri', 'withUri', 'getServerParams', 'getCookieParams', 'withCookieParams', 'getQueryParams',
    'withQueryParams', 'getUploadedFiles', 'withUploadedFiles', 'withParsedBody', 'getAttributes', 'withAttribute',
    'withoutAttribute', 'getStatusCode', 'withStatus', 'getReasonPhrase',
];
$psr7StreamMethods = [
    '__toString', 'close', 'getSize', 'tell', 'eof', 'isSeekable', 'seek', 'rewind', 'isWritable', 'write', 'isReadable',
    'read', 'getContents',
];
$psr7UriMethods = [
    'getScheme', 'getAuthority', 'getUserInfo', 'getHost', 'getPort', 'getPath', 'getQuery', 'getFragment', 'withScheme',
    'withUserInfo', 'withHost', 'withPort', 'withPath', 'withQuery', 'withFragment', '__toString',
];
$psr7UploadedFileMethods = ['getStream', 'moveTo', 'getSize', 'getError', 'getClientFilename', 'getClientMediaType'];
$psr7Methods = static fn (bool $safe): array => [
    ['type' => 'return_type', 'safe' => $safe, 'parents' => ['Psr\Http\Message\MessageInterface'], 'methods' => $psr7MessageMethods],
    ['type' => 'return_type', 'safe' => $safe, 'parents' => ['Psr\Http\Message\StreamInterface'], 'methods' => $psr7StreamMethods],
    ['type' => 'return_type', 'safe' => $safe, 'parents' => ['Psr\Http\Message\UriInterface'], 'methods' => $psr7UriMethods],
    ['type' => 'return_type', 'safe' => $safe, 'parents' => ['Psr\Http\Message\UploadedFileInterface'], 'methods' => $psr7UploadedFileMethods],
];
$rules['psr7-return-types'] = [
    'title' => 'Eigene PSR-7-Klasse ohne Rückgabetypen (psr/http-message 2)',
    'step' => 'D5',
    'severity' => 'error',
    'outcome' => 'blocked',
    'anchor' => 'psr-http-message-2-aenderungen-fuer-plugins',
    'hint' => '`psr/http-message` 2.0 deklariert an den Methoden der PSR-7-Interfaces Rückgabetypen (z. B. `getBody(): StreamInterface`). Eigene Klassen, die diese Interfaces implementieren, brauchen dieselben Rückgabetypen, sonst enden sie beim Laden mit einem Fatal Error. Alle Rückgabewerte passen, das Tool ergänzt den Typ. Mit den Typen läuft die Klasse auch unter `psr/http-message` 1.1.',
    'fix' => ['fixer' => 'return-type'],
    'match' => $psr7Methods(true),
];
$rules['psr7-return-types-manual'] = [
    'title' => 'Eigene PSR-7-Klasse ohne Rückgabetypen, Umbau unklar',
    'step' => 'D5',
    'severity' => 'error',
    'outcome' => 'blocked',
    'anchor' => 'psr-http-message-2-aenderungen-fuer-plugins',
    'hint' => '`psr/http-message` 2.0 verlangt an dieser Methode den genannten Rückgabetyp; ohne ihn endet die Klasse beim Laden mit einem Fatal Error. Hier ist nicht sicher, dass jeder Rückgabewert passt: den Typ ergänzen und den Wert umwandeln oder die Eigenschaft mit einem Typ deklarieren (z. B. `private int $statusCode;`).',
    'match' => $psr7Methods(false),
];

return $rules;
