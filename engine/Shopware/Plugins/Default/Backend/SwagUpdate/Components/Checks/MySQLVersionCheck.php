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
 * since 2026-12-12; see CHANGELOG.md and the Git history for details.
 */

namespace ShopwarePlugins\SwagUpdate\Components\Checks;

use Doctrine\DBAL\Connection;
use Enlight_Components_Snippet_Namespace as SnippetNamespace;
use InvalidArgumentException;
use Shopware\Components\Check\MySQLVersionExtractor;
use ShopwarePlugins\SwagUpdate\Components\CheckInterface;
use ShopwarePlugins\SwagUpdate\Components\Validation;

/**
 * Minimum database version of the update. The value is the minimum MySQL version as string or an array with the keys
 * "mysql" and "mariadb". MySQL and MariaDB number their versions differently, so a MySQL version is never compared
 * with a MariaDB server: without a MariaDB value the minimum of the installed version applies (System.xml).
 */
class MySQLVersionCheck implements CheckInterface
{
    public const CHECK_TYPE = 'mysqlversion';

    private const SYSTEM_XML = __DIR__ . '/../../../../../../Components/Check/Data/System.xml';

    /**
     * @var SnippetNamespace
     */
    private $namespace;

    private ?Connection $connection;

    public function __construct(SnippetNamespace $namespace, ?Connection $connection = null)
    {
        $this->namespace = $namespace;
        $this->connection = $connection;
    }

    /**
     * {@inheritdoc}
     */
    public function canHandle($requirement)
    {
        return $requirement['type'] === self::CHECK_TYPE;
    }

    /**
     * {@inheritdoc}
     */
    public function check($requirement)
    {
        $conn = $this->connection ?? Shopware()->Container()->get(Connection::class);
        [$platform, $version] = MySQLVersionExtractor::extract((string) $conn->fetchOne('SELECT VERSION()'));

        $minimum = $this->getMinimum($requirement['value'], $platform);
        $validVersion = version_compare($version, $minimum) >= 0;

        $successMessage = $this->namespace->get('controller/check_mysqlversion_success', 'Minimum database version: %s. Installed: %s.');
        $failMessage = $this->namespace->get('controller/check_mysqlversion_failure', 'Database server too old. Minimum version: %s. Installed: %s.');
        $label = $platform === 'mariadb' ? 'MariaDB ' : 'MySQL ';

        return [
            'type' => self::CHECK_TYPE,
            'errorLevel' => $validVersion ? Validation::REQUIREMENT_VALID : $requirement['level'],
            'message' => sprintf($validVersion ? $successMessage : $failMessage, $label . $minimum, $label . $version),
        ];
    }

    private function getMinimum(mixed $value, string $platform): string
    {
        if (\is_string($value)) {
            $value = ['mysql' => $value];
        }

        if (!\is_array($value) || !\is_string($value['mysql'] ?? null)) {
            throw new InvalidArgumentException(__CLASS__ . ' needs a string or an array with the key "mysql" as value for the requirement check');
        }

        if ($platform === 'mysql') {
            return $value['mysql'];
        }

        if (\is_string($value['mariadb'] ?? null)) {
            return $value['mariadb'];
        }

        $systemXml = simplexml_load_string((string) file_get_contents(self::SYSTEM_XML));
        $minimum = $systemXml === false ? [] : $systemXml->xpath('/requirements/requirement[name="database"]/mariadb');

        return (string) ($minimum[0] ?? '');
    }
}
