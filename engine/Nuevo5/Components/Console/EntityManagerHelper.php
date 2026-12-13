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

namespace Nuevo5\Components\Console;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Helper\Helper;

/**
 * Console helper "em" of the core application.
 *
 * Bridge for plugins: Doctrine ORM 3 removed Doctrine\ORM\Tools\Console\Helper\EntityManagerHelper. Plugin commands
 * that call $this->getHelper('em')->getEntityManager() keep working with this helper. New code should get the entity
 * manager from the container (service "models").
 */
class EntityManagerHelper extends Helper
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function getEntityManager(): EntityManagerInterface
    {
        return $this->entityManager;
    }

    public function getName(): string
    {
        return 'entityManager';
    }
}
