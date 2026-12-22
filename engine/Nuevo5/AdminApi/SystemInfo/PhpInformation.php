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

namespace Nuevo5\AdminApi\SystemInfo;

/**
 * Selection of the information of phpinfo() that helps with support requests. A fixed list: environment variables,
 * server variables, headers and paths would reveal passwords and the structure of the server.
 */
final class PhpInformation
{
    private const SETTINGS = [
        'limits' => ['memory_limit', 'max_execution_time', 'max_input_time', 'max_input_vars', 'max_input_nesting_level', 'pcre.backtrack_limit', 'pcre.recursion_limit'],
        'uploads' => ['file_uploads', 'upload_max_filesize', 'post_max_size', 'max_file_uploads'],
        'errors' => ['display_errors', 'log_errors', 'error_reporting', 'zend.assertions'],
        'general' => ['date.timezone', 'default_charset', 'default_socket_timeout', 'allow_url_fopen', 'allow_url_include', 'short_open_tag', 'output_buffering', 'zlib.output_compression', 'precision', 'serialize_precision', 'expose_php', 'realpath_cache_size', 'realpath_cache_ttl'],
        'session' => ['session.gc_maxlifetime', 'session.gc_probability', 'session.gc_divisor', 'session.cookie_secure', 'session.cookie_httponly', 'session.cookie_samesite', 'session.use_strict_mode'],
        'opcache' => ['opcache.enable', 'opcache.enable_cli', 'opcache.memory_consumption', 'opcache.interned_strings_buffer', 'opcache.max_accelerated_files', 'opcache.validate_timestamps', 'opcache.revalidate_freq', 'opcache.save_comments', 'opcache.jit', 'opcache.jit_buffer_size', 'apc.enabled', 'apc.shm_size'],
    ];

    /**
     * @return array{version: string, sapi: string, system: string, architecture: string, settings: list<array{group: string, name: string, value: string}>, extensions: list<array{name: string, version: string|null}>}
     */
    public function read(): array
    {
        $settings = [];
        foreach (self::SETTINGS as $group => $names) {
            foreach ($names as $name) {
                $value = \ini_get($name);
                if ($value !== false) {
                    $settings[] = ['group' => $group, 'name' => $name, 'value' => $value];
                }
            }
        }
        $extensions = [];
        foreach (array_merge(get_loaded_extensions(), get_loaded_extensions(true)) as $name) {
            $version = phpversion($name);
            // Most built-in extensions have the version of PHP
            $extensions[$name] = ['name' => $name, 'version' => $version !== false && $version !== PHP_VERSION ? $version : null];
        }
        uksort($extensions, strcasecmp(...));

        return [
            'version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'system' => PHP_OS_FAMILY,
            'architecture' => php_uname('m'),
            'settings' => $settings,
            'extensions' => array_values($extensions),
        ];
    }
}
