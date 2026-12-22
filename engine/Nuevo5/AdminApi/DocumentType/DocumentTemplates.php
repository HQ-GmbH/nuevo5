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

namespace Nuevo5\AdminApi\DocumentType;

use Shopware\Components\Model\ModelManager;
use Shopware\Components\Theme\Inheritance;
use Shopware\Models\Shop\Shop;
use Shopware\Models\Shop\Template;

/**
 * Template files for documents ("documents/*.tpl") in the themes the shops use for their documents.
 */
final class DocumentTemplates
{
    public function __construct(private readonly ModelManager $models, private readonly Inheritance $inheritance)
    {
    }

    /**
     * @return list<array{file: string, missingIn: list<string>}> sorted by name; missingIn: shops whose theme does not have the file
     */
    public function all(): array
    {
        $files = [];
        $shops = [];
        foreach ($this->models->getRepository(Shop::class)->findBy(['main' => null]) as $shop) {
            $template = $shop->getDocumentTemplate();
            if (!$template instanceof Template) {
                continue;
            }
            $shops[$shop->getId()] = (string) $shop->getName();
            foreach ($this->inheritance->getTemplateDirectories($template) as $directory) {
                foreach (glob(rtrim((string) $directory, '/') . '/documents/*.tpl') ?: [] as $file) {
                    $files[basename($file)][$shop->getId()] = true;
                }
            }
        }
        ksort($files);
        $result = [];
        foreach ($files as $file => $found) {
            $result[] = ['file' => (string) $file, 'missingIn' => array_values(array_diff_key($shops, $found))];
        }

        return $result;
    }

    public function exists(string $file): bool
    {
        return \in_array($file, array_column($this->all(), 'file'), true);
    }
}
