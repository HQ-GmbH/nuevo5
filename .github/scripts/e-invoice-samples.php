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
 * Writes the sample e-invoices of tests/Unit/Components/EInvoice/SampleInvoices.php as XML files into the given
 * directory, for the validation with the KoSIT validator (.github/scripts/check-e-invoices.sh).
 * Needs no Composer installation: only the classes of Nuevo5\Components\EInvoice, Nuevo5\Math and the samples.
 *
 * Usage: php .github/scripts/e-invoice-samples.php <directory>
 */

use Nuevo5\Components\EInvoice\CiiWriter;
use Nuevo5\Components\EInvoice\InvoiceChecker;
use Shopware\Tests\Unit\Components\EInvoice\SampleInvoices;

$root = dirname(__DIR__, 2);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefixes = [
        'Nuevo5\\Components\\EInvoice\\' => $root . '/engine/Nuevo5/Components/EInvoice/',
        'Nuevo5\\Math\\' => $root . '/engine/Nuevo5/Math/',
        'Shopware\\Tests\\Unit\\Components\\EInvoice\\' => $root . '/tests/Unit/Components/EInvoice/',
    ];
    foreach ($prefixes as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

$target = $argv[1] ?? '';
if ($target === '') {
    fwrite(STDERR, "Usage: php .github/scripts/e-invoice-samples.php <directory>\n");
    exit(2);
}
if (!is_dir($target) && !mkdir($target, 0775, true) && !is_dir($target)) {
    fwrite(STDERR, "Cannot create {$target}\n");
    exit(1);
}

$checker = new InvoiceChecker();
$failed = false;
foreach (SampleInvoices::all() as $name => $invoice) {
    $problems = $checker->check($invoice);
    if ($problems !== []) {
        fwrite(STDERR, "{$name}: " . implode(' ', $problems) . "\n");
        $failed = true;
        continue;
    }
    file_put_contents(rtrim($target, '/') . "/sample-{$name}.xml", (new CiiWriter())->write($invoice));
    echo "sample-{$name}.xml\n";
}

exit($failed ? 1 : 0);
