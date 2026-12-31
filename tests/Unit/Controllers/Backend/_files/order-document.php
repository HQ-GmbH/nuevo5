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
 * Shows a document as the order module does; OrderDocumentHeaderTest reads the headers. Only the document is a stand-in.
 */
require __DIR__ . '/../../../../../autoload.php';

class_alias((new class() {
    /**
     * @param array<string, mixed> $config
     */
    public static function initDocument(int $orderId, int $documentType, array $config): self
    {
        return new self();
    }

    public function render(): void
    {
        echo 'document of the order';
    }
})::class, 'Shopware_Components_Document');

$request = new Enlight_Controller_Request_RequestHttp();
$request->setParams(['renderer' => $_GET['renderer'] ?? '', 'preview' => $_GET['preview'] ?? '']);
$controller = (new ReflectionClass(Shopware_Controllers_Backend_Order::class))->newInstanceWithoutConstructor();
$controller->setRequest($request);
(new ReflectionMethod($controller, 'createDocument'))->invoke($controller, 1, 1);
echo ' and more';
