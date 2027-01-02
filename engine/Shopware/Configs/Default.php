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

use Nuevo5\Components\Api\RecordInUseException;
use Shopware\Components\Api\Exception\BatchInterfaceNotImplementedException;
use Shopware\Components\Api\Exception\CustomValidationException;
use Shopware\Components\Api\Exception\NonUniqueIdentifierUsedException;
use Shopware\Components\Api\Exception\NotFoundException;
use Shopware\Components\Api\Exception\OrmException;
use Shopware\Components\Api\Exception\ParameterMissingException;
use Shopware\Components\Api\Exception\PrivilegeException;
use Shopware\Components\Api\Exception\ValidationException;
use Symfony\Component\HttpFoundation\Request;

if (file_exists($this->DocPath() . 'config_' . $this->Environment() . '.php')) {
    $customConfig = $this->loadConfig($this->DocPath() . 'config_' . $this->Environment() . '.php');
} elseif (file_exists($this->DocPath() . 'config.php')) {
    $customConfig = $this->loadConfig($this->DocPath() . 'config.php');
} else {
    $customConfig = [];
}

// nuevo5: Logger::ERROR and Logger::DEBUG as numbers, a page from the HTTP cache needs no logger
$logLevel = $this->Environment() === 'production' ? 400 : 100;
$smartyFunctions = include __DIR__ . '/smarty_functions.php';

if (!\is_array($customConfig)) {
    throw new Enlight_Exception('The custom configuration file must return an array.');
}

