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

require __DIR__ . '/../../../../autoload.php';

// Like a session of PHP: not part of the response, it must stay
header('Set-Cookie: foreign=1');

$response = new Enlight_Controller_Response_ResponseHttp();
$response->headers->set('content-disposition', 'attachment; filename="a.txt"');
$response->sendHeaders();
echo 'content of the small file';
if (isset($_GET['exit'])) {
    exit;
}

$response->headers->set('x-later', 'later');
$response->sendHeaders();
