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

namespace Shopware\Recovery\Update;

use ErrorException;
use Exception;
use FilesystemIterator;
use Nuevo5\Components\Dbal\SessionTimeZone;
use PDO;
use PDOException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Slim\Http\Request;
use SplFileInfo;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

class Utils
{
    /**
     * @var array<string, array<string, mixed>> see getExecutedConfigs()
     */
    private static array $configs = [];

    /**
     * @param string $file
     *
     * @return bool
     */
    public static function check($file)
    {
        if (file_exists($file)) {
            if (!is_writable($file)) {
                return $file;
            }

            return true;
        }

        return self::check(\dirname($file));
    }

    /**
     * @param string $xmlPath
     *
     * @return array
     */
    public static function getPaths($xmlPath)
    {
        $paths = [];
        $xml = simplexml_load_file($xmlPath);

        foreach ($xml->files->file as $entry) {
            $paths[] = (string) $entry->name;
        }

        return $paths;
    }

    /**
     * @param array  $paths
     * @param string $basePath
     *
     * @return array
     */
    public static function checkPaths($paths, $basePath)
    {
        $results = [];
        foreach ($paths as $path) {
            $name = $basePath . '/' . $path;
            $result = file_exists($name) && is_readable($name) && is_writable($name);
            $results[] = [
                'name' => $path,
                'result' => $result,
            ];
        }

        return $results;
    }

