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

/*
 * Runs a test suite in several parts at the same time (CI, local checks); see Shopware\Tests\Parallel\SuiteRunner.
 *
 *     php tests/phpunit-parallel.php [options] [-- options of PHPUnit]
 *
 *     --parts=<n>        number of parts (default 3)
 *     --config=<file>    configuration of PHPUnit (default tests/phpunit.xml.dist)
 *     --php=<command>    PHP with options, separated by spaces (default: the PHP that runs this script)
 *     --work=<directory> new directory for the copies of the shop (default: in the temporary directory)
 *     --write-times      writes the measured times to tests/phpunit-parallel.json
 *     --keep             keeps copies, databases and logs
 *
 * Needs an installed shop (config.php), tar, mysqldump and mysql, and a database user that may create the databases
 * "<name of the database>_part<n>"; existing databases of that name are replaced.
 */

use Shopware\Tests\Parallel\SuiteRunner;

require __DIR__ . '/phpunit-autoload.php';

exit(SuiteRunner::main(\dirname(__DIR__), array_map(strval(...), \array_slice(array_values($_SERVER['argv']), 1))));