return array_replace_recursive([
    'custom' => [],

    /*
     * For more information on working with reverse proxies and trusted headers see
     * https://symfony.com/doc/current/deployment/proxies.html
     *
     * "trustedheaderset" names the headers the shop reads from these servers. It should name only those that they set
     * or remove themselves. If they send "Forwarded" only:
     * \Symfony\Component\HttpFoundation\Request::HEADER_FORWARDED
     */
    'trustedproxies' => [],
    'trustedheaderset' => Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT,

    'filesystem' => [
        'private' => [
            'type' => 'local',
            'config' => [
                'root' => realpath(__DIR__ . '/../../../files/'),
            ],
        ],
        'public' => [
            'type' => 'local',
            'config' => [
                'root' => realpath(__DIR__ . '/../../../web/'),
                'url' => '',
            ],
        ],
    ],
    'cdn' => [
        'backend' => 'local',
        'strategy' => 'md5',
        'liveMigration' => false,
        'adapters' => [
            'local' => [
                'type' => 'local',
                'mediaUrl' => '',
                'permissions' => [
                    'file' => [
                        'public' => 0666 & ~umask(),
                        'private' => 0600 & ~umask(),
                    ],
                    'dir' => [
                        'public' => 0777 & ~umask(),
                        'private' => 0700 & ~umask(),
                    ],
                ],
                'root' => realpath(__DIR__ . '/../../../'),
            ],
            'ftp' => [
                'type' => 'ftp',
                'mediaUrl' => '',

                'host' => '',
                'username' => '',
                'password' => '',
                'port' => 21,
                'root' => '/',
                'passive' => true,
                'ssl' => false,
                'timeout' => 30,
            ],
            's3' => [
                'type' => 's3',
                'mediaUrl' => '',

                'bucket' => '',
                'region' => '',
                'endpoint' => null,
                'credentials' => [
                    'key' => '',
                    'secret' => '',
                ],
            ],
            'gcp' => [
                'type' => 'gcp',
                'mediaUrl' => '',

                'projectId' => '',
                'keyFilePath' => '',
                'bucket' => '',
                'root' => '',
            ],
        ],
    ],
    'csrfprotection' => [
        'frontend' => true,
        'backend' => true,
    ],
    'snippet' => [
        'readFromDb' => true,
        'writeToDb' => true,
        'readFromIni' => false,
        'writeToIni' => false,
        'showSnippetPlaceholder' => false,
    ],
    'errorhandler' => [
        'throwOnRecoverableError' => false,
        'ignoredExceptionClasses' => [
            // Disable logging for defined exceptions by class, eg. to disable any logging for CSRF exceptions add this:
            // \Shopware\Components\CSRFTokenValidationException::class
            BatchInterfaceNotImplementedException::class,
            CustomValidationException::class,
            NonUniqueIdentifierUsedException::class,
            NotFoundException::class,
            OrmException::class,
            ParameterMissingException::class,
            PrivilegeException::class,
            RecordInUseException::class,
            ValidationException::class,
        ],
    ],
    'db' => [
        'username' => 'root',
        'password' => '',
        'dbname' => 'shopware',
        'host' => 'localhost',
        'charset' => 'utf8mb4',
        'timezone' => null, // nuevo5: null = time zone of PHP (phpsettings below). Something like: 'UTC', 'Europe/Berlin', '-09:30', 'SYSTEM'
        'adapter' => 'pdo_mysql',
        'pdoOptions' => null,
        'serverVersion' => null,
        'defaultTableOptions' => [
            'charset' => 'utf8',
            'collate' => 'utf8_unicode_ci',
        ],
        // Session variables that are set after connection initialization e.g. 'wait_timeout' => 180
        'session' => [
        ],
    ],
    'es' => [
        'prefix' => 'sw_shop',
        'enabled' => false,
        'write_backlog' => true,
        'number_of_replicas' => 1,
        'number_of_shards' => 1,
        'total_fields_limit' => null,
        'max_result_window' => 10000,
        'wait_for_status' => 'green',
        'dynamic_mapping_enabled' => true,
        'batchsize' => 500,
        'index_settings' => [
            'number_of_shards' => '%shopware.es.number_of_shards%',
            'number_of_replicas' => '%shopware.es.number_of_replicas%',
            'max_result_window' => '%shopware.es.max_result_window%',
            'mapping' => [
                'total_fields' => [
                    'limit' => '%shopware.es.total_fields_limit%',
                ],
            ],
        ],
        'backend' => [
            'prefix' => '%shopware.es.prefix%_backend_index_',
            'batch_size' => 500,
            'write_backlog' => false,
            'enabled' => false,
            'index_settings' => '%shopware.es.index_settings%',
        ],
        'client' => [
            'hosts' => [
                'localhost:9200',
            ],
        ],
        'logger' => [
            'level' => $logLevel,
        ],
        'max_expansions' => [
            'name' => 2,
            'number' => 2,
        ],
        'debug' => false,
    ],
    'front' => [
        'noErrorHandler' => false,
        'throwExceptions' => false,
        'disableOutputBuffering' => false,
        'showException' => false,
        'charset' => 'utf-8',
    ],
    'config' => [],
    'store' => [
        // nuevo5: the connection to the Shopware store and account API of shopware AG is disabled by default.
        // The plugin manager then works offline with local plugins. Set 'enabled' => true and 'apiEndpoint' to opt in.
        'enabled' => false,
        'apiEndpoint' => '',
        'timeout' => 7,
        'connect_timeout' => 5,
    ],
    'plugin_directories' => [
        'Default' => $this->AppPath('Plugins_Default'),
        'Local' => $this->AppPath('Plugins_Local'),
        'Community' => $this->AppPath('Plugins_Community'),
        'ShopwarePlugins' => $this->DocPath('custom_plugins'),
        'ProjectPlugins' => $this->DocPath('custom_project'),
    ],
    'template' => [
        'compileCheck' => false,
        'compileLocking' => true,
        'useSubDirs' => true,
        'forceCompile' => false,
        'useIncludePath' => true,
        'charset' => 'utf-8',
        'forceCache' => false,
        'cacheDir' => $this->getCacheDir() . '/templates',
        'compileDir' => $this->getCacheDir() . '/templates',
        'templateDir' => $this->DocPath('themes'),
    ],
    'mail' => [
        'charset' => 'utf-8',
    ],
    'update' => [
        // nuevo5: the backend update (SwagUpdate) is disabled until the project provides its own
        // release source. The former upstream source would install shopware AG packages and overwrite the
        // changes of this project. To enable it, set 'enabled' => true and 'url' to a compatible releases.json.
        'enabled' => false,
        'url' => null,
        'draft' => false,
        'prerelease' => false,
    ],
    'nuevo5_update' => [
        // nuevo5: signed updates from the backend (docs/backend/software-updates.md). They stay off until a user
        // switches them on in the backend. 'enabled' => false forbids that for the whole installation, e.g. if the
        // hoster installs the updates. 'url' is the https address of the signed description (update.json) of the stable
        // versions, 'preReleaseUrl' the one of betas and release candidates; shops that run or choose a pre-release ask it
        // as well. The package is in the same directory. Without an address, nothing is fetched.
        'enabled' => true,
        'url' => null,
        'preReleaseUrl' => null,
    ],
    'nuevo5_price_history' => [
        // nuevo5: price history for the lowest price of the last 30 days (§ 11 PAngV, docs/ROADMAP.md R7). The history is
        // always recorded, so that the data exists when the display is switched on. 'display' => false hides the
        // line "Lowest price in the last 30 days" in the storefront and the newsletter and leaves the variables
        // nuevo5_lowest_price_30_days / nuevo5_lowest_netprice_30_days out of the product exports (not recommended:
        // the duty applies to price reductions).
        'display' => true,
    ],
    'nuevo5_news' => [
        // nuevo5: RSS 2.0 feed of the project for the backend widget "nuevo5 News". Fetched at most once per
        // cache_lifetime (seconds) and language, only when a backend user opens the dashboard, without
        // parameters or identifiers. Operators switch it off in the basic settings (System > Backend);
        // hosters can disable it for all shops here with 'enabled' => false.
        'enabled' => true,
        'urls' => [
            'de' => 'https://nuevo5.de/news/de.xml',
            'en' => 'https://nuevo5.de/news/en.xml',
        ],
        'cache_lifetime' => 28800,
        'timeout' => 5,
        'connect_timeout' => 3,
    ],
    'nuevo5_code_upload' => [
        // nuevo5: uploading plugins and themes and creating themes puts PHP code into the shop. It needs a
        // privilege of its own and, in the new backend, the password of the user. Whoever installs code only by
        // deployment switches it off here for both backends with 'enabled' => false. The plugin migration for test
        // environments has a switch of its own ("plugin_migration", off by default).
        'enabled' => true,
    ],
    'httpcache' => [
        'enabled' => true,
        'lookup_optimization' => true,
        'debug' => false,
        'default_ttl' => 0,
        'private_headers' => ['Authorization', 'Cookie'],
        'allow_reload' => false,
        'allow_revalidate' => false,
        'stale_while_revalidate' => 2,
        'stale_if_error' => false,
        'cache_dir' => $this->getCacheDir() . '/html',
        'cache_cookies' => ['shop', 'currency', 'x-cache-context-hash'],
        /*
         * The "ignored_url_parameters" configuration will spare your Shopware system from re-caching a page when any
         * of the parameters listed here is matched. This allows the caching system to be more efficient.
         */
        'ignored_url_parameters' => [
            'pk_campaign',    // Piwik
            'piwik_campaign',
            'pk_kwd',
            'piwik_kwd',
            'pk_keyword',
            'pixelId',        // Yahoo
            'kwid',
            'kw',
            'adid',
            'chl',
            'dv',
            'nk',
            'pa',
            'camid',
            'adgid',
            'utm_term',       // Google
            'utm_source',
            'utm_medium',
            'utm_campaign',
            'utm_content',
            'gclid',
            'cx',
            'ie',
            'cof',
            'siteurl',
            '_ga',
            'fbclid',         // Facebook
            // nuevo5: further identifiers that advertising networks and newsletter services append to links
            'gbraid',         // Google
            'wbraid',
            'gclsrc',
            'dclid',
            'gad_source',
            'gad_campaignid',
            'srsltid',
            '_gl',
            'utm_id',
            'msclkid',        // Microsoft
            'ttclid',         // TikTok
            'twclid',         // X
            'li_fat_id',      // LinkedIn
            'igshid',         // Instagram
            'epik',           // Pinterest
            'mc_cid',         // Mailchimp
            'mc_eid',
            'mtm_campaign',   // Matomo
            'mtm_source',
            'mtm_medium',
            'mtm_content',
            'mtm_keyword',
        ],
    ],
    'session' => [
        'cookie_lifetime' => 0,
        'cookie_httponly' => 1,
        'gc_probability' => 1,
        'gc_divisor' => 200,
        'save_handler' => 'db',
        'use_trans_sid' => 0,
        'locking' => true,
    ],
    'sitemap' => [
        'batchsize' => 10000,
        'excluded_urls' => [],
        'custom_urls' => [],
    ],
    'phpsettings' => [
        'error_reporting' => E_ALL & ~E_USER_DEPRECATED,
        'display_errors' => 0,
        'date.timezone' => 'Europe/Berlin',
    ],
    'cache' => [
        'frontendOptions' => [
            'automatic_serialization' => true,
            'automatic_cleaning_factor' => 0,
            'lifetime' => 3600,
            'cache_id_prefix' => md5($this->getCacheDir()),
        ],
        'backend' => 'auto', // e.G auto, apcu, xcache, redis
        'backendOptions' => [
            'hashed_directory_perm' => 0777 & ~umask(),
            'cache_file_perm' => 0666 & ~umask(),
            'hashed_directory_level' => 3,
            'cache_dir' => $this->getCacheDir() . '/general',
            'file_name_prefix' => 'nuevo5',
        ],
    ],
    'hook' => [
        'proxyDir' => $this->getCacheDir() . '/proxies',
        'proxyNamespace' => $this->App() . '_Proxies',
    ],
    'model' => [
        'autoGenerateProxyClasses' => false,
        'attributeDir' => $this->getCacheDir() . '/doctrine/attributes',
        'proxyDir' => $this->getCacheDir() . '/doctrine/proxies',
        'proxyNamespace' => $this->App() . '\Proxies',
        'cacheProvider' => 'auto', // Supports null, auto, Apcu, Array, Wincache, Xcache and redis
        'cacheNamespace' => null, // Custom namespace for doctrine cache provider (optional; null = auto-generated namespace)
        'validOperators' => [], // Additional allowed QueryBuilder operators
    ],
    // nuevo5: paths of the new backend and of the Admin API below the base path of the installation
    // (docs/BACKEND-ARCHITEKTUR.md). One path segment each, lower case letters, digits and hyphens.
    'admin' => [
        'path' => 'admin',
        'api_path' => 'admin-api',
    ],
    // nuevo5: plugin migration in the backend (docs/handbuch/plugin-anpassen.md); off by default, only in test environments.
    // Uploaded plugins are extracted below "directory"; it must not be reachable over HTTP.
    'plugin_migration' => [
        'enabled' => false,
        'directory' => $this->DocPath() . 'var/plugin-migration/jobs',
    ],
    // nuevo5: plugin management in the backend (docs/backend/plugin-management.md). "directory" holds
    // checked uploads and the previous files of updated plugins; it must not be reachable over HTTP. The upload itself is
    // switched off with "nuevo5_code_upload".
    'plugin_management' => [
        'directory' => $this->DocPath() . 'var/plugin-management',
        // Before a plugin is switched on or updated, the shop starts once with it in a PHP process of its own.
        // "php_binary": PHP for the command line, if the shop does not find the one that fits the web server
        'load_check' => [
            'enabled' => true,
            'php_binary' => null,
        ],
    ],
    // nuevo5: plugin SDK. "enabled" => false starts the new backend without the pages, tabs and other extensions of
    // plugins; their services on the server keep working.
    'plugin_extensions' => [
        'enabled' => true,
    ],
    // nuevo5: outgoing webhooks. The operator switches them on in the backend; "enabled" => false forbids them for the
    // whole installation. "allow_internal": targets in the own network as "host:port", which are blocked otherwise and
    // may use http; only here, so that nobody can reach into the network of the shop from the backend.
    'nuevo5_webhooks' => [
        'enabled' => true,
        'allow_internal' => [],
    ],
    // nuevo5: files that clients of the REST API name by an address (images, media, downloads). The shop loads them from
    // the internet; everything else only from here. "internal_hosts": web servers in the own network as "host:port",
    // "directories": absolute paths on the server, files below them, "ftp_hosts": names of FTP servers.
    'nuevo5_api_files' => [
        'internal_hosts' => [],
        'directories' => [$this->DocPath() . 'media'],
        'ftp_hosts' => [],
    ],
    // nuevo5: passwords and keys in the database are encrypted (docs/handbuch/gespeicherte-kennwoerter.md). The key is in
    // the file config_secrets.php next to config.php; "key_file" names another place, "key" contains the key itself
    // (Base64 of 32 random bytes), e.g. for containers. "previous_keys" still decrypt. "enabled" => false: new values are
    // stored as plain text, encrypted ones stay readable.
    'nuevo5_secrets' => [
        'enabled' => true,
        'key' => null,
        'previous_keys' => [],
        'key_file' => null,
    ],
    'backendsession' => [
        'name' => 'SHOPWAREBACKEND',
        'cookie_lifetime' => 0,
        'cookie_httponly' => 1,
        // nuevo5: many servers set 0 for PHP, expired sessions of the backend were never removed there
        'gc_probability' => 1,
        'gc_divisor' => 200,
        'use_trans_sid' => 0,
        'locking' => false,
    ],
    'template_security' => [
        'php_modifiers' => $smartyFunctions,
        'php_functions' => $smartyFunctions,
        // nuevo5: exceptions for mail templates, documents, product exports, newsletters and SEO templates, where fewer
        // commands are allowed (docs/backend/mail-templates.md). Names of PHP functions, of classes whose static members
        // may be used, of PHP constants and of secret settings
        'mail_functions' => [],
        'mail_static_classes' => [],
        'mail_constants' => [],
        'mail_settings' => [],
        // nuevo5: the same rules apply to texts within a page (note of a country, payment methods, code element of the
        // shopping worlds, snippets). Smarty tags that are allowed there, e.g. 'action'; false: no rules as before
        'storefront_tags' => [],
        'storefront_rules' => true,
    ],
    'search' => [
        'indexer' => [
            'batchsize' => 4000,
        ],
    ],
    'app' => [
        'rootDir' => $this->DocPath(),
        'downloadsDir' => $this->DocPath('files_downloads'),
        'documentsDir' => $this->DocPath('files_documents'),
    ],
    'web' => [
        'webDir' => $this->DocPath('web'),
        'cacheDir' => $this->DocPath('web_cache'),
    ],
    'pdf' => [
        // nuevo5: PDF renderer for documents and the SEPA mandate (Shopware\Components\Pdf\HtmlToPdfRenderer).
        // "dompdf" (default, LGPL-2.1, installed) or "mpdf" (GPL-2.0-only, not shipped; only after
        // "composer require mpdf/mpdf" by the shop operator).
        'renderer' => 'dompdf',
        // Structure for screen readers in documents of Dompdf (headings, tables, alternative texts, language).
        // false: documents without structure as before
        'accessible' => true,
        'tempDir' => $this->getCacheDir() . '/pdf/',
        'fontCache' => $this->getCacheDir() . '/pdf/fonts/',
        // Files of the own shops (e.g. the logo) are read from the asset directories, not over the network.
        // List of host names from which images and styles may be loaded over the network (no redirects);
        // null or []: none.
        'allowedRemoteHosts' => null,
        // Directories (relative to the shop root or absolute) from which documents may read files;
        // null: media, themes, web, custom/plugins, custom/project, engine/Shopware/Plugins, engine/Library/DejaVu
        'assetDirectories' => null,
    ],
    'mpdf' => [
        // Paper format, orientation and margins are also used by Dompdf (see 'pdf' above).
        // Passed to \Mpdf\Mpdf::__construct only if 'pdf' => ['renderer' => 'mpdf']:
        'defaultConfig' => [
            'tempDir' => $this->getCacheDir() . '/mpdf/',
            'fonttrans' => [
                'helvetica' => 'arial',
                'verdana' => 'arial',
                'times' => 'timesnewroman',
                'courier' => 'couriernew',
                'trebuchet' => 'arial',
                'comic' => 'arial',
                'franklin' => 'arial',
                'albertus' => 'arial',
                'arialuni' => 'arial',
                'zn_hannom_a' => 'arial',
                'ocr-b' => 'ocrb',
                'ocr-b10bt' => 'ocrb',
                'damase' => 'mph2bdamase',
            ],
            'format' => 'A4',
        ],
    ],
    'media' => [
        'whitelist' => [],
    ],
    'product' => [
        /*
         * This regex is used to validate SKUs, aka ordernumbers.
         * If you change this, please make sure the new format also works in URLs!
         */
        'orderNumberRegex' => '/^[a-zA-Z0-9-_.]+$/',
    ],
    'product_export' => [
        'cache_dir' => $this->getCacheDir() . '/productexport/',
    ],
    'backward_compatibility' => [],
    'logger' => [
        'level' => $logLevel,
    ],
    'extjs' => [
        // nuevo5: kept for compatibility only; ext-all-dev.js is no longer shipped, the backend always loads ext-all.js
        'developer_mode' => false,
    ],
], $customConfig);
