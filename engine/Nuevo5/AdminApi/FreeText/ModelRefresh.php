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

namespace Nuevo5\AdminApi\FreeText;

use Psr\Log\LoggerInterface;
use Shopware\Components\Model\ModelManager;
use Throwable;

/**
 * Generates the models of the free text fields after a change, as the button "Generate entity" of the classic module
 * does by hand. Without it, modules that load records with Doctrine do not know a new field or still ask for a deleted
 * one.
 */
final class ModelRefresh
{
    public function __construct(
        private readonly ModelManager $models,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * An error is logged and reported as false: the field itself is changed already, and the models can be generated
     * again later.
     *
     * @param list<string> $tables
     */
    public function refresh(array $tables): bool
    {
        if ($tables === []) {
            return true;
        }
        try {
            $generator = $this->models->createModelGenerator();
            $result = $generator->generateAttributeModels($tables);
            $this->forget((string) $generator->getPath(), 'php');
            if (\PHP_VERSION_ID < 80400) {
                // Older versions of PHP use proxy classes, which Doctrine writes again when they are missing
                $this->forget((string) $this->models->getConfiguration()->getProxyDir(), 'php', '__CG__ShopwareModelsAttribute');
            }
            // Not ModelManager::generateAttributeModels(): this request may have loaded the old classes already, and
            // their metadata would be stored in the cache again. The cache is therefore only cleared, as the last step.
            $this->models->getConfiguration()->getMetadataCache()?->clear();
            if (($result['success'] ?? false) !== true) {
                $this->logger->error('Generating the models of the free text fields failed.', ['tables' => $result['errors'] ?? []]);

                return false;
            }

            return true;
        } catch (Throwable $exception) {
            $this->logger->error('Generating the models of the free text fields failed.', ['exception' => $exception]);

            return false;
        }
    }

    /**
     * Names the generated model uses for the record of the field, in lower case, e.g. "articledetail" and
     * "articledetailid". A column of the same name would declare the property and its methods twice, and PHP could not
     * load the model any more.
     *
     * @return list<string>
     */
    public function recordNames(string $model): array
    {
        try {
            $associations = class_exists($model) ? $this->models->getClassMetadata($model)->getAssociationNames() : [];
        } catch (Throwable $exception) {
            $this->logger->error('Reading a model of the free text fields failed.', ['exception' => $exception]);

            return [];
        }
        $names = [];
        foreach ($associations as $association) {
            array_push($names, strtolower($association), strtolower($association) . 'id');
        }

        return $names;
    }

    /**
     * Removes the compiled files from the opcode cache; with $prefix also deletes the files.
     */
    private function forget(string $directory, string $extension, ?string $prefix = null): void
    {
        foreach ($directory !== '' ? glob(rtrim($directory, '/') . '/' . $prefix . '*.' . $extension) ?: [] : [] as $file) {
            if (\function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
            if ($prefix !== null) {
                @unlink($file);
            }
        }
    }
}