    /**
     * nuevo5: Address of the visitor. X-Forwarded-For only counts from the servers in front of the shop, read from right
     * to left: each of them appends the address it was called from.
     *
     * @param array<string> $trustedProxies see getTrustedProxies()
     */
    public static function getRealIpAddr(array $trustedProxies = []): string
    {
        $address = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ($trustedProxies === [] || !class_exists(IpUtils::class) || !IpUtils::checkIp($address, $trustedProxies)) {
            return $address;
        }
        foreach (array_reverse(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''))) as $previous) {
            $previous = trim($previous);
            if (filter_var($previous, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $address = $previous;
            if (!IpUtils::checkIp($address, $trustedProxies)) {
                break;
            }
        }

        return $address;
    }

    /**
     * nuevo5: config.php, empty without one. The updater does not know the environment of the shop for sure, so it never
     * reads a config_<environment>.php, see getOverridingConfig(). The file is executed only once, it can declare constants and functions.
     *
     * @return array<string, mixed>
     */
    public static function getConfig(string $shopPath): array
    {
        $file = $shopPath . '/config.php';
        if (!isset(self::$configs[$file])) {
            $config = is_file($file) ? require $file : null;
            if (!\is_array($config)) {
                return [];
            }
            self::$configs[$file] = $config;
        }

        return self::$configs[$file];
    }

    /**
     * nuevo5: Name of a config_<environment>.php that is certainly read instead of config.php: by the kernel at the end
     * of the update ("production") or, with the environment of this process, by the shop. The migrations could run in
     * another database than that of the shop. Other files of this kind may be left over, so they do not count.
     */
    public static function getOverridingConfig(string $shopPath): ?string
    {
        $environment = getenv('SHOPWARE_ENV') ?: getenv('REDIRECT_SHOPWARE_ENV') ?: 'production';
        if (PHP_SAPI === 'cli') {
            $environment = (string) (new ArgvInput())->getParameterOption(['--env', '-e'], $environment);
        }
        foreach ([$environment, 'production'] as $name) {
            if (is_file($shopPath . '/config_' . $name . '.php')) {
                return 'config_' . $name . '.php';
            }
        }

        return null;
    }

    /**
     * nuevo5: what getConfig() has read so far, for the kernel that the updater starts in the same process
     *
     * @return array<string, array<string, mixed>> by path of the file
     */
    public static function getExecutedConfigs(): array
    {
        return self::$configs;
    }

    /**
     * nuevo5: "trustedproxies" of config.php, empty if X-Forwarded-For does not count there ("trustedheaderset")
     *
     * @return list<string>
     */
    public static function getTrustedProxies(string $shopPath): array
    {
        $config = self::getConfig($shopPath);
        if (!\is_array($config['trustedproxies'] ?? null) || !class_exists(SymfonyRequest::class)) {
            return [];
        }
        if (((int) ($config['trustedheaderset'] ?? SymfonyRequest::HEADER_X_FORWARDED_FOR) & SymfonyRequest::HEADER_X_FORWARDED_FOR) === 0) {
            return [];
        }

        return array_map(
            static fn (mixed $proxy): string => $proxy === 'REMOTE_ADDR' ? (string) ($_SERVER['REMOTE_ADDR'] ?? '') : (string) $proxy,
            array_values(array_filter($config['trustedproxies'], '\is_string'))
        );
    }

    /**
     * @param string $dir
     * @param bool   $includeDir
     */
    public static function deleteDir($dir, $includeDir = false)
    {
        $dir = rtrim($dir, '/') . '/';
        if (!is_dir($dir)) {
            return;
        }

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            /** @var SplFileInfo $path */
            foreach ($iterator as $path) {
                if ($path->getFilename() === '.gitkeep') {
                    continue;
                }

                $path->isFile() ? @unlink($path->getPathname()) : @rmdir($path->getPathname());
            }
        } catch (Exception $e) {
            // todo: add error handling
            // empty catch intendded.
        }

        if ($includeDir) {
            @rmdir($dir);
        }
    }

    /**
     * @param string $clientIp
     *
     * @return bool
     */
    public static function isAllowed($clientIp)
    {
        $allowed = trim(file_get_contents(UPDATE_PATH . '/allowed_ip.txt'));
        $allowed = explode("\n", $allowed);
        $allowed = array_map('trim', $allowed);

        return \in_array($clientIp, $allowed);
    }

    /**
     * @param string $lang
     *
     * @return string
     */
    public static function getLanguage(Request $request, $lang = null)
    {
        $allowedLanguages = ['de', 'en'];
        $selectedLanguage = 'de';

        if ($lang && \in_array($lang, $allowedLanguages)) {
            return $lang;
        }

        if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $selectedLanguage = explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE']);
            $selectedLanguage = substr($selectedLanguage[0], 0, 2);
        }

        if (empty($selectedLanguage) || !\in_array($selectedLanguage, $allowedLanguages)) {
            $selectedLanguage = 'de';
        }

        if (isset($_POST['language']) && \in_array($_POST['language'], $allowedLanguages)) {
            $selectedLanguage = $_POST['language'];
            $_SESSION['language'] = $selectedLanguage;
        } elseif (isset($_SESSION['language']) && \in_array($_SESSION['language'], $allowedLanguages)) {
            $selectedLanguage = $_SESSION['language'];
        } else {
            $_SESSION['language'] = $selectedLanguage;
        }

        return $selectedLanguage;
    }

    public static function needsInstallerLock(string $shopPath, string $updateFilesPath): bool
    {
        return is_file($shopPath . '/config.php')
            && (is_dir($shopPath . '/recovery/install') || ($updateFilesPath !== '' && is_dir($updateFilesPath . '/recovery/install')));
    }

    /**
     * nuevo5: The shop and the installer call the socket "socket"; without it the updater would connect to
     * the default database server of the machine instead of the one the shop uses.
     *
     * @param array<string, string|int|null> $dbConfig
     */
    public static function getDsn(array $dbConfig): string
    {
        $dsn = [
            'host=' . ($dbConfig['host'] ?? 'localhost'),
            'dbname=' . $dbConfig['dbname'],
        ];
        if (isset($dbConfig['port'])) {
            $dsn[] = 'port=' . $dbConfig['port'];
        }
        foreach (['socket', 'unix_socket'] as $key) {
            if (!empty($dbConfig[$key])) {
                $dsn[] = 'unix_socket=' . $dbConfig[$key];
                break;
            }
        }

        return 'mysql:' . implode(';', $dsn);
    }

    /**
     * @param string $shopPath
     *
     * @return PDO
     */
    public static function getConnection($shopPath)
    {
        $overridingConfig = self::getOverridingConfig($shopPath);
        if ($overridingConfig !== null) {
            echo 'ERROR: The updater reads only config.php, but the shop or the last step of the update reads ' . htmlspecialchars($overridingConfig) . ' instead. Move all settings to config.php, move the other file out of the folder of the shop and start the update again.';
            exit(1);
        }

        $config = self::getConfig($shopPath);
        if ($config === []) {
            exit('Could not find the nuevo5 configuration (config.php)');
        }

        // The only place that sets the time zone; on the last page the kernel does it. The kernel would stop at an unknown
        // zone, but only after the migrations.
        $unknownZone = SessionTimeZone::useZoneOfShop($config['phpsettings'] ?? []);
        if ($unknownZone !== null) {
            echo trim($unknownZone) === ''
                ? 'ERROR: The time zone in config.php ("phpsettings", "date.timezone") is empty. Enter one, for example "Europe/Berlin", or remove the line, and start the update again.'
                : 'ERROR: Unknown time zone "' . htmlspecialchars($unknownZone) . '" in config.php ("phpsettings", "date.timezone"). Correct it and start the update again.';
            exit(1);
        }

        $dbConfig = $config['db'];
        $dsn = self::getDsn($dbConfig);

        try {
            $conn = new PDO(
                $dsn,
                $dbConfig['username'],
                $dbConfig['password'],
                // PHP 8.5 deprecates PDO::MYSQL_ATTR_INIT_COMMAND; Pdo\Mysql exists since PHP 8.4.
                [\PHP_VERSION_ID >= 80400 ? \Pdo\Mysql::ATTR_INIT_COMMAND : PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES 'UTF8'"]
            );
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            echo 'ERROR: ' . $e->getMessage();
            exit(1);
        }

        self::setNonStrictSQLMode($conn);
        self::checkSQLMode($conn);
        $conn->exec('SET @@session.time_zone = ' . SessionTimeZone::expression($conn, $dbConfig));

        return $conn;
    }

    /**
     * @param string $dir
     *
     * @return array
     */
    public static function cleanPath($dir)
    {
        // The list of deleted files can name a folder and the files in it: gone with the folder is gone
        if (!file_exists($dir) && !is_link($dir)) {
            return [];
        }

        $errorFiles = [];

        if (is_file($dir)) {
            try {
                unlink($dir);
            } catch (ErrorException $e) {
                $errorFiles[$dir] = true;
            }
        } else {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            /** @var SplFileInfo $path */
            foreach ($iterator as $path) {
                try {
                    if ($path->isDir()) {
                        rmdir($path->__toString());
                    } else {
                        unlink($path->__toString());
                    }
                } catch (ErrorException $e) {
                    $errorFiles[$dir] = true;
                }
            }

            try {
                rmdir($dir);
            } catch (ErrorException $e) {
                $errorFiles[$dir] = true;
            }
        }

        return array_keys($errorFiles);
    }

    protected static function setNonStrictSQLMode(PDO $conn)
    {
        $conn->exec("SET @@session.sql_mode = ''");
    }

    /**
     * @throws RuntimeException
     */
    private static function checkSQLMode(PDO $conn)
    {
        $sql = 'SELECT @@SESSION.sql_mode;';
        $result = $conn->query($sql)->fetchColumn(0);

        if (strpos($result, 'STRICT_TRANS_TABLES') !== false || strpos($result, 'STRICT_ALL_TABLES') !== false) {
            throw new RuntimeException("Database error!: The MySQL strict mode is active ($result). Please consult your hosting provider to solve this problem.");
        }
    }
}
